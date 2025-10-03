<?php
/**
 * eLease - Rent Invoice Automation
 * Cron job script for generating monthly rent invoices based on payment dates
 * 
 * This script should be run daily via cron job:
 * 0 0 * * * php /path/to/eLease/cron_rent_invoices.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

try {
    $db = Database::getInstance();

    // Update overdue flags for unpaid/partial invoices (idempotent daily)
    try {
        $db->query("
            UPDATE invoices
            SET
                is_overdue = CASE
                    WHEN status IN ('unpaid','partial') AND due_date < CURDATE() THEN 1
                    ELSE 0
                END
        ");
    } catch (Exception $e) {
        error_log('Failed to update overdue flags: ' . $e->getMessage());
    }
    
    // Get all active leases
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name, us.email, us.id as user_id
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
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

            // ---------------- Overdue/penalty evaluation for existing invoices ----------------
            // Mark overdue and optionally apply penalty based on settings
            $overdue = getOverdueSettings(); // ['enabled'=>bool, 'rate'=>float, 'grace_days'=>int]
            $todayDate = (new DateTime())->format('Y-m-d');

            // Fetch unpaid/partial invoices for this lease with due_date before today
            $stmt = $db->prepare("
                SELECT i.id, i.due_date, i.total_due,
                       COALESCE(i.base_rent, 0) AS base_rent,
                       COALESCE(i.penalty_amount, 0) AS penalty_amount
                FROM invoices i
                WHERE i.lease_id = ?
                  AND i.status IN ('unpaid','partial')
                  AND i.due_date < ?
            ");
            $stmt->execute([$lease['id'], $todayDate]);
            $dueInvoices = $stmt->fetchAll();

            foreach ($dueInvoices as $inv) {
                $invId = (int)$inv['id'];
                $due = new DateTime($inv['due_date']);
                $daysOver = (new DateTime())->diff($due)->days;
                // When past due, diff()->days gives absolute days; ensure positive
                if ($due < new DateTime()) {
                    // Update overdue flags
                    $stmtUp = $db->prepare("UPDATE invoices SET is_overdue = 1 WHERE id = ?");
                    $stmtUp->execute([$invId]);

                    if ($overdue['enabled'] && $daysOver > (int)$overdue['grace_days']) {
                        // Check if a penalty item already exists for this invoice
                        $exists = $db->fetch("SELECT COUNT(*) AS c FROM invoice_items WHERE invoice_id = ? AND kind = 'penalty' LIMIT 1", [$invId]);
                        if ((int)($exists['c'] ?? 0) === 0) {
                            // Determine base rent for penalty computation
                            $baseRent = (float)$inv['base_rent'];
                            if ($baseRent <= 0) {
                                $rowRent = $db->fetch("SELECT COALESCE(SUM(total),0) AS s FROM invoice_items WHERE invoice_id = ? AND kind = 'rent'", [$invId]);
                                $baseRent = (float)($rowRent['s'] ?? 0.0);
                            }
                            // Fixed 5% penalty rate for rent invoices
                            $penalty = round($baseRent * 0.05, 2);

                            if ($penalty > 0) {
                                // Insert penalty item
                                $desc = "Overdue penalty (5% of base rent)";
                                $ins = $db->prepare("
                                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                                    VALUES (?, 'penalty', ?, 1, ?, ?)
                                ");
                                $ins->execute([$invId, $desc, $penalty, $penalty]);

                                // Update invoice aggregates
                                $upd = $db->prepare("UPDATE invoices SET penalty_amount = COALESCE(penalty_amount,0) + ?, total_due = total_due + ? WHERE id = ?");
                                $upd->execute([$penalty, $penalty, $invId]);
                            }
                        }
                    }
                }
            }
            // ---------------- End overdue/penalty evaluation ----------------

            // If lease doesn't have a payment anniversary day set, try to determine it
            if (is_null($lease['payment_anniversary_day'])) {
                // Get the first payment date for this lease
                $stmt = $db->prepare("
                    SELECT DATE(paid_at) as first_payment_date
                    FROM payments
                    WHERE lease_id = ?
                    ORDER BY paid_at ASC
                    LIMIT 1
                ");
                $stmt->execute([$lease['id']]);
                $firstPayment = $stmt->fetch();
                
                if ($firstPayment) {
                    // Set the payment anniversary day based on the first payment date
                    $anniversaryDay = date('j', strtotime($firstPayment['first_payment_date']));
                    $stmt = $db->prepare("UPDATE leases SET payment_anniversary_day = ? WHERE id = ?");
                    $stmt->execute([$anniversaryDay, $lease['id']]);
                    $lease['payment_anniversary_day'] = $anniversaryDay;
                } else {
                    // If no payments yet, commit any updates and skip this lease for now
                    $db->commit();
                    continue;
                }
            }
            
            // Check if we should generate an invoice today based on the anniversary day
            $today = new DateTime();
            $anniversaryDay = $lease['payment_anniversary_day'];
            
            // If today is not the anniversary day, skip this lease
            if ($today->format('j') != $anniversaryDay) {
                $db->commit();
                continue;
            }
            
            // Check if an invoice already exists for this month
            $currentMonth = $today->format('Y-m');
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM invoices i
                JOIN invoice_items ii ON i.id = ii.invoice_id
                WHERE i.lease_id = ? 
                AND ii.kind = 'rent'
                AND DATE_FORMAT(i.issue_date, '%Y-%m') = ?
            ");
            $stmt->execute([$lease['id'], $currentMonth]);
            $invoiceExists = $stmt->fetch()['count'] > 0;
            
            if ($invoiceExists) {
                $db->commit();
                continue;
            }
            
            // Check if this is the first month after move-in and if advance payment covers it
            $moveInDate = new DateTime($lease['start_date']);
            $firstMonthAfterMoveIn = clone $moveInDate;
            $firstMonthAfterMoveIn->modify('+1 month');
            $firstMonthAfterMoveInStr = $firstMonthAfterMoveIn->format('Y-m');
            
            if ($currentMonth === $firstMonthAfterMoveInStr) {
                // Check if there's an advance payment that covers the first month after move-in
                $advanceBalance = getAdvancePaymentBalance($lease['id']);
                
                if ($advanceBalance >= $lease['rent_amount']) {
                    // Consume the advance payment for this month's rent
                    $consumptionResult = consumeAdvancePayment($lease['id'], $lease['rent_amount'], $today->format('Y-m-d'));
                    
                    if ($consumptionResult['success']) {
                        // Advance payment fully covers the rent, skip invoice generation
                        error_log("Advance payment consumed for lease {$lease['id']}: {$consumptionResult['amount_consumed']} (remaining: {$consumptionResult['remaining_advance']})");
                        $db->commit();
                        continue;
                    } else {
                        error_log("Failed to consume advance payment for lease {$lease['id']}: " . $consumptionResult['error']);
                        // Continue with normal invoice generation if advance consumption fails
                    }
                } elseif ($advanceBalance > 0) {
                    // Partial advance payment available - consume what we can and create invoice for remainder
                    $consumptionResult = consumeAdvancePayment($lease['id'], $lease['rent_amount'], $today->format('Y-m-d'));
                    
                    if ($consumptionResult['success']) {
                        error_log("Partial advance payment consumed for lease {$lease['id']}: {$consumptionResult['amount_consumed']} (remaining rent due: {$consumptionResult['remaining_rent_due']})");
                        // Adjust rent amount for the remaining balance
                        $lease['rent_amount'] = $consumptionResult['remaining_rent_due'];
                    }
                }
            }
            
            // If we reach here, we should create an invoice
            // Make sure we have an active transaction
            if (!$db->inTransaction()) {
                $db->beginTransaction();
            }
            
            // Calculate issue date and due date based on anniversary day
            $issueDate = $today->format('Y-m-d');
            
            // Due date is 3 days after the anniversary day
            $dueDateObj = clone $today;
            $dueDateObj->modify('+3 days');
            $dueDate = $dueDateObj->format('Y-m-d');
            
            // Prepare monthly rent invoice with optional water and overdue penalty
            $invoiceNo = generateInvoiceNumber('rent');

            $baseRent = (float)$lease['rent_amount'];
            $waterCharge = 0.0;
            $penaltyCharge = 0.0;

            // Overdue penalty settings
            $ov = getOverdueSettings();
            if (!empty($ov['enabled'])) {
                // Find previous month rent invoice (before current month) and check overdue
                $stmtPrev = $db->prepare("
                    SELECT i.id, i.due_date, i.status
                    FROM invoices i
                    JOIN invoice_items ii ON ii.invoice_id = i.id AND ii.kind = 'rent'
                    WHERE i.lease_id = ?
                      AND DATE_FORMAT(i.issue_date, '%Y-%m') < ?
                    ORDER BY i.due_date DESC
                    LIMIT 1
                ");
                $stmtPrev->execute([$lease['id'], $currentMonth]);
                $prevInv = $stmtPrev->fetch();

                if ($prevInv && in_array($prevInv['status'], ['unpaid','partial'], true)) {
                    $grace = isset($ov['grace_days']) ? (int)$ov['grace_days'] : 0;
                    $prevDue = new DateTime($prevInv['due_date']);
                    $effectiveDue = clone $prevDue;
                    if ($grace > 0) {
                        $effectiveDue->modify('+' . $grace . ' days');
                    }
                    if ($today > $effectiveDue) {
                        // Fixed 5% penalty rate for rent invoices
                        $penaltyCharge = round($baseRent * 0.05, 2);
                    }
                }
            }

            // Water: include latest reading amount for current month only if a separate water invoice doesn't exist
            try {
                $stmtWI = $db->prepare("
                    SELECT COUNT(*) AS c
                    FROM invoices i
                    JOIN invoice_items ii ON i.id = ii.invoice_id
                    WHERE i.lease_id = ?
                      AND ii.kind = 'water'
                      AND DATE_FORMAT(i.issue_date, '%Y-%m') = ?
                ");
                $stmtWI->execute([$lease['id'], $currentMonth]);
                $existsWaterInvoice = ((int)($stmtWI->fetch()['c'] ?? 0)) > 0;

                if (!$existsWaterInvoice) {
                    $stmtWR = $db->prepare("
                        SELECT total_amount, consumption, rate_per_unit, reading_date
                        FROM water_readings
                        WHERE unit_id = ?
                          AND DATE_FORMAT(reading_date, '%Y-%m') = ?
                        ORDER BY reading_date DESC
                        LIMIT 1
                    ");
                    $stmtWR->execute([$lease['unit_id'], $currentMonth]);
                    $wr = $stmtWR->fetch();
                    if ($wr) {
                        $waterCharge = round((float)$wr['total_amount'], 2);
                    }
                }
            } catch (Exception $e) {
                // If any issue reading water data, skip water inclusion
                $waterCharge = 0.0;
            }

            $totalDue = $baseRent + $waterCharge + $penaltyCharge;

            // Create invoice (unpaid by default)
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'rent', ?)
            ");
            $stmt->execute([
                $lease['id'],
                $invoiceNo,
                $issueDate,
                $dueDate,
                $totalDue,
                $totalDue,
                "Monthly rent for " . $today->format('F Y')
            ]);
            $invoiceId = $db->getConnection()->lastInsertId();

            // Add rent item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'rent', ?, 1, ?, ?)
            ");
            $stmt->execute([
                $invoiceId,
                'Monthly Rent - ' . $today->format('F Y'),
                $baseRent,
                $baseRent
            ]);

            // Add water item if applicable
            if ($waterCharge > 0) {
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                    VALUES (?, 'water', ?, 1, ?, ?)
                ");
                $stmt->execute([
                    $invoiceId,
                    'Water (Current Month)',
                    $waterCharge,
                    $waterCharge
                ]);
            }

            // Add penalty item if applicable
            if ($penaltyCharge > 0) {
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                    VALUES (?, 'penalty', ?, 1, ?, ?)
                ");
                $stmt->execute([
                    $invoiceId,
                    'Overdue Penalty (5% of base rent)',
                    $penaltyCharge,
                    $penaltyCharge
                ]);
            }

            // Add CUSA item (fixed ₱1,000 for all tenants)
            $cusaAmount = 1000.00;
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'cusa', ?, 1, ?, ?)
            ");
            $stmt->execute([
                $invoiceId,
                'CUSA (Common Use Service Area) (₱1,000/month)',
                $cusaAmount,
                $cusaAmount
            ]);
            
            // Update total due to include CUSA
            $totalDue += $cusaAmount;

            // Update invoice aggregates/metadata columns
            try {
                $stmt = $db->prepare("
                    UPDATE invoices
                    SET base_rent = ?,
                        water_amount = ?,
                        penalty_amount = ?,
                        total_due = ?
                    WHERE id = ?
                ");
                $stmt->execute([$baseRent, $waterCharge, $penaltyCharge, $totalDue, $invoiceId]);
            } catch (Exception $e) {
                // Non-fatal if columns not present
                error_log('Failed to update invoice aggregates: ' . $e->getMessage());
            }
            
            // Create ledger entries for the invoice
            createLedgerEntry($lease['id'], 'debit', 'rent', 'Monthly Rent - ' . $today->format('F Y'), $baseRent, $invoiceId, 'invoice', $issueDate);
            
            if ($waterCharge > 0) {
                createLedgerEntry($lease['id'], 'debit', 'water', 'Water (Current Month)', $waterCharge, $invoiceId, 'invoice', $issueDate);
            }
            
            if ($penaltyCharge > 0) {
                createLedgerEntry($lease['id'], 'debit', 'rent', 'Overdue Penalty (5% of base rent)', $penaltyCharge, $invoiceId, 'invoice', $issueDate);
            }
            
            // Create CUSA ledger entry
            createLedgerEntry($lease['id'], 'debit', 'cusa', 'CUSA (Common Use Service Area) (₱1,000/month)', $cusaAmount, $invoiceId, 'invoice', $issueDate);
            
            // Notify tenant (in-app + email)
            notifyUser(
                (int)$lease['user_id'],
                "New Rent Invoice Generated",
                "A new rent invoice ({$invoiceNo}) has been generated for your unit {$lease['unit_code']}. Amount: " . formatCurrency($lease['rent_amount']) . ". Due date: " . formatDate($dueDate),
                true
            );
            
            $db->commit();
            $generatedInvoices++;
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            $errors[] = "Failed to generate invoice for lease ID {$lease['id']}: " . $e->getMessage();
        }
    }
    
    // Log the cron job execution (use NULL for system actions)
    try {
        logAction(null, 'cron', 'rent_invoices', null, "Generated {$generatedInvoices} rent invoices. Errors: " . count($errors));
    } catch (Exception $e) {
        error_log('Failed to log cron action: ' . $e->getMessage());
    }
    
    if (!empty($errors)) {
        error_log("Rent invoice cron job errors: " . implode(', ', $errors));
    }
    
    echo "Rent invoice automation completed. Generated: {$generatedInvoices} invoices. Errors: " . count($errors) . "\n";
    
} catch (Exception $e) {
    error_log("Rent invoice cron job failed: " . $e->getMessage());
    echo "Rent invoice automation failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>