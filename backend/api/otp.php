<?php
// backend/api/otp.php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

$database = new Database();
$db = $database->getConnection();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch($action) {
    case 'verify':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $claim_id = (int)$_POST['claim_id'];
        $otp_code = sanitizeInput($_POST['otp_code']);
        $user_id = $_SESSION['user_id'];
        
        // Check if user is the item owner
        $checkQuery = "SELECT i.id as item_id, i.user_id, c.status as claim_status, c.id as claim_id
                       FROM claims c 
                       JOIN items i ON c.item_id = i.id 
                       WHERE c.id = :claim_id";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':claim_id', $claim_id);
        $checkStmt->execute();
        
        $result = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result) {
            echo json_encode(['success' => false, 'message' => 'Claim not found']);
            break;
        }
        
        if ($result['user_id'] != $user_id) {
            echo json_encode(['success' => false, 'message' => 'Unauthorized to verify this claim']);
            break;
        }
        
        if ($result['claim_status'] !== 'approved') {
            echo json_encode(['success' => false, 'message' => 'Claim is not in approved state']);
            break;
        }
        
        // Get OTP details
        $otpQuery = "SELECT id, otp_code, expires_at, attempts, verified_at 
                     FROM otp_verification 
                     WHERE claim_id = :claim_id 
                     ORDER BY generated_at DESC LIMIT 1";
        $otpStmt = $db->prepare($otpQuery);
        $otpStmt->bindParam(':claim_id', $claim_id);
        $otpStmt->execute();
        
        $otpData = $otpStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$otpData) {
            echo json_encode(['success' => false, 'message' => 'No OTP found for this claim']);
            break;
        }
        
        // Check if already verified
        if ($otpData['verified_at'] !== null) {
            echo json_encode(['success' => false, 'message' => 'OTP already verified']);
            break;
        }
        
        // Check attempts
        if ($otpData['attempts'] >= 5) {
            echo json_encode(['success' => false, 'message' => 'Maximum attempts exceeded']);
            break;
        }
        
        // Check expiry
        if (strtotime($otpData['expires_at']) < time()) {
            echo json_encode(['success' => false, 'message' => 'OTP has expired']);
            break;
        }
        
        // Verify OTP
        if ($otpData['otp_code'] === $otp_code) {
            // Start transaction
            $db->beginTransaction();
            
            try {
                // Mark OTP as verified
                $updateOtpQuery = "UPDATE otp_verification SET verified_at = NOW() WHERE id = :id";
                $updateOtpStmt = $db->prepare($updateOtpQuery);
                $updateOtpStmt->bindParam(':id', $otpData['id']);
                $updateOtpStmt->execute();
                
                // Update claim status to completed
                $updateClaimQuery = "UPDATE claims SET status = 'completed' WHERE id = :claim_id";
                $updateClaimStmt = $db->prepare($updateClaimQuery);
                $updateClaimStmt->bindParam(':claim_id', $claim_id);
                $updateClaimStmt->execute();
                
                // Update item status to closed
                $item_id = $result['item_id'];
                $updateItemQuery = "UPDATE items SET status = 'closed', updated_at = NOW() WHERE id = :item_id";
                $updateItemStmt = $db->prepare($updateItemQuery);
                $updateItemStmt->bindParam(':item_id', $item_id);
                $updateItemStmt->execute();
                
                // Log success
                $logQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, new_value) 
                             VALUES (:user_id, 'VERIFY_OTP_SUCCESS', 'claims', :claim_id, 'OTP verified successfully. Item marked as recovered.')";
                $logStmt = $db->prepare($logQuery);
                $logStmt->execute([':user_id' => $user_id, ':claim_id' => $claim_id]);
                
                $db->commit();
                
                echo json_encode([
                    'success' => true,
                    'message' => 'OTP verified successfully! Item marked as recovered.',
                    'status' => 'success',
                    'item_id' => $item_id
                ]);
            } catch (Exception $e) {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => 'Failed to complete verification: ' . $e->getMessage()]);
            }
        } else {
            // Increment attempts
            $updateAttemptsQuery = "UPDATE otp_verification SET attempts = attempts + 1 WHERE id = :id";
            $updateAttemptsStmt = $db->prepare($updateAttemptsQuery);
            $updateAttemptsStmt->bindParam(':id', $otpData['id']);
            $updateAttemptsStmt->execute();
            
            $remainingAttempts = 5 - ($otpData['attempts'] + 1);
            
            // Log failure
            $logQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, new_value) 
                         VALUES (:user_id, 'VERIFY_OTP_FAILED', 'claims', :claim_id, :message)";
            $logStmt = $db->prepare($logQuery);
            $logStmt->execute([
                ':user_id' => $user_id, 
                ':claim_id' => $claim_id,
                ':message' => "Failed OTP attempt. Remaining: $remainingAttempts"
            ]);
            
            echo json_encode([
                'success' => false, 
                'message' => "Invalid OTP code. $remainingAttempts attempts remaining."
            ]);
        }
        break;
        
    case 'resend':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $claim_id = (int)$_POST['claim_id'];
        $user_id = $_SESSION['user_id'];
        
        // Check if user owns the claim
        $checkQuery = "SELECT id FROM claims WHERE id = :claim_id AND claimant_id = :user_id AND status = 'approved'";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->execute([':claim_id' => $claim_id, ':user_id' => $user_id]);
        
        if (!$checkStmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Claim not found or not approved']);
            break;
        }
        
        // Generate new OTP
        $new_otp = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
        
        // Deactivate old OTP
        $deactivateQuery = "UPDATE otp_verification SET verified_at = NOW() WHERE claim_id = :claim_id AND verified_at IS NULL";
        $deactivateStmt = $db->prepare($deactivateQuery);
        $deactivateStmt->execute([':claim_id' => $claim_id]);
        
        // Insert new OTP
        $insertQuery = "INSERT INTO otp_verification (claim_id, otp_code, expires_at, attempts) 
                        VALUES (:claim_id, :otp_code, DATE_ADD(NOW(), INTERVAL 48 HOUR), 0)";
        $insertStmt = $db->prepare($insertQuery);
        $insertStmt->execute([':claim_id' => $claim_id, ':otp_code' => $new_otp]);
        
        echo json_encode([
            'success' => true,
            'message' => 'New OTP generated',
            'otp' => $new_otp
        ]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>