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
                
                // Check for duplicate submission within last 5 seconds
                $duplicateKey = 'payment_' . $invoiceId . '_' . $amount . '_' . $paymentMethod . '_' . md5($orNumber);
                if (isset($_SESSION['last_payment_submission']) && 
                    $_SESSION['last_payment_submission']['key'] === $duplicateKey &&
                    (time() - $_SESSION['last_payment_submission']['time']) < 5) {
                    setFlashMessage('error', 'Duplicate submission detected. Please wait a moment before trying again.');
                    header('Location: payments.php');
                    exit;
                }
                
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
                                balance_due = GREATEST(total_due - (COALESCE(total_paid, 0) + ?), 0),
                                status = CASE 
                                    WHEN total_due - (COALESCE(total_paid, 0) + ?) <= 0 THEN 'paid'
                                    WHEN COALESCE(total_paid, 0) + ? > 0 AND total_due - (COALESCE(total_paid, 0) + ?) > 0 THEN 'partial'
                                    ELSE 'unpaid'
                                END
                            WHERE id = ?
                        ");
                        $stmt->execute([$amount, $amount, $amount, $amount, $amount, $invoiceId]);
                        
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
                        
                        // Store submission info to prevent duplicates
                        $_SESSION['last_payment_submission'] = [
                            'key' => $duplicateKey,
                            'time' => time()
                        ];
                        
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
    $showVoided = isset($_GET['show_voided']) && $_GET['show_voided'] === '1';
    
    // Pagination parameters
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = 20;
    $offset = ($page - 1) * $limit;
    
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
    
    // Add status filter to conditions
    if (!$showVoided) {
        $whereConditions[] = "p.status = 'active'";
    }
    $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
    
    // Get total count for pagination
    $countSql = "
        SELECT COUNT(*) as count
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        {$whereClause}
    ";
    $stmt = $db->prepare($countSql);
    $stmt->execute($params);
    $totalPayments = $stmt->fetch()['count'];
    $totalPages = ceil($totalPayments / $limit);
    
    $payments = $db->fetchAll("
        SELECT p.*, i.invoice_no, i.invoice_type, i.total_due, 
               GREATEST(i.total_due - COALESCE(paid.total_paid, 0), 0) AS balance_due,
               usr.name as tenant_name, u.unit_code,
               l.id as lease_id, l.status as lease_status, p.check_number, p.bank_name, p.or_number, p.notes
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) AS total_paid
            FROM payments
            GROUP BY invoice_id
        ) paid ON paid.invoice_id = i.id
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        {$whereClause}
        ORDER BY p.paid_at DESC
        LIMIT ? OFFSET ?
    ", array_merge($params, [$limit, $offset]));
    
    // Get invoices for dropdown with properly calculated balance
    $invoices = $db->fetchAll("
        SELECT i.id, i.invoice_no, i.invoice_type, i.total_due,
               GREATEST(i.total_due - COALESCE(paid.total_paid, 0), 0) AS balance_due,
               usr.name as tenant_name, u.unit_code
        FROM invoices i
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) AS total_paid
            FROM payments
            GROUP BY invoice_id
        ) paid ON paid.invoice_id = i.id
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
        AND status = 'active'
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
    $totalPayments = 0;
    $totalPages = 1;
    $stats = ['total_payments' => 0, 'today_count' => 0, 'cash_count' => 0, 'online_count' => 0, 'check_count' => 0, 'active_tenants' => 0];
    setFlashMessage('error', 'Failed to load payments data: ' . $e->getMessage());
}

include __DIR__ . '/../views/header.php';
?>

<!-- Page Header -->
<div class="bg-white border-b border-gray-200 px-3 py-2">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-lg font-bold text-gray-900 flex items-center">
                <i class="bi bi-credit-card-2-back mr-1 text-primary-600"></i>
                Payments
            </h1>
            <p class="mt-0.5 text-xs text-gray-600">Record and track tenant payments</p>
        </div>
        <div class="mt-1 sm:mt-0 flex items-center space-x-2">
            <a href="dashboard.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-left mr-1"></i>
                Back to Dashboard
            </a>
            <button type="button" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="toggleArchiveManagement()">
                <i class="bi bi-archive mr-1"></i>
                <span id="archive-toggle-text">Archive Tools</span>
            </button>
            <button type="button" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="openRecordPaymentModal()">
                <i class="bi bi-plus-circle mr-1"></i>
                Record Payment
            </button>
        </div>
    </div>
</div>

<!-- Flash Messages -->
<div class="px-3 py-1">
    <?php displayFlashMessage(); ?>
