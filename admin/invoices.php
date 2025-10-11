<?php
/**
 * eLease - Invoices Management
 * Admin page for managing rental and water invoices with comprehensive billing workflow
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/helpers/billing_functions.php';
require_once __DIR__ . '/../app/helpers/email_templates.php';
require_once __DIR__ . '/../app/helpers/invoice_archive_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Invoices Management';

// Create water_readings table if it doesn't exist
try {
    $db = Database::getInstance();
    $db->query("
        CREATE TABLE IF NOT EXISTS water_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            unit_id INT NOT NULL,
            reading_date DATE NOT NULL,
            previous_reading DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            current_reading DECIMAL(10,2) NOT NULL,
            consumption DECIMAL(10,2) NOT NULL,
            rate_per_unit DECIMAL(10,2) NOT NULL DEFAULT 80.00,
            total_amount DECIMAL(10,2) NOT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_unit_date (unit_id, reading_date),
            INDEX idx_reading_date (reading_date),
            FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
} catch (Exception $e) {
    // Table creation failed - continue silently
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create_invoice':
                $leaseId = intval($_POST['lease_id'] ?? 0);
                $invoiceType = $_POST['invoice_type'] ?? '';
                $amount = floatval($_POST['amount'] ?? 0);
                $description = trim($_POST['description'] ?? '');
                $dueDate = $_POST['due_date'] ?? '';
                $notes = trim($_POST['notes'] ?? '');
                
                // Check for duplicate submission within last 5 seconds
                $duplicateKey = 'invoice_' . $leaseId . '_' . $invoiceType . '_' . $amount . '_' . md5($description);
                if (isset($_SESSION['last_invoice_submission']) && 
                    $_SESSION['last_invoice_submission']['key'] === $duplicateKey &&
                    (time() - $_SESSION['last_invoice_submission']['time']) < 5) {
                    setFlashMessage('error', 'Duplicate submission detected. Please wait a moment before trying again.');
                    header('Location: invoices.php');
                    exit;
                }
                
                if (!$leaseId || empty($invoiceType) || $amount <= 0 || empty($description) || empty($dueDate)) {
                    setFlashMessage('error', 'Please fill in all required fields.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $db->beginTransaction();
                        
                        // Generate invoice number
                        $invoiceNo = generateInvoiceNumber($invoiceType);
                        
                        // Create invoice
                        $invoiceId = $db->lastInsertId("
                            INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes)
                            VALUES (?, ?, CURDATE(), ?, 'unpaid', ?, ?, ?, ?)
                        ", [$leaseId, $invoiceNo, $dueDate, $amount, $amount, $invoiceType, $notes]);
                        
                        // Add invoice item
                        $db->query("
                            INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                            VALUES (?, ?, ?, 1, ?, ?)
                        ", [$invoiceId, $invoiceType, $description, $amount, $amount]);
                        
                        // Create ledger entry
                        createLedgerEntry($leaseId, 'debit', $invoiceType, $description, $amount, $invoiceId, 'invoice', date('Y-m-d'));
                        
                        $db->commit();
                        
                        logAction($_SESSION['user_id'], 'create', 'invoices', $invoiceId, "Created {$invoiceType} invoice: {$invoiceNo}");
                        
                        // Store submission info to prevent duplicates
                        $_SESSION['last_invoice_submission'] = [
                            'key' => $duplicateKey,
                            'time' => time()
                        ];
                        
                        setFlashMessage('success', "Invoice created successfully! Invoice #{$invoiceNo}");
                        
                        header('Location: invoices.php');
                        exit;
                    } catch (Exception $e) {
                        if ($db->inTransaction()) {
                            $db->rollback();
                        }
                        setFlashMessage('error', 'Failed to create invoice: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'process_payment':
                $invoiceId = intval($_POST['invoice_id'] ?? 0);
                $amount = floatval($_POST['amount'] ?? 0);
                $paymentMethod = $_POST['payment_method'] ?? '';
                $referenceNo = trim($_POST['reference_no'] ?? '');
                $gcashRef = trim($_POST['gcash_reference'] ?? '');
                $notes = trim($_POST['notes'] ?? '');
                
                if (!$invoiceId || $amount <= 0 || empty($paymentMethod)) {
                    setFlashMessage('error', 'Please fill in all required fields.');
                } else {
                    try {
                        $db = Database::getInstance();
                        
                        // Get invoice details
                        $invoice = $db->fetch("
                            SELECT i.*, l.tenant_id, l.id as lease_id
                            FROM invoices i
                            JOIN leases l ON i.lease_id = l.id
                            WHERE i.id = ?
                        ", [$invoiceId]);
                        
                        if (!$invoice) {
                            setFlashMessage('error', 'Invoice not found.');
                        } elseif ($amount > $invoice['balance_due']) {
                            setFlashMessage('error', 'Payment amount cannot exceed balance due.');
                        } else {
                            // Generate reference number if not provided
                            if (empty($referenceNo)) {
                                $referenceNo = 'PAY-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 6));
                            }
                            
                            // Record payment
                            $paymentId = $db->lastInsertId("
                                INSERT INTO payments (lease_id, invoice_id, amount, method, reference_no, gcash_reference, notes, paid_at)
                                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                            ", [$invoice['lease_id'], $invoiceId, $amount, $paymentMethod, $referenceNo, $gcashRef, $notes]);
                            
                            // Update invoice
                            $newTotalPaid = $invoice['total_paid'] + $amount;
                            $newBalance = $invoice['total_due'] - $newTotalPaid;
                            $newStatus = $newBalance <= 0 ? 'paid' : 'partial';
                            
                            $db->query("
                                UPDATE invoices 
                                SET total_paid = ?, balance_due = ?, status = ?, updated_at = NOW()
                                WHERE id = ?
                            ", [$newTotalPaid, $newBalance, $newStatus, $invoiceId]);
                            
                            // Create ledger entry for the payment with reference
                            $referenceInfo = $referenceNo ? " - {$referenceNo}" : '';
                            createLedgerEntry($invoice['lease_id'], 'credit', 'payment', "Payment received{$referenceInfo}", $amount, $invoiceId, 'invoice', date('Y-m-d'));
                            
                            // Note: Invoice items are already recorded as ledger entries when the invoice is created
                            // No need to create duplicate charge entries during payment processing
                            
                            // Generate receipt
                            $receiptResult = generateAcknowledgementReceipt($paymentId);
                            
                            logAction($_SESSION['user_id'], 'create', 'payments', $paymentId, "Payment recorded: {$amount} for invoice {$invoice['invoice_no']}");
                            setFlashMessage('success', 'Payment processed successfully! ' . ($receiptResult['success'] ? 'Receipt generated.' : ''));
                            
                            header('Location: invoices.php');
                            exit;
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to process payment: ' . $e->getMessage());
                    }
                }
                break;
                
                
            case 'update_status':
                $id = $_POST['id'] ?? 0;
                $status = $_POST['status'] ?? '';
                
                if (empty($status)) {
                    setFlashMessage('error', 'Status is required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("UPDATE invoices SET status = ? WHERE id = ?");
                        $stmt->execute([$status, $id]);
                        
                        logAction($_SESSION['user_id'], 'update', 'invoices', $id, "Invoice status changed to: $status");
                        setFlashMessage('success', 'Invoice status updated successfully.');
                        
                        header('Location: invoices.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update invoice status: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'manual_archive':
                $archiveType = $_POST['archive_type'] ?? 'recent';
                $daysOld = intval($_POST['days_old'] ?? 730);
                
                try {
                    $result = archivePaidInvoices($daysOld, $archiveType, $_SESSION['user_id']);
                    
                    if ($result['success']) {
                        setFlashMessage('success', $result['message']);
                    } else {
                        setFlashMessage('error', $result['message']);
                    }
                    
                    header('Location: invoices.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Archive failed: ' . $e->getMessage());
                }
                break;
                
            case 'restore_invoice':
                $originalId = intval($_POST['original_id'] ?? 0);
                $archiveType = $_POST['archive_type'] ?? 'recent';
                
                try {
                    $result = restoreInvoiceFromArchive($originalId, $archiveType, $_SESSION['user_id']);
                    
                    if ($result['success']) {
                        setFlashMessage('success', $result['message']);
                    } else {
                        setFlashMessage('error', $result['message']);
                    }
                    
                    header('Location: invoices.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Restore failed: ' . $e->getMessage());
                }
                break;
        }
    }
}

// Get invoices list with search and pagination
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';
$propertyId = $_GET['property_id'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

try {
    $db = Database::getInstance();
    
    // Build query with filters
    $whereClause = '';
    $params = [];
    $conditions = [];
    
    if (!empty($search)) {
        $conditions[] = "(usr.name LIKE ? OR u.unit_code LIKE ? OR i.invoice_no LIKE ?)";
        $searchTerm = "%$search%";
        $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
    }
    
    if (!empty($status)) {
        $conditions[] = "i.status = ?";
        $params[] = $status;
    }
    
    
    if (!empty($propertyId)) {
        $conditions[] = "p.id = ?";
        $params[] = intval($propertyId);
    }
    
    // Always exclude cancelled invoices unless specifically requested
    if ($status !== 'void') {
        $conditions[] = "i.status != 'void'";
    }
    
    if (!empty($conditions)) {
        $whereClause = "WHERE " . implode(" AND ", $conditions);
    }
    
    // Query to get invoices with property information
    $sql = "
        SELECT
            i.*,
            usr.name as tenant_name,
            usr.email as tenant_email,
            u.unit_code,
            p.name as property_name,
            p.property_type,
            l.start_date as lease_start,
            l.end_date as lease_end,
            l.rent_amount,
            -- Get invoice type from invoice number pattern or invoice_items
            COALESCE(
                CASE 
                    WHEN i.invoice_no LIKE 'INV-WATER-%' THEN 'water'
                    WHEN i.invoice_no LIKE 'INV-ADVANCE-%' THEN 'advance'
                    WHEN i.invoice_no LIKE 'INV-DEPOSIT-%' THEN 'deposit'
                    WHEN i.invoice_no LIKE 'INV-CUSA-%' THEN 'cusa'
                    WHEN i.invoice_no LIKE 'INV-PARKING-%' THEN 'parking'
                    WHEN i.invoice_no LIKE 'INV-PENALTY-%' THEN 'penalty'
                    WHEN i.invoice_no LIKE 'INV-MAINTENANCE-%' THEN 'maintenance'
                    WHEN i.invoice_no LIKE 'INV-RENT-%' THEN 'rent'
                    ELSE (SELECT ii.kind FROM invoice_items ii WHERE ii.invoice_id = i.id 
                          ORDER BY 
                            CASE ii.kind 
                                WHEN 'water' THEN 1
                                WHEN 'advance' THEN 2
                                WHEN 'deposit' THEN 3
                                WHEN 'cusa' THEN 4
                                WHEN 'parking' THEN 5
                                WHEN 'penalty' THEN 6
                                WHEN 'maintenance' THEN 7
                                WHEN 'rent' THEN 8
                                ELSE 9
                            END, ii.total DESC 
                          LIMIT 1)
                END,
                'rent'
            ) AS invoice_type,
            -- Aggregated amounts from invoice items
            (SELECT COALESCE(SUM(ii_r.total),0) FROM invoice_items ii_r WHERE ii_r.invoice_id = i.id AND ii_r.kind = 'rent') AS rent_total,
            (SELECT COALESCE(SUM(ii_w.total),0) FROM invoice_items ii_w WHERE ii_w.invoice_id = i.id AND ii_w.kind = 'water') AS water_total,
            (SELECT COALESCE(SUM(ii_p.total),0) FROM invoice_items ii_p WHERE ii_p.invoice_id = i.id AND ii_p.kind = 'penalty') AS penalty_total,
            (SELECT COALESCE(SUM(ii_a.total),0) FROM invoice_items ii_a WHERE ii_a.invoice_id = i.id AND ii_a.kind = 'advance') AS advance_total,
            (SELECT COALESCE(SUM(ii_d.total),0) FROM invoice_items ii_d WHERE ii_d.invoice_id = i.id AND ii_d.kind = 'deposit') AS deposit_total,
            (SELECT COALESCE(SUM(ii_c.total),0) FROM invoice_items ii_c WHERE ii_c.invoice_id = i.id AND ii_c.kind = 'cusa') AS cusa_total,
            (SELECT COALESCE(SUM(ii_pk.total),0) FROM invoice_items ii_pk WHERE ii_pk.invoice_id = i.id AND ii_pk.kind = 'parking') AS parking_total
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        $whereClause
        ORDER BY i.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($params, [$limit, $offset]));
    $invoices = $stmt->fetchAll();
    
    // Auto-check and apply penalties for overdue water bills
    $penaltiesApplied = 0;
    foreach ($invoices as $invoice) {
        if ($invoice['invoice_type'] === 'water' && $invoice['status'] !== 'paid') {
            $dueDate = new DateTime($invoice['due_date']);
            $today = new DateTime();
            
            if ($today >= $dueDate->modify('+1 day')) {
                // Check if penalty already exists
                $existingPenalty = $db->fetch("
                    SELECT COUNT(*) as penalty_count 
                    FROM invoice_items 
                    WHERE invoice_id = ? AND kind = 'penalty'
                ", [$invoice['id']]);
                
                if ((int)($existingPenalty['penalty_count'] ?? 0) === 0) {
                    // Apply penalty automatically
                    $penaltyResult = applyWaterBillPenalty($invoice['id']);
                    
                    if ($penaltyResult['success'] && isset($penaltyResult['penalty_amount'])) {
                        $penaltiesApplied++;
                    }
                }
            }
        }
    }
    
    // If penalties were applied, refresh the invoices data
    if ($penaltiesApplied > 0) {
        $stmt = $db->prepare($sql);
        $stmt->execute(array_merge($params, [$limit, $offset]));
        $invoices = $stmt->fetchAll();
        
        // Show flash message about applied penalties
        setFlashMessage('info', "Automatically applied {$penaltiesApplied} penalty(ies) to overdue water bills.");
    }
    
    // Get total count (exclude cancelled invoices)
    $countSql = "
        SELECT COUNT(*) as count
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        $whereClause
    ";
    $stmt = $db->prepare($countSql);
    $stmt->execute($params);
    $totalInvoices = $stmt->fetch()['count'];
    $totalPages = ceil($totalInvoices / $limit);
    
    
    // Get active leases
    $activeLeases = $db->fetchAll("
        SELECT l.id, l.start_date, u.unit_code, usr.name as tenant_name, l.rent_amount, l.initial_water_reading
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.status = 'active'
        ORDER BY u.unit_code
    ");
    
    // Get properties
    $properties = $db->fetchAll("
        SELECT id, name, property_type
        FROM properties
        ORDER BY name
    ");
    
    // Calculate metrics (exclude cancelled invoices)
    $allInvoices = $db->fetchAll("
        SELECT i.*, i.total_due, i.status, i.due_date, i.created_at,
               (SELECT COALESCE(SUM(pay.amount), 0) FROM payments pay WHERE pay.invoice_id = i.id) as paid_amount
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        WHERE i.status != 'void'
    ");
    
    // Metrics calculations
    $totalInvoicesCount = count($allInvoices);
    $paidInvoicesCount = count(array_filter($allInvoices, function($inv) { return strtolower($inv['status']) === 'paid'; }));
    $unpaidInvoicesCount = count(array_filter($allInvoices, function($inv) { return strtolower($inv['status']) === 'unpaid'; }));
    $partialInvoicesCount = count(array_filter($allInvoices, function($inv) { return strtolower($inv['status']) === 'partial'; }));
    $overdueInvoicesCount = count(array_filter($allInvoices, function($inv) { 
        return isOverdue($inv['due_date']) && strtolower($inv['status']) !== 'paid'; 
    }));
    
    $totalRevenue = array_sum(array_column($allInvoices, 'total_due'));
    $totalPaid = array_sum(array_column($allInvoices, 'paid_amount'));
    $outstandingBalance = $totalRevenue - $totalPaid;
    $collectionRate = $totalRevenue > 0 ? ($totalPaid / $totalRevenue) * 100 : 0;
    
    // Calculate average collection time
    $paidInvoicesWithDates = array_filter($allInvoices, function($inv) { 
        return strtolower($inv['status']) === 'paid' && !empty($inv['created_at']); 
    });
    $avgCollectionDays = 0;
    if (!empty($paidInvoicesWithDates)) {
        $totalDays = 0;
        foreach ($paidInvoicesWithDates as $inv) {
            // Simplified calculation - in real scenario, you'd get payment date
            $totalDays += 15; // Assume average 15 days
        }
        $avgCollectionDays = round($totalDays / count($paidInvoicesWithDates));
    }
    
    // Monthly trends (current month vs previous month)
    $currentMonth = date('Y-m');
    $previousMonth = date('Y-m', strtotime('-1 month'));
    
    $currentMonthRevenue = array_sum(array_column(array_filter($allInvoices, function($inv) use ($currentMonth) {
        return date('Y-m', strtotime($inv['created_at'])) === $currentMonth;
    }), 'total_due'));
    
    $previousMonthRevenue = array_sum(array_column(array_filter($allInvoices, function($inv) use ($previousMonth) {
        return date('Y-m', strtotime($inv['created_at'])) === $previousMonth;
    }), 'total_due'));
    
    $revenueGrowth = $previousMonthRevenue > 0 ? (($currentMonthRevenue - $previousMonthRevenue) / $previousMonthRevenue) * 100 : 0;
    
} catch (Exception $e) {
    $error = 'Failed to load invoices: ' . $e->getMessage();
    $invoices = [];
    $totalInvoices = 0;
    $totalPages = 1;
    $activeLeases = [];
    $properties = [];
    
    // Set default values for metrics
    $totalInvoicesCount = 0;
    $paidInvoicesCount = 0;
    $unpaidInvoicesCount = 0;
    $partialInvoicesCount = 0;
    $overdueInvoicesCount = 0;
    $totalRevenue = 0;
    $totalPaid = 0;
    $outstandingBalance = 0;
    $collectionRate = 0;
    $avgCollectionDays = 0;
    $currentMonthRevenue = 0;
    $previousMonthRevenue = 0;
    $revenueGrowth = 0;
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
        <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
        
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-3 py-2">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-lg font-bold text-gray-900 flex items-center">
                        <i class="bi bi-receipt mr-2 text-primary-600"></i>
                        Invoices
                    </h1>
                    <p class="text-xs text-gray-600">Manage rental and water invoices</p>
                </div>
                <div class="mt-1 lg:mt-0">
                    <button type="button" class="inline-flex items-center px-2 py-1 border border-transparent rounded text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-1 focus:ring-primary-500" data-bs-toggle="modal" data-bs-target="#createInvoiceModal">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create Invoice
                    </button>
                </div>
            </div>
        </div>
            
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
            
            <!-- KPI Cards Section -->
        <div class="px-3 pb-2">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 mb-2">
                    <!-- Total Invoices -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs font-medium text-gray-600">Total</p>
                                <p class="text-lg font-bold text-gray-900"><?php echo $totalInvoicesCount; ?></p>
                            </div>
                            <div class="w-6 h-6 bg-blue-100 rounded flex items-center justify-center">
                                <i class="bi bi-receipt text-blue-600 text-xs"></i>
                            </div>
                        </div>
                    </div>
                            
                    <!-- Paid Invoices -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs font-medium text-gray-600">Paid</p>
                                <p class="text-lg font-bold text-gray-900"><?php echo $paidInvoicesCount; ?></p>
                            </div>
                            <div class="w-6 h-6 bg-green-100 rounded flex items-center justify-center">
                                <i class="bi bi-check-circle text-green-600 text-xs"></i>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Unpaid Invoices -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs font-medium text-gray-600">Unpaid</p>
                                <p class="text-lg font-bold text-gray-900"><?php echo $unpaidInvoicesCount; ?></p>
                            </div>
                            <div class="w-6 h-6 bg-yellow-100 rounded flex items-center justify-center">
                                <i class="bi bi-clock text-yellow-600 text-xs"></i>
                            </div>
                        </div>
                    </div>
                            
                    <!-- Overdue Invoices -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs font-medium text-gray-600">Overdue</p>
                                <p class="text-lg font-bold text-gray-900"><?php echo $overdueInvoicesCount; ?></p>
                            </div>
                            <div class="w-6 h-6 bg-red-100 rounded flex items-center justify-center">
                                <i class="bi bi-exclamation-triangle text-red-600 text-xs"></i>
                            </div>
                        </div>
                    </div>
                            </div>
                            
        <!-- Search and Filters -->
        <div class="px-3 mb-2">
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <!-- Clean Header with Toggle -->
                <div class="bg-white border-b border-gray-200 px-3 py-2">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex items-center mb-1 lg:mb-0">
                            <div class="w-5 h-5 bg-primary-100 rounded flex items-center justify-center mr-2">
                                <i class="bi bi-funnel text-primary-600 text-xs"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-gray-900">Search & Filters</h3>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-2">
                            <!-- Quick Filter Pills (Always Visible) -->
                            <div class="flex flex-wrap items-center gap-1">
                                <button type="button" class="inline-flex items-center px-2 py-1 bg-gray-100 border border-gray-300 rounded text-xs font-medium text-gray-700 hover:bg-gray-200 focus:outline-none focus:ring-1 focus:ring-primary-500" onclick="setQuickFilter('this_month')">
                                    <i class="bi bi-calendar-month mr-1"></i> This Month
                                </button>
                                <button type="button" class="inline-flex items-center px-2 py-1 bg-gray-100 border border-gray-300 rounded text-xs font-medium text-gray-700 hover:bg-gray-200 focus:outline-none focus:ring-1 focus:ring-primary-500" onclick="setQuickFilter('last_30_days')">
                                    <i class="bi bi-calendar-range mr-1"></i> Last 30 Days
                                </button>
                                <button type="button" class="inline-flex items-center px-2 py-1 bg-red-100 border border-red-300 rounded text-xs font-medium text-red-700 hover:bg-red-200 focus:outline-none focus:ring-1 focus:ring-red-500" onclick="setQuickFilter('overdue_only')">
                                    <i class="bi bi-exclamation-triangle mr-1"></i> Overdue
                                </button>
                                <button type="button" class="inline-flex items-center px-2 py-1 bg-yellow-100 border border-yellow-300 rounded text-xs font-medium text-yellow-700 hover:bg-yellow-200 focus:outline-none focus:ring-1 focus:ring-yellow-500" onclick="setQuickFilter('unpaid_only')">
                                    <i class="bi bi-clock mr-1"></i> Unpaid
                                </button>
                            </div>
                            
                            <!-- Toggle Button -->
                            <button type="button" id="filterToggle" class="inline-flex items-center px-2 py-1 bg-primary-600 text-white rounded hover:bg-primary-700 focus:outline-none focus:ring-1 focus:ring-primary-500" onclick="toggleFilters()">
                                <i class="bi bi-chevron-down mr-1 transition-transform duration-200 text-xs" id="filterToggleIcon"></i>
                                <span id="filterToggleText" class="text-xs">Filters</span>
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Form Content (Collapsible) -->
                <div id="filterContent" class="hidden transition-all duration-300 ease-in-out">
                    <div class="p-3">
                        <form method="GET" id="filterForm" class="space-y-3">
                        <!-- Main Search Section -->
                        <div class="space-y-2">
                            <div class="flex items-center space-x-2 mb-1">
                                <div class="w-1 h-2 bg-primary-600 rounded-full"></div>
                                <h4 class="text-xs font-semibold text-gray-900">Search Criteria</h4>
                            </div>
                            
                            <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-4 gap-2">
                                <!-- Search Input -->
                                <div class="lg:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">
                                        <i class="bi bi-search mr-1"></i>Search
                                    </label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                            <i class="bi bi-search text-gray-400 text-xs"></i>
                                        </div>
                                        <input type="text" name="search" 
                                               class="w-full pl-6 pr-2 py-1 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs" 
                                               placeholder="Search by invoice number, tenant name, or unit..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                                            </div>
                                </div>
                                
                                <!-- Status Filter -->
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">
                                        <i class="bi bi-flag mr-1"></i>Status
                                    </label>
                                    <select name="status" class="w-full px-2 py-1 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                                    <option value="">All Status</option>
                                    <option value="unpaid" <?php echo $status === 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                                    <option value="partial" <?php echo $status === 'partial' ? 'selected' : ''; ?>>Partial</option>
                                    <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                                    <option value="void" <?php echo $status === 'void' ? 'selected' : ''; ?>>Void</option>
                                </select>
                                            </div>
                                
                                <!-- Property Filter -->
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">
                                        <i class="bi bi-building mr-1"></i>Property
                                    </label>
                                    <select name="property_id" class="w-full px-2 py-1 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                                    <option value="">All Properties</option>
                                    <?php foreach ($properties as $property): ?>
                                        <option value="<?php echo $property['id']; ?>" <?php echo $propertyId == $property['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($property['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="flex flex-col sm:flex-row gap-2 pt-2 border-t border-gray-200">
                            <div class="flex-1"></div>
                            <div class="flex flex-col sm:flex-row gap-1">
                                <button type="submit" class="inline-flex items-center justify-center px-3 py-1 border border-transparent rounded shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-1 focus:ring-primary-500">
                                    <i class="bi bi-search mr-1"></i> Search
                                    </button>
                                <a href="invoices.php" class="inline-flex items-center justify-center px-3 py-1 border border-gray-300 rounded shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-primary-500">
                                    <i class="bi bi-arrow-clockwise mr-1"></i> Reset Filters
                                </a>
                                <button type="button" class="inline-flex items-center justify-center px-3 py-1 border border-gray-300 rounded shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-primary-500" onclick="exportInvoices()">
                                    <i class="bi bi-download mr-1"></i> Export
                                </button>
                                    </div>
                            </div>
                            
                        <!-- Active Filters Display -->
                        <?php if (!empty($search) || !empty($status) || !empty($propertyId)): ?>
                            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <i class="bi bi-funnel-fill text-blue-600 mr-2"></i>
                                        <span class="text-sm font-medium text-blue-800">Active Filters Applied</span>
                        </div>
                                    <a href="invoices.php" class="inline-flex items-center px-3 py-1 border border-red-300 rounded-lg text-sm font-medium text-red-700 bg-white hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-all duration-200">
                                        <i class="bi bi-x-circle mr-1"></i>Clear All
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>
                        </form>
                            </div>
                        </div>
                            
            
            <!-- Results Summary -->
            <div class="px-1 mb-2">
            <div class="bg-gray-50 rounded-lg p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-base text-gray-600 mb-2 sm:mb-0">
                        Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalInvoices); ?> 
                        of <?php echo $totalInvoices; ?> invoices
                </div>
                </div>
                </div>
            </div>
            
            <!-- Invoices List -->
            <div class="px-3 mb-2">
            <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                    <div class="px-3 py-2 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900">
                                <i class="bi bi-list-ul text-primary-600 mr-2"></i>Invoices List
                        </h3>
                </div>
                </div>
                
                    <div class="p-1">
                    <?php if ($status === 'void'): ?>
                        <div class="bg-red-50 border border-red-200 rounded-lg p-3 mb-3">
                            <div class="flex items-center">
                                <i class="bi bi-exclamation-triangle text-red-600 mr-2"></i>
                                <span class="text-sm font-medium text-red-800">Showing voided invoices</span>
                            </div>
                            <p class="text-xs text-red-600 mt-1">These invoices have been cancelled and are not included in revenue calculations.</p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (empty($invoices)): ?>
                        <div class="text-center py-4">
                            <div class="w-10 h-10 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                <i class="bi bi-receipt text-lg text-gray-400"></i>
                            </div>
                            <h4 class="text-sm font-medium text-gray-900 mb-1">
                                <?php echo (!empty($search) || !empty($status) || !empty($type)) ? 'No invoices found matching your criteria.' : 'No Invoices Found'; ?>
                            </h4>
                            
                            <?php if (empty($search) && empty($status) && empty($type)): ?>
                                <p class="text-gray-500 mb-3 text-xs">Most invoices are created automatically (rent, water, parking, CUSA - Common Use Service Area). Use manual creation for one-time charges like maintenance, penalties, or special fees.</p>
                                <div class="flex justify-center space-x-2">
                                    <a href="invoice_create.php" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                        <i class="bi bi-plus-circle mr-1"></i>Create Invoice
                                    </a>
                                    <a href="billing_water.php" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                        <i class="bi bi-droplet mr-1"></i>Process Water Billing
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        
                        <div class="overflow-x-auto">
                                <table class="w-full table-modern" style="min-width: 100%;">
                                    <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                                        <tr>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider" data-sort="tenant_name">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-person text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Tenant</span>
                                                </div>
                                            </th>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider" data-sort="unit_code">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-door-open text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Unit</span>
                                                </div>
                                            </th>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider" data-sort="invoice_no">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-hash text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Invoice #</span>
                                                </div>
                                            </th>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider" data-sort="property_name">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-building text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Property</span>
                                                </div>
                                            </th>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider" data-sort="total_due">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Amount</span>
                                                </div>
                                            </th>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider" data-sort="due_date">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Due Date</span>
                                                </div>
                                            </th>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider" data-sort="status">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-flag text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Status</span>
                                                </div>
                                            </th>
                                            <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <i class="bi bi-gear text-gray-500 text-xs"></i>
                                                    <span class="text-xs">Actions</span>
                                                </div>
                                            </th>
                                        </tr>
                                </thead>
                                    <tbody class="bg-white divide-y divide-gray-100">
                                    <?php foreach ($invoices as $invoice): 
                                        $overdueDays = 0;
                                        if (isOverdue($invoice['due_date']) && $invoice['status'] !== 'paid') {
                                            $overdueDays = abs(getDaysUntilDue($invoice['due_date']));
                                        }
                                        
                                        // Determine status color and icon
                                        $statusClass = '';
                                        $statusIcon = '';
                                            $statusText = '';
                                        switch(strtolower($invoice['status'])) {
                                            case 'paid':
                                                    $statusClass = 'bg-green-100 text-green-800 border-green-200';
                                                $statusIcon = 'bi-check-circle-fill';
                                                    $statusText = 'Paid';
                                                break;
                                            case 'unpaid':
                                                    $statusClass = 'bg-red-100 text-red-800 border-red-200';
                                                $statusIcon = $overdueDays > 0 ? 'bi-exclamation-triangle-fill' : 'bi-clock-fill';
                                                    $statusText = 'Unpaid';
                                                break;
                                            case 'partial':
                                                    $statusClass = 'bg-blue-100 text-blue-800 border-blue-200';
                                                $statusIcon = 'bi-pause-circle-fill';
                                                    $statusText = 'Partial';
                                                break;
                                            case 'overdue':
                                                    $statusClass = 'bg-red-100 text-red-800 border-red-200';
                                                $statusIcon = 'bi-exclamation-triangle-fill';
                                                    $statusText = 'Overdue';
                                                break;
                                            case 'void':
                                                    $statusClass = 'bg-gray-100 text-gray-600 border-gray-200';
                                                $statusIcon = 'bi-x-circle-fill';
                                                    $statusText = 'Cancelled';
                                                break;
                                            default:
                                                    $statusClass = 'bg-orange-100 text-orange-800 border-orange-200';
                                                $statusIcon = 'bi-exclamation-triangle-fill';
                                                    $statusText = 'Unknown';
                                            }
                                            
                                        ?>
                                            <tr class="hover:bg-gradient-to-r hover:from-blue-50/30 hover:to-indigo-50/30 transition-all duration-200 group">
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['tenant_name']); ?></div>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['unit_code']); ?></div>
                                                        <?php if (isset($invoice['rent_amount'])): ?>
                                                            <div class="text-xs text-gray-500 flex items-center">
                                                                <i class="bi bi-credit-card mr-0.5 text-xs"></i>
                                                                ₱<?php echo number_format($invoice['rent_amount'], 2); ?>/month
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs text-gray-900 group-hover:text-blue-600 transition-colors">
                                                            <?php echo htmlspecialchars($invoice['invoice_no']); ?>
                                                        </div>
                                            <?php if (isset($invoice['invoice_type'])): ?>
                                                <?php echo getInvoiceTypeBadge($invoice['invoice_type']); ?>
                                            <?php endif; ?>
                                                    </div>
                                        </td>
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['property_name']); ?></div>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-bold text-gray-900">₱<?php echo number_format((float)($invoice['total_due'] ?? 0), 2); ?></div>
                                                        <?php if (isset($invoice['balance_due']) && $invoice['balance_due'] != $invoice['total_due']): ?>
                                                            <div class="text-xs text-gray-500">
                                                                Balance: ₱<?php echo number_format((float)$invoice['balance_due'], 2); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <div class="text-xs font-semibold text-gray-900"><?php echo formatDate($invoice['due_date']); ?></div>
                                                        <?php if ($overdueDays > 0): ?>
                                                            <div>
                                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 border border-red-200">
                                                                    <i class="bi bi-exclamation-triangle mr-0.5 text-xs"></i>
                                                                    <?php echo $overdueDays; ?> day<?php echo $overdueDays > 1 ? 's' : ''; ?> overdue
                                                                </span>
                                                            </div>
                                                        <?php elseif (getDaysUntilDue($invoice['due_date']) <= 7 && $invoice['status'] !== 'paid'): ?>
                                                            <div>
                                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 border border-yellow-200">
                                                                    <i class="bi bi-clock mr-0.5 text-xs"></i>
                                                                    Due soon
                                                                </span>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <span class="status-badge inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium border <?php echo $statusClass; ?>">
                                                        <i class="bi <?php echo $statusIcon; ?> mr-0.5 text-xs"></i>
                                                        <?php echo $statusText; ?>
                                                    </span>
                                                </td>
                                                <td class="px-1 py-0 whitespace-normal text-center">
                                                    <div class="flex flex-col items-center">
                                                        <!-- First Row: View Details and Record Payment -->
                                                        <div class="flex items-center space-x-0.5">
                                                            <!-- View Details -->
                                                            <a href="invoice_view.php?id=<?php echo $invoice['id']; ?>" 
                                                               class="action-btn inline-flex items-center justify-center w-5 h-5 text-blue-600 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100 hover:text-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                               title="View Details">
                                                                <i class="bi bi-eye text-xs group-hover/btn:scale-110 transition-transform"></i>
                                                            </a>
                                                            
                                                            <?php if ($invoice['status'] !== 'paid'): ?>
                                                                <!-- Record Payment -->
                                                                <a href="payments.php?invoice_id=<?php echo $invoice['id']; ?>" 
                                                                   class="action-btn inline-flex items-center justify-center w-5 h-5 text-green-600 bg-green-50 border border-green-200 rounded-lg hover:bg-green-100 hover:text-green-700 focus:outline-none focus:ring-1 focus:ring-green-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                                   title="Record Payment">
                                                                    <i class="bi bi-credit-card text-xs group-hover/btn:scale-110 transition-transform"></i>
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                        
                                                        <!-- Second Row: Print and Payment History -->
                                                        <div class="flex items-center space-x-0.5">
                                                            <!-- Print Invoice -->
                                                            <a href="invoice_print.php?id=<?php echo $invoice['id']; ?>" 
                                                               target="_blank"
                                                               class="action-btn inline-flex items-center justify-center w-5 h-5 text-gray-600 bg-gray-50 border border-gray-200 rounded-lg hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-1 focus:ring-gray-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                               title="Print Invoice">
                                                                <i class="bi bi-printer text-xs group-hover/btn:scale-110 transition-transform"></i>
                                                            </a>
                                                            
                                                            <!-- Payment History -->
                                                            <a href="payments.php?invoice_id=<?php echo $invoice['id']; ?>" 
                                                               class="action-btn inline-flex items-center justify-center w-5 h-5 text-purple-600 bg-purple-50 border border-purple-200 rounded-lg hover:bg-purple-100 hover:text-purple-700 focus:outline-none focus:ring-1 focus:ring-purple-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                               title="Payment History">
                                                                <i class="bi bi-clock-history text-xs group-hover/btn:scale-110 transition-transform"></i>
                                                            </a>
                                                        </div>
                                                    </div>
                                                </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination Controls -->
                        <?php if ($totalPages > 1): ?>
                        <div class="px-4 py-3 border-t border-gray-200 bg-gray-50">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center text-sm text-gray-700">
                                    <span>Showing <?php echo min(($page - 1) * $limit + 1, $totalInvoices); ?> to <?php echo min($page * $limit, $totalInvoices); ?> of <?php echo $totalInvoices; ?> invoices</span>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <!-- Previous Button -->
                                    <?php if ($page > 1): ?>
                                        <a href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?><?php echo !empty($type) ? '&type=' . urlencode($type) : ''; ?><?php echo !empty($propertyId) ? '&property_id=' . urlencode($propertyId) : ''; ?>" 
                                           class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-primary-500">
                                            <i class="bi bi-chevron-left mr-1"></i>Previous
                                        </a>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                            <i class="bi bi-chevron-left mr-1"></i>Previous
                                        </span>
                                    <?php endif; ?>
                                    
                                    <!-- Page Numbers -->
                                    <div class="flex items-center space-x-1">
                                        <?php
                                        $startPage = max(1, $page - 2);
                                        $endPage = min($totalPages, $page + 2);
                                        
                                        if ($startPage > 1): ?>
                                            <a href="?page=1<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?><?php echo !empty($type) ? '&type=' . urlencode($type) : ''; ?><?php echo !empty($propertyId) ? '&property_id=' . urlencode($propertyId) : ''; ?>" 
                                               class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">1</a>
                                            <?php if ($startPage > 2): ?>
                                                <span class="px-2 text-gray-500">...</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        
                                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                            <?php if ($i == $page): ?>
                                                <span class="inline-flex items-center px-2 py-1 border border-primary-500 rounded text-xs font-medium text-white bg-primary-600">
                                                    <?php echo $i; ?>
                                                </span>
                                            <?php else: ?>
                                                <a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?><?php echo !empty($type) ? '&type=' . urlencode($type) : ''; ?><?php echo !empty($propertyId) ? '&property_id=' . urlencode($propertyId) : ''; ?>" 
                                                   class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                                    <?php echo $i; ?>
                                                </a>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                        
                                        <?php if ($endPage < $totalPages): ?>
                                            <?php if ($endPage < $totalPages - 1): ?>
                                                <span class="px-2 text-gray-500">...</span>
                                            <?php endif; ?>
                                            <a href="?page=<?php echo $totalPages; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?><?php echo !empty($type) ? '&type=' . urlencode($type) : ''; ?><?php echo !empty($propertyId) ? '&property_id=' . urlencode($propertyId) : ''; ?>" 
                                               class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                                <?php echo $totalPages; ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Next Button -->
                                    <?php if ($page < $totalPages): ?>
                                        <a href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?><?php echo !empty($type) ? '&type=' . urlencode($type) : ''; ?><?php echo !empty($propertyId) ? '&property_id=' . urlencode($propertyId) : ''; ?>" 
                                           class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-primary-500">
                                            Next<i class="bi bi-chevron-right ml-1"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                            Next<i class="bi bi-chevron-right ml-1"></i>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                </div>
            </div>
        </main>
</div>


<!-- Create Invoice Modal -->
<div class="modal fade" id="createInvoiceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl overflow-hidden">
            <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white border-0 py-2">
                <h5 class="modal-title text-base font-semibold flex items-center">
                    <i class="bi bi-receipt mr-1"></i>
                    Create New Invoice
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="createInvoiceForm">
                <div class="modal-body p-3">
                    <input type="hidden" name="action" value="create_invoice">
                    <?php echo getCsrfTokenField(); ?>
                    
                    <!-- Lease and Invoice Type -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="lease_id" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar-event text-gray-500 mr-1"></i>Lease *
                            </label>
                            <select class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="lease_id" name="lease_id" required>
                                <option value="">Select a lease...</option>
                                <?php foreach ($activeLeases as $lease): ?>
                                    <option value="<?php echo $lease['id']; ?>">
                                        <?php echo htmlspecialchars($lease['tenant_name']); ?> - 
                                        <?php echo htmlspecialchars($lease['unit_code']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="invoice_type" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-tag text-gray-500 mr-1"></i>Invoice Type *
                            </label>
                            <select class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="invoice_type" name="invoice_type" required>
                                <option value="">Select type...</option>
                                <option value="rent">Rent</option>
                                <option value="water">Water Bill</option>
                                <option value="advance">Advance Payment</option>
                                <option value="deposit">Security Deposit</option>
                                <option value="cusa">CUSA (Common Use Service Area)</option>
                                <option value="parking">Parking Fee</option>
                                <option value="maintenance">Maintenance</option>
                                <option value="penalty">Penalty</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Amount and Due Date -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="amount" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-cash-coin text-gray-500 mr-1"></i>Amount (₱) *
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-sm">₱</span>
                                </div>
                                <input type="number" 
                                       class="block w-full pl-6 pr-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       id="amount" name="amount" 
                                       step="0.01" min="0.01" required
                                       placeholder="0.00">
                            </div>
                        </div>
                        <div>
                            <label for="due_date" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar3 text-gray-500 mr-1"></i>Due Date *
                            </label>
                            <input type="date" 
                                   class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                   id="due_date" name="due_date" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    
                    <!-- Description -->
                    <div class="mb-3">
                        <label for="description" class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="bi bi-file-text text-gray-500 mr-1"></i>Description *
                        </label>
                        <input type="text" 
                               class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               id="description" name="description" 
                               placeholder="e.g., Monthly Rent - January 2024" required>
                    </div>
                    
                    <!-- Notes -->
                    <div class="mb-3">
                        <label for="notes" class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="bi bi-sticky text-gray-500 mr-1"></i>Notes
                        </label>
                        <textarea class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                  id="notes" name="notes" 
                                  rows="2" 
                                  placeholder="Additional notes or comments..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-3 py-2 flex justify-end space-x-2">
                    <button type="button" 
                            class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" 
                            data-bs-dismiss="modal">
                        <i class="bi bi-x-circle mr-1"></i>
                        Cancel
                    </button>
                    <button type="button" 
                            class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" 
                            onclick="confirmCreateInvoice()">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create Invoice
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmInvoiceModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-blue-600 text-white">
                <h5 class="modal-title text-sm font-semibold flex items-center">
                    <i class="bi bi-check-circle mr-2"></i>
                    Confirm Invoice Creation
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="text-center mb-3">
                    <i class="bi bi-exclamation-triangle text-blue-500 text-3xl mb-2"></i>
                    <h6 class="text-sm font-medium text-gray-900">Are you sure you want to create this invoice?</h6>
                    <p class="text-xs text-gray-600 mt-1">Please review the details below before proceeding.</p>
                </div>
                
                <div id="invoiceConfirmationDetails" class="bg-gray-50 rounded-lg p-3 text-xs">
                    <!-- Details will be populated by JavaScript -->
                </div>
            </div>
            <div class="modal-footer bg-gray-50 px-4 py-3 flex justify-end space-x-2">
                <button type="button" 
                        class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" 
                        data-bs-dismiss="modal">
                    <i class="bi bi-x-circle mr-1"></i>
                    Cancel
                </button>
                <button type="button" 
                        class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors disabled:opacity-50 disabled:cursor-not-allowed" 
                        onclick="submitCreateInvoice()">
                    <i class="bi bi-check-circle mr-1"></i>
                    Confirm & Create
                </button>
            </div>
        </div>
    </div>
</div>

<script>

// Auto-fill description based on invoice type
document.getElementById('invoice_type').addEventListener('change', function() {
    const type = this.value;
    const descriptionField = document.getElementById('description');
    const currentDate = new Date();
    const monthYear = currentDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    
    if (type && !descriptionField.value) {
        switch(type) {
            case 'rent':
                descriptionField.value = `Monthly Rent - ${monthYear}`;
                break;
            case 'water':
                descriptionField.value = `Water Bill - ${monthYear}`;
                break;
            case 'advance':
                descriptionField.value = `Advance Payment - ${monthYear}`;
                break;
            case 'deposit':
                descriptionField.value = `Security Deposit - ${monthYear}`;
                break;
            case 'maintenance':
                descriptionField.value = `Maintenance Fee - ${monthYear}`;
                break;
            case 'penalty':
                descriptionField.value = `Late Payment Penalty - ${monthYear}`;
                break;
        }
    }
});

// Confirmation functions for invoice creation
function confirmCreateInvoice() {
    // Get form data
    const form = document.getElementById('createInvoiceForm');
    const formData = new FormData(form);
    
    // Validate required fields
    const leaseId = formData.get('lease_id');
    const invoiceType = formData.get('invoice_type');
    const amount = formData.get('amount');
    const dueDate = formData.get('due_date');
    const description = formData.get('description');
    
    if (!leaseId || !invoiceType || !amount || !dueDate || !description) {
        alert('Please fill in all required fields before proceeding.');
        return;
    }
    
    // Get selected lease details
    const leaseSelect = document.getElementById('lease_id');
    const selectedOption = leaseSelect.options[leaseSelect.selectedIndex];
    const leaseText = selectedOption.text;
    
    // Get invoice type text
    const typeSelect = document.getElementById('invoice_type');
    const selectedTypeOption = typeSelect.options[typeSelect.selectedIndex];
    const typeText = selectedTypeOption.text;
    
    // Format amount
    const formattedAmount = parseFloat(amount).toLocaleString('en-PH', {
        style: 'currency',
        currency: 'PHP'
    });
    
    // Format due date
    const dueDateObj = new Date(dueDate);
    const formattedDueDate = dueDateObj.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
    
    // Populate confirmation details
    const detailsHtml = `
        <div class="space-y-2">
            <div class="flex justify-between">
                <span class="font-medium text-gray-700">Lease:</span>
                <span class="text-gray-900">${leaseText}</span>
            </div>
            <div class="flex justify-between">
                <span class="font-medium text-gray-700">Invoice Type:</span>
                <span class="text-gray-900">${typeText}</span>
            </div>
            <div class="flex justify-between">
                <span class="font-medium text-gray-700">Amount:</span>
                <span class="text-gray-900 font-semibold">${formattedAmount}</span>
            </div>
            <div class="flex justify-between">
                <span class="font-medium text-gray-700">Due Date:</span>
                <span class="text-gray-900">${formattedDueDate}</span>
            </div>
            <div class="flex justify-between">
                <span class="font-medium text-gray-700">Description:</span>
                <span class="text-gray-900">${description}</span>
            </div>
            ${formData.get('notes') ? `
            <div class="flex justify-between">
                <span class="font-medium text-gray-700">Notes:</span>
                <span class="text-gray-900">${formData.get('notes')}</span>
            </div>
            ` : ''}
        </div>
    `;
    
    document.getElementById('invoiceConfirmationDetails').innerHTML = detailsHtml;
    
    // Show confirmation modal
    const confirmModal = new bootstrap.Modal(document.getElementById('confirmInvoiceModal'));
    confirmModal.show();
}

function submitCreateInvoice() {
    // Prevent double submission
    const submitButton = document.querySelector('#confirmInvoiceModal button[onclick="submitCreateInvoice()"]');
    if (submitButton.disabled) {
        return; // Already submitting
    }
    
    // Disable the submit button to prevent double submission
    submitButton.disabled = true;
    submitButton.innerHTML = '<i class="bi bi-hourglass-split mr-1"></i>Creating...';
    
    // Submit the form
    document.getElementById('createInvoiceForm').submit();
}

</script>

<style>
/* Ensure navbar stability - prevent zoom issues */
.navbar,
.navbar-brand,
.navbar-nav,
.navbar-nav .nav-link {
    transform: none !important;
    scale: 1 !important;
    zoom: 1 !important;
    font-size: inherit !important;
    -webkit-transform: none !important;
    -moz-transform: none !important;
    -ms-transform: none !important;
    -o-transform: none !important;
}

