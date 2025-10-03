<?php
/**
 * Tenant Payment History Report
 * Individual tenant payment patterns and history analysis
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenant Payment History';

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$tenant_id = $_GET['tenant_id'] ?? '';
$status = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

try {
    $db = Database::getInstance();
    
    // Build search query
    $whereClause = '';
    $params = [];
    
    if (!empty($search)) {
        $whereClause = "WHERE (usr.name LIKE ? OR usr.email LIKE ? OR usr.phone LIKE ?)";
        $searchTerm = "%$search%";
        $params = [$searchTerm, $searchTerm, $searchTerm];
    }
    
    if (!empty($tenant_id)) {
        $whereClause = empty($whereClause) ? "WHERE t.id = ?" : $whereClause . " AND t.id = ?";
        $params[] = $tenant_id;
    }
    
    if (!empty($status)) {
        $whereClause = empty($whereClause) ? "WHERE i.status = ?" : $whereClause . " AND i.status = ?";
        $params[] = $status;
    }
    
    if (!empty($date_from)) {
        $whereClause = empty($whereClause) ? "WHERE DATE(p.paid_at) >= ?" : $whereClause . " AND DATE(p.paid_at) >= ?";
        $params[] = $date_from;
    }
    
    if (!empty($date_to)) {
        $whereClause = empty($whereClause) ? "WHERE DATE(p.paid_at) <= ?" : $whereClause . " AND DATE(p.paid_at) <= ?";
        $params[] = $date_to;
    }
    
    // Get total count
    $countSql = "
        SELECT COUNT(DISTINCT p.id) as total 
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        $whereClause
    ";
    $stmt = $db->prepare($countSql);
    $stmt->execute($params);
    $totalPayments = $stmt->fetch()['total'];
    
    $totalPages = ceil($totalPayments / $limit);
    
    // Get payment history with comprehensive information
    $sql = "
        SELECT 
            p.id as payment_id,
            p.amount as payment_amount,
            p.paid_at as payment_date,
            p.payment_method,
            p.reference_no as reference_number,
            p.notes as payment_notes,
            
            -- Invoice information
            i.id as invoice_id,
            i.invoice_no as invoice_number,
            i.total_due as invoice_total,
            i.due_date as invoice_due_date,
            i.status as invoice_status,
            i.invoice_type,
            
            -- Tenant information
            t.id as tenant_id,
            usr.name as tenant_name,
            usr.email as tenant_email,
            usr.phone as tenant_phone,
            
            -- Lease information
            l.id as lease_id,
            l.rent_amount as monthly_rent,
            l.start_date as lease_start,
            l.end_date as lease_end,
            
            -- Unit and property information
            u.unit_code,
            prop.name as property_name,
            COALESCE(prop.property_type, 'residential') as property_type,
            prop.address as property_address,
            
            -- Payment analysis
            DATEDIFF(p.paid_at, i.due_date) as days_late,
            CASE 
                WHEN p.paid_at <= i.due_date THEN 'On Time'
                WHEN DATEDIFF(p.paid_at, i.due_date) <= 7 THEN '1-7 Days Late'
                WHEN DATEDIFF(p.paid_at, i.due_date) <= 30 THEN '8-30 Days Late'
                ELSE 'Over 30 Days Late'
            END as payment_timeliness
            
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties prop ON u.property_id = prop.id
        $whereClause
        ORDER BY p.paid_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($params, [$limit, $offset]));
    $payments = $stmt->fetchAll();
    
    // Get tenants for filter dropdown
    $stmt = $db->prepare("
        SELECT DISTINCT t.id, usr.name 
        FROM tenants t
        JOIN users usr ON t.user_id = usr.id
        ORDER BY usr.name
    ");
    $stmt->execute();
    $tenants = $stmt->fetchAll();
    
    // Get payment statistics
    $statsSql = "
        SELECT 
            COUNT(*) as total_payments,
            SUM(p.amount) as total_amount,
            AVG(p.amount) as average_payment,
            COUNT(CASE WHEN p.paid_at <= i.due_date THEN 1 END) as on_time_payments,
            COUNT(CASE WHEN p.paid_at > i.due_date THEN 1 END) as late_payments
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        $whereClause
    ";
    $stmt = $db->prepare($statsSql);
    $stmt->execute($params);
    $stats = $stmt->fetch() ?: ['total_payments' => 0, 'total_amount' => 0, 'average_payment' => 0, 'on_time_payments' => 0, 'late_payments' => 0];
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load payment data: ' . $e->getMessage());
    $payments = [];
    $totalPayments = 0;
    $totalPages = 1;
    $tenants = [];
    $stats = ['total_payments' => 0, 'total_amount' => 0, 'average_payment' => 0, 'on_time_payments' => 0, 'late_payments' => 0];
}

include __DIR__ . '/../views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-clock-history mr-2 text-primary-600"></i>
                    Tenant Payment History
                </h1>
                <p class="mt-1 text-xs text-gray-600">
                    Individual tenant payment patterns and history analysis
                </p>
            </div>
            <div class="mt-2 sm:mt-0 flex space-x-2">
                <a href="reports.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Reports
                </a>
                <button onclick="window.print()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-printer mr-1"></i>
                    Print Report
                </button>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-4 py-2">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Payment Statistics -->
    <div class="px-4 mb-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
            <!-- Total Payments -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-credit-card text-blue-600 text-lg"></i>
                        </div>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-xs font-medium text-gray-500">Total Payments</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo number_format($stats['total_payments']); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Total Amount -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-wallet2 text-green-600 text-lg"></i>
                        </div>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-xs font-medium text-gray-500">Total Amount</p>
                        <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($stats['total_amount'], 0); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Average Payment -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-graph-up text-purple-600 text-lg"></i>
                        </div>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-xs font-medium text-gray-500">Average Payment</p>
                        <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($stats['average_payment'], 0); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- On Time Payments -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-emerald-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-check-circle text-emerald-600 text-lg"></i>
                        </div>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-xs font-medium text-gray-500">On Time</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo number_format($stats['on_time_payments']); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Late Payments -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-red-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-exclamation-triangle text-red-600 text-lg"></i>
                        </div>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-xs font-medium text-gray-500">Late Payments</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo number_format($stats['late_payments']); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Search and Filter Section -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                <h3 class="text-base font-semibold text-white flex items-center">
                    <i class="bi bi-funnel mr-2"></i>
                    Search & Filters
                </h3>
            </div>
            <div class="p-4">
                <form method="GET" class="space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Search Tenants</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <i class="bi bi-search text-gray-400 text-sm"></i>
                                </div>
                                <input type="text" name="search" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                       placeholder="Search by name, email, or phone..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Tenant</label>
                            <select name="tenant_id" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">All Tenants</option>
                                <?php foreach ($tenants as $tenant): ?>
                                    <option value="<?php echo $tenant['id']; ?>" <?php echo $tenant_id == $tenant['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tenant['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Invoice Status</label>
                            <select name="status" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">All Statuses</option>
                                <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                                <option value="unpaid" <?php echo $status === 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                                <option value="partial" <?php echo $status === 'partial' ? 'selected' : ''; ?>>Partial</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Date From</label>
                            <input type="date" name="date_from" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                   value="<?php echo htmlspecialchars($date_from); ?>">
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Date To</label>
                            <input type="date" name="date_to" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                   value="<?php echo htmlspecialchars($date_to); ?>">
                        </div>
                    </div>
                    
                    <div class="flex justify-between items-center">
                        <button type="submit" class="inline-flex items-center px-4 py-2 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                            <i class="bi bi-search mr-1"></i>
                            Search Payments
                        </button>
                        
                        <?php if (!empty($search) || !empty($tenant_id) || !empty($status) || !empty($date_from) || !empty($date_to)): ?>
                            <a href="report_tenant_payments.php" class="text-sm text-primary-600 hover:text-primary-700">
                                <i class="bi bi-x-circle mr-1"></i>Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
                
                <!-- Results Summary -->
                <div class="mt-3">
                    <span class="text-sm text-gray-600">
                        Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalPayments); ?> 
                        of <?php echo $totalPayments; ?> payments
                    </span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Payment History Table -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-clock-history text-primary-600 mr-2"></i>
                    Payment History
                </h3>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full table-modern">
                    <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                        <tr>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-person text-gray-500 text-xs"></i>
                                    <span class="text-xs">Tenant</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-receipt text-gray-500 text-xs"></i>
                                    <span class="text-xs">Invoice</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                    <span class="text-xs">Payment</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                    <span class="text-xs">Payment Date</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-building text-gray-500 text-xs"></i>
                                    <span class="text-xs">Property & Unit</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-flag text-gray-500 text-xs"></i>
                                    <span class="text-xs">Invoice Status</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-gear text-gray-500 text-xs"></i>
                                    <span class="text-xs">Actions</span>
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        <?php if (empty($payments)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center">
                                        <i class="bi bi-credit-card text-4xl text-gray-400 mb-2"></i>
                                        <h3 class="text-lg font-medium text-gray-900 mb-1">No Payments Found</h3>
                                        <p class="text-sm text-gray-500">
                                            <?php echo (!empty($search) || !empty($tenant_id) || !empty($status) || !empty($date_from) || !empty($date_to)) ? 
                                                'No payments match your search criteria.' : 
                                                'No payments have been recorded yet.'; ?>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payments as $payment): ?>
                                <tr class="hover:bg-gradient-to-r hover:from-blue-50/30 hover:to-indigo-50/30 transition-all duration-200 group">
                                    <!-- Tenant Information -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-bold text-gray-900 group-hover:text-blue-600 transition-colors">
                                                <?php echo htmlspecialchars($payment['tenant_name']); ?>
                                            </div>
                                            <div class="text-xs text-gray-500 mt-1">
                                                <i class="bi bi-envelope mr-1 text-xs"></i>
                                                <?php echo htmlspecialchars($payment['tenant_email']); ?>
                                            </div>
                                            <?php if (!empty($payment['tenant_phone'])): ?>
                                                <div class="text-xs text-gray-500">
                                                    <i class="bi bi-telephone mr-1 text-xs"></i>
                                                    <?php echo htmlspecialchars($payment['tenant_phone']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Invoice Information -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($payment['invoice_number']); ?></div>
                                            <div class="text-xs text-gray-500">₱<?php echo number_format($payment['invoice_total'], 0); ?></div>
                                            <div class="text-xs text-gray-500">
                                                <i class="bi bi-tag mr-1 text-xs"></i>
                                                <?php echo ucwords(str_replace('_', ' ', $payment['invoice_type'])); ?>
                                            </div>
                                            <div class="text-xs text-gray-500">
                                                Due: <?php echo formatDate($payment['invoice_due_date']); ?>
                                            </div>
                                        </div>
                                    </td>
                                    
                                    <!-- Payment Information -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-bold text-gray-900">₱<?php echo number_format($payment['payment_amount'], 0); ?></div>
                                            <div class="text-xs text-gray-500">
                                                <i class="bi bi-credit-card mr-1 text-xs"></i>
                                                <?php 
                                                $method = strtolower($payment['method']);
                                                switch($method) {
                                                    case 'cash':
                                                        echo 'Cash';
                                                        break;
                                                    case 'online':
                                                    case 'gcash_qr':
                                                    case 'bank_transfer':
                                                        echo 'Online';
                                                        break;
                                                    case 'check':
                                                        echo 'Check';
                                                        break;
                                                    default:
                                                        echo ucfirst($method);
                                                }
                                                ?>
                                            </div>
                                            <?php if (!empty($payment['reference_number'])): ?>
                                                <div class="text-xs text-gray-500">
                                                    Ref: <?php echo htmlspecialchars($payment['reference_number']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Payment Date -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-semibold text-gray-900"><?php echo formatDate($payment['payment_date']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo date('g:i A', strtotime($payment['payment_date'])); ?></div>
                                            
                                            <!-- Payment Timeliness -->
                                            <?php if ($payment['days_late'] > 0): ?>
                                                <div class="mt-1">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 border border-red-200">
                                                        <i class="bi bi-clock mr-1 text-xs"></i>
                                                        <?php echo $payment['days_late']; ?> days late
                                                    </span>
                                                </div>
                                            <?php elseif ($payment['days_late'] <= 0): ?>
                                                <div class="mt-1">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 border border-green-200">
                                                        <i class="bi bi-check-circle mr-1 text-xs"></i>
                                                        On Time
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Property & Unit -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($payment['unit_code']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($payment['property_name']); ?></div>
                                            <div class="text-xs text-gray-500">
                                                <i class="bi bi-building mr-1 text-xs"></i>
                                                <?php echo ucfirst($payment['property_type']); ?>
                                            </div>
                                        </div>
                                    </td>
                                    
                                    <!-- Invoice Status -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <?php
                                            $statusClass = '';
                                            $statusText = '';
                                            $statusIcon = '';
                                            
                                            switch ($payment['invoice_status']) {
                                                case 'paid':
                                                    $statusClass = 'bg-green-100 text-green-800 border-green-200';
                                                    $statusText = 'Paid';
                                                    $statusIcon = 'check-circle';
                                                    break;
                                                case 'unpaid':
                                                    $statusClass = 'bg-red-100 text-red-800 border-red-200';
                                                    $statusText = 'Unpaid';
                                                    $statusIcon = 'x-circle';
                                                    break;
                                                case 'partial':
                                                    $statusClass = 'bg-yellow-100 text-yellow-800 border-yellow-200';
                                                    $statusText = 'Partial';
                                                    $statusIcon = 'clock';
                                                    break;
                                                default:
                                                    $statusClass = 'bg-gray-100 text-gray-800 border-gray-200';
                                                    $statusText = ucfirst($payment['invoice_status']);
                                                    $statusIcon = 'circle';
                                            }
                                            ?>
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium border <?php echo $statusClass; ?>">
                                                <i class="bi bi-<?php echo $statusIcon; ?> mr-1 text-xs"></i>
                                                <?php echo $statusText; ?>
                                            </span>
                                        </div>
                                    </td>
                                    
                                    <!-- Actions -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="d-flex flex-column align-items-center">
                                            <!-- First Row: View Invoice and View Payment -->
                                            <div class="d-flex mb-1">
                                                <a href="invoice_view.php?id=<?php echo $payment['invoice_id']; ?>" class="btn btn-sm btn-outline-primary me-1" title="View Invoice">
                                                    <i class="bi bi-receipt" style="font-size: 1rem;"></i>
                                                </a>
                                                <a href="payment_view.php?id=<?php echo $payment['payment_id']; ?>" class="btn btn-sm btn-outline-info" title="View Payment">
                                                    <i class="bi bi-eye" style="font-size: 1rem;"></i>
                                                </a>
                                            </div>
                                            
                                            <!-- Second Row: View Tenant and Print -->
                                            <div class="d-flex">
                                                <a href="tenant_view.php?id=<?php echo $payment['tenant_id']; ?>" class="btn btn-sm btn-outline-success me-1" title="View Tenant">
                                                    <i class="bi bi-person" style="font-size: 1rem;"></i>
                                                </a>
                                                <button onclick="printPayment(<?php echo $payment['payment_id']; ?>)" class="btn btn-sm btn-outline-warning" title="Print Receipt">
                                                    <i class="bi bi-printer" style="font-size: 1rem;"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="px-4 py-3 border-t border-gray-200">
                    <nav class="flex items-center justify-between">
                        <div class="flex-1 flex justify-between sm:hidden">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&tenant_id=<?php echo urlencode($tenant_id); ?>&status=<?php echo urlencode($status); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>" 
                                   class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                    Previous
                                </a>
                            <?php endif; ?>
                            <?php if ($page < $totalPages): ?>
                                <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&tenant_id=<?php echo urlencode($tenant_id); ?>&status=<?php echo urlencode($status); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>" 
                                   class="ml-3 relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                    Next
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm text-gray-700">
                                    Showing page <span class="font-medium"><?php echo $page; ?></span> of <span class="font-medium"><?php echo $totalPages; ?></span>
                                </p>
                            </div>
                            <div>
                                <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                        <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&tenant_id=<?php echo urlencode($tenant_id); ?>&status=<?php echo urlencode($status); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>" 
                                           class="relative inline-flex items-center px-4 py-2 border text-sm font-medium <?php echo $i === $page ? 'z-10 bg-primary-50 border-primary-500 text-primary-600' : 'bg-white border-gray-300 text-gray-500 hover:bg-gray-50'; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    <?php endfor; ?>
                                </nav>
                            </div>
                        </div>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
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

/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }
    
    .table-modern {
        box-shadow: none;
        border: 1px solid #ddd;
    }
    
    .table-modern tbody tr:hover {
        background: #f8f9fa !important;
        transform: none;
        box-shadow: none;
    }
}
</style>

<script>
function printPayment(paymentId) {
    // Open payment print page in new window for printing
    window.open('payment_print.php?id=' + paymentId, '_blank', 'width=800,height=600');
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