</div>

    <!-- Statistics Cards -->
    <div class="px-3 pb-3">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
            <!-- Total Payments -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Payments (30 days)</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo number_format($stats['total_payments']); ?></p>
                        <p class="text-xs text-gray-500">All payment records</p>
                    </div>
                    <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-credit-card text-blue-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Active Tenants -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Active Tenants</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $stats['active_tenants'] ?? 0; ?></p>
                        <p class="text-xs text-gray-500">Currently renting</p>
                    </div>
                    <div class="w-8 h-8 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-people text-green-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Today's Payments Count -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Today's Payments</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $stats['today_count'] ?? 0; ?></p>
                        <p class="text-xs text-gray-500">Payments received today</p>
                    </div>
                    <div class="w-8 h-8 bg-cyan-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-calendar-day text-cyan-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Payment Methods Count -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Payment Methods</p>
                        <div class="text-xs text-gray-500 space-y-0.5">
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
                    <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-pie-chart text-yellow-600 text-sm"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Archive Management Tools -->
    <div id="archive-management-tools" class="hidden px-3 pb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 mb-3">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-archive mr-1 text-primary-600"></i>
                    Payment Archive Management
                </h3>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <!-- Archive Statistics -->
                <div class="bg-gray-50 rounded-lg p-3">
                    <h4 class="text-xs font-medium text-gray-700 mb-2">Archive Statistics</h4>
                    <div class="space-y-1 text-xs">
                        <div class="flex justify-between">
                            <span>Active Payments:</span>
                            <span class="font-medium text-green-600"><?php echo count($payments); ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span>Recent Archive:</span>
                            <span class="font-medium text-blue-600">0</span>
                        </div>
                        <div class="flex justify-between">
                            <span>Long-term Archive:</span>
                            <span class="font-medium text-purple-600">0</span>
                        </div>
                    </div>
                </div>
                
                <!-- Archive Actions -->
                <div class="bg-gray-50 rounded-lg p-3">
                    <h4 class="text-xs font-medium text-gray-700 mb-2">Archive Actions</h4>
                    <div class="space-y-2">
                        <button type="button" class="w-full inline-flex items-center justify-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" onclick="openArchiveModal()">
                            <i class="bi bi-archive mr-1"></i>
                            Archive Old Payments
                        </button>
                        <button type="button" class="w-full inline-flex items-center justify-center px-2 py-1 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="toggleArchiveView()">
                            <i class="bi bi-eye mr-1"></i>
                            View Archived
                        </button>
                    </div>
                </div>
                
                <!-- Archive Settings -->
                <div class="bg-gray-50 rounded-lg p-3">
                    <h4 class="text-xs font-medium text-gray-700 mb-2">Archive Settings</h4>
                    <div class="space-y-1 text-xs text-gray-600">
                        <div>• Recent: 6 months</div>
                        <div>• Long-term: 2+ years</div>
                        <div>• Auto-archive: Daily</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Search and Filters -->
    <div class="px-3 pb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 mb-3">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-funnel mr-1 text-primary-600"></i>
                    Search & Filters
                </h3>
                <button type="button" class="text-xs text-primary-600 hover:text-primary-800 font-medium" onclick="toggleFilters()">
                    <i class="bi bi-chevron-down mr-1" id="filter-icon"></i>
                    <span id="filter-text">Show Filters</span>
                </button>
            </div>
            
            <div id="filter-content" class="hidden">
                <form method="GET" class="space-y-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
                        <div>
                            <label for="search" class="block text-xs font-medium text-gray-700 mb-1">Search</label>
                            <input type="text" 
                                   class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm placeholder-gray-400 focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" 
                                   id="search" name="search" 
                                   placeholder="Search tenants, units, or reference numbers..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        
                        <div>
                            <label for="method" class="block text-xs font-medium text-gray-700 mb-1">Payment Method</label>
                            <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" 
                                    id="method" name="method">
                                <option value="">All Methods</option>
                                <option value="cash" <?php echo $method === 'cash' ? 'selected' : ''; ?>>Cash</option>
                                <option value="online" <?php echo $method === 'online' ? 'selected' : ''; ?>>Online</option>
                                <option value="check" <?php echo $method === 'check' ? 'selected' : ''; ?>>Check</option>
                            </select>
                        </div>
                        
                        <div>
                            <label for="period" class="block text-xs font-medium text-gray-700 mb-1">Period</label>
                            <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" 
                                    id="period" name="period">
                                <option value="">All Time</option>
                                <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
                                <option value="week" <?php echo $period === 'week' ? 'selected' : ''; ?>>This Week</option>
                                <option value="month" <?php echo $period === 'month' ? 'selected' : ''; ?>>This Month</option>
                            </select>
                        </div>
                        
                        <div>
                            <label for="invoice_id" class="block text-xs font-medium text-gray-700 mb-1">Invoice</label>
                            <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" 
                                    id="invoice_id" name="invoice_id">
                                <option value="">All Invoices</option>
                                <?php foreach ($invoices as $invoice): ?>
                                    <option value="<?php echo $invoice['id']; ?>" <?php echo $invoiceId == $invoice['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($invoice['invoice_no']); ?> - <?php echo htmlspecialchars($invoice['tenant_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="flex items-end">
                            <div class="flex items-center bg-red-50 p-2 rounded border border-red-200">
                                <input type="checkbox" 
                                       id="show_voided" 
                                       name="show_voided" 
                                       value="1" 
                                       <?php echo $showVoided ? 'checked' : ''; ?>
                                       class="h-4 w-4 text-red-600 focus:ring-red-500 border-red-300 rounded">
                                <label for="show_voided" class="ml-2 text-xs font-medium text-red-700">
                                    <i class="bi bi-eye-slash mr-1"></i>Show voided payments
                                </label>
                            </div>
                        </div>
                        
                        <div class="flex items-end space-x-2">
                            <button type="submit" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-search mr-1"></i>Search
                            </button>
                            <a href="payments.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-x-circle mr-1"></i>Clear
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Payments List -->
    <div class="px-3 pb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-credit-card mr-1 text-blue-600"></i>
                    Payments List
                </h3>
                <div class="flex items-center space-x-3">
                    <span class="text-xs text-gray-500">
                        Showing <?php echo min(($page - 1) * $limit + 1, $totalPayments); ?> to <?php echo min($page * $limit, $totalPayments); ?> of <?php echo $totalPayments; ?> payments
                    </span>
                    <?php if (!$showVoided): ?>
                        <a href="?show_voided=1" class="inline-flex items-center px-2 py-1 text-xs font-medium text-red-600 bg-red-50 border border-red-200 rounded hover:bg-red-100">
                            <i class="bi bi-eye-slash mr-1"></i>Show Voided
                        </a>
                    <?php else: ?>
                        <a href="payments.php" class="inline-flex items-center px-2 py-1 text-xs font-medium text-gray-600 bg-gray-50 border border-gray-200 rounded hover:bg-gray-100">
                            <i class="bi bi-eye mr-1"></i>Hide Voided
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="p-3">
                <?php if ($showVoided): ?>
                    <div class="bg-red-50 border border-red-200 rounded-lg p-3 mb-3">
                        <div class="flex items-center">
                            <i class="bi bi-exclamation-triangle text-red-600 mr-2"></i>
                            <span class="text-sm font-medium text-red-800">Showing voided payments</span>
                        </div>
                        <p class="text-xs text-red-600 mt-1">These payments have been cancelled and are not included in revenue calculations.</p>
                    </div>
                <?php endif; ?>
                
                <?php if (empty($payments)): ?>
                    <div class="text-center py-6">
                        <i class="bi bi-credit-card text-gray-400 text-3xl mb-2"></i>
                        <h3 class="text-xs font-medium text-gray-900 mb-1">No Payments Found</h3>
                        <p class="text-xs text-gray-500 mb-3">Start recording payments for your invoices.</p>
                        <button type="button" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="openRecordPaymentModal()">
                            <i class="bi bi-plus-circle mr-1"></i>Record First Payment
                        </button>
                    </div>
                <?php else: ?>
                        <div class="overflow-x-auto">
                        <table class="w-full table-modern" style="min-width: 100%;">
                            <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                                <tr>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-person text-gray-500 text-xs"></i>
                                            <span class="text-xs">Tenant</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-door-open text-gray-500 text-xs"></i>
                                            <span class="text-xs">Unit</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-hash text-gray-500 text-xs"></i>
                                            <span class="text-xs">Invoice</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                            <span class="text-xs">Amount</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                            <span class="text-xs">Method</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-receipt text-gray-500 text-xs"></i>
                                            <span class="text-xs">OR #</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-check-circle text-gray-500 text-xs"></i>
                                            <span class="text-xs">Status</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                            <span class="text-xs">Date</span>
                                        </div>
                                    </th>
                                    <th class="px-1 py-0.5 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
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
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="flex items-center">
                                                <div class="flex-shrink-0 h-5 w-5">
                                                    <div class="h-5 w-5 rounded-full bg-primary-600 flex items-center justify-center">
                                                        <span class="text-xs font-medium text-white">
                                                            <?php echo strtoupper(substr($payment['tenant_name'], 0, 1)); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="ml-1">
                                                    <div class="text-xs font-medium text-gray-900 truncate"><?php echo htmlspecialchars($payment['tenant_name']); ?></div>
                                                    <div class="text-xs text-gray-500"><?php echo ucfirst($payment['lease_status']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">
                                                <?php echo htmlspecialchars($payment['unit_code']); ?>
                                            </span>
                                        </td>
                                        <td class="px-1 py-0 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs text-gray-900 group-hover:text-blue-600 transition-colors">
                                                    <?php echo htmlspecialchars($payment['invoice_no']); ?>
                                                </div>
                                                <?php if (isset($payment['invoice_type'])): ?>
                                                    <?php echo getInvoiceTypeBadge($payment['invoice_type']); ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0.5 whitespace-nowrap text-right">
                                            <span class="text-xs font-semibold text-green-600"><?php echo formatCurrency($payment['amount']); ?></span>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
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
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium <?php echo $methodClasses; ?>">
                                                    <i class="<?php echo $methodIcon; ?> mr-1 text-xs"></i>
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
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="flex flex-col items-center">
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                                    <i class="bi bi-receipt mr-1 text-xs"></i>
                                                    <?php echo htmlspecialchars($payment['or_number'] ?? 'N/A'); ?>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="flex flex-col items-center">
                                                <?php
                                                $status = $payment['status'] ?? 'active';
                                                $statusClasses = '';
                                                $statusIcon = '';
                                                $statusText = '';
                                                
                                                // For payment status, determine if it's Paid or Partial based on payment amount vs invoice balance
                                                if ($status === 'void') {
                                                    $statusClasses = 'bg-red-100 text-red-800';
                                                    $statusIcon = 'bi-x-circle';
                                                    $statusText = 'Void';
                                                } elseif ($status === 'refunded') {
                                                    $statusClasses = 'bg-yellow-100 text-yellow-800';
                                                    $statusIcon = 'bi-arrow-clockwise';
                                                    $statusText = 'Refunded';
                                                } else {
                                                    // Determine if payment is full or partial based on current balance
                                                    $invoiceBalance = $payment['balance_due'] ?? 0;
                                                    
                                                    if ($invoiceBalance <= 0) {
                                                        $statusClasses = 'bg-green-100 text-green-800';
                                                        $statusIcon = 'bi-check-circle';
                                                        $statusText = 'Paid';
                                                    } else {
                                                        $statusClasses = 'bg-blue-100 text-blue-800';
                                                        $statusIcon = 'bi-clock';
                                                        $statusText = 'Partial';
                                                    }
                                                }
                                                ?>
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium <?php echo $statusClasses; ?>">
                                                    <i class="<?php echo $statusIcon; ?> mr-1 text-xs"></i>
                                                    <?php echo $statusText; ?>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-xs text-gray-900"><?php echo formatDate($payment['paid_at']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo date('g:i A', strtotime($payment['paid_at'])); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="flex flex-col items-center">
                                                <!-- First Row: View Details -->
                                                <div class="flex items-center justify-center">
                                                    <button type="button" 
                                                            onclick="console.log('View button clicked'); viewPayment(<?php echo $payment['id']; ?>)"
                                                            class="action-btn inline-flex items-center justify-center w-6 h-6 text-blue-600 bg-blue-50 border border-blue-200 rounded-full hover:bg-blue-100 hover:text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            title="View Details">
                                                        <i class="bi bi-eye text-lg group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                </div>
                                                
                                                <!-- Second Row: Print and History -->
                                                <div class="flex items-center justify-center space-x-0.5">
                                                    <!-- Print Receipt -->
                                                    <button type="button" 
                                                            onclick="console.log('Print button clicked'); printReceipt(<?php echo $payment['id']; ?>)"
                                                            class="action-btn inline-flex items-center justify-center w-6 h-6 text-gray-600 bg-gray-50 border border-gray-200 rounded-full hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            title="Print Receipt">
                                                        <i class="bi bi-printer text-lg group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                    
                                                    <!-- Payment History -->
                                                    <button type="button" 
                                                            onclick="console.log('History button clicked'); viewPaymentHistory(<?php echo $payment['id']; ?>)"
                                                            class="action-btn inline-flex items-center justify-center w-6 h-6 text-purple-600 bg-purple-50 border border-purple-200 rounded-full hover:bg-purple-100 hover:text-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            title="Payment History">
                                                        <i class="bi bi-clock-history text-lg group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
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
                                <span>Showing <?php echo min(($page - 1) * $limit + 1, $totalPayments); ?> to <?php echo min($page * $limit, $totalPayments); ?> of <?php echo $totalPayments; ?> payments</span>
                            </div>
                            <div class="flex items-center space-x-2">
                                <!-- Previous Button -->
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($method) ? '&method=' . urlencode($method) : ''; ?><?php echo !empty($period) ? '&period=' . urlencode($period) : ''; ?><?php echo !empty($invoiceId) ? '&invoice_id=' . urlencode($invoiceId) : ''; ?><?php echo $showVoided ? '&show_voided=1' : ''; ?>" 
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
                                        <a href="?page=1<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($method) ? '&method=' . urlencode($method) : ''; ?><?php echo !empty($period) ? '&period=' . urlencode($period) : ''; ?><?php echo !empty($invoiceId) ? '&invoice_id=' . urlencode($invoiceId) : ''; ?><?php echo $showVoided ? '&show_voided=1' : ''; ?>" 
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
                                            <a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($method) ? '&method=' . urlencode($method) : ''; ?><?php echo !empty($period) ? '&period=' . urlencode($period) : ''; ?><?php echo !empty($invoiceId) ? '&invoice_id=' . urlencode($invoiceId) : ''; ?><?php echo $showVoided ? '&show_voided=1' : ''; ?>" 
                                               class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                                <?php echo $i; ?>
                                            </a>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                    
                                    <?php if ($endPage < $totalPages): ?>
                                        <?php if ($endPage < $totalPages - 1): ?>
                                            <span class="px-2 text-gray-500">...</span>
                                        <?php endif; ?>
                                        <a href="?page=<?php echo $totalPages; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($method) ? '&method=' . urlencode($method) : ''; ?><?php echo !empty($period) ? '&period=' . urlencode($period) : ''; ?><?php echo !empty($invoiceId) ? '&invoice_id=' . urlencode($invoiceId) : ''; ?><?php echo $showVoided ? '&show_voided=1' : ''; ?>" 
                                           class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                            <?php echo $totalPages; ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Next Button -->
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($method) ? '&method=' . urlencode($method) : ''; ?><?php echo !empty($period) ? '&period=' . urlencode($period) : ''; ?><?php echo !empty($invoiceId) ? '&invoice_id=' . urlencode($invoiceId) : ''; ?><?php echo $showVoided ? '&show_voided=1' : ''; ?>" 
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

<!-- Record Payment Modal -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl overflow-hidden">
            <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white border-0 py-2">
                <h5 class="modal-title text-base font-semibold flex items-center">
                    <i class="bi bi-credit-card mr-1"></i>
                    Record Payment
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="recordPaymentForm">
                <div class="modal-body p-3">
                <input type="hidden" name="action" value="add_payment">
                <?php echo getCsrfTokenField(); ?>
                <button type="submit" style="display: none;" id="hiddenSubmitButton"></button>
                        
                        <!-- Invoice Selection -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="invoice_id" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-receipt text-gray-500 mr-1"></i>Invoice *
                            </label>
                            <select class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                        id="modal_invoice_id" name="invoice_id" required onchange="handleInvoiceChange(this)">
                                    <option value="">Select an invoice...</option>
                                    <?php 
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
                        <div>
                            <label for="amount" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-cash-coin text-gray-500 mr-1"></i>Amount (₱) *
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-sm">₱</span>
                                </div>
                                <input type="number" 
                                       class="block w-full pl-6 pr-8 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       id="modal_amount" name="amount" 
                                       step="0.01" min="0.01" required
                                       placeholder="0.00"
                                       oninput="handleAmountChange()">
                                <div id="amount-loading" class="absolute right-2 top-1/2 transform -translate-y-1/2 hidden">
                                    <i class="bi bi-arrow-clockwise animate-spin text-blue-500 text-xs"></i>
                                </div>
                                <div id="amount-check" class="absolute right-2 top-1/2 transform -translate-y-1/2 hidden">
                                    <i class="bi bi-check-circle text-green-500 text-xs"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Outstanding Balance Display -->
                    <div id="balance-display" class="mb-3 p-3 bg-red-50 border border-red-200 rounded-lg hidden">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center">
                                <i class="bi bi-exclamation-triangle text-red-500 mr-2"></i>
                                <span class="text-sm font-medium text-red-800">Outstanding Balance:</span>
                            </div>
                            <span id="modal_balance_amount" class="text-lg font-bold text-red-600">₱0.00</span>
                        </div>
                        <div class="mt-1 text-xs text-red-600">
                            <span id="modal_tenant_info"></span>
                        </div>
                    </div>
                
                    <!-- Payment Method -->
                    <div class="mb-3">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="bi bi-credit-card-2-back text-gray-500 mr-1"></i>Payment Method *
                        </label>
                        <div class="grid grid-cols-3 gap-2">
                            <!-- Cash Option -->
                            <button type="button" 
                                    class="payment-method-btn flex flex-col items-center p-2 border-2 border-gray-200 rounded-lg cursor-pointer hover:border-green-400 hover:bg-green-50 transition-all duration-200 group h-16 relative"
                                    data-method="cash"
                                    onclick="selectPaymentMethod('cash', this)">
                                <!-- Check indicator -->
                                <div class="absolute top-1 right-1 w-4 h-4 bg-green-500 rounded-full flex items-center justify-center opacity-0 transition-opacity duration-200 selected-indicator">
                                    <i class="bi bi-check text-xs text-white"></i>
                                </div>
                                <div class="w-6 h-6 bg-gradient-to-br from-green-400 to-green-500 rounded-full flex items-center justify-center mb-1 group-hover:from-green-500 group-hover:to-green-600 transition-all duration-200">
                                    <i class="bi bi-cash text-xs text-white"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-semibold text-gray-900 text-xs">Cash</div>
                                    <div class="text-xs text-gray-500">Physical</div>
                                </div>
                            </button>
                            
                            <!-- Online Option -->
                            <button type="button" 
                                    class="payment-method-btn flex flex-col items-center p-2 border-2 border-gray-200 rounded-lg cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-all duration-200 group h-16 relative"
                                    data-method="online"
                                    onclick="selectPaymentMethod('online', this)">
                                <!-- Check indicator -->
                                <div class="absolute top-1 right-1 w-4 h-4 bg-blue-500 rounded-full flex items-center justify-center opacity-0 transition-opacity duration-200 selected-indicator">
                                    <i class="bi bi-check text-xs text-white"></i>
                                </div>
                                <div class="w-6 h-6 bg-gradient-to-br from-blue-400 to-blue-500 rounded-full flex items-center justify-center mb-1 group-hover:from-blue-500 group-hover:to-blue-600 transition-all duration-200">
                                    <i class="bi bi-phone text-xs text-white"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-semibold text-gray-900 text-xs">Online</div>
                                    <div class="text-xs text-gray-500">Digital</div>
                                </div>
                            </button>
                            
                            <!-- Check Option -->
                            <button type="button" 
                                    class="payment-method-btn flex flex-col items-center p-2 border-2 border-gray-200 rounded-lg cursor-pointer hover:border-yellow-400 hover:bg-yellow-50 transition-all duration-200 group h-16 relative"
                                    data-method="check"
                                    onclick="selectPaymentMethod('check', this)">
                                <!-- Check indicator -->
                                <div class="absolute top-1 right-1 w-4 h-4 bg-yellow-500 rounded-full flex items-center justify-center opacity-0 transition-opacity duration-200 selected-indicator">
                                    <i class="bi bi-check text-xs text-white"></i>
                                </div>
                                <div class="w-6 h-6 bg-gradient-to-br from-yellow-400 to-yellow-500 rounded-full flex items-center justify-center mb-1 group-hover:from-yellow-500 group-hover:to-yellow-600 transition-all duration-200">
                                    <i class="bi bi-check-square text-xs text-white"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-semibold text-gray-900 text-xs">Check</div>
                                    <div class="text-xs text-gray-500">Bank</div>
                                </div>
                            </button>
                        </div>
                        
                        <!-- Hidden input to store selected value -->
                        <input type="hidden" name="payment_method" id="selected_payment_method" required>
                    </div>
                    
                    <!-- OR Number and Date -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                            <div>
                            <label for="or_number" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-receipt-cutoff text-gray-500 mr-1"></i>OR# (Official Receipt) *
                            </label>
                                    <input type="text" 
                                   class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                           id="modal_or_number" name="or_number" 
                                           placeholder="Enter OR number" required>
                                </div>
                        <div>
                            <label for="payment_date" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar3 text-gray-500 mr-1"></i>Payment Date *
                            </label>
                            <input type="date" 
                                   class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                   id="modal_payment_date" name="payment_date" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                    </div>
                
                    <!-- Method-specific fields -->
                    <div id="online_fields" class="method-specific-fields hidden mb-3">
                        <div class="bg-blue-50 rounded-lg p-3 border border-blue-200">
                            <h5 class="text-sm font-semibold text-blue-900 mb-2 flex items-center">
                                <i class="bi bi-phone mr-1"></i>
                                Online Payment Details
                            </h5>
                            <div>
                                <label for="online_provider" class="block text-xs font-medium text-gray-700 mb-1">Online Provider *</label>
                                <select class="block w-full px-2 py-1.5 border border-blue-200 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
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
                    
                    <div id="check_fields" class="method-specific-fields hidden mb-3">
                        <div class="bg-yellow-50 rounded-lg p-3 border border-yellow-200">
                            <h5 class="text-sm font-semibold text-yellow-900 mb-2 flex items-center">
                                <i class="bi bi-check-square mr-1"></i>
                                Check Payment Details
                            </h5>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label for="check_number" class="block text-xs font-medium text-gray-700 mb-1">Check Number *</label>
                                    <input type="text" 
                                           class="block w-full px-2 py-1.5 border border-yellow-200 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" 
                                           id="check_number" name="check_number" 
                                           placeholder="Enter check number">
                                </div>
                                <div>
                                    <label for="bank_name" class="block text-xs font-medium text-gray-700 mb-1">Bank Name *</label>
                                    <input type="text" 
                                           class="block w-full px-2 py-1.5 border border-yellow-200 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" 
                                           id="bank_name" name="bank_name" 
                                           placeholder="Enter bank name">
                            </div>
                        </div>
                    </div>
                </div>
                
                    <!-- Notes -->
                    <div class="mb-3">
                        <label for="notes" class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="bi bi-sticky text-gray-500 mr-1"></i>Notes
                        </label>
                        <textarea class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                  id="notes" name="notes" 
                                  rows="2" 
                                  placeholder="Additional notes..."></textarea>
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
                                    onclick="confirmRecordPayment()"
                            class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                                <i class="bi bi-check-circle mr-1"></i>
                                Record Payment
                            </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Archive Modal -->
<div class="modal fade" id="archiveModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <form method="POST" id="archiveForm">
                <input type="hidden" name="action" value="archive_payments">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-800 rounded-t-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-white">Archive Old Payments</h3>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                
                <!-- Modal Body -->
                <div class="p-4">
                    <div class="mb-4">
                        <h4 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="bi bi-archive mr-2 text-blue-600"></i>
                            Archive Settings
                        </h4>
                        
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Archive Type</label>
                                <div class="space-y-2">
                                    <label class="flex items-center">
                                        <input type="radio" name="archive_type" value="recent" class="mr-2" checked>
                                        <span class="text-xs">Recent Archive (6+ months old)</span>
                                    </label>
                                    <label class="flex items-center">
                                        <input type="radio" name="archive_type" value="longterm" class="mr-2">
                                        <span class="text-xs">Long-term Archive (2+ years old)</span>
                                    </label>
                                </div>
                            </div>
                            
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Confirmation</label>
                                <div class="bg-yellow-50 border border-yellow-200 rounded-md p-3">
                                    <div class="flex">
                                        <i class="bi bi-exclamation-triangle text-yellow-600 mr-2 mt-0.5"></i>
                                        <div class="text-xs text-yellow-800">
                                            <p class="font-medium">This action will move old payments to archive tables.</p>
                                            <p class="mt-1">Archived payments can be restored later if needed.</p>
                                        </div>
                                    </div>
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
                            Archive process is reversible
                        </div>
                        <div class="flex space-x-2">
                            <button type="button" 
                                    class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" 
                                    data-bs-dismiss="modal">
                                <i class="bi bi-x-lg mr-1"></i>
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                <i class="bi bi-archive mr-1"></i>
                                Archive Payments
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
.payment-method-btn {
    transition: all 0.2s ease-in-out;
    position: relative;
    overflow: hidden;
}

.payment-method-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.payment-method-btn.selected {
    border-color: #3b82f6 !important;
    background-color: #eff6ff !important;
    box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2) !important;
    transform: translateY(-1px);
}

.payment-method-btn.selected::after {
    content: '✓';
    position: absolute;
    top: 4px;
    right: 4px;
    width: 16px;
    height: 16px;
    background-color: #3b82f6;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    font-weight: bold;
    animation: checkmark-appear 0.2s ease-in-out;
}

@keyframes checkmark-appear {
    from {
        opacity: 0;
        transform: scale(0);
    }
    to {
        opacity: 1;
        transform: scale(1);
    }
}

/* Specific colors for each payment method when selected */
.payment-method-btn[data-method="cash"].selected {
    border-color: #10b981 !important;
    background-color: #ecfdf5 !important;
    box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.2) !important;
}

