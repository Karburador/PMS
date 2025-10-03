<?php
/**
 * Get Available Parking Slots
 * AJAX endpoint to fetch available parking slots by type
 */

// Set JSON header first, before any output
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Debug: Log session info (only if not in CLI)
if (php_sapi_name() !== 'cli') {
    error_log("AJAX Request - Session: " . json_encode($_SESSION));
    error_log("AJAX Request - GET: " . json_encode($_GET));
}

// Check if user is logged in (but don't redirect for AJAX)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Authentication required'
    ]);
    exit;
}

// Check if user has admin access
if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
    echo json_encode([
        'success' => false,
        'message' => 'Access denied'
    ]);
    exit;
}

try {
    $db = Database::getInstance();
    $type = $_GET['type'] ?? '';
    
    if (empty($type) || !in_array($type, ['car', 'motorcycle'])) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid parking type'
        ]);
        exit;
    }
    
    // Get available parking slots of the specified type
    $stmt = $db->prepare("
        SELECT id, code, type, status, notes
        FROM parking_spaces 
        WHERE type = ? AND status = 'available'
        ORDER BY code ASC
    ");
    $stmt->execute([$type]);
    $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'slots' => $slots
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error loading parking slots: ' . $e->getMessage()
    ]);
}
?>
