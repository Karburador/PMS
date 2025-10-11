<?php
/**
 * Get Tenant Details API
 * Returns tenant information for lease creation
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Check authentication
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Check if user has permission
if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

// Get tenant ID from request
$tenantId = $_GET['id'] ?? '';

if (!$tenantId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Tenant ID is required']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Fetch tenant details with user information
    $stmt = $db->prepare("
        SELECT 
            t.id,
            t.user_id,
            t.unit_id,
            t.id_document_path,
            t.contract_document_path,
            t.emergency_contact_name,
            t.emergency_contact_phone,
            t.created_at,
            t.updated_at,
            u.name,
            u.email,
            u.phone,
            u.role
        FROM tenants t
        LEFT JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ");
    
    $stmt->execute([$tenantId]);
    $tenant = $stmt->fetch();
    
    if (!$tenant) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Tenant not found']);
        exit;
    }
    
    // Fetch application details
    $stmt = $db->prepare("
        SELECT 
            tad.*
        FROM tenant_application_details tad
        WHERE tad.tenant_id = ?
    ");
    
    $stmt->execute([$tenantId]);
    $applicationDetails = $stmt->fetch() ?: [];
    
    // Fetch current lease
    $stmt = $db->prepare("
        SELECT 
            l.id,
            l.start_date,
            l.end_date,
            l.monthly_rent,
            l.status as lease_status,
            u.unit_code,
            u.unit_type,
            p.name as property_name
        FROM leases l
        LEFT JOIN units u ON l.unit_id = u.id
        LEFT JOIN properties p ON u.property_id = p.id
        WHERE l.tenant_id = ? 
        AND l.status IN ('active', 'pending')
        AND (l.end_date IS NULL OR l.end_date > CURDATE())
        ORDER BY l.start_date DESC
        LIMIT 1
    ");
    
    $stmt->execute([$tenantId]);
    $currentLease = $stmt->fetch() ?: null;
    
    // Fetch financial summary
    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN i.status = 'paid' THEN i.total_due ELSE 0 END), 0) as total_paid,
            COALESCE(SUM(CASE WHEN i.status = 'pending' THEN i.total_due ELSE 0 END), 0) as outstanding_amount,
            COALESCE(SUM(CASE WHEN i.status = 'overdue' THEN i.total_due ELSE 0 END), 0) as overdue_amount,
            COUNT(CASE WHEN i.status = 'paid' THEN 1 END) as invoices_paid,
            COUNT(CASE WHEN i.status = 'pending' THEN 1 END) as invoices_pending,
            COUNT(CASE WHEN i.status = 'overdue' THEN 1 END) as invoices_overdue
        FROM invoices i
        INNER JOIN leases l ON i.lease_id = l.id
        WHERE l.tenant_id = ?
    ");
    
    $stmt->execute([$tenantId]);
    $financialSummary = $stmt->fetch() ?: [
        'total_paid' => 0,
        'outstanding_amount' => 0,
        'overdue_amount' => 0,
        'invoices_paid' => 0,
        'invoices_pending' => 0,
        'invoices_overdue' => 0
    ];
    
    // Fetch occupants
    $stmt = $db->prepare("
        SELECT 
            name,
            age,
            relationship,
            contact_no
        FROM tenant_occupants
        WHERE tenant_id = ?
        ORDER BY name
    ");
    
    $stmt->execute([$tenantId]);
    $occupants = $stmt->fetchAll() ?: [];
    
    // Return complete tenant data
    echo json_encode([
        'success' => true,
        'data' => [
            'tenant' => $tenant,
            'applicationDetails' => $applicationDetails,
            'currentLease' => $currentLease,
            'financialSummary' => $financialSummary,
            'occupants' => $occupants
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Error fetching tenant details: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>