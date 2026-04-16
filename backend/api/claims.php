<?php
// backend/api/claims.php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

$database = new Database();
$db = $database->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch($action) {
    case 'create':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $item_id = (int)$_POST['item_id'];
        $description = sanitizeInput($_POST['description']);
        $contact_info = sanitizeInput($_POST['contact_info']);
        $claimant_id = $_SESSION['user_id'];
        
        // Check if item exists and is approved (NOT closed)
        $checkQuery = "SELECT id, user_id, status FROM items WHERE id = :item_id AND status = 'approved'";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':item_id', $item_id);
        $checkStmt->execute();
        
        $item = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$item) {
            echo json_encode(['success' => false, 'message' => 'Item not found or not available for claiming']);
            break;
        }
        
        if ($item['user_id'] == $claimant_id) {
            echo json_encode(['success' => false, 'message' => 'You cannot claim your own item']);
            break;
        }
        
        // Check if already claimed
        $claimCheckQuery = "SELECT id FROM claims WHERE item_id = :item_id AND claimant_id = :claimant_id AND status != 'rejected'";
        $claimCheckStmt = $db->prepare($claimCheckQuery);
        $claimCheckStmt->bindParam(':item_id', $item_id);
        $claimCheckStmt->bindParam(':claimant_id', $claimant_id);
        $claimCheckStmt->execute();
        
        if ($claimCheckStmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'You have already claimed this item']);
            break;
        }
        
        // Handle image upload
        $proof_image = null;
        if (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] === UPLOAD_ERR_OK) {
            $uploadResult = uploadImage($_FILES['proof_image'], 'claims');
            if ($uploadResult['success']) {
                $proof_image = $uploadResult['filename'];
            } else {
                echo json_encode(['success' => false, 'message' => $uploadResult['message']]);
                break;
            }
        }
        
        $query = "INSERT INTO claims (item_id, claimant_id, description, proof_image, contact_info, status) 
                  VALUES (:item_id, :claimant_id, :description, :proof_image, :contact_info, 'pending')";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':item_id', $item_id);
        $stmt->bindParam(':claimant_id', $claimant_id);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':proof_image', $proof_image);
        $stmt->bindParam(':contact_info', $contact_info);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Claim submitted successfully. Waiting for admin approval.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to submit claim']);
        }
        break;
        
    case 'my_claims':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $user_id = $_SESSION['user_id'];
        
        $query = "SELECT c.*, i.title as item_title, i.type as item_type, i.status as item_status,
                         u.name as item_owner_name, u.email as item_owner_email, u.phone as item_owner_phone,
                         o.otp_code, o.expires_at, o.verified_at, o.attempts
                  FROM claims c 
                  JOIN items i ON c.item_id = i.id 
                  JOIN users u ON i.user_id = u.id
                  LEFT JOIN otp_verification o ON c.id = o.claim_id
                  WHERE c.claimant_id = :user_id 
                  ORDER BY c.created_at DESC";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        
        $claims = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $claims]);
        break;
        
    case 'claims_on_my_items':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $user_id = $_SESSION['user_id'];
        
        $query = "SELECT c.*, i.title as item_title, i.type as item_type,
                         claimant.name as claimant_name, claimant.email as claimant_email, claimant.phone as claimant_phone,
                         o.otp_code, o.expires_at, o.verified_at
                  FROM claims c 
                  JOIN items i ON c.item_id = i.id 
                  JOIN users claimant ON c.claimant_id = claimant.id
                  LEFT JOIN otp_verification o ON c.id = o.claim_id
                  WHERE i.user_id = :user_id 
                  ORDER BY c.created_at DESC";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        
        $claims = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $claims]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>