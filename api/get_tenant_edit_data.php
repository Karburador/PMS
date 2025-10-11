<?php
/**
 * API endpoint to get tenant data for editing
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

header('Content-Type: application/json');

$tenantId = intval($_GET['id'] ?? 0);

if (!$tenantId) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid tenant ID']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get tenant basic info
    $stmt = $db->prepare("
        SELECT t.*, u.name, u.email, u.phone, u.role,
               CASE WHEN EXISTS (
                   SELECT 1 FROM leases l 
                   WHERE l.tenant_id = t.id AND l.status = 'active'
               ) THEN 1 ELSE 0 END as has_active_lease
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ");
    $stmt->execute([$tenantId]);
    $tenant = $stmt->fetch();
    
    if (!$tenant) {
        http_response_code(404);
        echo json_encode(['error' => 'Tenant not found']);
        exit;
    }
    
    // Get application details
    $stmt = $db->prepare("SELECT * FROM tenant_application_details WHERE tenant_id = ?");
    $stmt->execute([$tenantId]);
    $applicationDetails = $stmt->fetch();
    
    // Get occupants
    $stmt = $db->prepare("SELECT * FROM tenant_occupants WHERE tenant_id = ? ORDER BY id");
    $stmt->execute([$tenantId]);
    $occupants = $stmt->fetchAll();
    
    // Return all data as JSON
    echo json_encode([
        'success' => true,
        'data' => [
            'tenant' => $tenant,
            'applicationDetails' => $applicationDetails,
            'occupants' => $occupants
        ]
    ]);

} catch (Exception $e) {
    error_log('Error in get_tenant_edit_data.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'An error occurred while loading tenant data.']);
}
?>