.navbar-brand {
    font-size: 1.5rem !important;
    line-height: 1.2 !important;
    transform: none !important;
    scale: 1 !important;
    zoom: 1 !important;
}

/* Ensure sidebar links behave consistently */
.sidebar .nav-link {
    transition: all 0.3s ease !important;
    cursor: pointer !important;
    pointer-events: auto !important;
    position: relative !important;
    z-index: 10 !important;
    display: block !important;
    text-decoration: none !important;
}

.sidebar .nav-link:hover {
    color: var(--primary-color) !important;
    background-color: rgba(13, 110, 253, 0.1) !important;
    transform: translateX(5px) !important;
}

.sidebar .nav-link.active {
    color: var(--primary-color) !important;
    background-color: rgba(13, 110, 253, 0.15) !important;
    font-weight: 600 !important;
    border-left: 3px solid var(--primary-color) !important;
    padding-left: 0.75rem !important;
}

.card-header {
    color: white;
}

/* Enhanced table styling */
.table-hover tbody tr:hover {
    background-color: rgba(0, 123, 255, 0.05);
    transition: all 0.3s ease;
}

.table tbody tr {
    transition: all 0.3s ease;
}

/* Status badges */
.badge {
    font-size: 0.75em;
    padding: 0.5em 0.75em;
}

