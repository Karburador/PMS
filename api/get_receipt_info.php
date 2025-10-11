<?php
/**
 * Get Receipt Information
 * AJAX endpoint to check if a receipt exists for a payment
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Set JSON header
header('Content-Type: application/json');

try {
    // Check if payment_id is provided
    if (!isset($_GET['payment_id']) || empty($_GET['payment_id'])) {
        throw new Exception('Payment ID is required');
    }
    
    $paymentId = intval($_GET['payment_id']);
    
    if ($paymentId <= 0) {
        throw new Exception('Invalid payment ID');
    }
    
    $db = Database::getInstance();
    
    // Check if receipt exists for this payment
    $receipt = $db->fetch("
        SELECT r.id as receipt_id, r.receipt_number
        FROM receipts r
        WHERE r.payment_id = ?
        ORDER BY r.created_at DESC
        LIMIT 1
    ", [$paymentId]);
    
    if ($receipt) {
        $response = [
            'success' => true,
            'receipt_id' => $receipt['receipt_id'],
            'receipt_number' => $receipt['receipt_number']
        ];
    } else {
        $response = [
            'success' => true,
            'receipt_id' => null,
            'receipt_number' => null
        ];
    }
    
    echo json_encode($response);
    
} catch (Exception $e) {
    $response = [
        'success' => false,
        'error' => $e->getMessage()
    ];
    
    echo json_encode($response);
}
?>
