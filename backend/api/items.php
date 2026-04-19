<?php
// backend/api/items.php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

$database = new Database();
$db = $database->getConnection();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch($action) {
    case 'categories':
        $query = "SELECT id, name, icon FROM item_categories ORDER BY name";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $categories]);
        break;
        
    case 'create':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $title = sanitizeInput($_POST['title']);
        $description = sanitizeInput($_POST['description']);
        $category_id = (int)$_POST['category_id'];
        $type = $_POST['type'];
        $location = sanitizeInput($_POST['location']);
        $date = $_POST['date'];
        $user_id = $_SESSION['user_id'];
        
        $image = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploadResult = uploadImage($_FILES['image'], 'items');
            if ($uploadResult['success']) {
                $image = $uploadResult['filename'];
            }
        }
        
        $query = "INSERT INTO items (user_id, type, title, description, category_id, location, date, image, status) 
                  VALUES (:user_id, :type, :title, :description, :category_id, :location, :date, :image, 'pending')";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':type', $type);
        $stmt->bindParam(':title', $title);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->bindParam(':location', $location);
        $stmt->bindParam(':date', $date);
        $stmt->bindParam(':image', $image);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Item reported successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to report item']);
        }
        break;
        
    case 'list':
        $type = $_GET['type'] ?? '';
        $category = $_GET['category'] ?? '';
        $search = $_GET['search'] ?? '';
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        
        $query = "SELECT i.*, c.name as category_name, u.name as user_name, u.email as user_email, u.phone as user_phone
                  FROM items i 
                  JOIN item_categories c ON i.category_id = c.id 
                  JOIN users u ON i.user_id = u.id 
                  WHERE i.status = 'approved'";
        
        $params = [];
        
        if ($type) {
            $query .= " AND i.type = :type";
            $params[':type'] = $type;
        }
        if ($category) {
            $query .= " AND i.category_id = :category";
            $params[':category'] = $category;
        }
        if ($search) {
            $query .= " AND (i.title LIKE :search OR i.description LIKE :search OR i.location LIKE :search)";
            $params[':search'] = "%$search%";
        }
        
        $query .= " ORDER BY i.created_at DESC LIMIT :limit OFFSET :offset";
        $params[':limit'] = $limit;
        $params[':offset'] = $offset;
        
        $stmt = $db->prepare($query);
        
        foreach($params as $key => $value) {
            if($key == ':limit' || $key == ':offset') {
                $stmt->bindValue($key, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, $value);
            }
        }
        
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $statsQuery = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN type = 'lost' THEN 1 ELSE 0 END) as lost,
            SUM(CASE WHEN type = 'found' THEN 1 ELSE 0 END) as found,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as recovered
            FROM items 
            WHERE status IN ('approved', 'closed')";
        $statsStmt = $db->prepare($statsQuery);
        $statsStmt->execute();
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'data' => $items,
            'total' => (int)$stats['total'],
            'lost' => (int)$stats['lost'],
            'found' => (int)$stats['found'],
            'recovered' => (int)$stats['recovered']
        ]);
        break;
        
    case 'my_items':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $user_id = $_SESSION['user_id'];
        
        $query = "SELECT i.*, c.name as category_name,
                  (SELECT COUNT(*) FROM claims WHERE item_id = i.id) as claim_count
                  FROM items i 
                  JOIN item_categories c ON i.category_id = c.id 
                  WHERE i.user_id = :user_id 
                  ORDER BY i.created_at DESC";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $items]);
        break;
        
    case 'update':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $item_id = (int)$_POST['item_id'];
        $user_id = $_SESSION['user_id'];
        $is_admin = isAdmin();
        
        $title = sanitizeInput($_POST['title']);
        $description = sanitizeInput($_POST['description']);
        $category_id = (int)$_POST['category_id'];
        $location = sanitizeInput($_POST['location']);
        $date = $_POST['date'];
        
        if ($is_admin) {
            $query = "UPDATE items SET title = :title, description = :description, 
                      category_id = :category_id, location = :location, date = :date 
                      WHERE id = :item_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':item_id', $item_id);
        } else {
            // Check if user owns the item
            $checkQuery = "SELECT id FROM items WHERE id = :item_id AND user_id = :user_id";
            $checkStmt = $db->prepare($checkQuery);
            $checkStmt->bindParam(':item_id', $item_id);
            $checkStmt->bindParam(':user_id', $user_id);
            $checkStmt->execute();
            
            if (!$checkStmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Item not found or access denied']);
                break;
            }
            
            $query = "UPDATE items SET title = :title, description = :description, 
                      category_id = :category_id, location = :location, date = :date, 
                      status = 'pending', admin_notes = NULL 
                      WHERE id = :item_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':item_id', $item_id);
        }
        
        $stmt->bindParam(':title', $title);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->bindParam(':location', $location);
        $stmt->bindParam(':date', $date);
        
        if ($stmt->execute()) {
            if (!$is_admin) {
                echo json_encode(['success' => true, 'message' => 'Item updated and sent for re-approval']);
            } else {
                echo json_encode(['success' => true, 'message' => 'Item updated successfully']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update item']);
        }
        break;
        
    case 'delete':
        if (!isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Please login first']);
            break;
        }
        
        $item_id = (int)$_POST['item_id'];
        $user_id = $_SESSION['user_id'];
        $is_admin = isAdmin();
        
        try {
            // Start transaction
            $db->beginTransaction();
            
            // First delete related claims and OTP records
            $deleteClaimsQuery = "DELETE FROM claims WHERE item_id = :item_id";
            $deleteClaimsStmt = $db->prepare($deleteClaimsQuery);
            $deleteClaimsStmt->bindParam(':item_id', $item_id);
            $deleteClaimsStmt->execute();
            
            // Then delete the item
            if ($is_admin) {
                $query = "DELETE FROM items WHERE id = :item_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':item_id', $item_id);
            } else {
                $query = "DELETE FROM items WHERE id = :item_id AND user_id = :user_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':item_id', $item_id);
                $stmt->bindParam(':user_id', $user_id);
            }
            
            $stmt->execute();
            
            if ($stmt->rowCount() > 0) {
                $db->commit();
                echo json_encode(['success' => true, 'message' => 'Item deleted successfully']);
            } else {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => 'Item not found or access denied']);
            }
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action: ' . $action]);
}
?>