/* Summary cards */
.card {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

/* Action buttons */
.btn-group .btn {
    transition: all 0.2s ease;
    position: relative;
    overflow: hidden;
}

.btn-group .btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

/* Ripple effect */
.ripple {
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.6);
    transform: scale(0);
    animation: ripple-animation 0.6s linear;
    pointer-events: none;
}

@keyframes ripple-animation {
    to {
        transform: scale(4);
        opacity: 0;
    }
}

/* Row highlighting */
.table-danger {
    background-color: rgba(220, 53, 69, 0.1) !important;
}

.table-success {
    background-color: rgba(25, 135, 84, 0.1) !important;
}

.table-info {
    background-color: rgba(13, 202, 240, 0.1) !important;
}

/* Amount styling */
.h6 {
    font-weight: 600;
}

/* Icon styling */
.bi {
    font-size: 1.1em;
}

/* Enhanced Table Styling */
.table-modern {
    border-radius: 0.75rem;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    width: 100%;
    table-layout: auto;
    max-width: 100%;
}

.table-modern thead th {
    background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    border-bottom: 2px solid #e2e8f0;
    font-weight: 700;
    color: #374151;
    padding: 0.5rem;
    position: relative;
    white-space: nowrap;
}

.table-modern tbody td {
    padding: 0.5rem;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: top;
    word-wrap: break-word;
    word-break: break-word;
}

