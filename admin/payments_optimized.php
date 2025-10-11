<?php
/**
 * eLease - Payments Management (OPTIMIZED)
 * Modern admin page for managing tenant payments with 3-tier archive system
 * 
 * Performance Optimizations:
 * - Smart filtering (recent payments prioritized)
 * - Archive system for old payments
 * - Optimized queries with proper indexing
 * - Payment analytics dashboard
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/helpers/billing_functions.php';
require_once __DIR__ . '/../app/helpers/payment_archive_functions.php';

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
                            INSERT INTO payments (invoice_id, lease_id, amount, method, payment_method, or_number, gcash_reference, check_number, bank_name, paid_at, created_at, notes, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, 'active')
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
                            $paymentDate . ' ' . date('H:i:s'),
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
                
            case 'manual_archive':
                $archiveType = $_POST['archive_type'] ?? 'recent';
                $daysOld = intval($_POST['days_old'] ?? 180);
                
                try {
                    $result = archivePayments($daysOld, $archiveType, $_SESSION['user_id']);
                    
                    if ($result['success']) {
                        setFlashMessage('success', $result['message']);
                    } else {
                        setFlashMessage('error', $result['message']);
                    }
                    
                    header('Location: payments.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Archive failed: ' . $e->getMessage());
                }
                break;
                
            case 'restore_payment':
                $originalId = intval($_POST['original_id'] ?? 0);
                $archiveType = $_POST['archive_type'] ?? 'recent';
                
                try {
                    $result = restorePaymentFromArchive($originalId, $archiveType, $_SESSION['user_id']);
                    
                    if ($result['success']) {
                        setFlashMessage('success', $result['message']);
                    } else {
                        setFlashMessage('error', $result['message']);
                    }
                    
                    header('Location: payments.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Restore failed: ' . $e->getMessage());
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

// Get payments data with smart filtering - OPTIMIZED FOR PERFORMANCE
$search = $_GET['search'] ?? '';
$method = $_GET['method'] ?? '';
$period = $_GET['period'] ?? '';
$invoiceId = $_GET['invoice_id'] ?? '';
$showArchived = $_GET['show_archived'] ?? '';
$archiveType = $_GET['archive_type'] ?? 'recent';
$showVoided = isset($_GET['show_voided']) && $_GET['show_voided'] === '1';

try {
    $db = Database::getInstance();
    
    // Get archive statistics
    $archiveStats = getPaymentArchiveStatistics();
    
    // If showing archived payments, use archive functions
    if ($showArchived === '1') {
        $filters = [
            'search' => $search
        ];
        
        $archiveResult = getArchivedPayments($archiveType, 1, 100, $filters);
        
        if (isset($archiveResult['error'])) {
            throw new Exception($archiveResult['error']);
        }
        
        $payments = $archiveResult['payments'];
        $totalPayments = $archiveResult['total'];
        
    } else {
        // Build optimized query for active payments only
        $whereConditions = [];
        $params = [];
        
        if (!empty($search)) {
            $whereConditions[] = "(usr.name LIKE ? OR u.unit_code LIKE ? OR p.or_number LIKE ?)";
            $searchTerm = "%{$search}%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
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
        } else {
            // Default: Show only recent payments (last 30 days) for performance
            $whereConditions[] = "p.paid_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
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
        
        // Optimized query - only essential fields for list view
        $payments = $db->fetchAll("
            SELECT p.id, p.amount, p.method, p.payment_method, p.or_number, p.paid_at, p.status,
                   p.check_number, p.bank_name, p.gcash_reference,
                   i.invoice_no, i.invoice_type,
                   usr.name as tenant_name, usr.email as tenant_email,
                   u.unit_code, prop.name as property_name,
                   l.id as lease_id, l.status as lease_status
            FROM payments p
            JOIN leases l ON p.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties prop ON u.property_id = prop.id
            LEFT JOIN invoices i ON p.invoice_id = i.id
            {$whereClause}
            ORDER BY p.paid_at DESC
            LIMIT 100
        ", $params);
        
        $totalPayments = count($payments);
    }
    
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
    
    // Get optimized statistics (only recent data)
    $stats = $db->fetch("
        SELECT 
            COUNT(*) as total_payments,
            COUNT(CASE WHEN DATE(paid_at) = CURDATE() THEN 1 END) as today_count,
            COUNT(CASE WHEN method = 'cash' THEN 1 END) as cash_count,
            COUNT(CASE WHEN method = 'online' THEN 1 END) as online_count,
            COUNT(CASE WHEN method = 'check' THEN 1 END) as check_count,
            SUM(amount) as total_amount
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
    
    // Get payment analytics
    $analytics = getPaymentAnalytics('daily', 7);
    
} catch (Exception $e) {
    $payments = [];
    $invoices = [];
    $stats = ['total_payments' => 0, 'today_count' => 0, 'cash_count' => 0, 'online_count' => 0, 'check_count' => 0, 'active_tenants' => 0, 'total_amount' => 0];
    $archiveStats = [];
    $analytics = ['success' => false];
    setFlashMessage('error', 'Failed to load payments data: ' . $e->getMessage());
}

include __DIR__ . '/../app/views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Payments Management</h1>
                <p class="text-sm text-gray-600 mt-1">Record and track tenant payments with archive system</p>
            </div>
            <div class="mt-2 sm:mt-0 flex space-x-2">
                <a href="dashboard.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Dashboard
                </a>
                <button onclick="openRecordPaymentModal()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-plus-circle mr-1"></i>
                    Record Payment
                </button>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <?php if (isset($_SESSION['flash_message'])): ?>
        <div class="px-4 py-2">
            <div class="alert alert-<?php echo $_SESSION['flash_type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['flash_message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
        <?php unset($_SESSION['flash_message'], $_SESSION['flash_type']); ?>
    <?php endif; ?>

    <!-- Archive Statistics Dashboard -->
    <?php if (!empty($archiveStats) && !isset($archiveStats['error'])): ?>
    <div class="px-4 py-3">
        <div class="bg-gradient-to-r from-green-50 to-emerald-50 rounded-lg p-4 border border-green-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-medium text-green-900">Payment Archive System Status</h3>
                    <p class="text-xs text-green-700 mt-1">3-Tier Archive Strategy: Active → Recent → Long-term</p>
                </div>
                <div class="flex space-x-4 text-sm">
                    <div class="text-center">
                        <div class="text-lg font-bold text-green-900"><?php echo number_format($archiveStats['active']['count'] ?? 0); ?></div>
                        <div class="text-xs text-green-600">Active</div>
                    </div>
                    <div class="text-center">
                        <div class="text-lg font-bold text-blue-700"><?php echo number_format($archiveStats['recent_archive']['count'] ?? 0); ?></div>
                        <div class="text-xs text-blue-600">Recent Archive</div>
                    </div>
                    <div class="text-center">
                        <div class="text-lg font-bold text-purple-700"><?php echo number_format($archiveStats['longterm_archive']['count'] ?? 0); ?></div>
                        <div class="text-xs text-purple-600">Long-term Archive</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Payment Analytics Dashboard -->
    <?php if ($analytics['success'] && !empty($analytics['analytics'])): ?>
    <div class="px-4 py-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <h3 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                <i class="bi bi-graph-up mr-2 text-blue-600"></i>
                Payment Analytics (Last 7 Days)
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <?php foreach (array_slice($analytics['analytics'], 0, 3) as $day): ?>
                <div class="text-center p-3 bg-gray-50 rounded-lg">
                    <div class="text-xs text-gray-600"><?php echo date('M j', strtotime($day['period'])); ?></div>
                    <div class="text-lg font-bold text-gray-900">₱<?php echo number_format($day['total_amount'], 0); ?></div>
                    <div class="text-xs text-gray-500"><?php echo $day['total_payments']; ?> payments</div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Performance Metrics -->
    <div class="px-4 py-2">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Total Payments -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-credit-card text-2xl text-blue-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Total Payments (30 days)</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo number_format($stats['total_payments']); ?></p>
                        <p class="text-xs text-gray-500">₱<?php echo number_format($stats['total_amount'], 2); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Active Tenants -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-people text-2xl text-green-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Active Tenants</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo $stats['active_tenants'] ?? 0; ?></p>
                        <p class="text-xs text-gray-500">Currently renting</p>
                    </div>
                </div>
            </div>
            
            <!-- Today's Payments -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-calendar-day text-2xl text-cyan-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Today's Payments</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo $stats['today_count'] ?? 0; ?></p>
                        <p class="text-xs text-gray-500">Payments received today</p>
                    </div>
                </div>
            </div>
            
            <!-- Payment Methods -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-pie-chart text-2xl text-yellow-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Payment Methods</p>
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
                </div>
            </div>
        </div>
    </div>

    <!-- Archive Management Controls -->
    <div class="px-4 py-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-sm font-medium text-gray-900">Archive Management</h3>
                    <p class="text-xs text-gray-600 mt-1">Manage payment archiving and restoration</p>
                </div>
                <div class="mt-2 sm:mt-0 flex space-x-2">
                    <button onclick="toggleArchiveView()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                        <i class="bi bi-archive mr-1"></i>
                        <?php echo $showArchived ? 'Show Active' : 'Show Archived'; ?>
                    </button>
                    <button onclick="openArchiveModal()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700">
                        <i class="bi bi-box-arrow-down mr-1"></i>
                        Manual Archive
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Search and Filters -->
    <div class="px-4 py-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <form method="GET" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                    <!-- Search -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Search</label>
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Tenant, unit, OR#" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <!-- Payment Method Filter -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Method</label>
                        <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">All Methods</option>
                            <option value="cash" <?php echo $method === 'cash' ? 'selected' : ''; ?>>Cash</option>
                            <option value="online" <?php echo $method === 'online' ? 'selected' : ''; ?>>Online</option>
                            <option value="check" <?php echo $method === 'check' ? 'selected' : ''; ?>>Check</option>
                        </select>
                    </div>
                    
                    <!-- Period Filter -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Period</label>
                        <select name="period" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Last 30 Days</option>
                            <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="week" <?php echo $period === 'week' ? 'selected' : ''; ?>>This Week</option>
                            <option value="month" <?php echo $period === 'month' ? 'selected' : ''; ?>>This Month</option>
                        </select>
                    </div>
                    
                    <!-- Invoice Filter -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Invoice</label>
                        <select name="invoice_id" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">All Invoices</option>
                            <?php foreach ($invoices as $invoice): ?>
                                <option value="<?php echo $invoice['id']; ?>" <?php echo $invoiceId == $invoice['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($invoice['invoice_no']); ?> - <?php echo htmlspecialchars($invoice['tenant_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Voided Payments -->
                    <div class="flex items-end">
                        <div class="flex items-center bg-red-50 p-2 rounded border border-red-200">
                            <input type="checkbox" 
                                   id="show_voided" 
                                   name="show_voided" 
                                   value="1" 
                                   <?php echo $showVoided ? 'checked' : ''; ?>
                                   class="h-4 w-4 text-red-600 focus:ring-red-500 border-red-300 rounded">
                            <label for="show_voided" class="ml-2 text-xs font-medium text-red-700">
                                <i class="bi bi-eye-slash mr-1"></i>Show voided
                            </label>
                        </div>
                    </div>
                </div>
                
                <!-- Hidden fields for archive view -->
                <?php if ($showArchived): ?>
                    <input type="hidden" name="show_archived" value="1">
                    <input type="hidden" name="archive_type" value="<?php echo htmlspecialchars($archiveType); ?>">
                <?php endif; ?>
                
                <div class="flex justify-end space-x-2">
                    <a href="payments.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                        <i class="bi bi-arrow-clockwise mr-1"></i>
                        Reset
                    </a>
                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700">
                        <i class="bi bi-search mr-1"></i>
                        Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Payments List -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-credit-card mr-2"></i>
                    <?php echo $showArchived ? 'Archived Payments' : 'Active Payments'; ?>
                    <span class="ml-2 text-sm font-normal text-gray-500">(<?php echo number_format($totalPayments); ?> total)</span>
                </h3>
            </div>
            
            <?php if (empty($payments)): ?>
                <div class="text-center py-8">
                    <i class="bi bi-credit-card text-4xl text-gray-400 mb-4"></i>
                    <h3 class="text-lg font-medium text-gray-900 mb-2">No payments found</h3>
                    <p class="text-gray-500">Try adjusting your search criteria or record a new payment.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">OR#</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($payments as $payment): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($payment['tenant_name']); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars($payment['tenant_email']); ?></div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                            <?php echo htmlspecialchars($payment['unit_code']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['invoice_no'] ?? 'N/A'); ?></div>
                                        <?php if ($payment['invoice_type']): ?>
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                                <?php echo ucfirst($payment['invoice_type']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="text-sm font-semibold text-green-600">₱<?php echo number_format($payment['amount'], 2); ?></span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php
                                        $methodClasses = '';
                                        $methodIcon = '';
                                        $methodText = '';
                                        
                                        switch (strtolower($payment['method'])) {
                                            case 'cash':
                                                $methodClasses = 'bg-green-100 text-green-800';
                                                $methodIcon = 'bi-cash';
                                                $methodText = 'Cash';
                                                break;
                                            case 'online':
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
                                                $methodText = ucfirst($payment['method']);
                                        }
                                        ?>
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $methodClasses; ?>">
                                            <i class="<?php echo $methodIcon; ?> mr-1"></i>
                                            <?php echo $methodText; ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['or_number']); ?></span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php
                                        $status = $payment['status'] ?? 'active';
                                        $statusClasses = '';
                                        $statusIcon = '';
                                        $statusText = '';
                                        
                                        switch ($status) {
                                            case 'active':
                                                $statusClasses = 'bg-green-100 text-green-800';
                                                $statusIcon = 'bi-check-circle';
                                                $statusText = 'Active';
                                                break;
                                            case 'void':
                                                $statusClasses = 'bg-red-100 text-red-800';
                                                $statusIcon = 'bi-x-circle';
                                                $statusText = 'Void';
                                                break;
                                            case 'refunded':
                                                $statusClasses = 'bg-yellow-100 text-yellow-800';
                                                $statusIcon = 'bi-arrow-clockwise';
                                                $statusText = 'Refunded';
                                                break;
                                            default:
                                                $statusClasses = 'bg-gray-100 text-gray-800';
                                                $statusIcon = 'bi-question-circle';
                                                $statusText = ucfirst($status);
                                        }
                                        ?>
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $statusClasses; ?>">
                                            <i class="<?php echo $statusIcon; ?> mr-1"></i>
                                            <?php echo $statusText; ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm text-gray-900"><?php echo date('M j, Y', strtotime($payment['paid_at'])); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo date('H:i', strtotime($payment['paid_at'])); ?></div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex space-x-2">
                                            <button onclick="viewPayment(<?php echo $payment['id']; ?>)" 
                                                    class="text-primary-600 hover:text-primary-900 text-sm">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button onclick="printReceipt(<?php echo $payment['id']; ?>)" 
                                                    class="text-gray-600 hover:text-gray-900 text-sm">
                                                <i class="bi bi-printer"></i>
                                            </button>
                                            <?php if ($showArchived): ?>
                                                <button onclick="restorePayment(<?php echo $payment['original_id']; ?>, '<?php echo $archiveType; ?>')" 
                                                        class="text-green-600 hover:text-green-900 text-sm">
                                                    <i class="bi bi-arrow-up-circle"></i>
                                                </button>
                                            <?php endif; ?>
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
<div id="recordPaymentModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Record Payment</h3>
            </div>
            <form method="POST" class="px-6 py-4">
                <input type="hidden" name="action" value="add_payment">
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Invoice</label>
                        <select name="invoice_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Select Invoice</option>
                            <?php foreach ($invoices as $invoice): ?>
                                <option value="<?php echo $invoice['id']; ?>">
                                    <?php echo htmlspecialchars($invoice['invoice_no'] . ' - ' . $invoice['tenant_name'] . ' (' . $invoice['unit_code'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Amount (₱)</label>
                        <input type="number" name="amount" step="0.01" min="0" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                        <select name="payment_method" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Select Method</option>
                            <option value="cash">Cash</option>
                            <option value="online">Online</option>
                            <option value="check">Check</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Payment Date</label>
                        <input type="date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">OR# (Official Receipt)</label>
                        <input type="text" name="or_number" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                        <textarea name="notes" rows="3" 
                                  class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500"></textarea>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeRecordPaymentModal()" 
                            class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-primary-600 text-white rounded-md text-sm font-medium hover:bg-primary-700">
                        Record Payment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Archive Management Modal -->
<div id="archiveModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Manual Archive</h3>
            </div>
            <form method="POST" class="px-6 py-4">
                <input type="hidden" name="action" value="manual_archive">
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Archive Type</label>
                        <select name="archive_type" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="recent">Recent Archive (6 months)</option>
                            <option value="longterm">Long-term Archive (2+ years)</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Days Old</label>
                        <input type="number" name="days_old" value="180" min="30" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <p class="text-xs text-gray-500 mt-1">Archive payments older than this many days</p>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeArchiveModal()" 
                            class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-green-600 text-white rounded-md text-sm font-medium hover:bg-green-700">
                        Archive Payments
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Modal functions
function openRecordPaymentModal() {
    document.getElementById('recordPaymentModal').classList.remove('hidden');
}

function closeRecordPaymentModal() {
    document.getElementById('recordPaymentModal').classList.add('hidden');
}

function openArchiveModal() {
    document.getElementById('archiveModal').classList.remove('hidden');
}

function closeArchiveModal() {
    document.getElementById('archiveModal').classList.add('hidden');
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

function restorePayment(originalId, archiveType) {
    if (confirm('Are you sure you want to restore this payment from the archive?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="restore_payment">
            <input type="hidden" name="original_id" value="${originalId}">
            <input type="hidden" name="archive_type" value="${archiveType}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function viewPayment(paymentId) {
    window.location.href = 'payment_view.php?id=' + paymentId;
}

function printReceipt(paymentId) {
    const printWindow = window.open(`payment_print.php?id=${paymentId}`, '_blank', 'width=800,height=600');
    printWindow.onload = function() {
        printWindow.print();
    };
}

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('fixed')) {
        e.target.classList.add('hidden');
    }
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
