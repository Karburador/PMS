<?php
/**
 * Billing System Functions
 * Comprehensive rent billing, water billing, and ledger system
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/functions.php';

// nextReceiptNumber() function is already defined in functions.php

// getEffectiveWaterRate(), getOverdueSettings(), and calculateWaterConsumption() 
// functions are already defined in functions.php

/**
 * Validate water reading input
 */
function validateWaterReading($currentReading, $lastReading)
{
    $errors = [];
    
    if (!is_numeric($currentReading) || $currentReading < 0) {
        $errors[] = 'Current reading must be a valid positive number';
    }
    
    if (!is_numeric($lastReading) || $lastReading < 0) {
        $errors[] = 'Previous reading must be a valid positive number';
    }
    
    if (empty($errors) && $currentReading < $lastReading) {
        $errors[] = 'Current reading cannot be less than previous reading';
    }
    
    return $errors;
}

/**
 * Create separate move-in billing (advance rent + security deposit + initial water)
 */
function createMoveInBilling($leaseId, $monthlyRent, $moveInDate, $initialWaterReading = 0)
{
    $db = Database::getInstance();
    
    try {
        $db->beginTransaction();
        
        // Get lease details
        $lease = $db->fetch("
            SELECT l.*, u.unit_code, t.user_id, usr.name as tenant_name, usr.email as tenant_email
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            WHERE l.id = ?
        ", [$leaseId]);
        
        if (!$lease) {
            throw new Exception('Lease not found');
        }
        
        // Calculate amounts
        $advanceRent = $monthlyRent; // 1 month advance
        $securityDeposit = $monthlyRent * 2; // 2 months security deposit
        $cusaAmount = 1000; // Fixed CUSA amount
        $waterAmount = 0;
        $parkingAmount = 0;
        
        // Get parking assignment for this lease
        $parkingAssignment = $db->fetch("
            SELECT pa.*, ps.type as parking_type, ps.code as parking_code
            FROM parking_assignments pa
            JOIN parking_spaces ps ON pa.parking_space_id = ps.id
            WHERE pa.lease_id = ? AND pa.status = 'active'
        ", [$leaseId]);
        
        if ($parkingAssignment) {
            $parkingAmount = $parkingAssignment['monthly_fee'];
        }
        
        // Calculate initial water bill if reading is provided (skip for transient leases)
        if ($initialWaterReading > 0 && $lease['initial_water_reading'] > 0 && 
            $lease['unit_type'] !== 'transient' && $lease['lease_type'] !== 'transient') {
            $consumption = max(0, $initialWaterReading - $lease['initial_water_reading']);
            $waterAmount = $consumption * getEffectiveWaterRate();
        }
        
        $advanceInvoiceId = null;
        $depositInvoiceId = null;
        $cusaInvoiceId = null;
        $waterInvoiceId = null;
        
        // Create separate Advance Payment Invoice
        if ($advanceRent > 0) {
            $advanceInvoiceNo = generateInvoiceNumber('advance');
            // Due date is the move-in date
            
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'advance', 'Advance Payment Invoice')
            ");
            $stmt->execute([
                $leaseId,
                $advanceInvoiceNo,
                $moveInDate,
                $moveInDate, // Due date is the move-in date
                $advanceRent,
                $advanceRent
            ]);
            $advanceInvoiceId = $db->getConnection()->lastInsertId();
            
            // Add advance invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'advance', 'Advance Payment (1 month)', 1, ?, ?)
            ");
            $stmt->execute([$advanceInvoiceId, $advanceRent, $advanceRent]);
            
            // Create ledger entry
            createLedgerEntry($leaseId, 'debit', 'advance', 'Advance Rent - Move In', $advanceRent, $advanceInvoiceId, 'invoice', $moveInDate);
        }
        
        // Create separate Security Deposit Invoice
        if ($securityDeposit > 0) {
            $depositInvoiceNo = generateInvoiceNumber('deposit');
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'deposit', 'Security Deposit Invoice')
            ");
            $stmt->execute([
                $leaseId,
                $depositInvoiceNo,
                $moveInDate,
                $moveInDate, // Due date is the move-in date
                $securityDeposit,
                $securityDeposit
            ]);
            $depositInvoiceId = $db->getConnection()->lastInsertId();
            
            // Add deposit invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'deposit', 'Security Deposit (2 months)', 1, ?, ?)
            ");
            $stmt->execute([$depositInvoiceId, $securityDeposit, $securityDeposit]);
            
            // Create ledger entry
            createLedgerEntry($leaseId, 'debit', 'deposit', 'Security Deposit - Move In', $securityDeposit, $depositInvoiceId, 'invoice', $moveInDate);
        }
        
        // Create separate CUSA Invoice
        if ($cusaAmount > 0) {
            $cusaInvoiceNo = generateInvoiceNumber('cusa');
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'cusa', 'CUSA Invoice')
            ");
            $stmt->execute([
                $leaseId,
                $cusaInvoiceNo,
                $moveInDate,
                $moveInDate, // Due date is the move-in date
                $cusaAmount,
                $cusaAmount
            ]);
            $cusaInvoiceId = $db->getConnection()->lastInsertId();
            
            // Add CUSA invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'cusa', 'CUSA (Fixed Amount)', 1, ?, ?)
            ");
            $stmt->execute([$cusaInvoiceId, $cusaAmount, $cusaAmount]);
            
            // Create ledger entry
            createLedgerEntry($leaseId, 'debit', 'cusa', 'CUSA (₱1,000) - Move In', $cusaAmount, $cusaInvoiceId, 'invoice', $moveInDate);
        }
        
        // Create separate Water Bill Invoice if applicable
        if ($waterAmount > 0) {
            $waterInvoiceNo = generateInvoiceNumber('water');
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'water', 'Initial Water Bill Invoice')
            ");
            // Due date is 13th of the month (last day before penalty)
            $moveInDateTime = new DateTime($moveInDate);
            $dueDate = $moveInDateTime->setDate($moveInDateTime->format('Y'), $moveInDateTime->format('m'), 13)->format('Y-m-d');
            $stmt->execute([
                $leaseId,
                $waterInvoiceNo,
                $moveInDate,
                $dueDate,
                $waterAmount,
                $waterAmount
            ]);
            $waterInvoiceId = $db->getConnection()->lastInsertId();
            
            // Add water invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'water', 'Initial Water Bill', 1, ?, ?)
            ");
            $stmt->execute([$waterInvoiceId, $waterAmount, $waterAmount]);
            
            // Record water reading
            $stmt = $db->prepare("
                INSERT INTO water_readings (unit_id, reading_date, previous_reading, current_reading, consumption, rate_per_unit, total_amount, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $lease['unit_id'],
                $moveInDate,
                $lease['initial_water_reading'],
                $initialWaterReading,
                $consumption,
                getEffectiveWaterRate(),
                $waterAmount,
                $_SESSION['user_id'] ?? null
            ]);
            
            // Create ledger entry
            createLedgerEntry($leaseId, 'debit', 'water', 'Initial Water Bill - Move In', $waterAmount, $waterInvoiceId, 'invoice', $moveInDate);
        }
        
        // Create separate Parking Invoice if applicable
        if ($parkingAmount > 0) {
            $parkingInvoiceNo = generateInvoiceNumber('parking');
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'parking', 'Parking Fee Invoice')
            ");
            $stmt->execute([
                $leaseId,
                $parkingInvoiceNo,
                $moveInDate,
                $moveInDate, // Due date is the move-in date
                $parkingAmount,
                $parkingAmount
            ]);
            $parkingInvoiceId = $db->getConnection()->lastInsertId();
            
            // Add parking invoice item
            $parkingDescription = "Parking Fee - " . ucfirst($parkingAssignment['parking_type']) . " ({$parkingAssignment['parking_code']})";
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'parking', ?, 1, ?, ?)
            ");
            $stmt->execute([$parkingInvoiceId, $parkingDescription, $parkingAmount, $parkingAmount]);
            
            // Create ledger entry for parking
            createLedgerEntry($leaseId, 'debit', 'parking', $parkingDescription, $parkingAmount, $parkingInvoiceId, 'invoice', $moveInDate);
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'advance_invoice_id' => $advanceInvoiceId,
            'deposit_invoice_id' => $depositInvoiceId,
            'cusa_invoice_id' => $cusaInvoiceId,
            'water_invoice_id' => $waterInvoiceId,
            'parking_invoice_id' => $parkingInvoiceId ?? null,
            'advance_rent' => $advanceRent,
            'security_deposit' => $securityDeposit,
            'cusa_amount' => $cusaAmount,
            'water_amount' => $waterAmount,
            'total_amount' => $advanceRent + $securityDeposit + $cusaAmount + $waterAmount + $parkingAmount
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Create monthly rent billing
 */