.table-modern tbody tr {
    transition: all 0.2s ease;
}

/* Alternating row colors */
.table-modern tbody tr:nth-child(odd) {
    background-color: #f8f9fa;
}

.table-modern tbody tr:nth-child(even) {
    background-color: #ffffff;
}

.table-modern tbody tr:hover {
    background: linear-gradient(135deg, rgba(59, 130, 246, 0.1) 0%, rgba(139, 92, 246, 0.1) 100%) !important;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

/* Status Badge Enhancements */
.status-badge {
    position: relative;
    overflow: hidden;
}

.status-badge::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
    animation: shimmer 2s infinite;
}

@keyframes shimmer {
    0% {
        left: -100%;
    }
    100% {
        left: 100%;
    }
}

/* Action Button Enhancements */
.action-btn {
    position: relative;
    overflow: hidden;
}

.action-btn::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    background: rgba(255, 255, 255, 0.3);
    border-radius: 50%;
    transform: translate(-50%, -50%);
    transition: width 0.3s ease, height 0.3s ease;
}

.action-btn:hover::before {
    width: 100%;
    height: 100%;
}

/* Invoice Type Badge */
.invoice-type-badge {
    position: relative;
    overflow: hidden;
}

.invoice-type-badge::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.2) 50%, transparent 70%);
    transform: translateX(-100%);
    transition: transform 0.6s ease;
}

