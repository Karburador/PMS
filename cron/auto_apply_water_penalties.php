<?php
/**
 * eLease - Automatic Water Bill Penalty Application
 * Script to automatically apply penalties to all overdue water bills
 * 
 * Run this script to apply penalties to all overdue water bills:
 * php /path/to/eLease/app/controllers/auto_apply_water_penalties.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

try {
    $db = Database::getInstance();

    echo "Starting automatic water bill penalty application for " . date('Y-m-d') . "...\n";

    // Get all overdue water invoices
    $stmt = $db->prepare("
        SELECT i.id, i.lease_id, i.invoice_no, i.due_date, i.total_due, i.balance_due,
               l.id as lease_id, u.unit_code, t.id as tenant_id, us.name as tenant_name
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        WHERE i.invoice_type = 'water'
        AND i.status IN ('unpaid', 'partial')
        AND i.due_date < CURDATE()
        ORDER BY i.due_date ASC
    ");
    $stmt->execute();
    $overdueWaterBills = $stmt->fetchAll();

    $penaltiesApplied = 0;
    $penaltiesSkipped = 0;
    $errors = [];

    foreach ($overdueWaterBills as $invoice) {
        try {
            $invoiceId = (int)$invoice['id'];
            $dueDate = new DateTime($invoice['due_date']);
            $today = new DateTime();
            $daysOverdue = $today->diff($dueDate)->days;

            // Use the automatic penalty function
            $result = applyWaterBillPenalty($invoiceId);
            
            if ($result['success']) {
                if (isset($result['penalty_amount'])) {
                    echo "Applied ₱" . number_format($result['penalty_amount'], 2) . " penalty to water bill {$invoice['invoice_no']} for unit {$invoice['unit_code']} (overdue {$daysOverdue} days)\n";
                    $penaltiesApplied++;
                } else {
                    echo "Skipped water bill {$invoice['invoice_no']} for unit {$invoice['unit_code']}: {$result['message']}\n";
                    $penaltiesSkipped++;
                }
            } else {
                $errorMsg = "Failed to apply penalty to water bill {$invoice['invoice_no']}: " . $result['error'];
                $errors[] = $errorMsg;
                echo "ERROR: " . $errorMsg . "\n";
            }

        } catch (Exception $e) {
            $errorMsg = "Failed to process water bill {$invoice['invoice_no']}: " . $e->getMessage();
            $errors[] = $errorMsg;
            echo "ERROR: " . $errorMsg . "\n";
        }
    }

    // Summary
    echo "\nAutomatic Water Bill Penalty Application Summary:\n";
    echo "Total overdue water bills processed: " . count($overdueWaterBills) . "\n";
    echo "Penalties applied: " . $penaltiesApplied . "\n";
    echo "Penalties skipped: " . $penaltiesSkipped . "\n";
    echo "Errors: " . count($errors) . "\n";

    if (!empty($errors)) {
        echo "\nErrors encountered:\n";
        foreach ($errors as $error) {
            echo "- " . $error . "\n";
        }
    }

    echo "Automatic water bill penalty application completed.\n";

} catch (Exception $e) {
    echo "FATAL ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
?>