function createMonthlyRentBilling($leaseId, $billingDate = null)
{
    $db = Database::getInstance();
    
    try {
        if ($billingDate === null) {
            $billingDate = date('Y-m-d');
        }
        
        // Get overdue settings BEFORE starting transaction
        $overdueSettings = getOverdueSettings();
        
        // Get lease details
        $lease = $db->fetch("
            SELECT l.*, u.unit_code, t.user_id, usr.name as tenant_name, usr.email as tenant_email
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            WHERE l.id = ?
        ", [$leaseId]);
        
        if (!$lease) {
            throw new Exception('Lease not found');
        }
        
        // Calculate due date (move-in date + 1 month + 3 days)
        $moveInDate = new DateTime($lease['start_date']);
        $dueDate = clone $moveInDate;
        $dueDate->add(new DateInterval('P1M'));
        $dueDate->add(new DateInterval('P3D')); // Add 3 days after anniversary
        
        // Get water reading for this period
        $waterReading = $db->fetch("
            SELECT * FROM water_readings 
            WHERE unit_id = ? AND reading_date <= ?
            ORDER BY reading_date DESC 
            LIMIT 1
        ", [$lease['unit_id'], $billingDate]);
        
        $waterAmount = 0;
        if ($waterReading) {
            $waterAmount = $waterReading['total_amount'];
        }
        
        // Calculate total
        $rentAmount = $lease['rent_amount'];
        $subtotal = $rentAmount + $waterAmount;
        
        // Check for overdue penalty (fixed 5% rate)
        $penaltyAmount = 0;
        if ($overdueSettings['enabled'] && $billingDate > $dueDate->format('Y-m-d')) {
            $daysOverdue = (new DateTime($billingDate))->diff($dueDate)->days;
            if ($daysOverdue > $overdueSettings['grace_days']) {
                $penaltyAmount = $rentAmount * 0.05; // Fixed 5% penalty
            }
        }
        
        $totalDue = $subtotal + $penaltyAmount;
        
        // Start transaction AFTER all non-transactional operations
        $db->beginTransaction();
        
        // Create invoice
        $invoiceNo = generateInvoiceNumber('rent');
        $db->query("
            INSERT INTO invoices (invoice_no, lease_id, issue_date, due_date, subtotal, penalty_amount, total_due, balance_due, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', ?, ?)
        ", [
            $invoiceNo,
            $leaseId,
            $billingDate,
            $dueDate->format('Y-m-d'),
            $subtotal,
            $penaltyAmount,
            $totalDue,
            $totalDue,
            $billingDate,
            $billingDate
        ]);
        
        $invoiceId = $db->getConnection()->lastInsertId();
        
        // Add invoice items
        $db->query("
            INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
            VALUES (?, 'rent', 'Monthly Rent', 1, ?, ?)
        ", [$invoiceId, $rentAmount, $rentAmount]);
        
        if ($waterAmount > 0) {
            $db->query("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'water', 'Water Bill', 1, ?, ?)
            ", [$invoiceId, $waterAmount, $waterAmount]);
        }
        
        if ($penaltyAmount > 0) {
            $db->query("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'penalty', 'Overdue Penalty', 1, ?, ?)
            ", [$invoiceId, $penaltyAmount, $penaltyAmount]);
        }
        
        // Create ledger entries
        $ledgerResult1 = createLedgerEntry($leaseId, 'debit', 'rent', 'Monthly Rent', $rentAmount, $invoiceId, 'invoice', $billingDate);
        if ($waterAmount > 0) {
            $ledgerResult2 = createLedgerEntry($leaseId, 'debit', 'water', 'Water Bill', $waterAmount, $invoiceId, 'invoice', $billingDate);
        }
        if ($penaltyAmount > 0) {
            $ledgerResult3 = createLedgerEntry($leaseId, 'debit', 'penalty', 'Overdue Penalty', $penaltyAmount, $invoiceId, 'invoice', $billingDate);
        }
        
        // Check if ledger entries were created successfully
        if (!$ledgerResult1 || ($waterAmount > 0 && !$ledgerResult2) || ($penaltyAmount > 0 && !$ledgerResult3)) {
            throw new Exception('Failed to create ledger entries');
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'invoice_id' => $invoiceId,
            'invoice_no' => $invoiceNo,
            'rent_amount' => $rentAmount,
            'water_amount' => $waterAmount,
            'penalty_amount' => $penaltyAmount,
            'total_due' => $totalDue,
            'due_date' => $dueDate->format('Y-m-d')
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Record water reading
 */
function recordWaterReading($unitId, $currentReading, $readingDate = null, $createdBy = null)
{
    $db = Database::getInstance();
    
    try {
        if ($readingDate === null) {
            $readingDate = date('Y-m-d');
        }
        
        // Get previous reading
        $lastReading = $db->fetch("
            SELECT current_reading FROM water_readings 
            WHERE unit_id = ? 
            ORDER BY reading_date DESC 
            LIMIT 1
        ", [$unitId]);
        
        $previousReading = $lastReading ? $lastReading['current_reading'] : 0;
        
        // Validate reading
        $errors = validateWaterReading($currentReading, $previousReading);
        if (!empty($errors)) {
            return [
                'success' => false,
                'errors' => $errors
            ];
        }
        
        // Calculate consumption and cost
        $calculation = calculateWaterConsumption($currentReading, $previousReading);
        $rate = getEffectiveWaterRate(); // Get persistent water rate from settings
        
        // Record the reading
        $db->query("
            INSERT INTO water_readings (unit_id, reading_date, previous_reading, current_reading, consumption, rate_per_unit, total_amount, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $unitId,
            $readingDate,
            $previousReading,
            $currentReading,
            $calculation['consumption'],
            $rate,
            $calculation['cost'],
            $createdBy
        ]);
        
        $readingId = $db->getConnection()->lastInsertId();
        
        return [
            'success' => true,
            'reading_id' => $readingId,
            'consumption' => $calculation['consumption'],
            'cost' => $calculation['cost'],
            'rate' => $rate
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Automatically apply penalty to overdue water bill
 */
function applyWaterBillPenalty($invoiceId) {
    $db = Database::getInstance();
    
    try {
        // Get invoice details
        $invoice = $db->fetch("
            SELECT i.*, ii.total as water_amount
            FROM invoices i
            LEFT JOIN invoice_items ii ON i.id = ii.invoice_id AND ii.kind = 'water'
            WHERE i.id = ? AND i.invoice_type = 'water'
        ", [$invoiceId]);
        
        if (!$invoice) {
            return ['success' => false, 'error' => 'Invoice not found'];
        }
        
        $dueDate = new DateTime($invoice['due_date']);
        $today = new DateTime();
        
        // Only apply penalty if overdue
        if ($today <= $dueDate) {
            return ['success' => true, 'message' => 'Invoice not overdue, no penalty applied'];
        }
        
        $waterAmount = (float)($invoice['water_amount'] ?? 0);
        $penaltyAmount = round($waterAmount * 0.05, 2);
        
        if ($penaltyAmount <= 0) {
            return ['success' => true, 'message' => 'No penalty to apply'];
        }
        
        // Check if penalty already exists
        $existingPenalty = $db->fetch("
            SELECT COUNT(*) as penalty_count 
            FROM invoice_items 
            WHERE invoice_id = ? AND kind = 'penalty'
        ", [$invoiceId]);
        
        if ((int)$existingPenalty['penalty_count'] > 0) {
            return ['success' => true, 'message' => 'Penalty already applied'];
        }
        
        $db->beginTransaction();
        
        // Add penalty item
        $stmt = $db->prepare("
            INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
            VALUES (?, 'penalty', ?, 1, ?, ?, NOW())
        ");
        $stmt->execute([
            $invoiceId,
            'Late Payment Penalty (5%) - Water Bill',
            $penaltyAmount,
            $penaltyAmount
        ]);
        
        // Recalculate invoice totals from all items
        $totalFromItems = $db->fetch("
            SELECT SUM(total) as total_amount 
            FROM invoice_items 
            WHERE invoice_id = ?
        ", [$invoiceId]);
        
        $newTotal = (float)($totalFromItems['total_amount'] ?? 0);
        
        // Update invoice totals
        $stmt = $db->prepare("
            UPDATE invoices 
            SET total_due = ?, 
                balance_due = ?,
                penalty_amount = COALESCE(penalty_amount, 0) + ?,
                is_overdue = 1
            WHERE id = ?
        ");
        $stmt->execute([$newTotal, $newTotal, $penaltyAmount, $invoiceId]);
        
        // Create ledger entry
        createLedgerEntry(
            $invoice['lease_id'],
            'debit',
            'penalty',
            'Water bill late payment penalty (5%)',
            $penaltyAmount,
            $invoiceId,
            'invoice',
            $today->format('Y-m-d')
        );
        
        $db->commit();
        
        return [
            'success' => true,
            'penalty_amount' => $penaltyAmount,
            'message' => "Applied ₱" . number_format($penaltyAmount, 2) . " penalty to water bill"
        ];
        
    } catch (Exception $e) {
        if ($db->getConnection()->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Create ledger entry
 */
function createLedgerEntry($leaseId, $entryType, $category, $description, $amount, $referenceId = null, $referenceType = null, $entryDate = null)
{
    $db = Database::getInstance();
    
    try {
        if ($entryDate === null) {
            $entryDate = date('Y-m-d');
        }
        
        // Map entryType to the type enum used in ledger_entries table
        // Note: ledger_entries.type enum supports: advance, deposit, rent, water, payment, cusa, parking, penalty, maintenance, other
        $typeMapping = [
            'advance' => 'advance',
            'deposit' => 'deposit', 
            'rent' => 'rent',
            'water' => 'water',
            'payment' => 'payment',
            'penalty' => 'penalty',
            'maintenance' => 'maintenance',
            'cusa' => 'cusa',
            'parking' => 'parking',
            'other' => 'other'
        ];
        
        $type = $typeMapping[$category] ?? 'rent';
        
        // Add invoice reference to description if provided
        $finalDescription = $description;
        if ($referenceId && $referenceType === 'invoice') {
            // Get invoice number from the reference ID
            try {
                $invoiceStmt = $db->prepare("SELECT invoice_no FROM invoices WHERE id = ?");
                $invoiceStmt->execute([$referenceId]);
                $invoice = $invoiceStmt->fetch();
                if ($invoice) {
                    $finalDescription = $description . " [Invoice: {$invoice['invoice_no']}]";
                }
            } catch (Exception $e) {
                // If we can't get the invoice number, just use the original description
            }
        }
        
        // Create ledger entry using the correct table structure
        $db->query("
            INSERT INTO ledger_entries (lease_id, type, description, amount, created_at)
            VALUES (?, ?, ?, ?, ?)
        ", [
            $leaseId,
            $type,
            $finalDescription,
            $amount,
            $entryDate . ' 00:00:00'
        ]);
        
        return true;
        
    } catch (Exception $e) {
        error_log('createLedgerEntry error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Process payment
 */
function processPayment($leaseId, $invoiceId, $amount, $paymentMethod, $referenceNo = null, $notes = null, $paymentDate = null)
{
    $db = Database::getInstance();
    
    try {
        $db->beginTransaction();
        
        // Get invoice details
        $invoice = $db->fetch("
            SELECT i.*, l.tenant_id, t.user_id, usr.name as tenant_name, u.unit_code
            FROM invoices i
            JOIN leases l ON i.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            WHERE i.id = ?
        ", [$invoiceId]);
        
        if (!$invoice) {
            throw new Exception('Invoice not found');
        }
        
        // Generate reference number if not provided
        if (empty($referenceNo)) {
            $referenceNo = 'PAY-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        }
        
        // Create payment record
        $paidAt = $paymentDate ?: date('Y-m-d H:i:s');
        $db->query("
            INSERT INTO payments (lease_id, invoice_id, amount, method, reference_no, paid_at, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ", [
            $leaseId,
            $invoiceId,
            $amount,
            $paymentMethod,
            $referenceNo,
            $paidAt
        ]);
        
        $paymentId = $db->getConnection()->lastInsertId();
        
        // Note: Payment items are not stored separately - payment is linked to invoice
        
        // Update invoice
        $newTotalPaid = $invoice['total_paid'] + $amount;
        $newBalance = $invoice['total_due'] - $newTotalPaid;
        $newStatus = $newBalance <= 0 ? 'paid' : 'partial';
        
        $db->query("
            UPDATE invoices 
            SET total_paid = ?, balance_due = ?, status = ?, updated_at = NOW()
            WHERE id = ?
        ", [$newTotalPaid, $newBalance, $newStatus, $invoiceId]);
        
        // Create ledger entry with proper reference
        $referenceInfo = $referenceNo ? " - {$referenceNo}" : '';
        createLedgerEntry($leaseId, 'credit', 'payment', "Payment received{$referenceInfo}", $amount, $paymentId, 'payment', date('Y-m-d'));
        
        // Generate receipt if enabled
        $receiptNumber = null;
        if (getSetting('auto_generate_receipts', '1') === '1') {
            $receiptResult = generateAcknowledgementReceipt($paymentId);
            if ($receiptResult['success']) {
                $receiptNumber = $receiptResult['receipt_number'];
            }
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'payment_id' => $paymentId,
            'payment_no' => $referenceNo,
            'receipt_number' => $receiptNumber,
            'new_balance' => $newBalance,
            'invoice_status' => $newStatus
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Consume advance payment for rent
 * This function properly consumes advance payment and creates appropriate ledger entries
 */
function consumeAdvancePayment($leaseId, $rentAmount, $billingDate = null)
{
    $db = Database::getInstance();
    
    try {
        if ($billingDate === null) {
            $billingDate = date('Y-m-d');
        }
        
        $db->beginTransaction();
        
        // Get current advance payment balance
        $advanceBalance = $db->fetch("
            SELECT SUM(le.amount) as advance_amount
            FROM ledger_entries le
            WHERE le.lease_id = ? 
            AND le.type = 'advance'
            AND le.amount > 0
        ", [$leaseId]);
        
        if (!$advanceBalance || $advanceBalance['advance_amount'] <= 0) {
            $db->rollback();
            return ['success' => false, 'error' => 'No advance payment available'];
        }
        
        $availableAdvance = $advanceBalance['advance_amount'];
        $amountToConsume = min($availableAdvance, $rentAmount);
        
        if ($amountToConsume <= 0) {
            $db->rollback();
            return ['success' => false, 'error' => 'No advance payment to consume'];
        }
        
        // Create ledger entry to consume advance payment (negative amount to reduce balance)
        createLedgerEntry(
            $leaseId, 
            'credit', 
            'advance', 
            "Advance payment applied to rent - {$billingDate}", 
            -$amountToConsume, 
            null, 
            'advance_consumption', 
            $billingDate
        );
        
        // Create corresponding rent credit entry (negative amount to reduce what tenant owes)
        createLedgerEntry(
            $leaseId, 
            'credit', 
            'rent', 
            "Rent payment from advance - {$billingDate}", 
            -$amountToConsume, 
            null, 
            'advance_consumption', 
            $billingDate
        );
        
        $db->commit();
        
        // Generate advance consumption receipt (outside transaction)
        try {
            $receiptResult = generateAdvanceConsumptionReceipt($leaseId, $amountToConsume, $billingDate);
            if (!$receiptResult['success']) {
                error_log('Advance consumption receipt generation failed: ' . $receiptResult['error']);
            } else {
                error_log('Advance consumption receipt generated successfully: ' . $receiptResult['receipt_number']);
            }
        } catch (Exception $e) {
            error_log('Advance consumption receipt generation exception: ' . $e->getMessage());
        }
        
        return [
            'success' => true,
            'amount_consumed' => $amountToConsume,
            'remaining_advance' => $availableAdvance - $amountToConsume,
            'remaining_rent_due' => $rentAmount - $amountToConsume
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Generate advance consumption receipt
 */
function generateAdvanceConsumptionReceipt($leaseId, $amountConsumed, $billingDate)
{
    try {
        error_log("Starting advance consumption receipt generation for lease $leaseId, amount $amountConsumed");
        $db = Database::getInstance();
        
        // Get lease and tenant details
        $lease = $db->fetch("
            SELECT l.*, u.unit_code, t.user_id, usr.name as tenant_name, usr.email as tenant_email
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            WHERE l.id = ?
        ", [$leaseId]);
        
        if (!$lease) {
            return ['success' => false, 'error' => 'Lease not found'];
        }
        
        // Generate receipt number
        $receiptNumber = 'ADV-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Create receipt record (using 0 for payment_id since this is not a payment receipt)
        $receiptId = $db->lastInsertId("
            INSERT INTO receipts (
                receipt_number, payment_id, lease_id, tenant_name, unit_code, 
                advance_amount, total_amount, payment_method, 
                reference_number, created_at, updated_at
            ) VALUES (?, 0, ?, ?, ?, ?, ?, 'cash', ?, NOW(), NOW())
        ", [
            $receiptNumber,
            $leaseId,
            $lease['tenant_name'],
            $lease['unit_code'],
            $amountConsumed,
            $amountConsumed,
            "Advance Applied - {$billingDate}"
        ]);
        
        // Generate HTML receipt
        $html = generateAdvanceConsumptionReceiptHTML($receiptNumber, $lease, $amountConsumed, $billingDate);
        
        // Save HTML receipt
        $dir = rtrim(UPLOAD_PATH, '/\\') . DIRECTORY_SEPARATOR . 'receipts';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        
        $filePath = $dir . DIRECTORY_SEPARATOR . $receiptNumber . '.html';
        file_put_contents($filePath, $html);
        
        return [
            'success' => true,
            'receipt_number' => $receiptNumber,
            'receipt_id' => $receiptId,
            'file_path' => $filePath
        ];
        
    } catch (Exception $e) {
        error_log('Advance consumption receipt error: ' . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Generate HTML for advance consumption receipt
 */
function generateAdvanceConsumptionReceiptHTML($receiptNumber, $lease, $amountConsumed, $billingDate)
{
    $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advance Payment Consumption Receipt</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background: #f5f5f5; }
        .receipt { max-width: 400px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 15px; margin-bottom: 20px; }
        .company-name { font-size: 18px; font-weight: bold; color: #333; }
        .receipt-title { font-size: 14px; color: #666; margin-top: 5px; }
        .receipt-number { font-size: 12px; color: #888; margin-top: 5px; }
        .details { margin-bottom: 20px; }
        .detail-row { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 14px; }
        .detail-label { font-weight: bold; color: #333; }
        .detail-value { color: #666; }
        .amount-section { background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0; }
        .amount-row { display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px; }
        .total-row { font-weight: bold; font-size: 16px; color: #333; border-top: 1px solid #ddd; padding-top: 10px; margin-top: 10px; }
        .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #888; }
        .status { background: #d4edda; color: #155724; padding: 8px; border-radius: 4px; text-align: center; font-weight: bold; margin: 15px 0; }
    </style>
</head>
<body>
    <div class="receipt">
        <div class="header">
            <div class="company-name">' . SITE_NAME . '</div>
            <div class="receipt-title">ADVANCE PAYMENT CONSUMPTION</div>
            <div class="receipt-number">Receipt #: ' . $receiptNumber . '</div>
        </div>
        
        <div class="details">
            <div class="detail-row">
                <span class="detail-label">Tenant:</span>
                <span class="detail-value">' . htmlspecialchars($lease['tenant_name']) . '</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Unit:</span>
                <span class="detail-value">' . htmlspecialchars($lease['unit_code']) . '</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Date Applied:</span>
                <span class="detail-value">' . date('M d, Y', strtotime($billingDate)) . '</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Monthly Rent:</span>
                <span class="detail-value">₱' . number_format($lease['rent_amount'], 2) . '</span>
            </div>
        </div>
        
        <div class="status">
            ✓ Advance Payment Applied to Rent
        </div>
        
        <div class="amount-section">
            <div class="amount-row">
                <span>Advance Amount Consumed:</span>
                <span>₱' . number_format($amountConsumed, 2) . '</span>
            </div>
            <div class="amount-row">
                <span>Applied to:</span>
                <span>Monthly Rent</span>
            </div>
            <div class="total-row">
                <span>Total Applied:</span>
                <span>₱' . number_format($amountConsumed, 2) . '</span>
            </div>
        </div>
        
        <div class="footer">
            <p>This receipt confirms that your advance payment has been applied to cover your monthly rent.</p>
            <p>Generated on ' . date('M d, Y \a\t H:i') . ' by PMS</p>
        </div>
    </div>
</body>
</html>';
    
    return $html;
}

/**
 * Get current advance payment balance for a lease
 * This calculates the net advance payment balance (positive amounts minus negative amounts)
 */
function getAdvancePaymentBalance($leaseId)
{
    $db = Database::getInstance();
    
    try {
        $result = $db->fetch("
            SELECT SUM(le.amount) as advance_amount
            FROM ledger_entries le
            WHERE le.lease_id = ? 
            AND le.type = 'advance'
        ", [$leaseId]);
        
        return $result ? (float)$result['advance_amount'] : 0.0;
        
    } catch (Exception $e) {
        error_log('getAdvancePaymentBalance error: ' . $e->getMessage());
        return 0.0;
    }
}

/**
 * Get lease billing summary
 */
function getLeaseBillingSummary($leaseId)
{
    $db = Database::getInstance();
    
    try {
        // Get lease details
        $lease = $db->fetch("
            SELECT l.*, u.unit_code, t.user_id, usr.name as tenant_name, usr.email as tenant_email
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            WHERE l.id = ?
        ", [$leaseId]);
        
        if (!$lease) {
            return ['success' => false, 'error' => 'Lease not found'];
        }
        
        // Get security deposit
        $securityDeposit = $db->fetch("
            SELECT * FROM security_deposits WHERE lease_id = ? ORDER BY created_at DESC LIMIT 1
        ", [$leaseId]);
        
        // Get current balance (proper accounting: debits increase balance, credits decrease balance)
        $currentBalance = $db->fetch("
            SELECT COALESCE(SUM(
                CASE 
                    WHEN type = 'payment' THEN -amount  -- Credits (payments) reduce what tenant owes
                    ELSE amount  -- Debits (charges) increase what tenant owes
                END
            ), 0) as balance
            FROM ledger_entries 
            WHERE lease_id = ?
        ", [$leaseId]);
        
        // Get recent transactions
        $recentTransactions = $db->fetchAll("
            SELECT * FROM ledger_entries 
            WHERE lease_id = ? 
            ORDER BY entry_date DESC, created_at DESC 
            LIMIT 10
        ", [$leaseId]);
        
        // Get outstanding invoices
        $outstandingInvoices = $db->fetchAll("
            SELECT * FROM invoices 
            WHERE lease_id = ? AND balance_due > 0 
            ORDER BY due_date ASC
        ", [$leaseId]);
        
        return [
            'success' => true,
            'lease' => $lease,
            'security_deposit' => $securityDeposit,
            'current_balance' => $currentBalance['balance'],
            'recent_transactions' => $recentTransactions,
            'outstanding_invoices' => $outstandingInvoices
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}
?>
