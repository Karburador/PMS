<?php
/**
 * eLease - Payments Management
 * Modern admin page for managing tenant payments with CASH, ONLINE, and CHECK support
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Payments Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_payment':
                $invoiceId = $_POST['invoice_id'] ?? 0;
                $amount = $_POST['amount'] ?? 0;
                $paymentMethod = $_POST['payment_method'] ?? '';
                $orNumber = trim($_POST['or_number'] ?? '');
                $paymentDate = $_POST['payment_date'] ?? '';
                $checkNumber = trim($_POST['check_number'] ?? '');
                $bankName = trim($_POST['bank_name'] ?? '');
                $onlineProvider = trim($_POST['online_provider'] ?? '');
                $notes = trim($_POST['notes'] ?? '');
                
                // Validate required fields
                if (empty($invoiceId) || $amount <= 0 || empty($paymentMethod) || empty($paymentDate) || empty($orNumber)) {
                    setFlashMessage('error', 'Invoice, amount, payment method, payment date, and OR# are required.');
                } elseif (!in_array($paymentMethod, ['cash', 'online', 'check'])) {
                    setFlashMessage('error', 'Invalid payment method selected.');
                } elseif ($paymentMethod === 'online' && empty($onlineProvider)) {
                    setFlashMessage('error', 'Online provider is required for online payments.');
                } elseif ($paymentMethod === 'check' && (empty($checkNumber) || empty($bankName))) {
                    setFlashMessage('error', 'Check number and bank name are required for check payments.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $db->beginTransaction();
                        
                        // Get invoice details
                        $stmt = $db->prepare("
                            SELECT i.*, l.tenant_id, usr.name as tenant_name, u.unit_code
                            FROM invoices i
                            JOIN leases l ON i.lease_id = l.id
                            JOIN tenants t ON l.tenant_id = t.id
                            JOIN users usr ON t.user_id = usr.id
                            JOIN units u ON l.unit_id = u.id
                            WHERE i.id = ?
                        ");
                        $stmt->execute([$invoiceId]);
                        $invoice = $stmt->fetch();
                        
                        if (!$invoice) {
                            throw new Exception('Invoice not found.');
                        }
                        
                        // Generate reference number if not provided
                        if (empty($referenceNo)) {
                            $timestamp = date('YmdHis');
                            $random = strtoupper(substr(md5(uniqid()), 0, 4));
                            $referenceNo = strtoupper($paymentMethod) . '-' . $timestamp . '-' . $random;
                        }
                        
                        // Method-specific validation
                        if ($paymentMethod === 'check' && empty($checkNumber)) {
                            throw new Exception('Check number is required for check payments.');
                        }
                        
                        if ($paymentMethod === 'online' && empty($onlineProvider)) {
                            throw new Exception('Online payment provider is required for online payments.');
                        }
                        
                        // Create payment record
                        $stmt = $db->prepare("
                            INSERT INTO payments (invoice_id, lease_id, amount, method, payment_method, or_number, gcash_reference, check_number, bank_name, paid_at, created_at, notes)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)
                        ");
                        
                        $gcashReference = ($paymentMethod === 'online') ? $onlineProvider : null;
                        $methodDetails = $paymentMethod;
                        if ($paymentMethod === 'check') {
                            $methodDetails = "Check #{$checkNumber}" . ($bankName ? " ({$bankName})" : '');
                        } elseif ($paymentMethod === 'online') {
                            $methodDetails = "Online ({$onlineProvider})";
                        }
                        
                        $stmt->execute([
                            $invoiceId,
                            $invoice['lease_id'],
                            $amount,
                            $paymentMethod,
                            $methodDetails,
                            $orNumber,
                            $gcashReference,
                            $checkNumber,
                            $bankName,
                            $paymentDate . ' ' . date('H:i:s'), // Add current time to payment date
                            $notes
                        ]);
                        
                        $paymentId = $db->getConnection()->lastInsertId();
                        
                        // Update invoice balance
                        $stmt = $db->prepare("
                            UPDATE invoices 
                            SET total_paid = COALESCE(total_paid, 0) + ?,
                                balance_due = GREATEST(COALESCE(balance_due, total_due) - ?, 0),
                                status = CASE 
                                    WHEN GREATEST(COALESCE(balance_due, total_due) - ?, 0) <= 0 THEN 'paid'
                                    WHEN COALESCE(total_paid, 0) + ? > 0 THEN 'partial'
                                    ELSE 'unpaid'
                                END
                            WHERE id = ?
                        ");
                        $stmt->execute([$amount, $amount, $amount, $amount, $invoiceId]);
                        
                        // Create ledger entry
                        createLedgerEntry(
                            $invoice['lease_id'], 
                            'credit', 
                            'payment', 
                            "Payment received - {$methodDetails}",
                            $amount, 
                            $invoiceId, 
                            'invoice', 
                            $paymentDate
                        );
                        
                        // Update transient billing status if this is a transient invoice
                        if ($invoice['invoice_type'] === 'transient') {
                            $db->query("
                                UPDATE transient_billing 
                                SET status = 'paid', 
                                    paid_at = NOW(),
                                    updated_at = NOW()
                                WHERE tenant_id = (
                                    SELECT tenant_id FROM leases WHERE id = ?
                                ) AND status = 'pending'
                            ", [$invoice['lease_id']]);
                        }
                        
                        // Notify tenant
                        notifyUser(
                            $invoice['tenant_id'],
                            "Payment Received",
                            "Your payment of " . formatCurrency($amount) . " has been recorded for invoice {$invoice['invoice_no']}.",
                            true
                        );
                        
                        $db->commit();
                        
                        logAction($_SESSION['user_id'], 'create', 'payments', $paymentId, "Recorded {$paymentMethod} payment");
                        setFlashMessage('success', "Payment recorded successfully!");
                        
                        header('Location: payments.php');
                        exit;
                        
                    } catch (Exception $e) {
                        if ($db->inTransaction()) {
                            $db->rollback();
                        }
                        setFlashMessage('error', 'Failed to record payment: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'generate_receipt':
                $paymentId = intval($_POST['payment_id'] ?? 0);
                
                if ($paymentId <= 0) {
                    echo json_encode(['success' => false, 'error' => 'Invalid payment ID']);
                    exit;
                }
                
                try {
                    $result = generateAcknowledgementReceipt($paymentId);
                    
                    if ($result['success']) {
                        echo json_encode([
                            'success' => true,
                            'receipt_id' => $result['receipt_id'],
                            'receipt_number' => $result['receipt_number']
                        ]);
                    } else {
                        echo json_encode([
                            'success' => false,
                            'error' => $result['error']
                        ]);
                    }
                } catch (Exception $e) {
                    echo json_encode([
                        'success' => false,
                        'error' => $e->getMessage()
                    ]);
                }
                exit;
        }
    }
}

// Get payments data
try {
    $db = Database::getInstance();
    
    // Get filter parameters
    $search = $_GET['search'] ?? '';
    $method = $_GET['method'] ?? '';
    $period = $_GET['period'] ?? '';
    $invoiceId = $_GET['invoice_id'] ?? '';
    
    // Build query
    $whereConditions = [];
    $params = [];
    
    if (!empty($search)) {
        $whereConditions[] = "(usr.name LIKE ? OR u.unit_code LIKE ?)";
        $searchTerm = "%{$search}%";
        $params = array_merge($params, [$searchTerm, $searchTerm]);
    }
    
    if (!empty($method)) {
        $whereConditions[] = "p.method = ?";
        $params[] = $method;
    }
    
    if (!empty($period)) {
        switch ($period) {
            case 'today':
                $whereConditions[] = "DATE(p.paid_at) = CURDATE()";
                break;
            case 'week':
                $whereConditions[] = "p.paid_at >= DATE_SUB(NOW(), INTERVAL 1 WEEK)";
                break;
            case 'month':
                $whereConditions[] = "p.paid_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
                break;
        }
    }
    
    if (!empty($invoiceId)) {
        $whereConditions[] = "p.invoice_id = ?";
        $params[] = $invoiceId;
    }
    
    $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
    
    $payments = $db->fetchAll("
        SELECT p.*, i.invoice_no, i.invoice_type, usr.name as tenant_name, u.unit_code,
               l.id as lease_id, l.status as lease_status, p.check_number, p.bank_name
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        {$whereClause}
        ORDER BY p.paid_at DESC
        LIMIT 100
    ", $params);
    
    // Get invoices for dropdown
    $invoices = $db->fetchAll("
        SELECT i.id, i.invoice_no, i.invoice_type, i.total_due, i.balance_due,
               usr.name as tenant_name, u.unit_code
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        WHERE i.status IN ('unpaid', 'partial')
        ORDER BY i.due_date ASC
    ");
    
    // Get statistics
    $stats = $db->fetch("
        SELECT 
            COUNT(*) as total_payments,
            COUNT(CASE WHEN DATE(paid_at) = CURDATE() THEN 1 END) as today_count,
            COUNT(CASE WHEN method = 'cash' THEN 1 END) as cash_count,
            COUNT(CASE WHEN method = 'online' THEN 1 END) as online_count,
            COUNT(CASE WHEN method = 'check' THEN 1 END) as check_count
        FROM payments
        WHERE paid_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    
    // Get active tenants count
    $activeTenants = $db->fetch("
        SELECT COUNT(DISTINCT t.id) as active_tenants
        FROM tenants t
        JOIN leases l ON t.id = l.tenant_id
        WHERE l.status = 'active'
    ");
    
    $stats['active_tenants'] = $activeTenants['active_tenants'];
    
} catch (Exception $e) {
    $payments = [];
    $invoices = [];
    $stats = ['total_payments' => 0, 'today_count' => 0, 'cash_count' => 0, 'online_count' => 0, 'check_count' => 0, 'active_tenants' => 0];
    setFlashMessage('error', 'Failed to load payments data: ' . $e->getMessage());
}

include __DIR__ . '/../views/header.php';
?>

<!-- Page Header -->
<div class="bg-white border-b border-gray-200 px-4 py-3">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-900 flex items-center">
                <i class="bi bi-credit-card-2-back mr-2 text-primary-600"></i>
                Payments Management
            </h1>
            <p class="mt-1 text-xs text-gray-600">Record and track tenant payments with multiple payment methods</p>
        </div>
        <div class="mt-2 sm:mt-0">
            <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="openRecordPaymentModal()">
                <i class="bi bi-plus-circle mr-1"></i>
                Record Payment
            </button>
        </div>
    </div>
</div>

<!-- Flash Messages -->
<div class="px-4 py-2">
    <?php displayFlashMessage(); ?>
</div>

    <!-- Statistics Cards -->
    <div class="px-4 pb-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            <!-- Total Payments -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Payments (30 days)</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo number_format($stats['total_payments']); ?></p>
                        <p class="text-xs text-gray-500 mt-1">All payment records</p>
                    </div>
                    <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-credit-card text-blue-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Active Tenants -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Active Tenants</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $stats['active_tenants'] ?? 0; ?></p>
                        <p class="text-xs text-gray-500 mt-1">Currently renting</p>
                    </div>
                    <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-people text-green-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Today's Payments Count -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Today's Payments</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $stats['today_count'] ?? 0; ?></p>
                        <p class="text-xs text-gray-500 mt-1">Payments received today</p>
                    </div>
                    <div class="w-10 h-10 bg-cyan-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-calendar-day text-cyan-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Payment Methods Count -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Payment Methods</p>
                        <div class="text-xs text-gray-500 mt-1 space-y-1">
                            <div class="flex justify-between">
                                <span>Cash:</span>
                                <span class="text-green-600 font-medium"><?php echo $stats['cash_count'] ?? 0; ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span>Online:</span>
                                <span class="text-blue-600 font-medium"><?php echo $stats['online_count'] ?? 0; ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span>Check:</span>
                                <span class="text-yellow-600 font-medium"><?php echo $stats['check_count'] ?? 0; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-pie-chart text-yellow-600 text-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Search and Filters -->
    <div class="px-4 pb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-4">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-funnel mr-2 text-primary-600"></i>
                    Search & Filters
                </h3>
                <button type="button" class="text-xs text-primary-600 hover:text-primary-800 font-medium" onclick="toggleFilters()">
                    <i class="bi bi-chevron-down mr-1" id="filter-icon"></i>
                    <span id="filter-text">Show Filters</span>
                </button>
            </div>
            
            <div id="filter-content" class="hidden">
                <form method="GET" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                        <div>
                            <label for="search" class="block text-xs font-medium text-gray-700 mb-1">Search</label>
                            <input type="text" 
                                   class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm placeholder-gray-400 focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                   id="search" name="search" 
                                   placeholder="Search tenants, units, or reference numbers..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        
                        <div>
                            <label for="method" class="block text-xs font-medium text-gray-700 mb-1">Payment Method</label>
                            <select class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                    id="method" name="method">
                                <option value="">All Methods</option>
                                <option value="cash" <?php echo $method === 'cash' ? 'selected' : ''; ?>>Cash</option>
                                <option value="online" <?php echo $method === 'online' ? 'selected' : ''; ?>>Online</option>
                                <option value="check" <?php echo $method === 'check' ? 'selected' : ''; ?>>Check</option>
                            </select>
                        </div>
                        
                        <div>
                            <label for="period" class="block text-xs font-medium text-gray-700 mb-1">Period</label>
                            <select class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                    id="period" name="period">
                                <option value="">All Time</option>
                                <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
                                <option value="week" <?php echo $period === 'week' ? 'selected' : ''; ?>>This Week</option>
                                <option value="month" <?php echo $period === 'month' ? 'selected' : ''; ?>>This Month</option>
                            </select>
                        </div>
                        
                        <div>
                            <label for="invoice_id" class="block text-xs font-medium text-gray-700 mb-1">Invoice</label>
                            <select class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                    id="invoice_id" name="invoice_id">
                                <option value="">All Invoices</option>
                                <?php foreach ($invoices as $invoice): ?>
                                    <option value="<?php echo $invoice['id']; ?>" <?php echo $invoiceId == $invoice['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($invoice['invoice_no']); ?> - <?php echo htmlspecialchars($invoice['tenant_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="flex items-end space-x-2">
                            <button type="submit" class="inline-flex items-center px-3 py-2 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-search mr-1"></i>Search
                            </button>
                            <a href="payments.php" class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-x-circle mr-1"></i>Clear
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Payments List -->
    <div class="px-4 pb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-credit-card mr-2 text-blue-600"></i>
                    Payments List
                </h3>
                <div>
                    <span class="text-xs text-gray-500">
                        Showing <?php echo count($payments); ?> payment(s)
                    </span>
                </div>
            </div>
            <div class="p-4">
                <?php if (empty($payments)): ?>
                    <div class="text-center py-8">
                        <i class="bi bi-credit-card text-gray-400 text-4xl mb-3"></i>
                        <h3 class="text-sm font-medium text-gray-900 mb-1">No Payments Found</h3>
                        <p class="text-xs text-gray-500 mb-4">Start recording payments for your invoices.</p>
                        <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="openRecordPaymentModal()">
                            <i class="bi bi-plus-circle mr-1"></i>Record First Payment
                        </button>
                    </div>
                <?php else: ?>
                        <div class="overflow-x-auto">
                        <table class="w-full table-modern" style="min-width: 100%;">
                            <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                                <tr>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-person text-gray-500 text-xs"></i>
                                            <span class="text-xs">Tenant</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-door-open text-gray-500 text-xs"></i>
                                            <span class="text-xs">Unit</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-hash text-gray-500 text-xs"></i>
                                            <span class="text-xs">Invoice #</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                            <span class="text-xs">Amount</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                            <span class="text-xs">Payment Method</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                            <span class="text-xs">Payment Date</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-gear text-gray-500 text-xs"></i>
                                            <span class="text-xs">Actions</span>
                                        </div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-100">
                                <?php foreach ($payments as $payment): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="flex items-center">
                                                <div class="flex-shrink-0 h-6 w-6">
                                                    <div class="h-6 w-6 rounded-full bg-primary-600 flex items-center justify-center">
                                                        <span class="text-sm font-medium text-white">
                                                            <?php echo strtoupper(substr($payment['tenant_name'], 0, 1)); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="ml-2">
                                                    <div class="text-sm font-medium text-gray-900 truncate"><?php echo htmlspecialchars($payment['tenant_name']); ?></div>
                                                    <div class="text-xs text-gray-500"><?php echo ucfirst($payment['lease_status']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <span class="inline-flex items-center px-2 py-1 rounded text-sm font-medium bg-blue-100 text-blue-800">
                                                <?php echo htmlspecialchars($payment['unit_code']); ?>
                                            </span>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm font-medium text-gray-900 truncate"><?php echo htmlspecialchars($payment['invoice_no']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo ucfirst(str_replace('_', ' ', $payment['invoice_type'])); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-right">
                                            <span class="text-sm font-semibold text-green-600"><?php echo formatCurrency($payment['amount']); ?></span>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <?php
                                            // Use method column as primary, fallback to payment_method
                                            $paymentMethod = $payment['method'] ?? $payment['payment_method'] ?? 'unknown';
                                            
                                            // Debug: Show what we're getting
                                            // echo "<!-- Debug: method='" . ($payment['method'] ?? 'NULL') . "', payment_method='" . ($payment['payment_method'] ?? 'NULL') . "', final='" . $paymentMethod . "' -->";
                                            $methodClasses = '';
                                            $methodIcon = '';
                                            $methodText = '';
                                            
                                            switch (strtolower($paymentMethod)) {
                                                case 'cash':
                                                    $methodClasses = 'bg-green-100 text-green-800';
                                                    $methodIcon = 'bi-credit-card';
                                                    $methodText = 'Cash';
                                                    break;
                                                case 'online':
                                                case 'online_payment':
                                                case 'gcash_qr':
                                                case 'bank_transfer':
                                                case 'gcash':
                                                case 'maya':
                                                case 'bdo_online':
                                                case 'bpi_online':
                                                case 'metrobank_online':
                                                    $methodClasses = 'bg-blue-100 text-blue-800';
                                                    $methodIcon = 'bi-phone';
                                                    $methodText = 'Online';
                                                    break;
                                                case 'check':
                                                    $methodClasses = 'bg-yellow-100 text-yellow-800';
                                                    $methodIcon = 'bi-check-square';
                                                    $methodText = 'Check';
                                                    break;
                                                default:
                                                    $methodClasses = 'bg-gray-100 text-gray-800';
                                                    $methodIcon = 'bi-question-circle';
                                                    $methodText = ucfirst(str_replace('_', ' ', $paymentMethod));
                                                    break;
                                            }
                                            ?>
                                            <div class="flex flex-col items-center">
                                                <span class="inline-flex items-center px-2 py-1 rounded text-sm font-medium <?php echo $methodClasses; ?>">
                                                    <i class="<?php echo $methodIcon; ?> mr-1"></i>
                                                    <?php echo $methodText; ?>
                                                </span>
                                                <?php if ($paymentMethod === 'check' && (!empty($payment['check_number']) || !empty($payment['bank_name']))): ?>
                                                    <div class="text-xs text-gray-500 mt-1">
                                                        <?php if (!empty($payment['check_number'])): ?>
                                                            #<?php echo htmlspecialchars($payment['check_number']); ?>
                                                        <?php endif; ?>
                                                        <?php if (!empty($payment['bank_name'])): ?>
                                                            (<?php echo htmlspecialchars($payment['bank_name']); ?>)
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm text-gray-900"><?php echo formatDate($payment['paid_at']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo date('H:i', strtotime($payment['paid_at'])); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="flex flex-col space-y-1 items-center">
                                                <!-- First Row: View Details -->
                                                <div class="flex items-center space-x-1">
                                                    <!-- View Details -->
                                                    <button type="button" 
                                                            onclick="viewPayment(<?php echo $payment['id']; ?>)"
                                                            class="action-btn inline-flex items-center justify-center w-6 h-6 text-blue-600 bg-blue-50 border border-blue-200 rounded hover:bg-blue-100 hover:text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            title="View Details">
                                                        <i class="bi bi-eye text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                </div>
                                                
                                                <!-- Second Row: Print Receipt and Payment History -->
                                                <div class="flex items-center space-x-1">
                                                    <!-- Print Receipt -->
                                                    <button type="button" 
                                                            onclick="printReceipt(<?php echo $payment['id']; ?>)"
                                                            class="action-btn inline-flex items-center justify-center w-6 h-6 text-gray-600 bg-gray-50 border border-gray-200 rounded hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            title="Print Receipt">
                                                        <i class="bi bi-printer text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                    
                                                    <!-- Payment History -->
                                                    <button type="button" 
                                                            onclick="viewPaymentHistory(<?php echo $payment['id']; ?>)"
                                                            class="action-btn inline-flex items-center justify-center w-6 h-6 text-purple-600 bg-purple-50 border border-purple-200 rounded hover:bg-purple-100 hover:text-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            title="Payment History">
                                                        <i class="bi bi-clock-history text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<!-- Record Payment Modal -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <form method="POST" id="recordPaymentForm">
                <input type="hidden" name="action" value="add_payment">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-white">Record Payment</h3>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                
                <!-- Modal Body -->
                <div class="p-4">
                    <!-- Invoice and Amount Section -->
                    <div class="mb-4">
                        <h4 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="bi bi-receipt mr-2 text-primary-600"></i>
                            Payment Details
                        </h4>
                        
                        <!-- Invoice Selection -->
                        <div class="mb-4">
                            <label for="invoice_id" class="block text-xs font-medium text-gray-700 mb-1">Invoice *</label>
                            <div class="relative">
                                <select class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                        id="invoice_id" name="invoice_id" required onchange="handleInvoiceChange(this)">
                                    <option value="">Select an invoice...</option>
                                    <?php 
                                    echo "<!-- Debug: " . count($invoices) . " invoices loaded -->";
                                    if (empty($invoices)): 
                                    ?>
                                        <option value="" disabled>No unpaid invoices available</option>
                                    <?php else: ?>
                                        <?php foreach ($invoices as $invoice): ?>
                                            <option value="<?php echo $invoice['id']; ?>" 
                                                    data-amount="<?php echo $invoice['balance_due']; ?>"
                                                    data-tenant="<?php echo htmlspecialchars($invoice['tenant_name']); ?>"
                                                    data-unit="<?php echo htmlspecialchars($invoice['unit_code']); ?>">
                                                <?php echo htmlspecialchars($invoice['invoice_no']); ?> - 
                                                <?php echo htmlspecialchars($invoice['tenant_name']); ?> - 
                                                <?php echo htmlspecialchars($invoice['unit_code']); ?>
                                                (₱<?php echo number_format($invoice['balance_due'], 2); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Amount Input -->
                        <div class="mb-4">
                            <div class="flex items-center justify-between mb-1">
                                <label for="amount" class="block text-xs font-medium text-gray-700">Amount (₱) *</label>
                                <button type="button" 
                                        id="reset-amount-btn" 
                                        class="hidden text-xs text-primary-600 hover:text-primary-800 font-medium flex items-center"
                                        onclick="resetToInvoiceAmount()">
                                    <i class="bi bi-arrow-clockwise mr-1"></i>
                                    Reset
                                </button>
                            </div>
                            <div class="relative">
                                <input type="number" 
                                       class="block w-full px-3 pr-12 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                       id="amount" name="amount" 
                                       step="0.01" min="0.01" required
                                       placeholder="0.00"
                                       oninput="handleAmountChange()">
                                <div id="amount-loading" class="absolute right-2 top-1/2 transform -translate-y-1/2 hidden">
                                    <i class="bi bi-arrow-clockwise animate-spin text-primary-500 text-xs"></i>
                                </div>
                                <div id="amount-check" class="absolute right-2 top-1/2 transform -translate-y-1/2 hidden">
                                    <i class="bi bi-check-circle text-green-500 text-xs"></i>
                                </div>
                            </div>
                            <div class="text-xs text-gray-500 mt-1">
                                <i class="bi bi-info-circle mr-1"></i>
                                Amount will auto-populate when invoice is selected
                            </div>
                        </div>
                    </div>
                
                    <!-- Payment Method Selection -->
                    <div class="mb-4">
                        <h4 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="bi bi-credit-card-2-back mr-2 text-purple-600"></i>
                            Payment Method *
                        </h4>
                        
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <!-- Cash Option -->
                            <div class="relative">
                                <input class="hidden" type="radio" name="payment_method" id="cash_method" value="cash" required onchange="handlePaymentMethodChange(this)">
                                <label for="cash_method" class="flex flex-col items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:border-green-400 hover:bg-green-50 transition-all duration-200 group payment-method-card h-24">
                                    <div class="w-8 h-8 bg-gradient-to-br from-green-400 to-green-500 rounded-full flex items-center justify-center mb-1 group-hover:from-green-500 group-hover:to-green-600 transition-all duration-200">
                                        <i class="bi bi-credit-card text-sm text-white"></i>
                                    </div>
                                    <div class="text-center">
                                        <div class="font-semibold text-gray-900 text-xs">Cash</div>
                                        <div class="text-xs text-gray-500">Physical cash</div>
                                    </div>
                                    <div class="absolute top-2 right-2 w-3 h-3 border-2 border-gray-300 rounded-full group-hover:border-green-500 transition-colors duration-200 radio-checkmark"></div>
                                </label>
                            </div>
                            
                            <!-- Online Option -->
                            <div class="relative">
                                <input class="hidden" type="radio" name="payment_method" id="online_method" value="online" required onchange="handlePaymentMethodChange(this)">
                                <label for="online_method" class="flex flex-col items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-all duration-200 group payment-method-card h-24">
                                    <div class="w-8 h-8 bg-gradient-to-br from-blue-400 to-blue-500 rounded-full flex items-center justify-center mb-1 group-hover:from-blue-500 group-hover:to-blue-600 transition-all duration-200">
                                        <i class="bi bi-phone text-sm text-white"></i>
                                    </div>
                                    <div class="text-center">
                                        <div class="font-semibold text-gray-900 text-xs">Online</div>
                                        <div class="text-xs text-gray-500">Digital payment</div>
                                    </div>
                                    <div class="absolute top-2 right-2 w-3 h-3 border-2 border-gray-300 rounded-full group-hover:border-blue-500 transition-colors duration-200 radio-checkmark"></div>
                                </label>
                            </div>
                            
                            <!-- Check Option -->
                            <div class="relative">
                                <input class="hidden" type="radio" name="payment_method" id="check_method" value="check" required onchange="handlePaymentMethodChange(this)">
                                <label for="check_method" class="flex flex-col items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:border-yellow-400 hover:bg-yellow-50 transition-all duration-200 group payment-method-card h-24">
                                    <div class="w-8 h-8 bg-gradient-to-br from-yellow-400 to-yellow-500 rounded-full flex items-center justify-center mb-1 group-hover:from-yellow-500 group-hover:to-yellow-600 transition-all duration-200">
                                        <i class="bi bi-check-square text-sm text-white"></i>
                                    </div>
                                    <div class="text-center">
                                        <div class="font-semibold text-gray-900 text-xs">Check</div>
                                        <div class="text-xs text-gray-500">Bank check</div>
                                    </div>
                                    <div class="absolute top-2 right-2 w-3 h-3 border-2 border-gray-300 rounded-full group-hover:border-yellow-500 transition-colors duration-200 radio-checkmark"></div>
                                </label>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Date Information Section -->
                    <div class="mb-4">
                        <h4 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="bi bi-calendar3 mr-2 text-green-600"></i>
                            Date Information
                        </h4>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="payment_date" class="block text-xs font-medium text-gray-700 mb-1">Payment Date *</label>
                                <div class="relative">
                                    <input type="date" 
                                           class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                           id="payment_date" name="payment_date" 
                                           value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                            
                            <div>
                                <label for="or_number" class="block text-xs font-medium text-gray-700 mb-1">OR# (Official Receipt) *</label>
                                <div class="relative">
                                    <input type="text" 
                                           class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                           id="or_number" name="or_number" 
                                           placeholder="Enter OR number" required>
                                </div>
                            </div>
                        </div>
                        
                    </div>
                
                    <!-- Method-specific fields -->
                    <div id="online_fields" class="method-specific-fields hidden mb-4">
                        <div class="bg-blue-50 rounded-lg p-4 border border-blue-200">
                            <h5 class="text-sm font-semibold text-blue-900 mb-3 flex items-center">
                                <i class="bi bi-phone mr-2"></i>
                                Online Payment Details
                            </h5>
                            <div>
                                <label for="online_provider" class="block text-xs font-medium text-gray-700 mb-1">Online Provider *</label>
                                <div class="relative">
                                    <select class="block w-full px-3 py-2 border border-blue-200 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                            id="online_provider" name="online_provider">
                                        <option value="">Select provider...</option>
                                        <option value="GCash">GCash</option>
                                        <option value="Maya">Maya</option>
                                        <option value="BDO Online">BDO Online</option>
                                        <option value="BPI Online">BPI Online</option>
                                        <option value="Metrobank Online">Metrobank Online</option>
                                        <option value="Others">Others</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div id="check_fields" class="method-specific-fields hidden mb-4">
                        <div class="bg-yellow-50 rounded-lg p-4 border border-yellow-200">
                            <h5 class="text-sm font-semibold text-yellow-900 mb-3 flex items-center">
                                <i class="bi bi-check-square mr-2"></i>
                                Check Payment Details
                            </h5>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label for="check_number" class="block text-xs font-medium text-gray-700 mb-1">Check Number *</label>
                                    <input type="text" 
                                           class="block w-full px-3 py-2 border border-yellow-200 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                           id="check_number" name="check_number" 
                                           placeholder="Enter check number">
                                </div>
                                <div>
                                    <label for="bank_name" class="block text-xs font-medium text-gray-700 mb-1">Bank Name *</label>
                                    <input type="text" 
                                           class="block w-full px-3 py-2 border border-yellow-200 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                           id="bank_name" name="bank_name" 
                                           placeholder="Enter bank name">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Modal Footer -->
                <div class="px-4 py-3 bg-gray-50 border-t border-gray-200 rounded-b-xl">
                    <div class="flex items-center justify-between">
                        <div class="text-xs text-gray-500">
                            <i class="bi bi-info-circle mr-1"></i>
                            All fields marked with * are required
                        </div>
                        <div class="flex space-x-2">
                            <button type="button" 
                                    class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" 
                                    data-bs-dismiss="modal">
                                <i class="bi bi-x-lg mr-1"></i>
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-check-circle mr-1"></i>
                                Record Payment
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Custom styles for payment method selection */
.payment-method-card input[type="radio"]:checked + label {
    border-color: #3b82f6 !important;
    background-color: #eff6ff !important;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.15) !important;
}

