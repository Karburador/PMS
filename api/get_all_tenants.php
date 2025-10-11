<?php
/**
 * API endpoint to get all tenants for lease creation
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

header('Content-Type: application/json');

try {
    $db = Database::getInstance();
    
    // Get all tenants with basic info
    $stmt = $db->prepare("
        SELECT t.id, u.name, u.email, u.phone
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        ORDER BY u.name
    ");
    $stmt->execute();
    $tenants = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'tenants' => $tenants
    ]);
    
} catch (Exception $e) {
    error_log('Error fetching tenants: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Failed to fetch tenants'
    ]);
}