.payment-method-btn[data-method="cash"].selected::after {
    background-color: #10b981;
}

.payment-method-btn[data-method="online"].selected {
    border-color: #3b82f6 !important;
    background-color: #eff6ff !important;
    box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2) !important;
}

.payment-method-btn[data-method="online"].selected::after {
    background-color: #3b82f6;
}

.payment-method-btn[data-method="check"].selected {
    border-color: #f59e0b !important;
    background-color: #fffbeb !important;
    box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.2) !important;
}

.payment-method-btn[data-method="check"].selected::after {
    background-color: #f59e0b;
}

/* Invoice type badge styling */
.invoice-type-badge {
    transition: all 0.2s ease-in-out;
}

.invoice-type-badge:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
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

// Archive management functions
function toggleArchiveManagement() {
    const tools = document.getElementById('archive-management-tools');
    const toggleText = document.getElementById('archive-toggle-text');
    
    if (tools.classList.contains('hidden')) {
        tools.classList.remove('hidden');
        toggleText.textContent = 'Hide Archive';
    } else {
        tools.classList.add('hidden');
        toggleText.textContent = 'Archive Tools';
    }
}

function openArchiveModal() {
    const modal = new bootstrap.Modal(document.getElementById('archiveModal'));
    modal.show();
}

function closeArchiveModal() {
    const modal = bootstrap.Modal.getInstance(document.getElementById('archiveModal'));
    if (modal) {
        modal.hide();
    }
}

