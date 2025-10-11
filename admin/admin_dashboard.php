<?php
/**
 * eLease - Comprehensive KPI Dashboard
 * Real Estate Property Management Dashboard with Leasing Status
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'KPI Dashboard';

try {
    $db = Database::getInstance();
    
    // Debug: Check database connection
    if (!$db) {
        throw new Exception("Database connection failed");
    }
    
    // === REVENUE OVERVIEW DATA ===
    // Get monthly revenue and expenses for the last 12 months
    $revenueData = [];
    $expenseData = [];
    $revenueLabels = [];
    $totalRevenue = 0;
    $totalExpenses = 0;
    
    for ($i = 11; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $revenueLabels[] = date('M Y', strtotime("-$i months"));
        
        // Get monthly revenue (handle case where payments table might be empty)
        try {
            $stmt = $db->prepare("
                SELECT COALESCE(SUM(amount), 0) AS revenue
                FROM payments
                WHERE DATE_FORMAT(paid_at, '%Y-%m') = ?
            ");
            $stmt->execute([$month]);
            $revenue = (float)$stmt->fetch()['revenue'];
        } catch (Exception $e) {
            $revenue = 0;
        }
        $revenueData[] = $revenue;
        $totalRevenue += $revenue;
        
        // Get monthly expenses (handle case where expenses table might not exist)
        try {
            $stmt = $db->prepare("
                SELECT COALESCE(SUM(amount), 0) AS expenses
                FROM expenses
                WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?
            ");
            $stmt->execute([$month]);
            $expenses = (float)$stmt->fetch()['expenses'];
        } catch (Exception $e) {
            $expenses = 0;
        }
        $expenseData[] = $expenses;
        $totalExpenses += $expenses;
    }
    
    // Calculate revenue growth
    $currentMonthRevenue = end($revenueData);
    $previousMonthRevenue = $revenueData[count($revenueData) - 2] ?? 0;
    $revenueGrowth = $previousMonthRevenue > 0 ? (($currentMonthRevenue - $previousMonthRevenue) / $previousMonthRevenue) * 100 : 0;
    
    // Calculate expense growth
    $currentMonthExpenses = end($expenseData);
    $previousMonthExpenses = $expenseData[count($expenseData) - 2] ?? 0;
    $expenseGrowth = $previousMonthExpenses > 0 ? (($currentMonthExpenses - $previousMonthExpenses) / $previousMonthExpenses) * 100 : 0;
    
    // === PROPERTIES SUMMARY ===
    try {
        $stmt = $db->prepare("
            SELECT 
                COUNT(DISTINCT p.id) as total_properties,
                COUNT(DISTINCT u.id) as total_units,
                COUNT(DISTINCT CASE WHEN u.status = 'available' THEN u.id END) as vacant_units,
                COUNT(DISTINCT CASE WHEN u.status = 'occupied' THEN u.id END) as occupied_units,
                COUNT(DISTINCT CASE WHEN u.status = 'maintenance' THEN u.id END) as maintenance_units
            FROM properties p
            LEFT JOIN units u ON p.id = u.property_id
        ");
        $stmt->execute();
        $propertyStats = $stmt->fetch();
    } catch (Exception $e) {
        $propertyStats = ['total_properties' => 0, 'total_units' => 0, 'vacant_units' => 0, 'occupied_units' => 0, 'maintenance_units' => 0];
    }
    
    // === LAST 30 DAYS DATA ===
    try {
        $stmt = $db->prepare("
            SELECT 
                COALESCE(SUM(CASE WHEN p.status = 'completed' THEN p.amount ELSE 0 END), 0) as paid_invoices,
                COALESCE(SUM(CASE WHEN p.status = 'pending' THEN p.amount ELSE 0 END), 0) as open_invoices,
                COUNT(CASE WHEN p.status = 'completed' THEN 1 END) as paid_count,
                COUNT(CASE WHEN p.status = 'pending' THEN 1 END) as open_count
            FROM payments p
            WHERE p.paid_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        $stmt->execute();
        $paymentStats = $stmt->fetch();
    } catch (Exception $e) {
        $paymentStats = ['paid_invoices' => 0, 'open_invoices' => 0, 'paid_count' => 0, 'open_count' => 0];
    }
    
    // === RECENT TASKS (Maintenance Requests) ===
    try {
        $stmt = $db->prepare("
            SELECT mr.*, u.unit_code, p.name as property_name, usr.name as tenant_name
            FROM maintenance_requests mr
            LEFT JOIN units u ON mr.unit_id = u.id
            LEFT JOIN properties p ON u.property_id = p.id
            LEFT JOIN leases l ON u.id = l.unit_id AND l.status = 'active'
            LEFT JOIN tenants t ON l.tenant_id = t.id
            LEFT JOIN users usr ON t.user_id = usr.id
            WHERE mr.status IN ('open', 'in_progress')
            ORDER BY mr.created_at DESC
            LIMIT 5
        ");
        $stmt->execute();
        $recentTasks = $stmt->fetchAll();
    } catch (Exception $e) {
        $recentTasks = [];
    }
    
    // === EXPIRING LEASES ===
    try {
        $stmt = $db->prepare("
            SELECT 
                COUNT(CASE WHEN DATEDIFF(l.end_date, CURDATE()) <= 30 AND DATEDIFF(l.end_date, CURDATE()) > 0 THEN 1 END) as expiring_30_days,
                COUNT(CASE WHEN DATEDIFF(l.end_date, CURDATE()) BETWEEN 31 AND 60 THEN 1 END) as expiring_31_60_days,
                COUNT(CASE WHEN DATEDIFF(l.end_date, CURDATE()) BETWEEN 61 AND 90 THEN 1 END) as expiring_61_90_days,
                COUNT(CASE WHEN DATEDIFF(l.end_date, CURDATE()) > 90 THEN 1 END) as expiring_90_plus_days
            FROM leases l
            WHERE l.status = 'active' AND l.end_date > CURDATE()
        ");
        $stmt->execute();
        $expiringLeases = $stmt->fetch();
    } catch (Exception $e) {
        $expiringLeases = ['expiring_30_days' => 0, 'expiring_31_60_days' => 0, 'expiring_61_90_days' => 0, 'expiring_90_plus_days' => 0];
    }
    
    $totalExpiringLeases = $expiringLeases['expiring_30_days'] + $expiringLeases['expiring_31_60_days'] + 
                          $expiringLeases['expiring_61_90_days'] + $expiringLeases['expiring_90_plus_days'];
    
    // === OUTSTANDING BALANCES ===
    try {
        $stmt = $db->prepare("
            SELECT 
                COALESCE(SUM(i.amount - COALESCE(p.total_paid, 0)), 0) as total_outstanding,
                COUNT(DISTINCT i.id) as outstanding_invoices,
                COUNT(DISTINCT t.id) as tenants_with_balance
            FROM invoices i
            LEFT JOIN leases l ON i.lease_id = l.id
            LEFT JOIN tenants t ON l.tenant_id = t.id
            LEFT JOIN (
                SELECT invoice_id, SUM(amount) as total_paid
                FROM payments
                GROUP BY invoice_id
            ) p ON i.id = p.invoice_id
            WHERE i.status = 'unpaid' AND (i.amount - COALESCE(p.total_paid, 0)) > 0
        ");
        $stmt->execute();
        $outstandingStats = $stmt->fetch();
    } catch (Exception $e) {
        $outstandingStats = ['total_outstanding' => 0, 'outstanding_invoices' => 0, 'tenants_with_balance' => 0];
    }
    
    // Get top outstanding balance
    try {
        $stmt = $db->prepare("
            SELECT 
                t.id as tenant_id,
                usr.name as tenant_name,
                p.name as property_name,
                u.unit_code,
                (i.amount - COALESCE(pay.total_paid, 0)) as outstanding_amount
            FROM invoices i
            LEFT JOIN leases l ON i.lease_id = l.id
            LEFT JOIN tenants t ON l.tenant_id = t.id
            LEFT JOIN users usr ON t.user_id = usr.id
            LEFT JOIN units u ON l.unit_id = u.id
            LEFT JOIN properties p ON u.property_id = p.id
            LEFT JOIN (
                SELECT invoice_id, SUM(amount) as total_paid
                FROM payments
                GROUP BY invoice_id
            ) pay ON i.id = pay.invoice_id
            WHERE i.status = 'unpaid' AND (i.amount - COALESCE(pay.total_paid, 0)) > 0
            ORDER BY outstanding_amount DESC
            LIMIT 1
        ");
        $stmt->execute();
        $topOutstanding = $stmt->fetch();
    } catch (Exception $e) {
        $topOutstanding = null;
    }
    
    // === DAILY COLLECTION KPIs ===
    
    // Today's Collections
    $today = date('Y-m-d');
    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(amount), 0) as today_collections,
            COUNT(*) as today_payments
        FROM payments
        WHERE DATE(paid_at) = ?
    ");
    $stmt->execute([$today]);
    $todayStats = $stmt->fetch();
    
    // Yesterday's Collections for comparison
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(amount), 0) as yesterday_collections,
            COUNT(*) as yesterday_payments
        FROM payments
        WHERE DATE(paid_at) = ?
    ");
    $stmt->execute([$yesterday]);
    $yesterdayStats = $stmt->fetch();
    
    // This Week's Collections
    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(amount), 0) as week_collections,
            COUNT(*) as week_payments
        FROM payments
        WHERE DATE(paid_at) >= ?
    ");
    $stmt->execute([$weekStart]);
    $weekStats = $stmt->fetch();
    
    // This Month's Collections
    $monthStart = date('Y-m-01');
    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(amount), 0) as month_collections,
            COUNT(*) as month_payments
        FROM payments
        WHERE DATE(paid_at) >= ?
    ");
    $stmt->execute([$monthStart]);
    $monthStats = $stmt->fetch();
    
    // Collection Rate (Percentage of invoices paid)
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_invoices,
            COUNT(CASE WHEN status = 'paid' THEN 1 END) as paid_invoices,
            COUNT(CASE WHEN status = 'unpaid' THEN 1 END) as unpaid_invoices,
            COUNT(CASE WHEN status = 'partial' THEN 1 END) as partial_invoices
        FROM invoices
        WHERE DATE_FORMAT(issue_date, '%Y-%m') = ?
    ");
    $stmt->execute([date('Y-m')]);
    $collectionRate = $stmt->fetch();
    
    $collectionRatePercent = $collectionRate['total_invoices'] > 0 ? 
        round(($collectionRate['paid_invoices'] / $collectionRate['total_invoices']) * 100, 1) : 0;
    
    
    // === PROPERTY MANAGEMENT SPECIFIC KPIs ===
    
    // Occupancy Rate
    $occupancyRate = $propertyStats['total_units'] > 0 ? 
        round(($propertyStats['occupied_units'] / $propertyStats['total_units']) * 100, 1) : 0;
    
    // Average Rent per Unit
    $stmt = $db->prepare("
        SELECT 
            COALESCE(AVG(rent_amount), 0) as avg_rent,
            COALESCE(SUM(rent_amount), 0) as total_monthly_rent
        FROM leases
        WHERE status = 'active'
    ");
    $stmt->execute();
    $rentStats = $stmt->fetch();
    
    // Maintenance Response Time (Average days to complete)
    $stmt = $db->prepare("
        SELECT 
            COALESCE(AVG(DATEDIFF(updated_at, created_at)), 0) as avg_response_days,
            COUNT(*) as total_requests
        FROM maintenance_requests
        WHERE status = 'completed' 
        AND updated_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
    ");
    $stmt->execute();
    $maintenanceResponse = $stmt->fetch();
    
    // Tenant Turnover Rate (last 12 months)
    $stmt = $db->prepare("
        SELECT 
            COUNT(CASE WHEN status = 'expired' AND end_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH) THEN 1 END) as expired_leases,
            COUNT(CASE WHEN status = 'active' THEN 1 END) as active_leases
        FROM leases
    ");
    $stmt->execute();
    $turnoverStats = $stmt->fetch();
    $turnoverRate = $turnoverStats['active_leases'] > 0 ? 
        round(($turnoverStats['expired_leases'] / ($turnoverStats['active_leases'] + $turnoverStats['expired_leases'])) * 100, 1) : 0;
    
    // Revenue per Unit (since unit_size column doesn't exist)
    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(rent_amount), 0) as total_rent,
            COUNT(*) as total_units
        FROM leases l
        WHERE l.status = 'active'
    ");
    $stmt->execute();
    $revenuePerUnit = $stmt->fetch();
    $rentPerUnit = $revenuePerUnit['total_units'] > 0 ? 
        round($revenuePerUnit['total_rent'] / $revenuePerUnit['total_units'], 2) : 0;
    
    // Overdue Invoices by Age
    $stmt = $db->prepare("
        SELECT 
            COUNT(CASE WHEN DATEDIFF(CURDATE(), due_date) <= 30 THEN 1 END) as overdue_0_30,
            COUNT(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 31 AND 60 THEN 1 END) as overdue_31_60,
            COUNT(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 61 AND 90 THEN 1 END) as overdue_61_90,
            COUNT(CASE WHEN DATEDIFF(CURDATE(), due_date) > 90 THEN 1 END) as overdue_90_plus
        FROM invoices
        WHERE status IN ('unpaid', 'partial') AND due_date < CURDATE()
    ");
    $stmt->execute();
    $overdueByAge = $stmt->fetch();
    
    // Payment Method Distribution
    $stmt = $db->prepare("
        SELECT 
            payment_method,
            COUNT(*) as count,
            SUM(amount) as total_amount
        FROM payments
        WHERE paid_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
        GROUP BY payment_method
        ORDER BY total_amount DESC
    ");
    $stmt->execute();
    $paymentMethods = $stmt->fetchAll();
    
    
} catch (Exception $e) {
    $error = 'Failed to load dashboard data: ' . $e->getMessage();
    // Initialize default values
    $revenueData = $expenseData = array_fill(0, 12, 0);
    $revenueLabels = [];
    $totalRevenue = $totalExpenses = $revenueGrowth = $expenseGrowth = 0;
    $propertyStats = ['total_properties' => 0, 'total_units' => 0, 'vacant_units' => 0, 'occupied_units' => 0, 'maintenance_units' => 0];
    $paymentStats = ['paid_invoices' => 0, 'open_invoices' => 0, 'paid_count' => 0, 'open_count' => 0];
    $recentTasks = [];
    $expiringLeases = ['expiring_30_days' => 0, 'expiring_31_60_days' => 0, 'expiring_61_90_days' => 0, 'expiring_90_plus_days' => 0];
    $totalExpiringLeases = 0;
    $outstandingStats = ['total_outstanding' => 0, 'outstanding_invoices' => 0, 'tenants_with_balance' => 0];
    $topOutstanding = null;
    
    // Daily Collection KPI defaults
    $todayStats = ['today_collections' => 0, 'today_payments' => 0];
    $yesterdayStats = ['yesterday_collections' => 0, 'yesterday_payments' => 0];
    $weekStats = ['week_collections' => 0, 'week_payments' => 0];
    $monthStats = ['month_collections' => 0, 'month_payments' => 0];
    $collectionRate = ['total_invoices' => 0, 'paid_invoices' => 0, 'unpaid_invoices' => 0, 'partial_invoices' => 0];
    $collectionRatePercent = 0;
    
    // Property Management KPI defaults
    $occupancyRate = 0;
    $rentStats = ['avg_rent' => 0, 'total_monthly_rent' => 0];
    $maintenanceResponse = ['avg_response_days' => 0, 'total_requests' => 0];
    $turnoverRate = 0;
    $rentPerUnit = 0;
    $overdueByAge = ['overdue_0_30' => 0, 'overdue_31_60' => 0, 'overdue_61_90' => 0, 'overdue_90_plus' => 0];
    $paymentMethods = [];
    
}

include __DIR__ . '/../app/views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-6 py-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-graph-up mr-3 text-primary-600"></i>
                    Dashboard
                </h1>
                <p class="mt-2 text-sm text-gray-600">Property management overview</p>
            </div>
            <div class="mt-4 sm:mt-0">
                <div class="flex items-center space-x-3">
                    <span class="text-sm text-gray-500">Last updated: <?php echo date('M d, Y H:i'); ?></span>
                    <button onclick="location.reload()" class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="bi bi-arrow-clockwise mr-1"></i>
                        Refresh
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-6 py-3">
        <?php displayFlashMessage(); ?>
        
        <?php if (!empty($error)): ?>
            <div class="bg-red-50 border border-red-200 rounded-md p-4 mb-4">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="bi bi-exclamation-triangle text-red-400"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Main Dashboard Content -->
    <div class="px-6 pb-6">
        <!-- Daily Collection KPIs with Charts -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Collection Performance Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-green-600 to-green-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Daily Collection Performance</h3>
                    <p class="text-green-100 text-sm">Today vs Yesterday comparison</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="dailyCollectionChart"></canvas>
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-4">
                        <div class="text-center">
                            <p class="text-2xl font-bold text-green-600">₱<?php echo number_format($todayStats['today_collections'], 0); ?></p>
                            <p class="text-sm text-gray-600">Today (<?php echo $todayStats['today_payments']; ?> payments)</p>
                        </div>
                        <div class="text-center">
                            <p class="text-2xl font-bold text-blue-600">₱<?php echo number_format($yesterdayStats['yesterday_collections'], 0); ?></p>
                            <p class="text-sm text-gray-600">Yesterday (<?php echo $yesterdayStats['yesterday_payments']; ?> payments)</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Collection Rate Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-orange-600 to-orange-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Collection Rate Analysis</h3>
                    <p class="text-orange-100 text-sm">Invoice payment status breakdown</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="collectionRateChart"></canvas>
                    </div>
                    <div class="mt-4 text-center">
                        <p class="text-3xl font-bold text-orange-600"><?php echo $collectionRatePercent; ?>%</p>
                        <p class="text-sm text-gray-600">Overall Collection Rate</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Property Management KPIs with Charts -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Occupancy Analysis Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-indigo-600 to-indigo-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Unit Occupancy Analysis</h3>
                    <p class="text-indigo-100 text-sm">Current occupancy status breakdown</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="occupancyAnalysisChart"></canvas>
                    </div>
                    <div class="mt-4 text-center">
                        <p class="text-3xl font-bold text-indigo-600"><?php echo $occupancyRate; ?>%</p>
                        <p class="text-sm text-gray-600">Occupancy Rate (<?php echo $propertyStats['occupied_units']; ?>/<?php echo $propertyStats['total_units']; ?> units)</p>
                    </div>
                </div>
            </div>

            <!-- Revenue Analysis Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-emerald-600 to-emerald-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Revenue Analysis</h3>
                    <p class="text-emerald-100 text-sm">Average rent and total monthly revenue</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="revenueAnalysisChart"></canvas>
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-4">
                        <div class="text-center">
                            <p class="text-2xl font-bold text-emerald-600">₱<?php echo number_format($rentStats['avg_rent'], 0); ?></p>
                            <p class="text-sm text-gray-600">Avg Rent/Unit</p>
                        </div>
                        <div class="text-center">
                            <p class="text-2xl font-bold text-blue-600">₱<?php echo number_format($rentStats['total_monthly_rent'], 0); ?></p>
                            <p class="text-sm text-gray-600">Total Monthly</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Maintenance & Turnover Analysis -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Maintenance Performance Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-amber-600 to-amber-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Maintenance Performance</h3>
                    <p class="text-amber-100 text-sm">Response time and completion metrics</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="maintenancePerformanceChart"></canvas>
                    </div>
                    <div class="mt-4 text-center">
                        <p class="text-3xl font-bold text-amber-600"><?php echo round($maintenanceResponse['avg_response_days'], 1); ?> days</p>
                        <p class="text-sm text-gray-600">Average Response Time (<?php echo $maintenanceResponse['total_requests']; ?> completed)</p>
                    </div>
                </div>
            </div>

            <!-- Tenant Turnover Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-rose-600 to-rose-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Tenant Turnover Analysis</h3>
                    <p class="text-rose-100 text-sm">12-month tenant retention metrics</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="turnoverAnalysisChart"></canvas>
                    </div>
                    <div class="mt-4 text-center">
                        <p class="text-3xl font-bold text-rose-600"><?php echo $turnoverRate; ?>%</p>
                        <p class="text-sm text-gray-600">Turnover Rate (Last 12 months)</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Row - Overview KPIs -->
        <div class="grid grid-cols-1 gap-6 mb-6">
            
            <!-- Property Revenue Overview -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-blue-600 to-blue-800 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Property Revenue Overview</h3>
                    <p class="text-blue-100 text-sm">Overview of <?php echo date('F Y', strtotime('-11 months')); ?> - <?php echo date('F Y'); ?></p>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Chart Section -->
                        <div class="lg:col-span-2">
                            <div class="relative h-64">
                                <canvas id="revenueChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Financial Summary -->
                        <div class="space-y-4">
                            <!-- Money In -->
                            <div class="bg-green-50 border border-green-200 rounded-lg p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-green-800">Money In</p>
                                        <p class="text-2xl font-bold text-green-900">₱<?php echo number_format($totalRevenue, 0); ?></p>
                                    </div>
                                    <div class="text-right">
                                        <div class="flex items-center text-green-600">
                                            <i class="bi bi-arrow-up mr-1"></i>
                                            <span class="text-sm font-medium"><?php echo number_format($revenueGrowth, 1); ?>%</span>
                                        </div>
                                        <p class="text-xs text-green-600">vs last month</p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Money Out -->
                            <div class="bg-red-50 border border-red-200 rounded-lg p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-red-800">Money Out</p>
                                        <p class="text-2xl font-bold text-red-900">₱<?php echo number_format($totalExpenses, 0); ?></p>
                                    </div>
                                    <div class="text-right">
                                        <div class="flex items-center text-red-600">
                                            <i class="bi bi-arrow-down mr-1"></i>
                                            <span class="text-sm font-medium"><?php echo number_format($expenseGrowth, 1); ?>%</span>
                                        </div>
                                        <p class="text-xs text-red-600">vs last month</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>
        
        <!-- Second Row - Recent Tasks -->
        <div class="grid grid-cols-1 gap-6 mb-6">
            
            <!-- Recent Tasks -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-purple-600 to-purple-800 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Recent Tasks</h3>
                    <p class="text-purple-100 text-sm">Incoming Requests</p>
                </div>
                <div class="p-6">
                    <div class="space-y-4">
                        <?php if (empty($recentTasks)): ?>
                            <div class="text-center py-4">
                                <i class="bi bi-check-circle text-green-500 text-2xl mb-2"></i>
                                <p class="text-sm text-gray-600">No pending tasks</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($recentTasks as $task): ?>
                                <div class="border border-gray-200 rounded-lg p-3">
                                    <div class="flex items-start justify-between">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($task['description']); ?></p>
                                            <p class="text-xs text-gray-500 mt-1">
                                                <?php echo htmlspecialchars($task['property_name'] . ' - ' . $task['unit_code']); ?>
                                            </p>
                                        </div>
                                        <div class="ml-3">
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $task['status'] === 'open' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                                                <?php echo ucfirst($task['status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between">
                                        <span class="text-xs text-gray-500">
                                            <?php echo $task['tenant_name'] ? 'Tenant: ' . htmlspecialchars($task['tenant_name']) : 'No tenant assigned'; ?>
                                        </span>
                                        <span class="text-xs text-gray-500">
                                            <?php echo timeAgo($task['created_at']); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
        </div>
        
        <!-- Bottom Row - Outstanding Balances -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="bg-gradient-to-r from-red-600 to-red-800 px-6 py-4">
                <h3 class="text-lg font-semibold text-white">Outstanding Balances</h3>
                <p class="text-red-100 text-sm">All Properties</p>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Total Balance -->
                    <div class="text-center">
                        <p class="text-3xl font-bold text-red-600">₱<?php echo number_format($outstandingStats['total_outstanding'], 0); ?></p>
                        <p class="text-sm text-gray-600 mt-1">Total Outstanding</p>
                        <div class="mt-3 space-y-1">
                            <p class="text-xs text-gray-500"><?php echo $outstandingStats['outstanding_invoices']; ?> invoices</p>
                            <p class="text-xs text-gray-500"><?php echo $outstandingStats['tenants_with_balance']; ?> tenants</p>
                        </div>
                    </div>
                    
                    <!-- Mini Chart -->
                    <div class="flex items-center justify-center">
                        <div class="relative w-24 h-24">
                            <canvas id="outstandingChart"></canvas>
                        </div>
                    </div>
                    
                    <!-- Top Outstanding Property -->
                    <div class="text-center">
                        <?php if ($topOutstanding): ?>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <div class="w-16 h-16 bg-gray-200 rounded-lg mx-auto mb-3 flex items-center justify-center">
                                    <i class="bi bi-house text-gray-500 text-xl"></i>
                                </div>
                                <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($topOutstanding['property_name']); ?></p>
                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($topOutstanding['unit_code']); ?></p>
                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($topOutstanding['tenant_name']); ?></p>
                                <p class="text-lg font-bold text-red-600 mt-2">₱<?php echo number_format($topOutstanding['outstanding_amount'], 0); ?></p>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-check-circle text-green-500 text-2xl mb-2"></i>
                                <p class="text-sm text-gray-600">No outstanding balances</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        

        <!-- Overdue Analysis & Payment Methods Charts -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Overdue Invoices Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-red-600 to-red-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Overdue Invoices by Age</h3>
                    <p class="text-red-100 text-sm">Payment collection analysis</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="overdueAnalysisChart"></canvas>
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-4">
                        <div class="text-center">
                            <p class="text-2xl font-bold text-red-600"><?php echo $overdueByAge['overdue_0_30']; ?></p>
                            <p class="text-sm text-gray-600">0-30 days</p>
                        </div>
                        <div class="text-center">
                            <p class="text-2xl font-bold text-orange-600"><?php echo $overdueByAge['overdue_31_60']; ?></p>
                            <p class="text-sm text-gray-600">31-60 days</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Methods Chart -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gradient-to-r from-purple-600 to-purple-700 px-6 py-4">
                    <h3 class="text-lg font-semibold text-white">Payment Methods Distribution</h3>
                    <p class="text-purple-100 text-sm">Most popular payment methods (3 months)</p>
                </div>
                <div class="p-6">
                    <div class="relative h-64">
                        <canvas id="paymentMethodsChart"></canvas>
                    </div>
                    <div class="mt-4 text-center">
                        <?php if (!empty($paymentMethods)): ?>
                            <p class="text-2xl font-bold text-purple-600">₱<?php echo number_format(array_sum(array_column($paymentMethods, 'total_amount')), 0); ?></p>
                            <p class="text-sm text-gray-600">Total Payments (3 months)</p>
                        <?php else: ?>
                            <p class="text-sm text-gray-600">No payment data available</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.min.js"></script>

<script>
// Chart.js Data from PHP
const revenueData = <?php echo json_encode($revenueData); ?>;
const expenseData = <?php echo json_encode($expenseData); ?>;
const revenueLabels = <?php echo json_encode($revenueLabels); ?>;
const outstandingAmount = <?php echo $outstandingStats['total_outstanding']; ?>;


// Chart.js Configuration
Chart.defaults.font.family = "'Inter', sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.color = '#6b7280';


// Revenue Overview Chart (Bar Chart)
function createRevenueChart() {
    const ctx = document.getElementById('revenueChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: revenueLabels,
            datasets: [
                {
                    label: 'Income',
                    data: revenueData,
                    backgroundColor: 'rgba(34, 197, 94, 0.8)',
                    borderColor: 'rgba(34, 197, 94, 1)',
                    borderWidth: 1
                },
                {
                    label: 'Expenses',
                    data: expenseData,
                    backgroundColor: 'rgba(239, 68, 68, 0.8)',
                    borderColor: 'rgba(239, 68, 68, 1)',
                    borderWidth: 1
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                },
                title: {
                    display: true,
                    text: 'Monthly Revenue vs Expenses'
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
            },
            animation: {
                duration: 2000,
                easing: 'easeInOutQuart'
            }
        }
    });
}


// Outstanding Balances Chart (Mini Pie Chart)
function createOutstandingChart() {
    const ctx = document.getElementById('outstandingChart').getContext('2d');
    const hasOutstanding = outstandingAmount > 0;
    
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Outstanding', 'Paid'],
            datasets: [{
                data: hasOutstanding ? [outstandingAmount, Math.max(0, 100000 - outstandingAmount)] : [0, 100],
                backgroundColor: [
                    'rgba(239, 68, 68, 0.8)',
                    'rgba(34, 197, 94, 0.8)'
                ],
                borderColor: [
                    'rgba(239, 68, 68, 1)',
                    'rgba(34, 197, 94, 1)'
                ],
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '70%',
            plugins: {
                legend: {
                    display: false
                }
            },
            animation: {
                duration: 2000,
                easing: 'easeInOutQuart'
            }
        }
    });
}

// Daily Collection Chart
function createDailyCollectionChart() {
    const ctx = document.getElementById('dailyCollectionChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Yesterday', 'Today'],
            datasets: [{
                label: 'Collections (₱)',
                data: [<?php echo $yesterdayStats['yesterday_collections']; ?>, <?php echo $todayStats['today_collections']; ?>],
                backgroundColor: ['rgba(59, 130, 246, 0.8)', 'rgba(34, 197, 94, 0.8)'],
                borderColor: ['#3b82f6', '#22c55e'],
                borderWidth: 2,
                borderRadius: 8,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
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
            },
            animation: {
                duration: 2000,
                easing: 'easeInOutQuart'
            }
        }
    });
}

// Collection Rate Chart - Polar Area
function createCollectionRateChart() {
    const ctx = document.getElementById('collectionRateChart').getContext('2d');
    new Chart(ctx, {
        type: 'polarArea',
        data: {
            labels: ['Paid', 'Unpaid', 'Partial'],
            datasets: [{
                data: [
                    <?php echo $collectionRate['paid_invoices']; ?>,
                    <?php echo $collectionRate['unpaid_invoices']; ?>,
                    <?php echo $collectionRate['partial_invoices']; ?>
                ],
                backgroundColor: ['#22c55e', '#ef4444', '#f59e0b'],
                borderColor: ['#16a34a', '#dc2626', '#d97706'],
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { padding: 20 }
                }
            },
            scales: {
                r: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            },
            animation: { duration: 2000 }
        }
    });
}

// Occupancy Analysis Chart - Radar
function createOccupancyAnalysisChart() {
    const ctx = document.getElementById('occupancyAnalysisChart').getContext('2d');
    new Chart(ctx, {
        type: 'radar',
        data: {
            labels: ['Occupied', 'Vacant', 'Maintenance', 'Total Units', 'Occupancy Rate %'],
            datasets: [{
                label: 'Unit Status',
                data: [
                    <?php echo $propertyStats['occupied_units']; ?>,
                    <?php echo $propertyStats['vacant_units']; ?>,
                    <?php echo $propertyStats['maintenance_units']; ?>,
                    <?php echo $propertyStats['total_units']; ?>,
                    <?php echo $occupancyRate; ?>
                ],
                backgroundColor: 'rgba(99, 102, 241, 0.2)',
                borderColor: '#6366f1',
                borderWidth: 3,
                pointBackgroundColor: '#6366f1',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { padding: 20 }
                }
            },
            scales: {
                r: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            },
            animation: { duration: 2000 }
        }
    });
}

// Revenue Analysis Chart - Mixed Chart
function createRevenueAnalysisChart() {
    const ctx = document.getElementById('revenueAnalysisChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: ['Average Rent', 'Total Monthly Revenue'],
            datasets: [{
                label: 'Revenue (₱)',
                data: [<?php echo $rentStats['avg_rent']; ?>, <?php echo $rentStats['total_monthly_rent']; ?>],
                type: 'bar',
                backgroundColor: ['rgba(34, 197, 94, 0.8)', 'rgba(59, 130, 246, 0.8)'],
                borderColor: ['#22c55e', '#3b82f6'],
                borderWidth: 2,
                borderRadius: 8
            }, {
                label: 'Trend Line',
                data: [<?php echo $rentStats['avg_rent']; ?>, <?php echo $rentStats['total_monthly_rent']; ?>],
                type: 'line',
                borderColor: '#8b5cf6',
                backgroundColor: 'rgba(139, 92, 246, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#8b5cf6',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: { padding: 20 }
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
            },
            animation: { duration: 2000 }
        }
    });
}

// Maintenance Performance Chart - Bubble Chart
function createMaintenancePerformanceChart() {
    const ctx = document.getElementById('maintenancePerformanceChart').getContext('2d');
    const responseTime = <?php echo round($maintenanceResponse['avg_response_days'], 1); ?>;
    const totalRequests = <?php echo $maintenanceResponse['total_requests']; ?>;
    
    new Chart(ctx, {
        type: 'bubble',
        data: {
            datasets: [{
                label: 'Maintenance Performance',
                data: [{
                    x: responseTime,
                    y: totalRequests,
                    r: Math.max(10, Math.min(50, totalRequests * 2))
                }],
                backgroundColor: 'rgba(245, 158, 11, 0.6)',
                borderColor: '#f59e0b',
                borderWidth: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { padding: 20 }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return `Response Time: ${context.parsed.x} days, Requests: ${context.parsed.y}`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    title: {
                        display: true,
                        text: 'Response Time (Days)'
                    },
                    beginAtZero: true
                },
                y: {
                    title: {
                        display: true,
                        text: 'Total Requests'
                    },
                    beginAtZero: true
                }
            },
            animation: { duration: 2000 }
        }
    });
}

// Turnover Analysis Chart - Scatter Plot
function createTurnoverAnalysisChart() {
    const ctx = document.getElementById('turnoverAnalysisChart').getContext('2d');
    const retentionRate = 100 - <?php echo $turnoverRate; ?>;
    const turnoverRate = <?php echo $turnoverRate; ?>;
    
    new Chart(ctx, {
        type: 'scatter',
        data: {
            datasets: [{
                label: 'Tenant Retention',
                data: [{
                    x: 0,
                    y: retentionRate
                }],
                backgroundColor: '#22c55e',
                borderColor: '#16a34a',
                borderWidth: 3,
                pointRadius: 15
            }, {
                label: 'Tenant Turnover',
                data: [{
                    x: 1,
                    y: turnoverRate
                }],
                backgroundColor: '#ef4444',
                borderColor: '#dc2626',
                borderWidth: 3,
                pointRadius: 15
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { padding: 20 }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return `${context.dataset.label}: ${context.parsed.y}%`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    display: false
                },
                y: {
                    beginAtZero: true,
                    max: 100,
                    title: {
                        display: true,
                        text: 'Percentage (%)'
                    },
                    ticks: {
                        callback: function(value) {
                            return value + '%';
                        }
                    }
                }
            },
            animation: { duration: 2000 }
        }
    });
}

// Overdue Analysis Chart - Area Chart
function createOverdueAnalysisChart() {
    const ctx = document.getElementById('overdueAnalysisChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: ['0-30 days', '31-60 days', '61-90 days', '90+ days'],
            datasets: [{
                label: 'Overdue Invoices',
                data: [
                    <?php echo $overdueByAge['overdue_0_30']; ?>,
                    <?php echo $overdueByAge['overdue_31_60']; ?>,
                    <?php echo $overdueByAge['overdue_61_90']; ?>,
                    <?php echo $overdueByAge['overdue_90_plus']; ?>
                ],
                backgroundColor: 'rgba(239, 68, 68, 0.2)',
                borderColor: '#ef4444',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#ef4444',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: { padding: 20 }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    },
                    title: {
                        display: true,
                        text: 'Number of Invoices'
                    }
                },
                x: {
                    title: {
                        display: true,
                        text: 'Overdue Period'
                    }
                }
            },
            animation: { duration: 2000 }
        }
    });
}

// Payment Methods Chart - Horizontal Bar Chart
function createPaymentMethodsChart() {
    const ctx = document.getElementById('paymentMethodsChart').getContext('2d');
    const paymentData = <?php echo json_encode($paymentMethods); ?>;
    
    if (paymentData.length === 0) {
        // Show empty state
        ctx.font = '16px Arial';
        ctx.fillStyle = '#6b7280';
        ctx.textAlign = 'center';
        ctx.fillText('No payment data available', ctx.canvas.width / 2, ctx.canvas.height / 2);
        return;
    }
    
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: paymentData.map(item => item.payment_method.charAt(0).toUpperCase() + item.payment_method.slice(1)),
            datasets: [{
                label: 'Payment Amount (₱)',
                data: paymentData.map(item => item.total_amount),
                backgroundColor: ['#8b5cf6', '#06b6d4', '#10b981', '#f59e0b', '#ef4444'],
                borderColor: ['#7c3aed', '#0891b2', '#059669', '#d97706', '#dc2626'],
                borderWidth: 2,
                borderRadius: 8,
                borderSkipped: false
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: { padding: 20 }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const count = paymentData[context.dataIndex].count;
                            return `${context.label}: ₱${context.parsed.x.toLocaleString()} (${count} payments)`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₱' + value.toLocaleString();
                        }
                    },
                    title: {
                        display: true,
                        text: 'Amount (₱)'
                    }
                },
                y: {
                    title: {
                        display: true,
                        text: 'Payment Methods'
                    }
                }
            },
            animation: { duration: 2000 }
        }
    });
}

// Initialize all charts when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    // Original charts
    createRevenueChart();
    createOutstandingChart();
    
    
    // New KPI charts
    createDailyCollectionChart();
    createCollectionRateChart();
    createOccupancyAnalysisChart();
    createRevenueAnalysisChart();
    createMaintenancePerformanceChart();
    createTurnoverAnalysisChart();
    createOverdueAnalysisChart();
    createPaymentMethodsChart();
    
    // Add smooth animations to progress bars
    const progressBars = document.querySelectorAll('[style*="width:"]');
    progressBars.forEach((bar, index) => {
        setTimeout(() => {
            bar.style.transition = 'width 1.5s ease-in-out';
        }, index * 200);
    });
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>