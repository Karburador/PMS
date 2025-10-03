<?php
/**
 * Backfill OR numbers for existing payments that don't have them
 * Run this script once to update existing payment records
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/helpers/functions.php';

try {
    $db = Database::getInstance();
    
    // Get all payments without OR numbers
    $payments = $db->fetchAll("
        SELECT id, created_at 
        FROM payments 
        WHERE or_number = '' OR or_number IS NULL
        ORDER BY created_at ASC
    ");
    
    echo "Found " . count($payments) . " payments without OR numbers.\n";
    
    if (count($payments) > 0) {
        $db->beginTransaction();
        
        foreach ($payments as $payment) {
            $orNumber = nextReceiptNumber();
            
            $db->query("
                UPDATE payments 
                SET or_number = ? 
                WHERE id = ?
            ", [$orNumber, $payment['id']]);
            
            echo "Updated payment ID {$payment['id']} with OR number: {$orNumber}\n";
        }
        
        $db->commit();
        echo "Successfully updated all payments with OR numbers.\n";
    } else {
        echo "No payments need OR number updates.\n";
    }
    
} catch (Exception $e) {
    if ($db->getConnection()->inTransaction()) {
        $db->rollback();
    }
    echo "Error: " . $e->getMessage() . "\n";
}