function toggleArchiveView() {
    const url = new URL(window.location);
    if (url.searchParams.get('show_archived') === '1') {
        url.searchParams.delete('show_archived');
        url.searchParams.delete('archive_type');
    } else {
        url.searchParams.set('show_archived', '1');
        url.searchParams.set('archive_type', 'recent');
    }
    window.location.href = url.toString();
}

// Payment confirmation functions
function confirmRecordPayment() {
    // Validate form first
    if (!validatePaymentForm()) {
        return;
    }
    
    // Get form data
    const formData = getPaymentFormData();
    
    // Populate confirmation details
    populateConfirmationDetails(formData);
    
    // Show confirmation modal
    const confirmModalElement = document.getElementById('confirmPaymentModal');
    
    if (confirmModalElement) {
        const confirmModal = new bootstrap.Modal(confirmModalElement);
        confirmModal.show();
    } else {
        alert('Confirmation modal not found. Please refresh the page and try again.');
    }
}

function validatePaymentForm() {
    const invoiceSelect = document.getElementById('modal_invoice_id');
    const amountInput = document.getElementById('modal_amount');
    const paymentMethod = document.getElementById('selected_payment_method').value;
    const paymentDate = document.getElementById('modal_payment_date');
    const orNumber = document.getElementById('modal_or_number');
    
    let isValid = true;
    
    // Clear previous validation errors
    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    
    // Validate invoice
    if (!invoiceSelect.value) {
        invoiceSelect.classList.add('is-invalid');
        isValid = false;
    }
    
    // Validate amount
    if (!amountInput.value || parseFloat(amountInput.value) <= 0) {
        amountInput.classList.add('is-invalid');
        isValid = false;
    }
    
    // Validate payment method
    if (!paymentMethod) {
        alert('Please select a payment method.');
        isValid = false;
    }
    
    // Validate payment date
    if (!paymentDate.value) {
        paymentDate.classList.add('is-invalid');
        isValid = false;
    }
    
    // Validate OR number
    if (!orNumber.value.trim()) {
        orNumber.classList.add('is-invalid');
        isValid = false;
    }
    
    // Validate method-specific fields
    if (paymentMethod === 'online') {
        const onlineProvider = document.getElementById('online_provider');
        if (!onlineProvider.value) {
            onlineProvider.classList.add('is-invalid');
            isValid = false;
        }
    } else if (paymentMethod === 'check') {
        const checkNumber = document.getElementById('check_number');
        const bankName = document.getElementById('bank_name');
        if (!checkNumber.value) {
            checkNumber.classList.add('is-invalid');
            isValid = false;
        }
        if (!bankName.value) {
            bankName.classList.add('is-invalid');
            isValid = false;
        }
    }
    
    if (!isValid) {
        alert('Please fill in all required fields correctly.');
    }
    
    return isValid;
}

