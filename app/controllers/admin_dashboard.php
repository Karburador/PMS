<?php
/**
 * eLease - Admin Dashboard
 * Essential analytics and key performance indicators for property management
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Admin Dashboard';

try {
    $db = Database::getInstance();
    
    // === COMPREHENSIVE ANALYTICS DATA ===
    
    // 1. FINANCIAL ANALYTICS
    // Monthly Collections (Current Month)
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0) AS total
        FROM payments
        WHERE DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
    ");
    $stmt->execute();
    $monthlyCollections = (float)($stmt->fetch()['total'] ?? 0);
    
    // Previous Month Collections for Comparison
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0) AS total
        FROM payments
        WHERE DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m')
    ");
    $stmt->execute();
    $previousMonthCollections = (float)($stmt->fetch()['total'] ?? 0);
    $collectionsGrowth = $previousMonthCollections > 0 ? round((($monthlyCollections - $previousMonthCollections) / $previousMonthCollections) * 100, 1) : 0;
    
    // Accounts Receivable (Total Outstanding)
    $stmt = $db->prepare("
        SELECT SUM(balance) AS total_ar
        FROM (
            SELECT i.id, GREATEST(i.total_due - COALESCE(SUM(p.amount), 0), 0) AS balance
            FROM invoices i
            LEFT JOIN payments p ON p.invoice_id = i.id
            WHERE i.status IN ('unpaid', 'partial')
            GROUP BY i.id
        ) x
    ");
    $stmt->execute();
    $totalAR = (float)($stmt->fetch()['total_ar'] ?? 0);
    
    // Overdue Invoices Count
    $stmt = $db->prepare("
        SELECT COUNT(*) AS overdue_count
        FROM invoices i
        WHERE i.due_date < CURDATE() 
        AND i.status IN ('unpaid', 'partial')
        AND (i.total_due - COALESCE((SELECT SUM(amount) FROM payments WHERE invoice_id = i.id), 0)) > 0
    ");
    $stmt->execute();
    $overdueInvoices = (int)($stmt->fetch()['overdue_count'] ?? 0);
    
    // Total Revenue (All Time)
    $stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) AS total_revenue FROM payments");
    $stmt->execute();
    $totalRevenue = (float)($stmt->fetch()['total_revenue'] ?? 0);
    
    // Average Monthly Revenue (Last 12 Months)
    $stmt = $db->prepare("
        SELECT COALESCE(AVG(monthly_total), 0) AS avg_monthly
        FROM (
            SELECT DATE_FORMAT(paid_at, '%Y-%m') as month, SUM(amount) as monthly_total
            FROM payments
            WHERE paid_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(paid_at, '%Y-%m')
        ) monthly_data
    ");
    $stmt->execute();
    $avgMonthlyRevenue = (float)($stmt->fetch()['avg_monthly'] ?? 0);
    
    // Cash Flow Analysis (Current Month vs Previous Month)
    $currentMonthExpenses = 0; // Placeholder - would need expenses table
    $previousMonthExpenses = 0; // Placeholder - would need expenses table
    $netCashFlow = $monthlyCollections - $currentMonthExpenses;
    $previousNetCashFlow = $previousMonthCollections - $previousMonthExpenses;
    $cashFlowGrowth = $previousNetCashFlow != 0 ? round((($netCashFlow - $previousNetCashFlow) / abs($previousNetCashFlow)) * 100, 1) : 0;
    
    // Operating Expenses (Simplified - maintenance requests count as proxy for costs)
    $stmt = $db->prepare("
        SELECT COUNT(*) AS total_maintenance_requests
        FROM maintenance_requests
        WHERE DATE_FORMAT(created_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
        AND status IN ('resolved', 'closed')
    ");
    $stmt->execute();
    $monthlyMaintenanceRequests = (int)($stmt->fetch()['total_maintenance_requests'] ?? 0);
    $monthlyMaintenanceCost = $monthlyMaintenanceRequests * 500; // Estimate ₱500 per maintenance request
    
    // Property Performance Ranking
    $propertyRankings = $db->fetchAll("
        SELECT 
            p.name as property_name,
            p.property_type,
            COUNT(u.id) as total_units,
            COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) as occupied_units,
            ROUND(COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) * 100.0 / COUNT(u.id), 1) as occupancy_rate,
            COALESCE(SUM(CASE WHEN u.status = 'occupied' THEN u.monthly_rent ELSE 0 END), 0) as monthly_revenue,
            COALESCE(AVG(CASE WHEN u.status = 'occupied' THEN u.monthly_rent END), 0) as avg_rent_per_unit,
            (SELECT COUNT(*) FROM maintenance_requests mr 
             JOIN units u2 ON mr.unit_id = u2.id 
             WHERE u2.property_id = p.id 
             AND DATE_FORMAT(mr.created_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')) as maintenance_requests_count
        FROM properties p
        LEFT JOIN units u ON p.id = u.property_id
        GROUP BY p.id, p.name, p.property_type
        HAVING COUNT(u.id) > 0
        ORDER BY occupancy_rate DESC, monthly_revenue DESC
    ");
    
    // 2. PROPERTY ANALYTICS
    // Property Performance Metrics
    $propertyMetrics = $db->fetchAll("
        SELECT 
            p.name as property_name,
            p.property_type,
            COUNT(u.id) as total_units,
            COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) as occupied_units,
            ROUND(COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) * 100.0 / COUNT(u.id), 1) as occupancy_rate,
            COALESCE(SUM(u.monthly_rent), 0) as total_potential_rent,
            COALESCE(SUM(CASE WHEN u.status = 'occupied' THEN u.monthly_rent ELSE 0 END), 0) as actual_rent
        FROM properties p
        LEFT JOIN units u ON p.id = u.property_id
        GROUP BY p.id, p.name, p.property_type
        ORDER BY occupancy_rate DESC
    ");
    
    // Overall Occupancy Rate
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) AS total_units,
            COUNT(CASE WHEN status = 'occupied' THEN 1 END) AS occupied_units
        FROM units
    ");
    $stmt->execute();
    $occupancyData = $stmt->fetch();
    $totalUnits = (int)($occupancyData['total_units'] ?? 0);
    $occupiedUnits = (int)($occupancyData['occupied_units'] ?? 0);
    $occupancyRate = $totalUnits > 0 ? round(($occupiedUnits / $totalUnits) * 100, 1) : 0;
    
    // 3. OPERATIONAL METRICS
    // Active Leases
    $stmt = $db->prepare("SELECT COUNT(*) AS active_leases FROM leases WHERE status = 'active'");
    $stmt->execute();
    $activeLeases = (int)($stmt->fetch()['active_leases'] ?? 0);
    
    // Total Properties Count
    $stmt = $db->prepare("SELECT COUNT(*) AS total_properties FROM properties");
    $stmt->execute();
    $totalProperties = (int)($stmt->fetch()['total_properties'] ?? 0);
    
    // Average Lease Duration
    $stmt = $db->prepare("
        SELECT COALESCE(AVG(DATEDIFF(end_date, start_date)), 0) AS avg_duration
        FROM leases
        WHERE status = 'active'
    ");
    $stmt->execute();
    $avgLeaseDuration = (int)($stmt->fetch()['avg_duration'] ?? 0);
    
    // 4. CRITICAL ALERTS
    // Leases Expiring in Next 30 Days
    $stmt = $db->prepare("
        SELECT COUNT(*) AS expiring_count
        FROM leases
        WHERE status = 'active'
        AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $expiringLeases = (int)($stmt->fetch()['expiring_count'] ?? 0);
    
    // Pending Maintenance Requests
    $stmt = $db->prepare("
        SELECT COUNT(*) AS pending_count
        FROM maintenance_requests
        WHERE status = 'pending'
    ");
    $stmt->execute();
    $pendingMaintenance = (int)($stmt->fetch()['pending_count'] ?? 0);
    
    // 5. RECENT ACTIVITY (Last 7 Days)
    // Recent Payments
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0) AS weekly_payments
        FROM payments
        WHERE paid_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $stmt->execute();
    $weeklyPayments = (float)($stmt->fetch()['weekly_payments'] ?? 0);
    
    // New Tenants Added
    $stmt = $db->prepare("
        SELECT COUNT(*) AS new_tenants
        FROM tenants
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $stmt->execute();
    $newTenants = (int)($stmt->fetch()['new_tenants'] ?? 0);
    
    // New Units Added
    $stmt = $db->prepare("
        SELECT COUNT(*) AS new_units
        FROM units
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $stmt->execute();
    $newUnits = (int)($stmt->fetch()['new_units'] ?? 0);
    
    // 6. TOP DEBTORS (Action Required)
    $topDebtors = $db->fetchAll("
        SELECT 
            usr.name AS tenant_name,
            unt.unit_code,
            p.name as property_name,
            SUM(GREATEST(i.total_due - COALESCE(paid.total, 0), 0)) AS balance
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units unt ON l.unit_id = unt.id
        LEFT JOIN properties p ON unt.property_id = p.id
        JOIN invoices i ON i.lease_id = l.id AND i.status IN ('unpaid', 'partial')
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) AS total
            FROM payments
            GROUP BY invoice_id
        ) paid ON paid.invoice_id = i.id
        GROUP BY usr.id, usr.name, unt.unit_code, p.name
        HAVING SUM(GREATEST(i.total_due - COALESCE(paid.total, 0), 0)) > 0
        ORDER BY balance DESC
        LIMIT 5
    ");
    
    // 7. COLLECTIONS TREND (Last 12 Months)
    $collectionsData = [];
    $collectionsLabels = [];
    for ($i = 11; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $collectionsLabels[] = date('M Y', strtotime("-$i months"));
        
        $stmt = $db->prepare("
            SELECT COALESCE(SUM(amount), 0) AS total
            FROM payments
            WHERE DATE_FORMAT(paid_at, '%Y-%m') = ?
        ");
        $stmt->execute([$month]);
        $collectionsData[] = (float)($stmt->fetch()['total'] ?? 0);
    }
    
    // 8. OCCUPANCY TREND (Last 6 Months)
    $occupancyTrendData = [];
    $occupancyTrendLabels = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $occupancyTrendLabels[] = date('M Y', strtotime("-$i months"));
        
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) AS total_units,
                COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) AS occupied_units
            FROM units u
            WHERE DATE_FORMAT(u.created_at, '%Y-%m') <= ?
        ");
        $stmt->execute([$month]);
        $monthData = $stmt->fetch();
        $monthOccupancyRate = $monthData['total_units'] > 0 ? 
            round(($monthData['occupied_units'] / $monthData['total_units']) * 100, 1) : 0;
        $occupancyTrendData[] = $monthOccupancyRate;
    }
    
    // 9. PROPERTY TYPE DISTRIBUTION
    $propertyTypeData = $db->fetchAll("
        SELECT 
            property_type,
            COUNT(*) as count,
            ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM properties), 1) as percentage
        FROM properties
        GROUP BY property_type
        ORDER BY count DESC
    ");
    
    // 10. MONTHLY RENT DISTRIBUTION
    $rentDistribution = $db->fetchAll("
        SELECT 
            CASE 
                WHEN monthly_rent < 10000 THEN 'Under ₱10K'
                WHEN monthly_rent < 15000 THEN '₱10K - ₱15K'
                WHEN monthly_rent < 20000 THEN '₱15K - ₱20K'
                WHEN monthly_rent < 25000 THEN '₱20K - ₱25K'
                ELSE 'Above ₱25K'
            END as rent_range,
            COUNT(*) as count,
            ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM units), 1) as percentage,
            MIN(monthly_rent) as min_rent
        FROM units
        GROUP BY 
            CASE 
                WHEN monthly_rent < 10000 THEN 'Under ₱10K'
                WHEN monthly_rent < 15000 THEN '₱10K - ₱15K'
                WHEN monthly_rent < 20000 THEN '₱15K - ₱20K'
                WHEN monthly_rent < 25000 THEN '₱20K - ₱25K'
                ELSE 'Above ₱25K'
            END
        ORDER BY min_rent
    ");
    
} catch (Exception $e) {
    $error = 'Failed to load dashboard data: ' . $e->getMessage();
    // Set safe defaults
    $monthlyCollections = $totalAR = $weeklyPayments = $totalRevenue = $avgMonthlyRevenue = $previousMonthCollections = 0.0;
    $collectionsGrowth = 0.0;
    $overdueInvoices = $totalUnits = $occupiedUnits = $activeLeases = $totalProperties = $avgLeaseDuration = 0;
    $occupancyRate = 0.0;
    $expiringLeases = $pendingMaintenance = $newTenants = $newUnits = 0;
    $topDebtors = [];
    $propertyMetrics = [];
    $collectionsData = array_fill(0, 12, 0.0);
    $collectionsLabels = [];
    $occupancyTrendData = array_fill(0, 6, 0.0);
    $occupancyTrendLabels = [];
    $propertyTypeData = [];
    $rentDistribution = [];
}

include __DIR__ . '/../views/header.php';
?>

<!-- Dashboard Header -->
<div class="mb-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Admin Dashboard</h1>
            <p class="mt-1 text-sm text-gray-600">Key performance indicators and essential insights for your property portfolio</p>
        </div>
        <div class="mt-2 sm:mt-0">
            <button type="button" onclick="location.reload()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-clockwise mr-1"></i>
                Refresh Data
            </button>
        </div>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="mb-3 bg-red-50 border border-red-200 rounded-md p-3">
        <div class="flex">
            <div class="flex-shrink-0">
                <i class="bi bi-exclamation-triangle text-red-400"></i>
            </div>
            <div class="ml-2">
                <p class="text-xs text-red-800"><?php echo htmlspecialchars($error); ?></p>
            </div>
        </div>
    </div>
<?php endif; ?>
            
<!-- KPI Cards Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <!-- Monthly Collections -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Monthly Collections</p>
                <p class="text-2xl font-bold text-gray-900 mt-1">₱<?php echo number_format($monthlyCollections, 0); ?></p>
                <div class="flex items-center mt-1">
                    <span class="text-xs text-gray-500">This month</span>
                    <?php if ($collectionsGrowth != 0): ?>
                        <span class="ml-1 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $collectionsGrowth > 0 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                            <i class="bi bi-arrow-<?php echo $collectionsGrowth > 0 ? 'up' : 'down'; ?> mr-1"></i>
                            <?php echo $collectionsGrowth > 0 ? '+' : ''; ?><?php echo $collectionsGrowth; ?>%
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-wallet2 text-blue-600 text-lg"></i>
            </div>
        </div>
    </div>

    <!-- Portfolio Occupancy -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Portfolio Occupancy</p>
                <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $occupancyRate; ?>%</p>
                <div class="mt-2">
                    <div class="flex items-center justify-between text-xs text-gray-500 mb-1">
                        <span>Progress</span>
                        <span><?php echo $occupiedUnits; ?> of <?php echo $totalUnits; ?> units</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-1.5">
                        <div class="h-1.5 rounded-full <?php echo $occupancyRate >= 80 ? 'bg-green-500' : ($occupancyRate >= 60 ? 'bg-yellow-500' : 'bg-red-500'); ?>" 
                             style="width: <?php echo $occupancyRate; ?>%"></div>
                    </div>
                </div>
            </div>
            <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-houses-fill text-green-600 text-lg"></i>
            </div>
        </div>
    </div>

    <!-- Outstanding AR -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Outstanding AR</p>
                <p class="text-2xl font-bold text-gray-900 mt-1">₱<?php echo number_format($totalAR, 0); ?></p>
                <div class="flex items-center mt-1">
                    <span class="text-xs text-red-600 font-medium">Requires attention</span>
                </div>
            </div>
            <div class="w-10 h-10 bg-red-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-graph-down text-red-600 text-lg"></i>
            </div>
        </div>
    </div>

    <!-- Active Leases -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Active Leases</p>
                <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $activeLeases; ?></p>
                <div class="flex items-center mt-1">
                    <span class="text-xs text-gray-500">Currently active</span>
                </div>
            </div>
            <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-file-earmark-text text-purple-600 text-lg"></i>
            </div>
        </div>
    </div>
</div>
            
            
<!-- Cash Flow Overview -->
<div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-4">
    <div class="px-4 py-3 border-b border-gray-200">
        <div class="flex items-center">
            <div class="w-6 h-6 bg-blue-100 rounded-lg flex items-center justify-center mr-2">
                <i class="bi bi-graph-up text-blue-600 text-sm"></i>
            </div>
            <h3 class="text-base font-semibold text-gray-900">Cash Flow Overview</h3>
        </div>
    </div>
    <div class="p-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="text-center p-3 bg-green-50 rounded-lg border border-green-200">
                <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="bi bi-arrow-up text-green-600 text-lg"></i>
                </div>
                <h6 class="text-xs font-medium text-gray-600 mb-1">Monthly Collections</h6>
                <h4 class="text-xl font-bold text-green-600 mb-1">₱<?php echo number_format($monthlyCollections, 0); ?></h4>
                <p class="text-xs text-gray-500">Rent and utility payments</p>
            </div>
            
            <div class="text-center p-3 bg-yellow-50 rounded-lg border border-yellow-200">
                <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="bi bi-tools text-yellow-600 text-lg"></i>
                </div>
                <h6 class="text-xs font-medium text-gray-600 mb-1">Operating Expenses</h6>
                <h4 class="text-xl font-bold text-yellow-600 mb-1">₱<?php echo number_format($monthlyMaintenanceCost, 0); ?></h4>
                <p class="text-xs text-gray-500">Maintenance costs</p>
            </div>
            
            <div class="text-center p-3 <?php echo $netCashFlow >= 0 ? 'bg-green-50 border-green-200' : 'bg-red-50 border-red-200'; ?> rounded-lg border">
                <div class="w-10 h-10 <?php echo $netCashFlow >= 0 ? 'bg-green-100' : 'bg-red-100'; ?> rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="bi bi-<?php echo $netCashFlow >= 0 ? 'arrow-up' : 'arrow-down'; ?> <?php echo $netCashFlow >= 0 ? 'text-green-600' : 'text-red-600'; ?> text-lg"></i>
                </div>
                <h6 class="text-xs font-medium text-gray-600 mb-1">Net Cash Flow</h6>
                <h4 class="text-xl font-bold <?php echo $netCashFlow >= 0 ? 'text-green-600' : 'text-red-600'; ?> mb-1">₱<?php echo number_format($netCashFlow, 0); ?></h4>
                <p class="text-xs text-gray-500">Income minus expenses</p>
            </div>
            
            <div class="text-center p-3 bg-blue-50 rounded-lg border border-blue-200">
                <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="bi bi-clock text-blue-600 text-lg"></i>
                </div>
                <h6 class="text-xs font-medium text-gray-600 mb-1">Outstanding AR</h6>
                <h4 class="text-xl font-bold text-blue-600 mb-1">₱<?php echo number_format($totalAR, 0); ?></h4>
                <p class="text-xs text-gray-500">Accounts receivable</p>
            </div>
        </div>
    </div>
</div>
            
            <!-- === PROPERTY PERFORMANCE RANKING === -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-primary border-bottom">
                            <h5 class="mb-0 text-white">
                                <i class="bi bi-trophy me-2 text-warning"></i>Property Performance Ranking
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Rank</th>
                                            <th>Property</th>
                                            <th>Type</th>
                                            <th>Occupancy Rate</th>
                                            <th>Monthly Revenue</th>
                                            <th>Avg Rent/Unit</th>
                                            <th>Maintenance Issues</th>
                                            <th>Performance Score</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($propertyRankings as $index => $property): 
                                            $performanceScore = min(100, ($property['occupancy_rate'] * 0.6) + (($property['monthly_revenue'] / max($property['total_units'], 1)) * 0.4));
                                            $rankClass = $index < 3 ? 'table-success' : ($index < 6 ? 'table-warning' : '');
                                        ?>
                                            <tr class="<?php echo $rankClass; ?>">
                                                <td>
                                                    <span class="badge <?php echo $index < 3 ? 'bg-success' : ($index < 6 ? 'bg-warning' : 'bg-secondary'); ?>">
                                                        #<?php echo $index + 1; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($property['property_name']); ?></strong>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info"><?php echo ucfirst($property['property_type']); ?></span>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="progress me-2" style="width: 60px; height: 8px;">
                                                            <div class="progress-bar <?php echo $property['occupancy_rate'] >= 90 ? 'bg-success' : ($property['occupancy_rate'] >= 70 ? 'bg-warning' : 'bg-danger'); ?>" 
                                                                 style="width: <?php echo $property['occupancy_rate']; ?>%"></div>
                                                        </div>
                                                        <span><?php echo $property['occupancy_rate']; ?>%</span>
                                                    </div>
                                                </td>
                                                <td class="text-end">₱<?php echo number_format($property['monthly_revenue'], 0); ?></td>
                                                <td class="text-end">₱<?php echo number_format($property['avg_rent_per_unit'], 0); ?></td>
                                                <td class="text-center">
                                                    <span class="badge <?php echo $property['maintenance_requests_count'] <= 2 ? 'bg-success' : ($property['maintenance_requests_count'] <= 5 ? 'bg-warning' : 'bg-danger'); ?>">
                                                        <?php echo $property['maintenance_requests_count']; ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge <?php echo $performanceScore >= 80 ? 'bg-success' : ($performanceScore >= 60 ? 'bg-warning' : 'bg-danger'); ?>">
                                                        <?php echo round($performanceScore); ?>%
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
<!-- Critical Alerts -->
<div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-4">
    <div class="px-4 py-3 border-b border-gray-200">
        <div class="flex items-center">
            <div class="w-6 h-6 bg-red-100 rounded-lg flex items-center justify-center mr-2">
                <i class="bi bi-exclamation-triangle text-red-600 text-sm"></i>
            </div>
            <h3 class="text-base font-semibold text-gray-900">Critical Alerts & Activity</h3>
        </div>
    </div>
    <div class="p-4">
        <!-- Primary Alerts -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            <div class="text-center p-4 bg-red-50 rounded-lg border border-red-200">
                <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="text-xl font-bold text-red-600"><?php echo $overdueInvoices; ?></span>
                </div>
                <h4 class="text-base font-semibold text-gray-900 mb-1">Overdue Invoices</h4>
                <p class="text-xs text-gray-600 mb-3">Requires immediate attention</p>
                <a href="invoices.php?filter=overdue" class="inline-flex items-center px-3 py-1.5 border border-red-300 rounded-md shadow-sm text-xs font-medium text-red-700 bg-white hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                    View Details
                </a>
            </div>
            
            <div class="text-center p-4 bg-yellow-50 rounded-lg border border-yellow-200">
                <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="text-xl font-bold text-yellow-600"><?php echo $expiringLeases; ?></span>
                </div>
                <h4 class="text-base font-semibold text-gray-900 mb-1">Leases Expiring</h4>
                <p class="text-xs text-gray-600 mb-3">Next 30 days</p>
                <a href="leases.php?filter=expiring" class="inline-flex items-center px-3 py-1.5 border border-yellow-300 rounded-md shadow-sm text-xs font-medium text-yellow-700 bg-white hover:bg-yellow-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500">
                    View Details
                </a>
            </div>
            
            <div class="text-center p-4 bg-blue-50 rounded-lg border border-blue-200">
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="text-xl font-bold text-blue-600"><?php echo $pendingMaintenance; ?></span>
                </div>
                <h4 class="text-base font-semibold text-gray-900 mb-1">Pending Maintenance</h4>
                <p class="text-xs text-gray-600 mb-3">Awaiting resolution</p>
                <a href="maintenance.php?filter=pending" class="inline-flex items-center px-3 py-1.5 border border-blue-300 rounded-md shadow-sm text-xs font-medium text-blue-700 bg-white hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    View Details
                </a>
            </div>
            
            <div class="text-center p-4 bg-green-50 rounded-lg border border-green-200">
                <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="text-base font-bold text-green-600">₱<?php echo number_format($weeklyPayments, 0); ?></span>
                </div>
                <h4 class="text-base font-semibold text-gray-900 mb-1">Weekly Collections</h4>
                <p class="text-xs text-gray-600 mb-3">Last 7 days</p>
                <a href="payments.php" class="inline-flex items-center px-3 py-1.5 border border-green-300 rounded-md shadow-sm text-xs font-medium text-green-700 bg-white hover:bg-green-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                    View Details
                </a>
            </div>
        </div>
        
        <!-- Recent Activity -->
        <div class="border-t border-gray-200 pt-4">
            <h4 class="text-base font-semibold text-gray-900 mb-3">Recent Activity (7 days)</h4>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="text-center p-3 bg-gray-50 rounded-lg">
                    <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                        <i class="bi bi-people text-blue-600 text-lg"></i>
                    </div>
                    <div class="text-xl font-bold text-gray-900 mb-1"><?php echo $newTenants; ?></div>
                    <div class="text-xs text-gray-600 mb-2">New Tenants</div>
                    <a href="tenants.php" class="text-xs text-blue-600 hover:text-blue-800 font-medium">View All</a>
                </div>
                
                <div class="text-center p-3 bg-gray-50 rounded-lg">
                    <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                        <i class="bi bi-house text-purple-600 text-lg"></i>
                    </div>
                    <div class="text-xl font-bold text-gray-900 mb-1"><?php echo $newUnits; ?></div>
                    <div class="text-xs text-gray-600 mb-2">New Units</div>
                    <a href="units.php" class="text-xs text-purple-600 hover:text-purple-800 font-medium">View All</a>
                </div>
                
                <div class="text-center p-3 bg-gray-50 rounded-lg">
                    <div class="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                        <i class="bi bi-building text-gray-600 text-lg"></i>
                    </div>
                    <div class="text-xl font-bold text-gray-900 mb-1"><?php echo $totalUnits; ?></div>
                    <div class="text-xs text-gray-600 mb-2">Total Units</div>
                    <a href="units.php" class="text-xs text-gray-600 hover:text-gray-800 font-medium">View All</a>
                </div>
            </div>
        </div>
    </div>
</div>
            
<!-- Analytics Charts -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <!-- Collections Trend Chart -->
    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <div class="flex items-center justify-between">
                <div class="flex items-center">
                    <div class="w-6 h-6 bg-blue-100 rounded-lg flex items-center justify-center mr-2">
                        <i class="bi bi-graph-up text-blue-600 text-sm"></i>
                    </div>
                    <h3 class="text-base font-semibold text-gray-900">Collections Trend</h3>
                </div>
                <span class="text-xs text-gray-500">Last 12 Months</span>
            </div>
        </div>
        <div class="p-4">
            <canvas id="collectionsChart" height="250"></canvas>
        </div>
    </div>
    
    <!-- Occupancy Trend Chart -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <div class="flex items-center">
                <div class="w-6 h-6 bg-green-100 rounded-lg flex items-center justify-center mr-2">
                    <i class="bi bi-houses text-green-600 text-sm"></i>
                </div>
                <h3 class="text-base font-semibold text-gray-900">Occupancy Trend</h3>
            </div>
        </div>
        <div class="p-4">
            <canvas id="occupancyChart" height="250"></canvas>
        </div>
    </div>
</div>
            
<!-- Property Analytics & Top Debtors -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <!-- Property Performance Table -->
    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <div class="flex items-center">
                <div class="w-6 h-6 bg-green-100 rounded-lg flex items-center justify-center mr-2">
                    <i class="bi bi-building text-green-600 text-sm"></i>
                </div>
                <h3 class="text-base font-semibold text-gray-900">Property Performance Analytics</h3>
            </div>
        </div>
        <div class="overflow-hidden">
            <?php if (empty($propertyMetrics)): ?>
                <div class="text-center py-8">
                    <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                        <i class="bi bi-building text-gray-400 text-lg"></i>
                    </div>
                    <p class="text-sm text-gray-500">No properties found</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Property</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Units</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Occupancy</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Potential Rent</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actual Rent</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Efficiency</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($propertyMetrics as $property): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($property['property_name']); ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                            <?php echo ucfirst($property['property_type']); ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo $property['total_units']; ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="w-16 bg-gray-200 rounded-full h-2 mr-3">
                                                <div class="h-2 rounded-full bg-blue-500" style="width: <?php echo $property['occupancy_rate']; ?>%"></div>
                                            </div>
                                            <span class="text-sm text-gray-900"><?php echo $property['occupancy_rate']; ?>%</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">₱<?php echo number_format($property['total_potential_rent'], 0); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">₱<?php echo number_format($property['actual_rent'], 0); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php 
                                        $efficiency = $property['total_potential_rent'] > 0 ? 
                                            round(($property['actual_rent'] / $property['total_potential_rent']) * 100, 1) : 0;
                                        ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $efficiency >= 80 ? 'bg-green-100 text-green-800' : ($efficiency >= 60 ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800'); ?>">
                                            <?php echo $efficiency; ?>%
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Top Debtors -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-6 py-4 border-b border-gray-200">
            <div class="flex items-center">
                <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center mr-3">
                    <i class="bi bi-exclamation-circle text-yellow-600"></i>
                </div>
                <h3 class="text-lg font-semibold text-gray-900">Top Debtors</h3>
            </div>
        </div>
        <div class="p-6">
            <?php if (empty($topDebtors)): ?>
                <div class="text-center py-8">
                    <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i class="bi bi-check-circle text-green-600 text-2xl"></i>
                    </div>
                    <p class="text-gray-500">No outstanding balances</p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($topDebtors as $debtor): ?>
                        <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                            <div class="flex-1">
                                <h4 class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($debtor['tenant_name']); ?></h4>
                                <p class="text-xs text-gray-500 mt-1">
                                    <?php echo htmlspecialchars($debtor['unit_code']); ?>
                                    <?php if (!empty($debtor['property_name'])): ?>
                                        <br><?php echo htmlspecialchars($debtor['property_name']); ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="text-right">
                                <div class="text-lg font-bold text-red-600">₱<?php echo number_format($debtor['balance'], 0); ?></div>
                                <a href="tenants.php" class="text-xs text-blue-600 hover:text-blue-800 font-medium">View Details</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
            
<!-- Distribution Charts -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <!-- Property Type Distribution -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-6 py-4 border-b border-gray-200">
            <div class="flex items-center">
                <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center mr-3">
                    <i class="bi bi-pie-chart text-gray-600"></i>
                </div>
                <h3 class="text-lg font-semibold text-gray-900">Property Type Distribution</h3>
            </div>
        </div>
        <div class="p-6">
            <canvas id="propertyTypeChart" height="300"></canvas>
        </div>
    </div>
    
    <!-- Rent Distribution -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-6 py-4 border-b border-gray-200">
            <div class="flex items-center">
                <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center mr-3">
                    <i class="bi bi-bar-chart text-gray-600"></i>
                </div>
                <h3 class="text-lg font-semibold text-gray-900">Monthly Rent Distribution</h3>
            </div>
        </div>
        <div class="p-6">
            <canvas id="rentDistributionChart" height="300"></canvas>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="px-6 py-4 border-b border-gray-200">
        <div class="flex items-center">
            <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                <i class="bi bi-lightning text-blue-600"></i>
            </div>
            <h3 class="text-lg font-semibold text-gray-900">Quick Actions</h3>
        </div>
    </div>
    <div class="p-6">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <a href="tenant_create.php" class="group flex flex-col items-center p-6 bg-blue-50 rounded-lg border border-blue-200 hover:bg-blue-100 transition-colors duration-200">
                <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center mb-4 group-hover:bg-blue-200 transition-colors duration-200">
                    <i class="bi bi-person-plus text-blue-600 text-xl"></i>
                </div>
                <h4 class="text-lg font-semibold text-gray-900 mb-2">Add Tenant</h4>
                <p class="text-sm text-gray-600 text-center">Register a new tenant to the system</p>
            </a>
            
            <a href="units.php" class="group flex flex-col items-center p-6 bg-green-50 rounded-lg border border-green-200 hover:bg-green-100 transition-colors duration-200">
                <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center mb-4 group-hover:bg-green-200 transition-colors duration-200">
                    <i class="bi bi-house-plus text-green-600 text-xl"></i>
                </div>
                <h4 class="text-lg font-semibold text-gray-900 mb-2">Manage Units</h4>
                <p class="text-sm text-gray-600 text-center">Add or edit property units</p>
            </a>
            
            <a href="billing_rent.php" class="group flex flex-col items-center p-6 bg-yellow-50 rounded-lg border border-yellow-200 hover:bg-yellow-100 transition-colors duration-200">
                <div class="w-12 h-12 bg-yellow-100 rounded-lg flex items-center justify-center mb-4 group-hover:bg-yellow-200 transition-colors duration-200">
                    <i class="bi bi-calendar-check text-yellow-600 text-xl"></i>
                </div>
                <h4 class="text-lg font-semibold text-gray-900 mb-2">Rent Billing</h4>
                <p class="text-sm text-gray-600 text-center">Generate rent invoices</p>
            </a>
            
            <a href="reports.php" class="group flex flex-col items-center p-6 bg-purple-50 rounded-lg border border-purple-200 hover:bg-purple-100 transition-colors duration-200">
                <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center mb-4 group-hover:bg-purple-200 transition-colors duration-200">
                    <i class="bi bi-graph-up text-purple-600 text-xl"></i>
                </div>
                <h4 class="text-lg font-semibold text-gray-900 mb-2">View Reports</h4>
                <p class="text-sm text-gray-600 text-center">Access detailed analytics</p>
            </a>
        </div>
    </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Collections Trend Chart
const collectionsCtx = document.getElementById('collectionsChart');
if (collectionsCtx) {
    new Chart(collectionsCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($collectionsLabels); ?>,
            datasets: [{
                label: 'Collections',
                data: <?php echo json_encode($collectionsData); ?>,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                tension: 0.4,
                fill: true,
                pointBackgroundColor: '#3b82f6',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleColor: '#fff',
                    bodyColor: '#fff',
                    borderColor: '#3b82f6',
                    borderWidth: 1,
                    cornerRadius: 8
                }
            },
            scales: {
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280'
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280',
                        callback: function(value) {
                            return '₱' + value.toLocaleString();
                        }
                    }
                }
            },
            interaction: {
                intersect: false,
                mode: 'index'
            }
        }
    });
}

// Occupancy Trend Chart
const occupancyCtx = document.getElementById('occupancyChart');
if (occupancyCtx) {
    new Chart(occupancyCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($occupancyTrendLabels); ?>,
            datasets: [{
                label: 'Occupancy Rate (%)',
                data: <?php echo json_encode($occupancyTrendData); ?>,
                borderColor: '#10b981',
                backgroundColor: 'rgba(16, 185, 129, 0.1)',
                tension: 0.4,
                fill: true,
                pointBackgroundColor: '#10b981',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleColor: '#fff',
                    bodyColor: '#fff',
                    borderColor: '#10b981',
                    borderWidth: 1,
                    cornerRadius: 8
                }
            },
            scales: {
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280'
                    }
                },
                y: {
                    beginAtZero: true,
                    max: 100,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280',
                        callback: function(value) {
                            return value + '%';
                        }
                    }
                }
            },
            interaction: {
                intersect: false,
                mode: 'index'
            }
        }
    });
}

// Property Type Distribution Chart
const propertyTypeCtx = document.getElementById('propertyTypeChart');
if (propertyTypeCtx) {
    const propertyTypeData = <?php echo json_encode($propertyTypeData); ?>;
    new Chart(propertyTypeCtx, {
        type: 'doughnut',
        data: {
            labels: propertyTypeData.map(item => item.property_type.charAt(0).toUpperCase() + item.property_type.slice(1)),
            datasets: [{
                data: propertyTypeData.map(item => item.count),
                backgroundColor: [
                    '#3b82f6',
                    '#10b981',
                    '#f59e0b',
                    '#ef4444',
                    '#8b5cf6',
                    '#06b6d4'
                ],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 20,
                        usePointStyle: true,
                        font: {
                            size: 12
                        }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleColor: '#fff',
                    bodyColor: '#fff',
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            const item = propertyTypeData[context.dataIndex];
                            return item.property_type.charAt(0).toUpperCase() + item.property_type.slice(1) + 
                                   ': ' + item.count + ' (' + item.percentage + '%)';
                        }
                    }
                }
            }
        }
    });
}

// Rent Distribution Chart
const rentDistributionCtx = document.getElementById('rentDistributionChart');
if (rentDistributionCtx) {
    const rentData = <?php echo json_encode($rentDistribution); ?>;
    new Chart(rentDistributionCtx, {
        type: 'bar',
        data: {
            labels: rentData.map(item => item.rent_range),
            datasets: [{
                label: 'Number of Units',
                data: rentData.map(item => item.count),
                backgroundColor: [
                    '#3b82f6',
                    '#10b981',
                    '#f59e0b',
                    '#ef4444',
                    '#8b5cf6'
                ],
                borderWidth: 0,
                borderRadius: 4,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleColor: '#fff',
                    bodyColor: '#fff',
                    cornerRadius: 8,
                    callbacks: {
                        afterLabel: function(context) {
                            const item = rentData[context.dataIndex];
                            return '(' + item.percentage + '% of total units)';
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280'
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280',
                        stepSize: 1
                    }
                }
            }
        }
    });
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