.payment-method-card input[type="radio"]:checked + label .payment-icon {
    background-color: #3b82f6 !important;
    color: white !important;
}

.payment-method-card input[type="radio"]:checked + label {
    border-color: #3b82f6 !important;
    background-color: #eff6ff !important;
    box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2) !important;
}

.payment-method-card input[type="radio"]:checked + label .radio-checkmark {
    background-color: #3b82f6 !important;
    border-color: #3b82f6 !important;
}

.payment-method-card input[type="radio"]:checked + label .radio-checkmark::after {
    content: '✓';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    color: white;
    font-size: 8px;
    font-weight: bold;
}

/* Modal animations */
#recordPaymentModal.show #modalContent {
    transform: scale(1) !important;
    opacity: 1 !important;
}

#recordPaymentModal.show {
    opacity: 1 !important;
}

/* Smooth transitions */
* {
    transition: all 0.2s ease-in-out;
}
</style>

<script>
// Modal functions
function openRecordPaymentModal() {
    const modal = new bootstrap.Modal(document.getElementById('recordPaymentModal'));
    modal.show();
}

function closeRecordPaymentModal() {
    const modal = bootstrap.Modal.getInstance(document.getElementById('recordPaymentModal'));
    if (modal) {
        modal.hide();
    }
}

// Optimized payment method change handler
function handlePaymentMethodChange(radioButton) {
    const method = radioButton.value;
    
    // Remove selected styling from all cards
    document.querySelectorAll('.payment-method-card').forEach(card => {
        card.classList.remove('ring-2', 'ring-primary-500', 'border-primary-500', 'bg-primary-50');
        card.classList.add('border-gray-300');
    });
    
    // Add selected styling to current card
    const label = document.querySelector(`label[for="${radioButton.id}"]`);
    if (label) {
        label.classList.add('ring-2', 'ring-primary-500', 'border-primary-500', 'bg-primary-50');
        label.classList.remove('border-gray-300');
    }
    
    // Hide all method-specific fields
    document.querySelectorAll('.method-specific-fields').forEach(field => {
        field.classList.add('hidden');
    });
    
    // Show relevant fields and set required attributes
    if (method === 'online') {
        const onlineFields = document.getElementById('online_fields');
        onlineFields.classList.remove('hidden');
        document.getElementById('online_provider').required = true;
        document.getElementById('check_number').required = false;
        document.getElementById('bank_name').required = false;
    } else if (method === 'check') {
        const checkFields = document.getElementById('check_fields');
        checkFields.classList.remove('hidden');
        document.getElementById('online_provider').required = false;
        document.getElementById('check_number').required = true;
        document.getElementById('bank_name').required = true;
    } else if (method === 'cash') {
        document.getElementById('online_provider').required = false;
        document.getElementById('check_number').required = false;
        document.getElementById('bank_name').required = false;
    }
}