function getPaymentFormData() {
    const invoiceSelect = document.getElementById('modal_invoice_id');
    const selectedInvoice = invoiceSelect.options[invoiceSelect.selectedIndex];
    const invoiceText = selectedInvoice.text;
    const invoiceId = invoiceSelect.value;
    
    const amount = document.getElementById('modal_amount').value;
    const paymentMethod = document.getElementById('selected_payment_method').value;
    const paymentDate = document.getElementById('modal_payment_date').value;
    const orNumber = document.getElementById('modal_or_number').value;
    
    const formData = {
        invoice: {
            id: invoiceId,
            text: invoiceText
        },
        amount: parseFloat(amount).toFixed(2),
        paymentMethod: paymentMethod,
        paymentDate: paymentDate,
        orNumber: orNumber
    };
    
    // Add method-specific data
    if (paymentMethod === 'online') {
        formData.onlineProvider = document.getElementById('online_provider').value;
    } else if (paymentMethod === 'check') {
        formData.checkNumber = document.getElementById('check_number').value;
        formData.bankName = document.getElementById('bank_name').value;
    }
    
    return formData;
}

function populateConfirmationDetails(formData) {
    const detailsContainer = document.getElementById('paymentConfirmationDetails');
    
    let methodDetails = '';
    if (formData.paymentMethod === 'online') {
        methodDetails = `<div><strong>Provider:</strong><br><span class="text-gray-600">${formData.onlineProvider}</span></div>`;
    } else if (formData.paymentMethod === 'check') {
        methodDetails = `
            <div><strong>Check Number:</strong><br><span class="text-gray-600">${formData.checkNumber}</span></div>
            <div><strong>Bank:</strong><br><span class="text-gray-600">${formData.bankName}</span></div>
        `;
    }
    
    const confirmationHTML = `
        <div class="grid grid-cols-2 gap-3 text-sm">
            <div><strong>Invoice:</strong><br><span class="text-gray-600">${formData.invoice.text}</span></div>
            <div><strong>Amount:</strong><br><span class="text-lg font-bold text-primary-600">₱${formData.amount}</span></div>
            <div><strong>Payment Method:</strong><br><span class="text-gray-600 capitalize">${formData.paymentMethod}</span></div>
            <div><strong>Payment Date:</strong><br><span class="text-gray-600">${formData.paymentDate}</span></div>
            <div><strong>OR Number:</strong><br><span class="text-gray-600">${formData.orNumber}</span></div>
            ${methodDetails}
        </div>
    `;
    
    detailsContainer.innerHTML = confirmationHTML;
}