.invoice-type-badge:hover::after {
    transform: translateX(100%);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .display-4 {
        font-size: 2rem;
    }
    
    .btn-group {
        flex-direction: column;
    }
    
    .table-modern thead th,
    .table-modern tbody td {
        padding: 0.25rem;
        font-size: 0.7rem;
    }
    
    .action-btn {
        width: 1.5rem;
        height: 1.5rem;
    }
    
    .table-modern {
        font-size: 0.7rem;
    }
    
    .table-modern thead th {
        padding: 0.25rem;
    }
    
    .table-modern tbody td {
        padding: 0.25rem;
    }
}

@media (max-width: 1024px) {
    .table-modern thead th,
    .table-modern tbody td {
        padding: 0.375rem;
    }
}

@media (max-width: 1200px) {
    .table-modern thead th,
    .table-modern tbody td {
        padding: 0.5rem;
    }
}
</style>

<script>
// Invoices Management JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // Initialize Chart.js for revenue trend
    initializeRevenueChart();
    
    // Initialize bulk selection
    initializeBulkSelection();
    
    // Initialize quick filters
    initializeQuickFilters();
    
    // Initialize tooltips for action buttons
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});

// Revenue Trend Chart
function initializeRevenueChart() {
    const ctx = document.getElementById('revenueChart');
    if (!ctx) return;
    
    // Sample data - in real implementation, this would come from PHP
    const chartData = {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
        datasets: [{
            label: 'Revenue (₱)',
            data: [<?php echo $currentMonthRevenue; ?>, 15000, 18000, 22000, 19000, 25000],
            borderColor: '#007bff',
            backgroundColor: 'rgba(0, 123, 255, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4
        }]
    };
    
    new Chart(ctx, {
        type: 'line',
        data: chartData,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₱' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
}

// Quick Filter Functions
function setQuickFilter(filterType) {
    const form = document.getElementById('filterForm');
    const dateFrom = form.querySelector('input[name="date_from"]');
    const dateTo = form.querySelector('input[name="date_to"]');
    const status = form.querySelector('select[name="status"]');
    
    const today = new Date();
    const thirtyDaysAgo = new Date(today.getTime() - (30 * 24 * 60 * 60 * 1000));
    
    switch(filterType) {
        case 'this_month':
            dateFrom.value = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().split('T')[0];
            dateTo.value = today.toISOString().split('T')[0];
            break;
        case 'last_30_days':
            dateFrom.value = thirtyDaysAgo.toISOString().split('T')[0];
            dateTo.value = today.toISOString().split('T')[0];
            break;
        case 'overdue_only':
            status.value = 'unpaid';
            // Add additional logic for overdue filtering
            break;
        case 'unpaid_only':
            status.value = 'unpaid';
            break;
    }
    
    form.submit();
}


// Export functionality
function exportInvoices() {
    const form = document.getElementById('filterForm');
    const exportForm = document.createElement('form');
    exportForm.method = 'POST';
    exportForm.action = 'export_invoices.php';
    
    // Copy all form data
    const formData = new FormData(form);
    for (let [key, value] of formData.entries()) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = value;
        exportForm.appendChild(input);
    }
    
    document.body.appendChild(exportForm);
    exportForm.submit();
}

function exportSelectedInvoices(invoiceIds) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'export_invoices.php';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'export_selected';
    form.appendChild(actionInput);
    
    invoiceIds.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'invoice_ids[]';
        input.value = id;
        form.appendChild(input);
    });
    
    document.body.appendChild(form);
    form.submit();
}




