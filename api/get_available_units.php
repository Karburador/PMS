<?php
/**
 * Get Available Units API
 * Returns list of available units for lease creation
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

try {
    $db = Database::getInstance();
    
    // Fetch available units (not currently leased)
    $stmt = $db->prepare("
        SELECT 
            u.id,
            u.unit_code,
            u.monthly_rent,
            u.unit_type,
            u.status,
            p.name as property_name,
            p.address as property_address
        FROM units u
        LEFT JOIN properties p ON u.property_id = p.id
        WHERE u.status = 'available' 
        AND u.id NOT IN (
            SELECT DISTINCT unit_id 
            FROM leases 
            WHERE status IN ('active', 'pending') 
            AND (end_date IS NULL OR end_date > CURDATE())
        )
        ORDER BY p.name, u.unit_code
    ");
    
    $stmt->execute();
    $units = $stmt->fetchAll();
    
    // Return units data
    echo json_encode([
        'success' => true,
        'units' => $units
    ]);
    
} catch (Exception $e) {
    error_log("Error fetching available units: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>