// Optimized invoice change handler
function handleInvoiceChange(selectElement) {
    const amountField = document.getElementById('amount');
    const loadingIcon = document.getElementById('amount-loading');
    const checkIcon = document.getElementById('amount-check');
    
    if (selectElement.value) {
        const selectedOption = selectElement.options[selectElement.selectedIndex];
        const amount = selectedOption.dataset.amount;
        
        if (amount && amount !== 'undefined' && amount !== '') {
            // Show loading briefly
            loadingIcon.classList.remove('hidden');
            amountField.disabled = true;
            
            // Immediate update (no setTimeout for better performance)
            requestAnimationFrame(() => {
                amountField.value = parseFloat(amount).toFixed(2);
                loadingIcon.classList.add('hidden');
                checkIcon.classList.remove('hidden');
                amountField.disabled = false;
                
                // Brief visual feedback
                amountField.classList.add('ring-2', 'ring-green-500', 'border-green-500');
                setTimeout(() => {
                    amountField.classList.remove('ring-2', 'ring-green-500', 'border-green-500');
                }, 1000);
            });
        }
    } else {
        // Clear amount
        amountField.value = '';
        loadingIcon.classList.add('hidden');
        checkIcon.classList.add('hidden');
        amountField.disabled = false;
    }
}

// Show amount update message
function showAmountUpdateMessage(message) {
    // Remove existing message if any
    const existingMessage = document.getElementById('amount-update-message');
    if (existingMessage) {
        existingMessage.remove();
    }
    
    // Create new message
    const messageDiv = document.createElement('div');
    messageDiv.id = 'amount-update-message';
    messageDiv.className = 'mt-2 p-3 bg-green-50 border border-green-200 rounded-lg flex items-center text-sm text-green-800';
    messageDiv.innerHTML = `
        <i class="bi bi-check-circle mr-2 text-green-600"></i>
        ${message}
    `;
    
    // Insert after amount field
    const amountField = document.getElementById('amount');
    amountField.parentNode.parentNode.appendChild(messageDiv);
    
    // Auto-remove after 3 seconds
    setTimeout(() => {
        if (messageDiv.parentNode) {
            messageDiv.remove();
        }
    }, 3000);
}

