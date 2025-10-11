<?php
/**
 * eLease - Water Billing Management
 * Admin page for managing water meter readings and billing
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Water Billing Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $db = Database::getInstance();
            
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'process_monthly_billing':
                    $billing_date = $_POST['billing_date'] ?? date('Y-m-d');
                    $water_rate = floatval($_POST['water_rate'] ?? getEffectiveWaterRate());
                    $selected_units = $_POST['selected_units'] ?? [];
                    $readings = $_POST['readings'] ?? [];
                    
                    // Check for duplicate submission within last 10 seconds
                    $duplicateKey = 'water_billing_' . $billing_date . '_' . $water_rate . '_' . md5(implode(',', $selected_units));
                    if (isset($_SESSION['last_water_billing_submission']) && 
                        $_SESSION['last_water_billing_submission']['key'] === $duplicateKey &&
                        (time() - $_SESSION['last_water_billing_submission']['time']) < 10) {
                        setFlashMessage('error', 'Duplicate submission detected. Please wait a moment before trying again.');
                        header('Location: billing_water.php');
                        exit;
                    }
                    
                    if (empty($selected_units)) {
                        setFlashMessage('error', 'No units selected for monthly billing.');
                        break;
                    }
                    
                    $db->beginTransaction();
                    $processed = 0;
                    $errors = [];
                    
                    foreach ($selected_units as $lease_id) {
                        $lease_id = intval($lease_id);
                        $reading_data = $readings[$lease_id] ?? [];
                        $current_reading = floatval($reading_data['reading'] ?? 0);
                        
                        // Debug logging
                        error_log("Processing lease ID: $lease_id, reading data: " . print_r($reading_data, true) . ", current reading: $current_reading");
                        
                        if ($current_reading < 0) {
                            $errors[] = "Invalid reading for lease ID {$lease_id}: reading cannot be negative";
                            continue;
                        }
                        
                        if ($current_reading == 0) {
                            // Skip units with zero readings instead of treating as error
                            continue;
                    }
                    
                    // Get lease details
                        $lease = $db->fetch("
                        SELECT l.*, u.unit_code, t.id as tenant_id, us.id as user_id, us.name as tenant_name, us.email
                        FROM leases l
                        JOIN units u ON l.unit_id = u.id
                        JOIN tenants t ON l.tenant_id = t.id
                        JOIN users us ON t.user_id = us.id
                        WHERE l.id = ? AND l.status = 'active'
                        AND u.unit_type != 'transient'
                        AND (l.lease_type IS NULL OR l.lease_type != 'transient')
                        ", [$lease_id]);
                    
                    if (!$lease) {
                            $errors[] = "Active lease not found for ID {$lease_id}";
                            continue;
                        }
                        
                        // Get previous reading
                    $lastReading = $db->fetch("
                        SELECT current_reading FROM water_readings 
                        WHERE unit_id = ? 
                        ORDER BY reading_date DESC 
                        LIMIT 1
                    ", [$lease['unit_id']]);
                    
                        $previous_reading = $lastReading ? $lastReading['current_reading'] : ($lease['initial_water_reading'] ?? 0);

                    if ($current_reading < $previous_reading) {
                            $errors[] = "Invalid reading for unit {$lease['unit_code']}: current {$current_reading} < previous {$previous_reading}";
                            continue;
                        }
                        
                    // Use consistent water billing calculation (no penalty - penalty applied by cron on 14th)
                        $waterBill = calculateWaterConsumption($current_reading, $previous_reading);
                        $consumption = $waterBill['consumption'];
                        $water_rate = $waterBill['rate'];
                        $water_charge = $waterBill['cost'];
                        
                        // Record water reading
                    $stmt = $db->prepare("
                            INSERT INTO water_readings (unit_id, reading_date, previous_reading, current_reading, consumption, rate_per_unit, total_amount, created_by, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([
                        $lease['unit_id'],
                            $billing_date,
                        $previous_reading,
                        $current_reading,
                        $consumption,
                            $water_rate,
                        $water_charge,
                            $_SESSION['user_id']
                    ]);

                        // Create or update invoice if there's a charge
                    if ($water_charge > 0) {
                        // Check for existing placeholder water invoice for this month
                        $existingInvoice = $db->fetch("
                            SELECT id, invoice_no, total_due, balance_due
                            FROM invoices 
                            WHERE lease_id = ? 
                            AND invoice_type = 'water' 
                            AND YEAR(issue_date) = ? 
                            AND MONTH(issue_date) = ?
                            AND total_due = 0
                            ORDER BY created_at DESC
                            LIMIT 1
                        ", [$lease_id, date('Y', strtotime($billing_date)), date('m', strtotime($billing_date))]);
                        
                        if ($existingInvoice) {
                            // Update existing placeholder invoice
                            $dueDate = date('Y-m-d', strtotime('+7 days', strtotime($billing_date)));
                            
                            // Update existing invoice item
                            $stmt = $db->prepare("
                                UPDATE invoice_items 
                                SET qty = ?, total = ?, description = ?
                                WHERE invoice_id = ? AND kind = 'water'
                            ");
                            $stmt->execute([
                                $consumption,
                                $water_charge,
                                'Water Consumption - ' . date('F Y', strtotime($billing_date)),
                                $existingInvoice['id']
                            ]);
                            
                            // Penalty will be applied by cron job on 14th of month
                            $penaltyAmount = 0;
                            
                            // Recalculate total from all items (water + penalty)
                            $totalFromItems = $db->fetch("
                                SELECT SUM(total) as total_amount 
                                FROM invoice_items 
                                WHERE invoice_id = ?
                            ", [$existingInvoice['id']]);
                            
                            $newTotal = (float)($totalFromItems['total_amount'] ?? 0);
                            
                            // Update invoice totals
                            $stmt = $db->prepare("
                                UPDATE invoices 
                                SET total_due = ?, balance_due = ?, notes = ?, penalty_amount = ?, is_overdue = ?, updated_at = NOW()
                                WHERE id = ?
                            ");
                            $stmt->execute([
                                $newTotal,
                                $newTotal,
                                'Water Consumption - ' . date('F Y', strtotime($billing_date)),
                                $penaltyAmount,
                                $penaltyAmount > 0 ? 1 : 0,
                                $existingInvoice['id']
                            ]);
                            
                            // Update ledger entry
                            $db->query("
                                UPDATE ledger_entries 
                                SET amount = ?, description = ?
                                WHERE lease_id = ? AND type = 'water' AND description LIKE ?
                            ", [
                                $water_charge,
                                'Water Consumption - ' . date('F Y', strtotime($billing_date)),
                                $lease_id,
                                '%Water Consumption%'
                            ]);
                            
                            $invoiceId = $existingInvoice['id'];
                        } else {
                            // Create new invoice if no placeholder exists
                            $invoiceNo = generateInvoiceNumber('water');
                            $dueDate = date('Y-m-d', strtotime('+7 days', strtotime($billing_date)));
                            
                            $stmt = $db->prepare("
                                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes, invoice_type)
                                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, ?, 'water')
                            ");
                            $stmt->execute([
                                $lease_id,
                                $invoiceNo,
                                $billing_date,
                                $dueDate,
                                $water_charge,
                                $water_charge,
                                'Water Consumption - ' . date('F Y', strtotime($billing_date))
                            ]);
                            $invoiceId = $db->getConnection()->lastInsertId();
                            
                            // Create invoice item
                            $stmt = $db->prepare("
                                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                                VALUES (?, 'water', ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $invoiceId,
                                'Water Consumption - ' . date('F Y', strtotime($billing_date)),
                                $consumption,
                                $water_rate,
                                $water_charge
                            ]);
                            
                            // Create ledger entry
                            createLedgerEntry($lease_id, 'debit', 'water', 'Water Consumption - ' . date('F Y', strtotime($billing_date)), $water_charge, $invoiceId, 'invoice', $billing_date);
                        }
                    }
                        
                        // Update lease
                        $db->query("
                        UPDATE leases 
                        SET last_water_reading = ?, updated_at = NOW()
                        WHERE id = ?
                        ", [$current_reading, $lease_id]);
                        
                        $processed++;
                    }
                    
                    if (!empty($errors)) {
                        $db->rollback();
                        setFlashMessage('error', 'Validation errors: ' . implode(', ', $errors));
                        break;
                    }
                    
                    if ($processed == 0) {
                        $db->rollback();
                        setFlashMessage('error', 'No units were processed. Please select units and enter valid readings.');
                        break;
                    }
                    
                    $db->commit();
                    setFlashMessage('success', "Monthly water billing completed successfully! {$processed} units processed for " . date('F Y', strtotime($billing_date)));
                    
                    // Store submission info to prevent duplicates
                    $_SESSION['last_water_billing_submission'] = [
                        'key' => $duplicateKey,
                        'time' => time()
                    ];
                    
                    break;
                    
                case 'record_single_reading':
                    $lease_id = intval($_POST['lease_id'] ?? 0);
                    $current_reading = floatval($_POST['current_reading'] ?? 0);
                    $reading_date = $_POST['reading_date'] ?? date('Y-m-d');
                    
                    // Debug logging
                    error_log("Single reading - Lease ID: $lease_id, Current reading: $current_reading, Date: $reading_date");
                    error_log("POST data: " . print_r($_POST, true));
                    
                    if (!$lease_id) {
                        setFlashMessage('error', 'Please select a unit.');
                        break;
                    }
                    
                    if ($current_reading < 0) {
                        setFlashMessage('error', 'Reading value cannot be negative.');
                                    break;
                    }
                    
                    if ($current_reading == 0) {
                        setFlashMessage('error', 'Please enter a valid reading value.');
                        break;
                    }
                    
                            // Get lease details
                    $lease = $db->fetch("
                        SELECT l.*, u.unit_code, t.id as tenant_id, us.id as user_id, us.name as tenant_name, us.email
                            FROM leases l
                            JOIN units u ON l.unit_id = u.id
                            JOIN tenants t ON l.tenant_id = t.id
                            JOIN users us ON t.user_id = us.id
                        WHERE l.id = ? AND l.status = 'active'
                        AND u.unit_type != 'transient'
                        AND (l.lease_type IS NULL OR l.lease_type != 'transient')
                    ", [$lease_id]);
                    
                    if (!$lease) {
                        setFlashMessage('error', 'Active lease not found.');
                        break;
                    }
                    
                            $db->beginTransaction();
                            
                            // Get previous reading
                    $lastReading = $db->fetch("
                        SELECT current_reading FROM water_readings 
                        WHERE unit_id = ? 
                        ORDER BY reading_date DESC 
                                LIMIT 1
                    ", [$lease['unit_id']]);
                    
                    $previous_reading = $lastReading ? $lastReading['current_reading'] : ($lease['initial_water_reading'] ?? 0);
                            
                            if ($current_reading < $previous_reading) {
                        setFlashMessage('error', "Invalid reading. Current reading ({$current_reading}) cannot be less than previous reading ({$previous_reading}).");
                        $db->rollback();
                        break;
                            }
                            
                            // Use consistent water billing calculation (no penalty - penalty applied by cron on 14th)
                    $waterBill = calculateWaterConsumption($current_reading, $previous_reading);
                    $consumption = $waterBill['consumption'];
                    $rate = $waterBill['rate'];
                    $water_charge = $waterBill['cost'];
                    
                    // Record water reading
                    $stmt = $db->prepare("
                        INSERT INTO water_readings (unit_id, reading_date, previous_reading, current_reading, consumption, rate_per_unit, total_amount, created_by, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([
                                $lease['unit_id'],
                        $reading_date,
                                $previous_reading,
                                $current_reading,
                                $consumption,
                        $rate,
                                $water_charge,
                        $_SESSION['user_id']
                    ]);
                            
                    // Create or update invoice if there's a charge
                            if ($water_charge > 0) {
                                // Check for existing placeholder water invoice for this month
                                $existingInvoice = $db->fetch("
                                    SELECT id, invoice_no, total_due, balance_due
                                    FROM invoices 
                                    WHERE lease_id = ? 
                                    AND invoice_type = 'water' 
                                    AND YEAR(issue_date) = ? 
                                    AND MONTH(issue_date) = ?
                                    AND total_due = 0
                                    ORDER BY created_at DESC
                                    LIMIT 1
                                ", [$lease_id, date('Y', strtotime($reading_date)), date('m', strtotime($reading_date))]);
                                
                                if ($existingInvoice) {
                                    // Update existing placeholder invoice
                                    $dueDate = date('Y-m-d', strtotime('+7 days', strtotime($reading_date)));
                                    
                                    // Update existing invoice item
                                    $stmt = $db->prepare("
                                        UPDATE invoice_items 
                                        SET qty = ?, total = ?, description = ?
                                        WHERE invoice_id = ? AND kind = 'water'
                                    ");
                                    $stmt->execute([
                                        $consumption,
                                        $water_charge,
                                        'Water Consumption - ' . date('F Y', strtotime($reading_date)),
                                        $existingInvoice['id']
                                    ]);
                                    
                                    // Penalty will be applied by cron job on 14th of month
                                    $penaltyAmount = 0;
                                    
                                    // Recalculate total from all items (water + penalty)
                                    $totalFromItems = $db->fetch("
                                        SELECT SUM(total) as total_amount 
                                        FROM invoice_items 
                                        WHERE invoice_id = ?
                                    ", [$existingInvoice['id']]);
                                    
                                    $newTotal = (float)($totalFromItems['total_amount'] ?? 0);
                                    
                                    // Update invoice totals
                                    $stmt = $db->prepare("
                                        UPDATE invoices 
                                        SET total_due = ?, balance_due = ?, notes = ?, penalty_amount = ?, is_overdue = ?, updated_at = NOW()
                                        WHERE id = ?
                                    ");
                                    $stmt->execute([
                                        $newTotal,
                                        $newTotal,
                                        'Water Consumption - ' . date('F Y', strtotime($reading_date)),
                                        $penaltyAmount,
                                        $penaltyAmount > 0 ? 1 : 0,
                                        $existingInvoice['id']
                                    ]);
                                    
                                    // Update ledger entry
                                    $db->query("
                                        UPDATE ledger_entries 
                                        SET amount = ?, description = ?
                                        WHERE lease_id = ? AND type = 'water' AND description LIKE ?
                                    ", [
                                        $water_charge,
                                        'Water Consumption - ' . date('F Y', strtotime($reading_date)),
                                        $lease_id,
                                        '%Water Consumption%'
                                    ]);
                                    
                                    $invoiceId = $existingInvoice['id'];
                                } else {
                                    // Create new invoice if no placeholder exists
                                    $invoiceNo = generateInvoiceNumber('water');
                                    $dueDate = date('Y-m-d', strtotime('+7 days', strtotime($reading_date)));
                                    
                                    $stmt = $db->prepare("
                                        INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes, invoice_type)
                                        VALUES (?, ?, ?, ?, 'unpaid', ?, ?, ?, 'water')
                                    ");
                                    $stmt->execute([
                                                $lease_id,
                                                $invoiceNo,
                                        $reading_date,
                                        $dueDate,
                                                $water_charge,
                                                $water_charge,
                                        'Water Consumption - ' . date('F Y', strtotime($reading_date))
                                    ]);
                                    $invoiceId = $db->getConnection()->lastInsertId();
                                    
                                    // Create invoice item
                                    $stmt = $db->prepare("
                                        INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                                        VALUES (?, 'water', ?, ?, ?, ?)
                                    ");
                                    $stmt->execute([
                                                $invoiceId,
                                        'Water Consumption - ' . date('F Y', strtotime($reading_date)),
                                                $consumption,
                                        $rate,
                                                $water_charge
                                    ]);
                                    
                                    // Create ledger entry
                                    createLedgerEntry($lease_id, 'debit', 'water', 'Water Consumption - ' . date('F Y', strtotime($reading_date)), $water_charge, $invoiceId, 'invoice', $reading_date);
                                }
                            }
                    
                    // Update lease
                    $db->query("
                                UPDATE leases 
                        SET last_water_reading = ?, updated_at = NOW()
                        WHERE id = ?
                    ", [$current_reading, $lease_id]);
                    
                    $db->commit();
                    setFlashMessage('success', "Water reading recorded successfully. Consumption: {$consumption} units, Charge: ₱{$water_charge}");
                    break;
            }
        }
                        
                    } catch (Exception $e) {
                        if ($db->inTransaction()) {
                            $db->rollback();
                        }
        setFlashMessage('error', 'Error: ' . $e->getMessage());
    }
    
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
}

// Get active leases with last water reading
    $db = Database::getInstance();
$activeLeases = $db->fetchAll("
    SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name,
           COALESCE(
               (SELECT wr.current_reading 
                FROM water_readings wr 
                WHERE wr.unit_id = u.id 
                ORDER BY wr.reading_date DESC 
                LIMIT 1), 
               l.initial_water_reading
           ) as last_water_reading
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        WHERE l.status = 'active' 
        AND u.unit_type != 'transient'
        AND (l.lease_type IS NULL OR l.lease_type != 'transient')
        ORDER BY u.unit_code
    ");

// Get recent water readings
$recentReadings = $db->fetchAll("
    SELECT wr.*, u.unit_code, us.name as tenant_name
        FROM water_readings wr
    JOIN units u ON wr.unit_id = u.id
    JOIN leases l ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        WHERE l.status = 'active'
    ORDER BY wr.reading_date DESC, wr.created_at DESC
    LIMIT 20
");

include __DIR__ . '/../views/header.php';
?>

<!-- Main Content -->
<div class="flex-1 flex flex-col overflow-hidden">
                <!-- Header -->
    <div class="bg-white shadow-sm border-b border-gray-200 px-3 py-2">
        <div class="flex items-center justify-between">
            <div class="flex items-center space-x-2">
                <div class="flex items-center space-x-2">
                    <div class="p-1.5 bg-blue-100 rounded-lg">
                        <i class="bi bi-droplet text-blue-600 text-sm"></i>
                            </div>
                            <div>
                        <h1 class="text-lg font-bold text-gray-900">Water Billing</h1>
                        <p class="text-xs text-gray-600">Manage water meter readings and billing</p>
                            </div>
                        </div>
            </div>
            <div class="flex items-center space-x-2">
                <button type="button" class="inline-flex items-center px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-medium rounded-lg transition-colors duration-200" 
                        data-bs-toggle="modal" data-bs-target="#monthlyBillingModal">
                    <i class="bi bi-calendar-month mr-1"></i>Monthly Billing
                            </button>
                <button type="button" class="inline-flex items-center px-2 py-1 bg-green-600 hover:bg-green-700 text-white text-xs font-medium rounded-lg transition-colors duration-200" 
                        data-bs-toggle="modal" data-bs-target="#singleReadingModal">
                    <i class="bi bi-plus-circle mr-1"></i>Single Reading
                            </button>
                <a href="water_statement_interface.php" class="inline-flex items-center px-2 py-1 bg-purple-600 hover:bg-purple-700 text-white text-xs font-medium rounded-lg transition-colors duration-200">
                    <i class="bi bi-file-earmark-text mr-1"></i>Billing Statements
                            </a>
                        </div>
                    </div>
                </div>
                
    <!-- Content Area -->
    <div class="flex-1 overflow-auto bg-gray-50 p-3">
        <?php displayFlashMessage(); ?>

        <!-- Active Leases Card -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-4">
            <div class="px-3 py-2 border-b border-gray-200">
                <h2 class="text-sm font-semibold text-gray-900">Active Leases</h2>
            </div>
            <div class="overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gradient-to-r from-gray-50 to-gray-100">
                            <tr>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-door-open text-gray-500 text-xs"></i>
                                        <span class="text-xs">Unit</span>
                        </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-person text-gray-500 text-xs"></i>
                                        <span class="text-xs">Tenant</span>
                    </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-droplet text-gray-500 text-xs"></i>
                                        <span class="text-xs">Last Reading</span>
                            </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                        <span class="text-xs">Rent Amount</span>
                        </div>
                                        </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-flag text-gray-500 text-xs"></i>
                                        <span class="text-xs">Status</span>
                            </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-gear text-gray-500 text-xs"></i>
                                        <span class="text-xs">Actions</span>
                        </div>
                                        </th>
                                    </tr>
                                </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <?php foreach ($activeLeases as $lease): ?>
                                <tr class="hover:bg-gradient-to-r hover:from-blue-50/30 hover:to-indigo-50/30 transition-all duration-200 group">
                                    <td class="px-1 py-1 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-bold text-gray-900 group-hover:text-blue-600 transition-colors">
                                                <?php echo htmlspecialchars($lease['unit_code']); ?>
                                                                </div>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200 mt-1 w-fit">
                                                <i class="bi bi-house mr-1 text-xs"></i>
                                                Unit
                                            </span>
                                                            </div>
                                    </td>
                                    <td class="px-1 py-1 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($lease['tenant_name']); ?></div>
                                            <div class="text-xs text-gray-500 flex items-center mt-1">
                                                <i class="bi bi-person-badge mr-1 text-xs"></i>
                                                Tenant
                                                            </div>
                                                        </div>
                                                    </td>
                                    <td class="px-1 py-1 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                        <div class="text-xs font-bold text-gray-900">
                                            <?php echo number_format($lease['last_water_reading'], 2); ?> m³
                                                            </div>
                                        <div class="text-xs text-gray-500 flex items-center mt-1">
                                            <i class="bi bi-droplet-fill mr-1 text-xs text-blue-500"></i>
                                            Last Reading
                                                            </div>
                                                        </div>
                                                    </td>
                                    <td class="px-1 py-1 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-bold text-gray-900">
                                                ₱<?php echo number_format($lease['rent_amount'], 2); ?>
                                                        </div>
                                            <div class="text-xs text-gray-500 flex items-center mt-1">
                                                <i class="bi bi-cash mr-1 text-xs text-green-500"></i>
                                                Monthly Rent
                                            </div>
                                        </div>
                                                    </td>
                                    <td class="px-1 py-1 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 border border-green-200">
                                                <i class="bi bi-check-circle-fill mr-1 text-xs"></i>
                                                Active
                                                            </span>
                                        </div>
                                                    </td>
                                    <td class="px-1 py-1 whitespace-normal text-center">
                                        <div class="flex flex-col items-center space-y-1">
                                            <button type="button" 
                                                    class="inline-flex items-center px-1.5 py-0.5 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-medium rounded border border-blue-200 transition-colors duration-200 group-hover:bg-blue-100"
                                                    onclick="recordSingleReading(<?php echo $lease['id']; ?>, '<?php echo htmlspecialchars($lease['unit_code']); ?>', <?php echo $lease['last_water_reading']; ?>)">
                                                <i class="bi bi-droplet mr-1 text-xs"></i>Record Reading
                                                                </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                </div>
            </div>
        </div>
            
        <!-- Recent Water Readings Card -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <h2 class="text-sm font-semibold text-gray-900">Recent Water Readings</h2>
                        </div>
            <div class="overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gradient-to-r from-gray-50 to-gray-100">
                            <tr>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                        <span class="text-xs">Date</span>
                        </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-door-open text-gray-500 text-xs"></i>
                                        <span class="text-xs">Unit</span>
                    </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-person text-gray-500 text-xs"></i>
                                        <span class="text-xs">Tenant</span>
                </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-arrow-left text-gray-500 text-xs"></i>
                                        <span class="text-xs">Previous</span>
                                </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-arrow-right text-gray-500 text-xs"></i>
                                        <span class="text-xs">Current</span>
                            </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-droplet text-gray-500 text-xs"></i>
                                        <span class="text-xs">Consumption</span>
                        </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-tag text-gray-500 text-xs"></i>
                                        <span class="text-xs">Rate</span>
                        </div>
                                </th>
                                <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                        <span class="text-xs">Amount</span>
                        </div>
                                </th>
                                    </tr>
                                </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <?php if (empty($recentReadings)): ?>
                                <tr>
                                    <td colspan="8" class="px-3 py-6 text-center text-gray-500">
                                        <div class="flex flex-col items-center">
                                            <i class="bi bi-droplet text-gray-300 text-3xl mb-1"></i>
                                            <p class="text-xs">No water readings found</p>
                                                </div>
                                            </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recentReadings as $reading): ?>
                                    <tr class="hover:bg-gradient-to-r hover:from-blue-50/30 hover:to-indigo-50/30 transition-all duration-200 group">
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900 group-hover:text-blue-600 transition-colors">
                                                    <?php echo formatDate($reading['reading_date']); ?>
                                                    </div>
                                                <div class="text-xs text-gray-500 flex items-center mt-1">
                                                    <i class="bi bi-calendar-event mr-1 text-xs"></i>
                                                    Reading Date
                                                    </div>
                                                </div>
                                            </td>
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900 group-hover:text-blue-600 transition-colors">
                                                    <?php echo htmlspecialchars($reading['unit_code']); ?>
                                                </div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200 mt-1 w-fit">
                                                    <i class="bi bi-house mr-1 text-xs"></i>
                                                    Unit
                                                </span>
                                                </div>
                                            </td>
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($reading['tenant_name']); ?></div>
                                                <div class="text-xs text-gray-500 flex items-center mt-1">
                                                    <i class="bi bi-person-badge mr-1 text-xs"></i>
                                                    Tenant
                                </div>
                                    </div>
                                        </td>
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900">
                                                    <?php echo number_format($reading['previous_reading'], 2); ?> m³
                                                </div>
                                                <div class="text-xs text-gray-500 flex items-center mt-1">
                                                    <i class="bi bi-arrow-left-circle mr-1 text-xs text-orange-500"></i>
                                            Previous
                                </div>
                </div>
                                        </td>
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900">
                                                    <?php echo number_format($reading['current_reading'], 2); ?> m³
            </div>
                                                <div class="text-xs text-gray-500 flex items-center mt-1">
                                                    <i class="bi bi-arrow-right-circle mr-1 text-xs text-blue-500"></i>
                                                    Current
        </div>
</div>
                                        </td>
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900">
                                                    <?php echo number_format($reading['consumption'], 2); ?> m³
                        </div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-cyan-100 text-cyan-800 border border-cyan-200 mt-1 w-fit">
                                                    <i class="bi bi-droplet-fill mr-1 text-xs"></i>
                                                    Used
                                                </span>
                        </div>
                                        </td>
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900">
                                                    ₱<?php echo number_format($reading['rate_per_unit'], 2); ?>
                    </div>
                                                <div class="text-xs text-gray-500 flex items-center mt-1">
                                                    <i class="bi bi-tag-fill mr-1 text-xs text-purple-500"></i>
                                                    Per m³
                </div>
                    </div>
                                        </td>
                                        <td class="px-1 py-1 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900">
                                                    ₱<?php echo number_format($reading['total_amount'], 2); ?>
                        </div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 border border-green-200 mt-1 w-fit">
                                                    <i class="bi bi-cash mr-1 text-xs"></i>
                                                    Total
                            </span>
                        </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                    </div>
        </div>
    </div>
</div>

<!-- Monthly Billing Modal -->
<div class="modal fade" id="monthlyBillingModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl border-0 shadow-xl">
            <form method="POST" id="monthlyBillingForm">
                <input type="hidden" name="action" value="process_monthly_billing">
                
                <div class="bg-blue-600 text-white px-3 py-2 rounded-t-lg">
                    <div class="flex items-center justify-between">
                        <h5 class="text-lg font-semibold">Monthly Water Billing</h5>
                        <button type="button" class="text-white hover:text-gray-200 transition-colors" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg text-xl"></i>
                        </button>
                        </div>
                </div>
                
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <div>
                            <label for="billing_date" class="block text-sm font-medium text-gray-700 mb-2">Billing Date</label>
                            <input type="date" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                   id="billing_date" name="billing_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                        <div>
                            <label for="water_rate" class="block text-sm font-medium text-gray-700 mb-2">Water Rate (per m³)</label>
                            <div class="relative">
                                <span class="absolute left-3 top-2 text-gray-500">₱</span>
                                <input type="number" class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       id="water_rate" name="water_rate" value="<?php echo getEffectiveWaterRate(); ?>" step="0.01" min="0" required>
                        </div>
                        </div>
                    </div>
                    
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-3">Select Units to Process</label>
                        <div class="border border-gray-200 rounded-lg overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gradient-to-r from-gray-50 to-gray-100">
                                        <tr>
                                            <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center">
                                                    <input type="checkbox" id="select_all" onchange="toggleAllUnits()" 
                                                           class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                </div>
                                            </th>
                                            <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center space-x-1">
                                                    <i class="bi bi-door-open text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Unit</span>
                            </div>
                                            </th>
                                            <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center space-x-1">
                                                    <i class="bi bi-person text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Tenant</span>
                        </div>
                                            </th>
                                            <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center space-x-1">
                                                    <i class="bi bi-arrow-left text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Last Reading</span>
                                </div>
                                            </th>
                                            <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center space-x-1">
                                                    <i class="bi bi-pencil text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Current Reading</span>
                            </div>
                                            </th>
                                            <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center space-x-1">
                                                    <i class="bi bi-droplet text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Consumption</span>
                        </div>
                                            </th>
                                            <th class="px-1 py-1 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center space-x-1">
                                                    <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Charge</span>
                                </div>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-100">
                                        <?php foreach ($activeLeases as $lease): ?>
                                            <tr class="hover:bg-gradient-to-r hover:from-blue-50/30 hover:to-indigo-50/30 transition-all duration-200 group">
                                                <td class="px-1 py-1 text-center">
                                                    <input type="checkbox" class="unit-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500" 
                                                           name="selected_units[]" value="<?php echo $lease['id']; ?>" onchange="updateCalculations()">
                                                </td>
                                                <td class="px-1 py-1 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-bold text-gray-900 group-hover:text-blue-600 transition-colors">
                                                            <?php echo htmlspecialchars($lease['unit_code']); ?>
                                                        </div>
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200 mt-1 w-fit">
                                                            <i class="bi bi-house mr-1 text-xs"></i>
                                                            Unit
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-1 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($lease['tenant_name']); ?></div>
                                                        <div class="text-xs text-gray-500 flex items-center mt-1">
                                                            <i class="bi bi-person-badge mr-1 text-xs"></i>
                                                            Tenant
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-1 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-bold text-gray-900">
                                                            <span id="last-reading-<?php echo $lease['id']; ?>">
                                                                <?php echo number_format($lease['last_water_reading'], 2); ?>
                                                            </span> m³
                                                        </div>
                                                        <div class="text-xs text-gray-500 flex items-center mt-1">
                                                            <i class="bi bi-arrow-left-circle mr-1 text-xs text-orange-500"></i>
                                                            Previous
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-1 text-center">
                                                    <input type="number" class="w-full px-2 py-1 text-xs border border-gray-300 rounded focus:ring-2 focus:ring-blue-500 focus:border-blue-500 current-reading text-center" 
                                                               name="readings[<?php echo $lease['id']; ?>][reading]"
                                                           step="0.01" min="0" placeholder="Enter reading"
                                                               data-lease-id="<?php echo $lease['id']; ?>"
                                                           data-last-reading="<?php echo $lease['last_water_reading']; ?>"
                                                           onchange="calculateReading(<?php echo $lease['id']; ?>)">
                                                </td>
                                                <td class="px-1 py-1 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-bold text-gray-900">
                                                            <span id="consumption-<?php echo $lease['id']; ?>">-</span>
                                                        </div>
                                                        <div class="text-xs text-gray-500 flex items-center mt-1">
                                                            <i class="bi bi-droplet-fill mr-1 text-xs text-cyan-500"></i>
                                                            Used
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-1 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-bold text-gray-900">
                                                            <span id="charge-<?php echo $lease['id']; ?>">-</span>
                                                        </div>
                                                        <div class="text-xs text-gray-500 flex items-center mt-1">
                                                            <i class="bi bi-cash mr-1 text-xs text-green-500"></i>
                                                            Amount
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                        </div>
                    </div>
                </div>
                
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                        <div class="flex items-center">
                            <i class="bi bi-info-circle text-blue-600 mr-2"></i>
                            <div class="text-sm text-blue-800">
                                <strong>Summary:</strong>
                                <span id="selected-count">0</span> units selected, 
                                <span id="total-charge">₱0.00</span> total charge
                        </div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-gray-50 px-3 py-2 rounded-b-lg flex items-center justify-end space-x-2">
                    <button type="button" class="px-4 py-2 text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="button" class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed" id="processBtn" disabled onclick="confirmMonthlyBilling()">
                        <i class="bi bi-play-circle mr-2"></i>Process Monthly Billing
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Single Reading Modal -->
<div class="modal fade" id="singleReadingModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl border-0 shadow-xl">
            <form method="POST" id="singleReadingForm">
                <input type="hidden" name="action" value="record_single_reading">
                
                <div class="bg-green-600 text-white px-3 py-2 rounded-t-lg">
                    <div class="flex items-center justify-between">
                        <h5 class="text-lg font-semibold">Record Single Water Reading</h5>
                        <button type="button" class="text-white hover:text-gray-200 transition-colors" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg text-xl"></i>
                        </button>
                        </div>
                    </div>
                    
                <div class="p-6">
                    <div class="space-y-4">
                        <div>
                            <label for="single_lease_id" class="block text-sm font-medium text-gray-700 mb-2">Select Unit</label>
                            <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500" 
                                    id="single_lease_id" name="lease_id" required>
                                <option value="">Choose unit...</option>
                                <?php foreach ($activeLeases as $lease): ?>
                                <option value="<?php echo $lease['id']; ?>" 
                                        data-last-reading="<?php echo $lease['last_water_reading'] ?? 0; ?>"
                                        data-unit-code="<?php echo htmlspecialchars($lease['unit_code']); ?>">
                                    <?php echo htmlspecialchars($lease['unit_code'] . ' - ' . $lease['tenant_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
</div>

                        <div>
                            <label for="single_reading_date" class="block text-sm font-medium text-gray-700 mb-2">Reading Date</label>
                            <input type="date" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500" 
                                   id="single_reading_date" name="reading_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                
                        <div>
                            <label for="single_current_reading" class="block text-sm font-medium text-gray-700 mb-2">Current Reading (m³)</label>
                            <input type="number" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500" 
                                   id="single_current_reading" name="current_reading" step="0.01" min="0" required>
                            <p class="mt-1 text-sm text-gray-600">
                                Last reading: <span id="single_last_reading" class="font-medium">-</span> m³
                            </p>
                    </div>
                    
                        <div class="bg-green-50 border border-green-200 rounded-lg p-4 hidden" id="single_calculation">
                            <div class="flex items-start">
                                <i class="bi bi-calculator text-green-600 mt-0.5 mr-3"></i>
                                <div class="text-sm text-green-800">
                                    <div class="font-semibold mb-2">Calculation:</div>
                                    <div class="space-y-1">
                                        <div>Consumption: <span id="single_consumption" class="font-medium">-</span> m³</div>
                                        <div>Rate: ₱<span id="single_rate" class="font-medium">-</span> per m³</div>
                                        <div class="font-semibold">Total Charge: ₱<span id="single_charge">-</span></div>
                    </div>
                        </div>
                    </div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-gray-50 px-3 py-2 rounded-b-lg flex items-center justify-end space-x-2">
                    <button type="button" class="px-4 py-2 text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg transition-colors">
                        <i class="bi bi-check-circle mr-2"></i>Record Reading
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>


<script>
// Simple and reliable JavaScript functions
function toggleAllUnits() {
    const selectAll = document.getElementById('select_all');
    const checkboxes = document.querySelectorAll('.unit-checkbox');
    
    checkboxes.forEach(checkbox => {
        checkbox.checked = selectAll.checked;
    });
    
    updateCalculations();
}

function updateCalculations() {
    const selectedUnits = document.querySelectorAll('.unit-checkbox:checked');
    const processBtn = document.getElementById('processBtn');
    
    // Enable/disable process button
    processBtn.disabled = selectedUnits.length === 0;
    
    // Update selected count
    document.getElementById('selected-count').textContent = selectedUnits.length;
    
    // Calculate total charge
    let totalCharge = 0;
    selectedUnits.forEach(checkbox => {
        const leaseId = checkbox.value;
        const chargeElement = document.getElementById('charge-' + leaseId);
        if (chargeElement && chargeElement.textContent !== '-') {
            const charge = parseFloat(chargeElement.textContent.replace('₱', '').replace(',', '')) || 0;
            totalCharge += charge;
        }
    });
    
    document.getElementById('total-charge').textContent = '₱' + totalCharge.toFixed(2);
}

function calculateReading(leaseId) {
    const input = document.querySelector(`input[data-lease-id="${leaseId}"]`);
    const lastReading = parseFloat(input.dataset.lastReading) || 0;
    const currentReading = parseFloat(input.value) || 0;
    const waterRate = parseFloat(document.getElementById('water_rate').value) || 80;
    
    // Check for invalid reading (current below last)
    if (currentReading > 0 && currentReading < lastReading) {
        // Highlight the input field to show error
        input.style.borderColor = '#dc3545';
        input.style.backgroundColor = '#fff5f5';
        
        // Show error message
        const consumptionElement = document.getElementById('consumption-' + leaseId);
        const chargeElement = document.getElementById('charge-' + leaseId);
        
        if (consumptionElement) consumptionElement.textContent = '❌ Invalid';
        if (chargeElement) chargeElement.textContent = '❌ Invalid';
        
        return;
    } else {
        // Reset styling if valid
        input.style.borderColor = '';
        input.style.backgroundColor = '';
    }
    
    if (currentReading > 0) {
        const consumption = Math.max(0, currentReading - lastReading);
        const charge = consumption * waterRate;
        
        document.getElementById('consumption-' + leaseId).textContent = consumption.toFixed(2);
        document.getElementById('charge-' + leaseId).textContent = '₱' + charge.toFixed(2);
    } else {
        document.getElementById('consumption-' + leaseId).textContent = '-';
        document.getElementById('charge-' + leaseId).textContent = '-';
    }
    
    updateCalculations();
}

function recordSingleReading(leaseId, unitCode, lastReading) {
    // Fill the single reading modal
    document.getElementById('single_lease_id').value = leaseId;
    document.getElementById('single_last_reading').textContent = lastReading.toFixed(2);
    
    // Show the modal
    const modal = new bootstrap.Modal(document.getElementById('singleReadingModal'));
    modal.show();
}

// Single reading modal handlers
document.getElementById('single_lease_id').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const lastReading = parseFloat(selectedOption.dataset.lastReading) || 0;
    document.getElementById('single_last_reading').textContent = lastReading.toFixed(2);
    document.getElementById('single_current_reading').value = '';
    document.getElementById('single_calculation').classList.add('hidden');
});

document.getElementById('single_current_reading').addEventListener('input', function() {
    const leaseSelect = document.getElementById('single_lease_id');
    const selectedOption = leaseSelect.options[leaseSelect.selectedIndex];
    const lastReading = parseFloat(selectedOption.dataset.lastReading) || 0;
    const currentReading = parseFloat(this.value) || 0;
    const waterRate = 80; // Default rate
    
    if (currentReading > 0) {
    const consumption = Math.max(0, currentReading - lastReading);
    const charge = consumption * waterRate;
    
        document.getElementById('single_consumption').textContent = consumption.toFixed(2);
        document.getElementById('single_rate').textContent = waterRate.toFixed(2);
        document.getElementById('single_charge').textContent = charge.toFixed(2);
        document.getElementById('single_calculation').classList.remove('hidden');
    } else {
        document.getElementById('single_calculation').classList.add('hidden');
    }
});

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    console.log('Water billing page loaded successfully');
    updateCalculations();
});

// Confirmation function for monthly billing
function confirmMonthlyBilling() {
    const selectedCount = document.getElementById('selected-count').textContent;
    const totalCharge = document.getElementById('total-charge').textContent;
    
    if (selectedCount === '0') {
        alert('Please select at least one unit to process.');
        return;
    }
    
    // Check for invalid readings (current reading below last reading)
    const selectedUnits = document.querySelectorAll('.unit-checkbox:checked');
    let invalidReadings = [];
    
    selectedUnits.forEach(checkbox => {
        const leaseId = checkbox.value;
        const lastReadingElement = document.querySelector(`[data-lease-id="${leaseId}"] .last-reading`);
        const currentReadingInput = document.querySelector(`input[name="readings[${leaseId}]"]`);
        
        if (lastReadingElement && currentReadingInput) {
            const lastReading = parseFloat(lastReadingElement.textContent.replace(' m³', '')) || 0;
            const currentReading = parseFloat(currentReadingInput.value) || 0;
            
            if (currentReading < lastReading) {
                const unitCode = checkbox.closest('tr').querySelector('.unit-code').textContent;
                invalidReadings.push(`Unit ${unitCode}: Current reading (${currentReading}) is below last reading (${lastReading})`);
            }
        }
    });
    
    if (invalidReadings.length > 0) {
        alert('❌ Invalid readings detected:\n\n' + invalidReadings.join('\n') + '\n\nPlease check the meter readings. Current reading cannot be below the last reading.');
        return;
    }
    
    const confirmationMessage = `Are you sure you want to process monthly water billing?\n\n` +
        `📊 Summary:\n` +
        `• Units selected: ${selectedCount}\n` +
        `• Total charge: ${totalCharge}\n\n` +
        `This will create invoices for all selected units and cannot be undone.`;
    
    if (confirm(confirmationMessage)) {
        // Prevent double submission
        const submitButton = document.getElementById('processBtn');
        if (submitButton.disabled) {
            return; // Already submitting
        }
        
        // Disable the submit button to prevent double submission
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="bi bi-hourglass-split mr-2"></i>Processing...';
        
        // Submit the form
        document.getElementById('monthlyBillingForm').submit();
    }
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
