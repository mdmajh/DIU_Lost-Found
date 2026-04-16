<?php
// backend/api/admin.php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

$database = new Database();
$db = $database->getConnection();

// Check admin access
if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch($action) {
    case 'pending_items':
        $query = "SELECT i.*, c.name as category_name, u.name as user_name, u.email as user_email 
                  FROM items i 
                  JOIN item_categories c ON i.category_id = c.id 
                  JOIN users u ON i.user_id = u.id 
                  WHERE i.status = 'pending' 
                  ORDER BY i.created_at DESC";
        
        $stmt = $db->prepare($query);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $items]);
        break;
        
    case 'pending_claims':
        $query = "SELECT c.*, i.title as item_title, i.type as item_type, i.location as item_location, i.date as item_date,
                         claimant.name as claimant_name, claimant.email as claimant_email, claimant.phone as claimant_phone,
                         u.name as owner_name, u.email as owner_email, u.phone as owner_phone
                  FROM claims c 
                  JOIN items i ON c.item_id = i.id 
                  JOIN users claimant ON c.claimant_id = claimant.id
                  JOIN users u ON i.user_id = u.id
                  WHERE c.status = 'pending' 
                  ORDER BY c.created_at ASC";
        
        $stmt = $db->prepare($query);
        $stmt->execute();
        $claims = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $claims]);
        break;
        
    case 'approve_item':
        $item_id = (int)$_POST['item_id'];
        $admin_notes = sanitizeInput($_POST['notes'] ?? '');
        $admin_id = $_SESSION['user_id'];
        
        // Check if item exists
        $checkQuery = "SELECT id, status FROM items WHERE id = :item_id";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':item_id', $item_id);
        $checkStmt->execute();
        $item = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$item) {
            echo json_encode(['success' => false, 'message' => 'Item not found']);
            break;
        }
        
        // Update item status
        $query = "UPDATE items SET status = 'approved', admin_notes = :notes, updated_at = NOW() WHERE id = :item_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':item_id', $item_id);
        $stmt->bindParam(':notes', $admin_notes);
        
        if ($stmt->execute()) {
            // Log activity
            $logQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, old_value, new_value) 
                         VALUES (:user_id, 'APPROVE_ITEM', 'items', :item_id, :old_status, 'approved')";
            $logStmt = $db->prepare($logQuery);
            $logStmt->execute([
                ':user_id' => $admin_id,
                ':item_id' => $item_id,
                ':old_status' => $item['status']
            ]);
            
            echo json_encode(['success' => true, 'message' => 'Item approved successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to approve item']);
        }
        break;
        
    case 'reject_item':
        $item_id = (int)$_POST['item_id'];
        $admin_notes = sanitizeInput($_POST['notes'] ?? '');
        $admin_id = $_SESSION['user_id'];
        
        $query = "UPDATE items SET status = 'rejected', admin_notes = :notes, updated_at = NOW() WHERE id = :item_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':item_id', $item_id);
        $stmt->bindParam(':notes', $admin_notes);
        
        if ($stmt->execute()) {
            // Log activity
            $logQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, new_value) 
                         VALUES (:user_id, 'REJECT_ITEM', 'items', :item_id, :notes)";
            $logStmt = $db->prepare($logQuery);
            $logStmt->execute([
                ':user_id' => $admin_id,
                ':item_id' => $item_id,
                ':notes' => $admin_notes
            ]);
            
            echo json_encode(['success' => true, 'message' => 'Item rejected']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to reject item']);
        }
        break;
        
    case 'approve_claim':
        $claim_id = (int)$_POST['claim_id'];
        $admin_notes = sanitizeInput($_POST['notes'] ?? '');
        $admin_id = $_SESSION['user_id'];
        
        // Check if claim exists and is pending
        $checkQuery = "SELECT id, status FROM claims WHERE id = :claim_id";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':claim_id', $claim_id);
        $checkStmt->execute();
        $claim = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$claim) {
            echo json_encode(['success' => false, 'message' => 'Claim not found']);
            break;
        }
        
        if ($claim['status'] !== 'pending') {
            echo json_encode(['success' => false, 'message' => 'Claim is not pending']);
            break;
        }
        
        // Start transaction
        $db->beginTransaction();
        
        try {
            // Update claim status to approved
            $query = "UPDATE claims SET status = 'approved', admin_notes = :notes, approved_at = NOW() WHERE id = :claim_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':claim_id', $claim_id);
            $stmt->bindParam(':notes', $admin_notes);
            $stmt->execute();
            
            // Generate OTP manually (in case trigger doesn't work)
            $otp_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
            
            // Check if OTP already exists
            $checkOtpQuery = "SELECT id FROM otp_verification WHERE claim_id = :claim_id AND verified_at IS NULL";
            $checkOtpStmt = $db->prepare($checkOtpQuery);
            $checkOtpStmt->bindParam(':claim_id', $claim_id);
            $checkOtpStmt->execute();
            
            if ($checkOtpStmt->fetch()) {
                // Update existing OTP
                $updateOtpQuery = "UPDATE otp_verification SET otp_code = :otp_code, generated_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL 48 HOUR), attempts = 0 WHERE claim_id = :claim_id AND verified_at IS NULL";
                $updateOtpStmt = $db->prepare($updateOtpQuery);
                $updateOtpStmt->bindParam(':claim_id', $claim_id);
                $updateOtpStmt->bindParam(':otp_code', $otp_code);
                $updateOtpStmt->execute();
            } else {
                // Insert new OTP
                $insertOtpQuery = "INSERT INTO otp_verification (claim_id, otp_code, expires_at, attempts) VALUES (:claim_id, :otp_code, DATE_ADD(NOW(), INTERVAL 48 HOUR), 0)";
                $insertOtpStmt = $db->prepare($insertOtpQuery);
                $insertOtpStmt->bindParam(':claim_id', $claim_id);
                $insertOtpStmt->bindParam(':otp_code', $otp_code);
                $insertOtpStmt->execute();
            }
            
            // Log activity
            $logQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, new_value) 
                         VALUES (:user_id, 'APPROVE_CLAIM', 'claims', :claim_id, :notes)";
            $logStmt = $db->prepare($logQuery);
            $logStmt->execute([
                ':user_id' => $admin_id,
                ':claim_id' => $claim_id,
                ':notes' => $admin_notes
            ]);
            
            // Log OTP generation
            $logOtpQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, new_value) 
                            VALUES (:user_id, 'GENERATE_OTP', 'otp_verification', :claim_id, :message)";
            $logOtpStmt = $db->prepare($logOtpQuery);
            $logOtpStmt->execute([
                ':user_id' => $admin_id,
                ':claim_id' => $claim_id,
                ':message' => "OTP generated for claim_id: $claim_id"
            ]);
            
            $db->commit();
            
            echo json_encode(['success' => true, 'message' => 'Claim approved. OTP has been generated.']);
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'message' => 'Failed to approve claim: ' . $e->getMessage()]);
        }
        break;
        
    case 'reject_claim':
        $claim_id = (int)$_POST['claim_id'];
        $admin_notes = sanitizeInput($_POST['notes'] ?? '');
        $admin_id = $_SESSION['user_id'];
        
        $query = "UPDATE claims SET status = 'rejected', admin_notes = :notes WHERE id = :claim_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':claim_id', $claim_id);
        $stmt->bindParam(':notes', $admin_notes);
        
        if ($stmt->execute()) {
            // Log activity
            $logQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, new_value) 
                         VALUES (:user_id, 'REJECT_CLAIM', 'claims', :claim_id, :notes)";
            $logStmt = $db->prepare($logQuery);
            $logStmt->execute([
                ':user_id' => $admin_id,
                ':claim_id' => $claim_id,
                ':notes' => $admin_notes
            ]);
            
            echo json_encode(['success' => true, 'message' => 'Claim rejected']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to reject claim']);
        }
        break;
        
    case 'stats':
        $query = "SELECT 
            (SELECT COUNT(*) FROM users WHERE role = 'student') as total_students,
            (SELECT COUNT(*) FROM items) as total_items,
            (SELECT COUNT(*) FROM items WHERE status = 'pending') as pending_items,
            (SELECT COUNT(*) FROM items WHERE status = 'approved') as approved_items,
            (SELECT COUNT(*) FROM claims) as total_claims,
            (SELECT COUNT(*) FROM claims WHERE status = 'pending') as pending_claims,
            (SELECT COUNT(*) FROM claims WHERE status = 'approved') as approved_claims,
            (SELECT COUNT(*) FROM claims WHERE status = 'completed') as completed_claims,
            (SELECT AVG(DATEDIFF(approved_at, created_at)) FROM claims WHERE status IN ('approved', 'completed')) as avg_resolution_time";
        
        $stmt = $db->prepare($query);
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $stats]);
        break;
        
    case 'activity_log':
        $limit = $_GET['limit'] ?? 50;
        
        $query = "SELECT a.*, u.name as user_name 
                  FROM activity_log a 
                  LEFT JOIN users u ON a.user_id = u.id 
                  ORDER BY a.timestamp DESC 
                  LIMIT :limit";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $logs]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>