// Optimized amount change handler
function handleAmountChange() {
    const amountField = document.getElementById('amount');
    const resetBtn = document.getElementById('reset-amount-btn');
    const checkIcon = document.getElementById('amount-check');
    const loadingIcon = document.getElementById('amount-loading');
    
    // Hide loading icon
    loadingIcon.classList.add('hidden');
    
    // Show reset button if amount is different from invoice amount
    const invoiceSelect = document.getElementById('invoice_id');
    const selectedOption = invoiceSelect.options[invoiceSelect.selectedIndex];
    
    if (selectedOption.value && amountField.value) {
        const invoiceAmount = parseFloat(selectedOption.dataset.amount);
        const currentAmount = parseFloat(amountField.value);
        
        if (Math.abs(currentAmount - invoiceAmount) > 0.01) {
            resetBtn.classList.remove('hidden');
            checkIcon.classList.add('hidden');
        } else {
            resetBtn.classList.add('hidden');
            checkIcon.classList.remove('hidden');
        }
    } else {
        resetBtn.classList.add('hidden');
        checkIcon.classList.add('hidden');
    }
}

// Optimized reset amount function
function resetToInvoiceAmount() {
    const invoiceSelect = document.getElementById('invoice_id');
    const selectedOption = invoiceSelect.options[invoiceSelect.selectedIndex];
    const amountField = document.getElementById('amount');
    const resetBtn = document.getElementById('reset-amount-btn');
    const checkIcon = document.getElementById('amount-check');
    
    if (selectedOption.value) {
        const amount = selectedOption.dataset.amount;
        amountField.value = parseFloat(amount).toFixed(2);
        
        // Hide reset button and show check icon
        resetBtn.classList.add('hidden');
        checkIcon.classList.remove('hidden');
        
        // Brief visual feedback
        amountField.classList.add('ring-2', 'ring-green-500', 'border-green-500');
        setTimeout(() => {
            amountField.classList.remove('ring-2', 'ring-green-500', 'border-green-500');
        }, 1000);
    }
}