function sendReminder(invoiceId) {
    if (confirm('Send payment reminder for this invoice?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'invoices.php';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'send_reminder';
        form.appendChild(actionInput);
        
        const invoiceInput = document.createElement('input');
        invoiceInput.type = 'hidden';
        invoiceInput.name = 'invoice_id';
        invoiceInput.value = invoiceId;
        form.appendChild(invoiceInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

// Quick Filters
function setQuickFilter(filter) {
    const form = document.getElementById('filterForm');
    
    switch(filter) {
        case 'this_month':
            const now = new Date();
            const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);
            const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0);
            
            form.querySelector('input[name="date_from"]').value = firstDay.toISOString().split('T')[0];
            form.querySelector('input[name="date_to"]').value = lastDay.toISOString().split('T')[0];
            break;
        case 'last_30_days':
            const thirtyDaysAgo = new Date();
            thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
            
            form.querySelector('input[name="date_from"]').value = thirtyDaysAgo.toISOString().split('T')[0];
            form.querySelector('input[name="date_to"]').value = new Date().toISOString().split('T')[0];
            break;
        case 'overdue_only':
            form.querySelector('select[name="status"]').value = 'unpaid';
            // Add overdue filter logic here
            break;
        case 'unpaid_only':
            form.querySelector('select[name="status"]').value = 'unpaid';
            break;
    }
    
    form.submit();
}

// Initialize bulk selection
function initializeBulkSelection() {
    const selectAllCheckbox = document.getElementById('selectAll');
    const invoiceCheckboxes = document.querySelectorAll('input[name="invoice_ids[]"]');
    
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            invoiceCheckboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
            });
        });
    }
    
    invoiceCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const checkedCount = document.querySelectorAll('input[name="invoice_ids[]"]:checked').length;
            const totalCount = invoiceCheckboxes.length;
            
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = checkedCount === totalCount;
                selectAllCheckbox.indeterminate = checkedCount > 0 && checkedCount < totalCount;
            }
        });
    });
}

