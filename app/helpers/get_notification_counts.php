<?php
/**
 * AJAX endpoint for getting notification counts
 * Returns JSON response with current notification counts
 */

header('Content-Type: application/json');

// Include required files
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/notification_counts.php';

try {
    // Check if user is logged in
    if (!function_exists('isLoggedIn') || !isLoggedIn()) {
        echo json_encode([
            'success' => false,
            'message' => 'User not logged in',
            'counts' => [
                'pending_payments' => 0,
                'overdue_invoices' => 0,
                'open_maintenance' => 0,
                'termination_requests' => 0,
                'unread_notifications' => 0
            ]
        ]);
        exit;
    }

    // Get notification counts
    $counts = getNotificationCounts();
    
    echo json_encode([
        'success' => true,
        'counts' => $counts,
        'timestamp' => time()
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error retrieving notification counts',
        'counts' => [
            'pending_payments' => 0,
            'overdue_invoices' => 0,
            'open_maintenance' => 0,
            'termination_requests' => 0,
            'unread_notifications' => 0
        ]
    ]);
}
?>

