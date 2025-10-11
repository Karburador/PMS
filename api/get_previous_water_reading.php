<?php
/**
 * AJAX endpoint to get previous water reading for a unit
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Set JSON header
header('Content-Type: application/json');

// Check if user is logged in and has admin access
if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Get unit ID from request
$unitId = intval($_GET['unit_id'] ?? 0);

if (empty($unitId)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unit ID is required']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get previous reading
    $lastReading = $db->fetch("
        SELECT current_reading FROM water_readings 
        WHERE unit_id = ? 
        ORDER BY reading_date DESC 
        LIMIT 1
    ", [$unitId]);
    
    $previousReading = $lastReading ? $lastReading['current_reading'] : 0;
    
    echo json_encode([
        'success' => true,
        'reading' => $previousReading
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>


