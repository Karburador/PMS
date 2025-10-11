<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Check if user is logged in and is admin
if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Fetch all tenants with their user information
    $stmt = $db->prepare("
        SELECT 
            t.id,
            t.user_id,
            u.name,
            u.email,
            u.phone,
            t.created_at
        FROM tenants t
        LEFT JOIN users u ON t.user_id = u.id
        ORDER BY u.name ASC
    ");
    
    $stmt->execute();
    $tenants = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'tenants' => $tenants
    ]);
    
} catch (Exception $e) {
    error_log("Error fetching tenants list: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to fetch tenants list'
    ]);
}
?>
