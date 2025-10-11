<?php
/**
 * eLease - Water Billing Automation
 * Cron job script for generating monthly water bills on the 6th of every month
 * 
 * This script should be run daily via cron job:
 * 0 0 * * * php /path/to/eLease/cron_water_billing.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

try {
    $db = Database::getInstance();

    // Check if water billing is enabled
    $enabled = ((string)getSetting('water_billing_enabled', '1') === '1');
    if (!$enabled) {
        echo "Water billing is disabled by settings.\n";
        exit(0);
    }

    $today = new DateTime();
    $currentDay = (int)$today->format('j');
    
    // Only run on the 6th of the month
    if ($currentDay !== 6) {
        echo "Skipping water billing: today (" . $today->format('Y-m-d') . ") is not the 6th of the month.\n";
        exit(0);
    }

    echo "Starting water billing for " . $today->format('F Y') . "...\n";

    // Get all active leases
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name, us.email, us.id as user_id
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        WHERE l.status = 'active'
        AND u.unit_type != 'transient'
        AND (l.lease_type IS NULL OR l.lease_type != 'transient')
    ");
    $stmt->execute();
    $leases = $stmt->fetchAll();

    $generatedBills = 0;
    $errors = [];

    foreach ($leases as $lease) {
        try {
            // Start a new transaction for each lease
            $db->beginTransaction();

            // Check if water bill already exists for this month
            $existingBill = $db->fetch("
                SELECT id FROM invoices 
                WHERE lease_id = ? 
                AND invoice_type = 'water' 
                AND YEAR(issue_date) = ? 
                AND MONTH(issue_date) = ?
            ", [$lease['id'], $today->format('Y'), $today->format('m')]);

            if ($existingBill) {
                echo "  Skipping lease {$lease['id']} - water bill already exists for " . $today->format('F Y') . "\n";
                $db->rollback();
                continue;
            }

            // Get the last water reading for this unit
            $lastReading = $db->fetch("
                SELECT * FROM water_readings 
                WHERE unit_id = ? 
                ORDER BY reading_date DESC 
                LIMIT 1
            ", [$lease['unit_id']]);

            // Calculate consumption for this month
            if ($lastReading) {
                // Use the last reading as previous reading
                $previousReading = $lastReading['current_reading'];
            } else {
                // Use initial reading from lease if no previous readings
                $previousReading = $lease['initial_water_reading'] ?? 0;
            }
            
            // For automated billing, we create a placeholder bill with 0 consumption
            // The actual reading will be entered manually and the bill will be updated
            $currentReading = $previousReading; // Same as previous until actual reading is taken
            $consumption = 0; // Will be updated when actual reading is taken
            $waterRate = getEffectiveWaterRate();
            $waterAmount = 0; // No charge until actual reading is taken

            // Calculate billing period and due date
            // Billing period: 7th of previous month to 6th of current month
            // Due date: 13th of the month (last day before penalty)
            $issueDate = $today->format('Y-m-d'); // Reading date (6th)
            $dueDate = clone $today;
            $dueDate->setDate($today->format('Y'), $today->format('m'), 13); // Due date (13th)
            $dueDateStr = $dueDate->format('Y-m-d');

            // Create water bill invoice
            $invoiceNo = generateInvoiceNumber('water');
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'water', ?, NOW())
            ");
            // Calculate billing period description
            $billingStart = clone $today;
            $billingStart->modify('-1 month');
            $billingStart->setDate($billingStart->format('Y'), $billingStart->format('m'), 7);
            $billingEnd = clone $today;
            $billingEnd->setDate($billingEnd->format('Y'), $billingEnd->format('m'), 6);
            
            $stmt->execute([
                $lease['id'],
                $invoiceNo,
                $issueDate,
                $dueDateStr,
                $waterAmount,
                $waterAmount,
                'Water Bill - ' . $billingStart->format('M j') . ' to ' . $billingEnd->format('M j, Y')
            ]);
            $invoiceId = $db->getConnection()->lastInsertId();

            // Create invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                VALUES (?, 'water', ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $invoiceId,
                'Water Consumption - ' . $billingStart->format('M j') . ' to ' . $billingEnd->format('M j, Y') . ' (Pending Reading)',
                0, // qty will be updated when actual reading is taken
                $waterRate,
                $waterAmount
            ]);

            // Create ledger entry
            createLedgerEntry(
                $lease['id'], 
                'debit', 
                'water', 
                'Water Bill - ' . $billingStart->format('M j') . ' to ' . $billingEnd->format('M j, Y'), 
                $waterAmount, 
                $invoiceId, 
                'invoice', 
                $issueDate
            );

            $db->commit();
            $generatedBills++;
            
            echo "  Generated water bill for lease {$lease['id']} (Unit: {$lease['unit_code']}) - Invoice: {$invoiceNo}\n";

        } catch (Exception $e) {
            $db->rollback();
            $errorMsg = "Failed to generate water bill for lease {$lease['id']}: " . $e->getMessage();
            $errors[] = $errorMsg;
            echo "  ERROR: $errorMsg\n";
        }
    }

    // Summary
    echo "\n=== Water Billing Summary ===\n";
    echo "Date: " . $today->format('Y-m-d') . "\n";
    echo "Bills generated: $generatedBills\n";
    echo "Errors: " . count($errors) . "\n";
    
    if (!empty($errors)) {
        echo "\nErrors:\n";
        foreach ($errors as $error) {
            echo "- $error\n";
        }
    }

    echo "\nWater billing completed.\n";

} catch (Exception $e) {
    echo "FATAL ERROR: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