// View payment details
function viewPayment(paymentId) {
    // Navigate to payment view page
    window.location.href = 'payment_view.php?id=' + paymentId;
}

// Generate new receipt
function generateNewReceipt(paymentId) {
    fetch('payments.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=generate_receipt&payment_id=${paymentId}&${getCsrfToken()}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Receipt generated successfully, open it
            window.open(`view_receipt.php?receipt_id=${data.receipt_id}`, '_blank');
        } else {
            alert('Error generating receipt: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => {
        console.error('Error generating receipt:', error);
        alert('Error generating receipt');
    });
}

// Print receipt
function printReceipt(paymentId) {
    // Open payment print page in new window
    const printWindow = window.open(`payment_print.php?id=${paymentId}`, '_blank', 'width=800,height=600');
    printWindow.onload = function() {
        printWindow.print();
    };
}

// Get CSRF token for form submission
function getCsrfToken() {
    const tokenField = document.querySelector('input[name="csrf_token"]');
    return tokenField ? `csrf_token=${tokenField.value}` : '';
}

// View payment history
function viewPaymentHistory(paymentId) {
    // Navigate to payment history page
    window.location.href = 'payment_view.php?id=' + paymentId;
}

// Close modal when clicking outside (Bootstrap handles this automatically)

// Toggle filters
function toggleFilters() {
    const filterContent = document.getElementById('filter-content');
    const filterIcon = document.getElementById('filter-icon');
    const filterText = document.getElementById('filter-text');
    
    if (filterContent.classList.contains('hidden')) {
        filterContent.classList.remove('hidden');
        filterIcon.classList.remove('bi-chevron-down');
        filterIcon.classList.add('bi-chevron-up');
        filterText.textContent = 'Hide Filters';
    } else {
        filterContent.classList.add('hidden');
        filterIcon.classList.remove('bi-chevron-up');
        filterIcon.classList.add('bi-chevron-down');
        filterText.textContent = 'Show Filters';
    }
}

</script>

<style>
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
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
    transition: left 0.5s;
}

.status-badge:hover::before {
    left: 100%;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .table-modern thead th,
    .table-modern tbody td {
        padding: 0.25rem;
        font-size: 0.75rem;
    }
    
    .table-modern {
        font-size: 0.75rem;
    }
    
    .table-modern thead th {
        font-size: 0.625rem;
    }
    
    .table-modern tbody td {
        font-size: 0.75rem;
    }
}

@media (max-width: 640px) {
    .table-modern thead th,
    .table-modern tbody td {
        padding: 0.125rem;
    }
}
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>

