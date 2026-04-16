<?php
// backend/api/items.php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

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
            } else {
                echo json_encode(['success' => false, 'message' => $uploadResult['message']]);
                break;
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
            $logQuery = "INSERT INTO activity_log (user_id, action, table_name, record_id, new_value) 
                         VALUES (:user_id, 'CREATE', 'items', :item_id, :title)";
            $logStmt = $db->prepare($logQuery);
            $item_id = $db->lastInsertId();
            $logStmt->execute([
                ':user_id' => $user_id,
                ':item_id' => $item_id,
                ':title' => $title
            ]);
            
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
        
    case 'get':
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        
        $query = "SELECT i.*, c.name as category_name, u.name as user_name, u.email as user_email, u.phone as user_phone 
                  FROM items i 
                  JOIN item_categories c ON i.category_id = c.id 
                  JOIN users u ON i.user_id = u.id 
                  WHERE i.id = :id AND i.status = 'approved'";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($item) {
            echo json_encode(['success' => true, 'data' => $item]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Item not found or already recovered']);
        }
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
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>