function proceedWithPaymentRecording() {
    // Prevent double submission
    const submitButton = document.querySelector('#confirmPaymentModal button[onclick="proceedWithPaymentRecording()"]');
    if (submitButton.disabled) {
        return; // Already submitting
    }
    
    // Disable the submit button to prevent double submission
    submitButton.disabled = true;
    submitButton.innerHTML = '<i class="bi bi-hourglass-split mr-1"></i>Processing...';
    
    // Hide confirmation modal
    const confirmModal = bootstrap.Modal.getInstance(document.getElementById('confirmPaymentModal'));
    if (confirmModal) {
        confirmModal.hide();
    }
    
    // Show loading state on the Record Payment button
    const recordButton = document.querySelector('button[onclick="confirmRecordPayment()"]');
    if (recordButton) {
        const originalText = recordButton.innerHTML;
        recordButton.disabled = true;
        recordButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing...';
        
        // Submit the form using the hidden submit button
        document.getElementById('hiddenSubmitButton').click();
        
        // Restore button after a delay (in case of errors)
        setTimeout(() => {
            recordButton.disabled = false;
            recordButton.innerHTML = originalText;
        }, 5000);
    } else {
        // Fallback: submit form directly
        document.getElementById('recordPaymentForm').submit();
    }
}