// Initialize quick filters
function initializeQuickFilters() {
    // Add click handlers for quick filter buttons
    document.querySelectorAll('[onclick^="setQuickFilter"]').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const filterType = this.getAttribute('onclick').match(/'([^']+)'/)[1];
            setQuickFilter(filterType);
        });
    });
}

// Table functionality
function initializeTableEnhancements() {
    // Add sorting functionality
    const headers = document.querySelectorAll('th[data-sort]');
    headers.forEach(header => {
        header.style.cursor = 'pointer';
        header.addEventListener('click', function() {
            const sortBy = this.getAttribute('data-sort');
            const currentSort = new URLSearchParams(window.location.search).get('sort');
            const currentOrder = new URLSearchParams(window.location.search).get('order');
            
            let newOrder = 'asc';
            if (currentSort === sortBy && currentOrder === 'asc') {
                newOrder = 'desc';
            }
            
            const url = new URL(window.location);
            url.searchParams.set('sort', sortBy);
            url.searchParams.set('order', newOrder);
            window.location.href = url.toString();
        });
    });
}

// Initialize table enhancements
initializeTableEnhancements();

// Ensure navbar stability on invoice page
document.addEventListener('DOMContentLoaded', function() {
    // Force navbar stability
    function stabilizeNavbar() {
        const navbar = document.querySelector('.navbar');
        const navbarBrand = document.querySelector('.navbar-brand');
        
        if (navbar) {
            navbar.style.transform = 'none';
            navbar.style.scale = '1';
            navbar.style.zoom = '1';
        }
        
        if (navbarBrand) {
            navbarBrand.style.fontSize = '1.5rem';
            navbarBrand.style.transform = 'none';
            navbarBrand.style.scale = '1';
            navbarBrand.style.zoom = '1';
        }
    }
    
    // Stabilize on page load
    stabilizeNavbar();
    
    // Stabilize on any click (including sidebar clicks)
    document.addEventListener('click', function(e) {
        // Only stabilize if it's not a sidebar link click
        if (!e.target.closest('.sidebar .nav-link')) {
            stabilizeNavbar();
        }
    });
    
    // Stabilize on window resize
    window.addEventListener('resize', stabilizeNavbar);
    
    // Stabilize periodically to prevent any drift
    setInterval(stabilizeNavbar, 1000);
    
    // Ensure sidebar links work properly
    const sidebarLinks = document.querySelectorAll('.sidebar .nav-link');
    sidebarLinks.forEach(link => {
        // Ensure clickable styles
        link.style.setProperty('pointer-events', 'auto', 'important');
        link.style.setProperty('cursor', 'pointer', 'important');
        link.style.setProperty('position', 'relative', 'important');
        link.style.setProperty('z-index', '10', 'important');
        link.style.setProperty('display', 'block', 'important');
        link.style.setProperty('text-decoration', 'none', 'important');
        
        // Add click handler to ensure navigation works
        link.addEventListener('click', function(e) {
            const href = this.getAttribute('href');
            if (href && href !== '#' && !href.startsWith('javascript:')) {
                // Allow normal navigation
                return true;
            } else {
                e.preventDefault();
                return false;
            }
        });
    });
});
</script>

