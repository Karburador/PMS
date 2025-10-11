<?php
/**
 * eLease - Water Bill Penalty Application
 * Cron job script for applying 5% penalties to overdue water bills
 * 
 * This script should be run daily via cron job:
 * 0 0 * * * php /path/to/eLease/cron_water_penalty.php
 * 
 * Water billing workflow:
 * - Day 6: Admin reads water meters and generates bills
 * - Day 13: Water bills are due
 * - Day 14: Apply 5% penalty to unpaid water bills
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

try {
    $db = Database::getInstance();
    
    $today = new DateTime();
    $todayDay = (int)$today->format('j');
    
    // Only run on the 14th of the month
    if ($todayDay !== 14) {
        echo "Water penalty cron: Today is day {$todayDay}, skipping (runs only on day 14).\n";
        exit(0);
    }
    
    echo "Water penalty automation started on day 14...\n";
    
    // Get all unpaid water invoices that are past due (due date was yesterday - day 13)
    $stmt = $db->prepare("
        SELECT i.id, i.lease_id, i.invoice_no, i.total_due, i.due_date,
               l.payment_anniversary_day, u.unit_code, us.name as tenant_name, us.id as user_id
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        WHERE i.invoice_type = 'water'
        AND i.status IN ('unpaid', 'partial')
        AND i.due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
        AND l.status = 'active'
    ");
    $stmt->execute();
    $overdueWaterInvoices = $stmt->fetchAll();
    
    $penaltiesApplied = 0;
    $errors = [];
    
    echo "Found " . count($overdueWaterInvoices) . " overdue water invoices to process.\n";
    
    foreach ($overdueWaterInvoices as $invoice) {
        try {
            $db->beginTransaction();
            
            // Check if penalty already applied
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM invoice_items 
                WHERE invoice_id = ? AND kind = 'penalty'
            ");
            $stmt->execute([$invoice['id']]);
            $penaltyExists = $stmt->fetch()['count'] > 0;
            
            if ($penaltyExists) {
                echo "Penalty already applied to invoice {$invoice['invoice_no']}, skipping.\n";
                $db->commit();
                continue;
            }
            
            // Calculate 5% penalty
            $penaltyAmount = round($invoice['total_due'] * 0.05, 2);
            
            if ($penaltyAmount > 0) {
                // Add penalty item to invoice
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                    VALUES (?, 'penalty', ?, 1, ?, ?)
                ");
                $description = "Water Bill Late Payment Penalty (5%)";
                $stmt->execute([$invoice['id'], $description, $penaltyAmount, $penaltyAmount]);
                
                // Update invoice total
                $newTotal = $invoice['total_due'] + $penaltyAmount;
                $stmt = $db->prepare("
                    UPDATE invoices 
                    SET total_due = ?, balance_due = ?, penalty_amount = COALESCE(penalty_amount, 0) + ?
                    WHERE id = ?
                ");
                $stmt->execute([$newTotal, $newTotal, $penaltyAmount, $invoice['id']]);
                
                // Create ledger entry for penalty
                createLedgerEntry(
                    $invoice['lease_id'], 
                    'debit', 
                    'water', 
                    $description, 
                    $penaltyAmount, 
                    $invoice['id'], 
                    'penalty', 
                    $today->format('Y-m-d')
                );
                
                // Notify tenant about penalty
                $message = "A 5% late payment penalty has been applied to your water bill {$invoice['invoice_no']} for unit {$invoice['unit_code']}.\n\n";
                $message .= "Original amount: " . formatCurrency($invoice['total_due']) . "\n";
                $message .= "Penalty amount: " . formatCurrency($penaltyAmount) . "\n";
                $message .= "New total due: " . formatCurrency($newTotal) . "\n\n";
                $message .= "Please pay immediately to avoid further penalties.";
                
                notifyUser(
                    (int)$invoice['user_id'],
                    "Water Bill Penalty Applied",
                    $message,
                    true
                );
                
                echo "Applied ₱" . number_format($penaltyAmount, 2) . " penalty to invoice {$invoice['invoice_no']} for {$invoice['tenant_name']}.\n";
                $penaltiesApplied++;
            }
            
            $db->commit();
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            $errors[] = "Failed to apply penalty to invoice {$invoice['invoice_no']}: " . $e->getMessage();
            echo "Error processing invoice {$invoice['invoice_no']}: " . $e->getMessage() . "\n";
        }
    }
    
    // Log the cron job execution
    try {
        logAction(null, 'cron', 'water_penalty', null, "Applied {$penaltiesApplied} water bill penalties on day 14. Errors: " . count($errors));
    } catch (Exception $e) {
        error_log('Failed to log water penalty cron action: ' . $e->getMessage());
    }
    
    if (!empty($errors)) {
        error_log("Water penalty cron job errors: " . implode(', ', $errors));
    }
    
    echo "Water penalty automation completed. Penalties applied: {$penaltiesApplied}, Errors: " . count($errors) . "\n";
    
} catch (Exception $e) {
    error_log("Water penalty cron job failed: " . $e->getMessage());
    echo "Water penalty automation failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>