// Payment method selection handler for button-based UI with check indicators
function selectPaymentMethod(method, buttonElement) {
    console.log('selectPaymentMethod called with method:', method);
    const hiddenInput = document.getElementById('selected_payment_method');
    const currentValue = hiddenInput.value;
    const isCurrentlySelected = currentValue === method;
    
    console.log('currentValue:', currentValue, 'isCurrentlySelected:', isCurrentlySelected);
    
    // If clicking the same method that's already selected, deselect it
    if (isCurrentlySelected) {
        console.log('Deselecting method:', method);
        // Hide check indicator
        const checkIndicator = buttonElement.querySelector('.selected-indicator');
        if (checkIndicator) {
            checkIndicator.classList.add('opacity-0');
        }
        
        // Clear the hidden input value
        hiddenInput.value = '';
        
        // Hide all method-specific fields
        document.querySelectorAll('.method-specific-fields').forEach(field => {
            field.classList.add('hidden');
        });
        
        // Clear required attributes
        document.getElementById('online_provider').required = false;
        document.getElementById('check_number').required = false;
        document.getElementById('bank_name').required = false;
        
        return;
    }
    
    console.log('Selecting method:', method);
    
    // Hide check indicators from all buttons
    document.querySelectorAll('.selected-indicator').forEach(indicator => {
        indicator.classList.add('opacity-0');
    });
    
    // Show check indicator on selected button
    const checkIndicator = buttonElement.querySelector('.selected-indicator');
    if (checkIndicator) {
        checkIndicator.classList.remove('opacity-0');
    }
    
    // Set the hidden input value
    hiddenInput.value = method;
    
    // Hide all method-specific fields
    document.querySelectorAll('.method-specific-fields').forEach(field => {
        field.classList.add('hidden');
    });
    
    // Show relevant fields and set required attributes
    if (method === 'online') {
        console.log('Setting up online fields');
        const onlineFields = document.getElementById('online_fields');
        if (onlineFields) {
            onlineFields.classList.remove('hidden');
            document.getElementById('online_provider').required = true;
        }
        document.getElementById('check_number').required = false;
        document.getElementById('bank_name').required = false;
    } else if (method === 'check') {
        console.log('Setting up check fields');
        const checkFields = document.getElementById('check_fields');
        console.log('checkFields element:', checkFields);
        if (checkFields) {
            checkFields.classList.remove('hidden');
            document.getElementById('check_number').required = true;
            document.getElementById('bank_name').required = true;
        }
        document.getElementById('online_provider').required = false;
    } else {
        console.log('Setting up cash method');
        // Cash method - hide all additional fields
        document.getElementById('online_provider').required = false;
        document.getElementById('check_number').required = false;
        document.getElementById('bank_name').required = false;
    }
}