<style>
/* Status Indicators */
.status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
}

/* Table Enhancements */
.table-hover tbody tr:hover {
    background-color: rgba(0, 123, 255, 0.05);
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
}

/* Card Enhancements */
.card {
    transition: box-shadow 0.15s ease-in-out;
}

.card:hover {
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
}

/* Button Enhancements */
.btn-group .btn {
    border-radius: 0.375rem;
}

.btn-group .btn:first-child {
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

.btn-group .btn:last-child {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
}

/* Progress Bar */
.progress {
    height: 6px;
    border-radius: 3px;
}

.progress-bar {
    border-radius: 3px;
}

/* Badge Enhancements */
.badge {
    font-size: 0.75em;
    padding: 0.375rem 0.5rem;
}

/* Dropdown Menu */
.dropdown-menu {
    border: none;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
}

.dropdown-item {
    padding: 0.5rem 1rem;
    transition: background-color 0.15s ease-in-out;
}

.dropdown-item:hover {
    background-color: rgba(0, 123, 255, 0.1);
}

/* Modal Enhancements */
.modal-content {
    border: none;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
}

/* Form Enhancements */
.form-control:focus,
.form-select:focus {
    border-color: #86b7fe;
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
}

/* Responsive Enhancements */
@media (max-width: 768px) {
    .btn-group {
        flex-direction: column;
    }
    
    .btn-group .btn {
        border-radius: 0.375rem !important;
        margin-bottom: 0.25rem;
    }
    
    .table-responsive {
        font-size: 0.875rem;
    }
}

/* Card hover effects */
.card-hover {
    transition: all 0.3s ease;
}

.card-hover:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
}

/* Modal enhancements */
.modal-content {
    border-radius: 1rem;
    border: none;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
}

.modal-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 1rem 1rem 0 0;
    border-bottom: none;
    padding: 1.5rem;
}

.modal-title {
    font-size: 1.25rem;
    font-weight: 600;
}

/* Button hover effects */
.btn-hover:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

/* Status badges */
.status-active {
    background-color: #10b981;
    color: white;
}

.status-overdue {
    background-color: #ef4444;
    color: white;
}

.status-paid {
    background-color: #059669;
    color: white;
}

.status-pending {
    background-color: #f59e0b;
    color: white;
}

/* Table enhancements */
.table-modern {
    border-radius: 0.75rem;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}

.table-modern thead th {
    background-color: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    font-weight: 600;
    color: #374151;
    padding: 1rem;
}

.table-modern tbody td {
    padding: 1rem;
    border-bottom: 1px solid #f1f5f9;
}

.table-modern tbody tr:hover {
    background-color: #f8fafc;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
    
    .page-actions {
        width: 100%;
        flex-direction: column;
    }
    
    .page-actions .btn {
        width: 100%;
        justify-content: center;
    }
}
</style>

<script>
// Filter Toggle Functionality
function toggleFilters() {
    const filterContent = document.getElementById('filterContent');
    const toggleIcon = document.getElementById('filterToggleIcon');
    const toggleText = document.getElementById('filterToggleText');
    
    if (filterContent.classList.contains('hidden')) {
        // Show filters
        filterContent.classList.remove('hidden');
        toggleIcon.classList.remove('rotate-0');
        toggleIcon.classList.add('rotate-180');
        toggleText.textContent = 'Hide Filters';
    } else {
        // Hide filters
        filterContent.classList.add('hidden');
        toggleIcon.classList.remove('rotate-180');
        toggleIcon.classList.add('rotate-0');
        toggleText.textContent = 'Show Filters';
    }
}

// Quick filter functions (existing)
function setQuickFilter(filterType) {
    const form = document.getElementById('filterForm');
    const searchInput = form.querySelector('input[name="search"]');
    const statusSelect = form.querySelector('select[name="status"]');
    const dateFromInput = form.querySelector('input[name="date_from"]');
    const dateToInput = form.querySelector('input[name="date_to"]');
    
    // Clear existing filters
    searchInput.value = '';
    statusSelect.value = '';
    dateFromInput.value = '';
    dateToInput.value = '';
    
    const today = new Date();
    const currentMonth = today.getMonth();
    const currentYear = today.getFullYear();
    
    switch(filterType) {
        case 'this_month':
            const firstDay = new Date(currentYear, currentMonth, 1);
            const lastDay = new Date(currentYear, currentMonth + 1, 0);
            dateFromInput.value = firstDay.toISOString().split('T')[0];
            dateToInput.value = lastDay.toISOString().split('T')[0];
            break;
        case 'last_30_days':
            const thirtyDaysAgo = new Date(today);
            thirtyDaysAgo.setDate(today.getDate() - 30);
            dateFromInput.value = thirtyDaysAgo.toISOString().split('T')[0];
            dateToInput.value = today.toISOString().split('T')[0];
            break;
        case 'overdue_only':
            statusSelect.value = 'unpaid';
            const overdueDate = new Date(today);
            overdueDate.setDate(today.getDate() - 1);
            dateToInput.value = overdueDate.toISOString().split('T')[0];
            break;
        case 'unpaid_only':
            statusSelect.value = 'unpaid';
            break;
    }
    
    // Show filters when applying quick filter
    if (filterContent.classList.contains('hidden')) {
        toggleFilters();
    }
    
    // Submit the form
    form.submit();
}

// Initialize toggle state on page load
document.addEventListener('DOMContentLoaded', function() {
    const filterContent = document.getElementById('filterContent');
    const toggleIcon = document.getElementById('filterToggleIcon');
    const toggleText = document.getElementById('filterToggleText');
    
    // Check if there are any active filters
    const hasActiveFilters = <?php echo (!empty($search) || !empty($status) || !empty($dateFrom) || !empty($dateTo) || !empty($amountMin) || !empty($amountMax) || !empty($propertyId)) ? 'true' : 'false'; ?>;
    
    if (hasActiveFilters) {
        // Show filters if there are active filters
        filterContent.classList.remove('hidden');
        toggleIcon.classList.add('rotate-180');
        toggleText.textContent = 'Hide Filters';
    }
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
