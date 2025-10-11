<?php
/**
 * Run Billing Automation (AJAX endpoint)
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

header('Content-Type: application/json');

try {
    // Include the billing automation script
    ob_start();
    include '../enhanced_billing_automation.php';
    $output = ob_get_clean();
    
    // Check if there were any errors
    if (strpos($output, 'Error:') !== false) {
        throw new Exception('Billing automation failed');
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Billing automation completed successfully',
        'output' => $output
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
