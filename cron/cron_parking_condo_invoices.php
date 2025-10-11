<?php
/**
 * eLease - Parking & CUSA Invoice Automation
 * Cron job script for generating monthly parking and CUSA invoices
 * 
 * This script should be run daily via cron job:
 * 0 0 * * * php /path/to/eLease/cron_parking_condo_invoices.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

try {
    $db = Database::getInstance();

    // Get all active leases (for CUSA) and those with parking assignments
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name, us.email, us.id as user_id,
               pa.id as parking_assignment_id, pa.parking_space_id, pa.monthly_fee as parking_fee,
               ps.code as parking_code, ps.type as parking_type
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        LEFT JOIN parking_assignments pa ON l.id = pa.lease_id AND pa.status = 'active'
        LEFT JOIN parking_spaces ps ON pa.parking_space_id = ps.id
        WHERE l.status = 'active'
    ");
    $stmt->execute();
    $leases = $stmt->fetchAll();
    
    $generatedInvoices = 0;
    $errors = [];
    
    foreach ($leases as $lease) {
        try {
            // Start a new transaction for each lease
            $db->beginTransaction();

            // Check if we should generate invoices today based on the anniversary day
            $today = new DateTime();
            $anniversaryDay = $lease['payment_anniversary_day'];
            
            // If today is not the anniversary day, skip this lease
            if ($today->format('j') != $anniversaryDay) {
                $db->commit();
                continue;
            }
            
            // Check if parking invoice already exists for this month
            $currentMonth = $today->format('Y-m');
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM invoices i
                WHERE i.lease_id = ? 
                AND i.invoice_type = 'parking'
                AND DATE_FORMAT(i.issue_date, '%Y-%m') = ?
            ");
            $stmt->execute([$lease['id'], $currentMonth]);
            $parkingInvoiceExists = $stmt->fetch()['count'] > 0;
            
            // Check if CUSA invoice already exists for this month
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM invoices i
                WHERE i.lease_id = ? 
                AND i.invoice_type = 'cusa'
                AND DATE_FORMAT(i.issue_date, '%Y-%m') = ?
            ");
            $stmt->execute([$lease['id'], $currentMonth]);
            $cusaInvoiceExists = $stmt->fetch()['count'] > 0;
            
            // Generate parking invoice if needed (only if tenant has parking assignment)
            if (!$parkingInvoiceExists && !empty($lease['parking_assignment_id'])) {
                $issueDate = $today->format('Y-m-d');
                // Due date is the same as the anniversary day (no grace period)
                $dueDate = $today->format('Y-m-d');
                $invoiceNo = generateInvoiceNumber('parking');
                $parkingFee = (float)$lease['parking_fee'];
                
                // Create parking invoice
                $stmt = $db->prepare("
                    INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                    VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'parking', ?)
                ");
                $stmt->execute([
                    $lease['id'],
                    $invoiceNo,
                    $issueDate,
                    $dueDate,
                    $parkingFee,
                    $parkingFee,
                    "Monthly parking fee for " . $today->format('F Y')
                ]);
                $parkingInvoiceId = $db->getConnection()->lastInsertId();

                // Add parking invoice item
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                    VALUES (?, 'parking', ?, 1, ?, ?)
                ");
                $description = "Parking Fee - " . ucfirst($lease['parking_type']) . " ({$lease['parking_code']}) - " . formatCurrency($parkingFee) . "/month";
                $stmt->execute([$parkingInvoiceId, $description, $parkingFee, $parkingFee]);
                
                // Create ledger entry for parking
                createLedgerEntry($lease['id'], 'debit', 'parking', $description, $parkingFee, $parkingInvoiceId, 'invoice', $issueDate);
                
                // Notify tenant
                notifyUser(
                    (int)$lease['user_id'],
                    "New Parking Invoice Generated",
                    "A new parking invoice ({$invoiceNo}) has been generated for your unit {$lease['unit_code']}. Amount: " . formatCurrency($parkingFee) . ". Due date: " . formatDate($dueDate),
                    true
                );
                
                $generatedInvoices++;
            }
            
            // Generate CUSA invoice if needed (for ALL active leases)
            if (!$cusaInvoiceExists) {
                $issueDate = $today->format('Y-m-d');
                // Due date is the same as the anniversary day (no grace period)
                $dueDate = $today->format('Y-m-d');
                $invoiceNo = generateInvoiceNumber('cusa');
                $cusaFee = 1000.00; // Fixed ₱1,000 CUSA
                
                // Create CUSA invoice
                $stmt = $db->prepare("
                    INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                    VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'cusa', ?)
                ");
                $stmt->execute([
                    $lease['id'],
                    $invoiceNo,
                    $issueDate,
                    $dueDate,
                    $cusaFee,
                    $cusaFee,
                    "Monthly CUSA for " . $today->format('F Y')
                ]);
                $cusaInvoiceId = $db->getConnection()->lastInsertId();

                // Add CUSA invoice item
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                    VALUES (?, 'cusa', ?, 1, ?, ?)
                ");
                $description = "CUSA (Common Use Service Area) (₱1,000/month)";
                $stmt->execute([$cusaInvoiceId, $description, $cusaFee, $cusaFee]);
                
                // Create ledger entry for CUSA
                createLedgerEntry($lease['id'], 'debit', 'cusa', $description, $cusaFee, $cusaInvoiceId, 'invoice', $issueDate);
                
                // Notify tenant
                notifyUser(
                    (int)$lease['user_id'],
                    "New CUSA Invoice Generated",
                    "A new CUSA invoice ({$invoiceNo}) has been generated for your unit {$lease['unit_code']}. Amount: " . formatCurrency($cusaFee) . ". Due date: " . formatDate($dueDate),
                    true
                );
                
                $generatedInvoices++;
            }
            
            $db->commit();
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            $errors[] = "Failed to generate parking/CUSA invoices for lease ID {$lease['id']}: " . $e->getMessage();
        }
    }
    
    // Log the cron job execution
    try {
        logAction(null, 'cron', 'parking_condo_invoices', null, "Generated {$generatedInvoices} parking/CUSA invoices. Errors: " . count($errors));
    } catch (Exception $e) {
        error_log('Failed to log cron action: ' . $e->getMessage());
    }
    
    if (!empty($errors)) {
        error_log("Parking/CUSA invoice cron job errors: " . implode(', ', $errors));
    }
    
    echo "Parking/CUSA invoice automation completed. Generated: {$generatedInvoices} invoices. Errors: " . count($errors) . "\n";
    
} catch (Exception $e) {
    error_log("Parking/CUSA invoice cron job failed: " . $e->getMessage());
    echo "Parking/CUSA invoice automation failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>