// Legacy function for backward compatibility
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
    const amountField = document.getElementById('modal_amount');
    const loadingIcon = document.getElementById('amount-loading');
    const checkIcon = document.getElementById('amount-check');
    const balanceDisplay = document.getElementById('balance-display');
    const balanceAmount = document.getElementById('modal_balance_amount');
    const tenantInfo = document.getElementById('modal_tenant_info');
    
    if (selectElement.value) {
        const selectedOption = selectElement.options[selectElement.selectedIndex];
        const amount = selectedOption.dataset.amount;
        const tenant = selectedOption.dataset.tenant;
        const unit = selectedOption.dataset.unit;
        
        if (amount && amount !== 'undefined' && amount !== '') {
            // Show loading briefly
            loadingIcon.classList.remove('hidden');
            amountField.disabled = true;
            
            // Show balance display
            balanceDisplay.classList.remove('hidden');
            balanceAmount.textContent = '₱' + parseFloat(amount).toFixed(2);
            tenantInfo.textContent = `${tenant} - ${unit}`;
            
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
        // Clear amount and hide balance display
        amountField.value = '';
        loadingIcon.classList.add('hidden');
        checkIcon.classList.add('hidden');
        balanceDisplay.classList.add('hidden');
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
    const amountField = document.getElementById('modal_amount');
    const resetBtn = document.getElementById('reset-amount-btn');
    const checkIcon = document.getElementById('amount-check');
    const loadingIcon = document.getElementById('amount-loading');
    
    // Hide loading icon
    loadingIcon.classList.add('hidden');
    
    // Show reset button if amount is different from invoice amount
    const invoiceSelect = document.getElementById('modal_invoice_id');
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
    console.log('View payment clicked for ID:', paymentId);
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
    console.log('Print receipt clicked for ID:', paymentId);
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
    console.log('View payment history clicked for ID:', paymentId);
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

<!-- Payment Confirmation Modal -->
<div class="modal fade" id="confirmPaymentModal" tabindex="-1" aria-labelledby="confirmPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-800 rounded-t-xl">
                <div class="flex items-center justify-between">
                    <h5 class="modal-title text-base font-semibold text-white" id="confirmPaymentModalLabel">
                        <i class="bi bi-check-circle mr-2"></i>Confirm Payment Recording
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            
            <div class="p-4">
                <div class="mb-4">
                    <div class="flex items-center mb-3">
                        <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                            <i class="bi bi-info-circle text-blue-600 text-lg"></i>
                        </div>
                        <div>
                            <h6 class="text-sm font-semibold text-gray-900">Please review payment details</h6>
                            <p class="text-xs text-gray-600">Confirm the payment information before recording</p>
                        </div>
                    </div>
                </div>
                
                <div id="paymentConfirmationDetails" class="bg-gray-50 rounded-lg p-3 mb-4">
                    <!-- Payment details will be populated here -->
                </div>
                
                <div class="flex items-center justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg mr-1"></i>
                        Cancel
                    </button>
                    <button type="button" onclick="proceedWithPaymentRecording()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 disabled:opacity-50 disabled:cursor-not-allowed">
                        <i class="bi bi-check-circle mr-1"></i>
                        Confirm & Record Payment
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>

