<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

requireAdmin();

$pageTitle = 'Financial Reports';

try {
    $db = Database::getInstance();
    
    // Key Financial Metrics
    $stmt = $db->prepare("
        SELECT 
            COUNT(DISTINCT u.id) as total_units,
            COUNT(DISTINCT CASE WHEN u.status='occupied' THEN u.id END) as occupied_units,
            COALESCE(SUM(p.amount), 0) as monthly_revenue,
            COUNT(DISTINCT CASE WHEN l.status='active' THEN t.id END) as active_tenants
        FROM units u
        LEFT JOIN leases l ON u.id = l.unit_id
        LEFT JOIN tenants t ON l.tenant_id = t.id
        LEFT JOIN payments p ON p.lease_id = l.id 
            AND MONTH(p.paid_at) = MONTH(CURDATE()) 
            AND YEAR(p.paid_at) = YEAR(CURDATE())
            AND p.status = 'active'
    ");
    $stmt->execute();
    $metrics = $stmt->fetch() ?: ['total_units' => 0, 'occupied_units' => 0, 'monthly_revenue' => 0, 'active_tenants' => 0];
    
    $totalUnits = (int)$metrics['total_units'];
    $occupiedUnits = (int)$metrics['occupied_units'];
    $occupancyRate = $totalUnits > 0 ? round(($occupiedUnits / $totalUnits) * 100, 1) : 0;
    $monthlyRevenue = (float)$metrics['monthly_revenue'];
    $activeTenants = (int)$metrics['active_tenants'];

    // Accounts Receivable total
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

    // Collection Rate (last 30 days)
    $stmt = $db->prepare("
        SELECT 
            COUNT(DISTINCT i.id) as total_invoices,
            COUNT(DISTINCT CASE WHEN p.id IS NOT NULL THEN i.id END) as paid_invoices
        FROM invoices i
        LEFT JOIN payments p ON p.invoice_id = i.id AND p.paid_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        WHERE i.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $collection = $stmt->fetch() ?: ['total_invoices' => 0, 'paid_invoices' => 0];
    $collectionRate = $collection['total_invoices'] > 0 ? round(($collection['paid_invoices'] / $collection['total_invoices']) * 100, 1) : 0;
    
} catch (Exception $e) {
    $error = $e->getMessage();
    $totalUnits = $occupiedUnits = $occupancyRate = 0;
    $totalAR = 0.0;
    $monthlyRevenue = 0.0;
    $activeTenants = 0;
    $collectionRate = 0;
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-graph-up mr-2 text-primary-600"></i>
                        Financial Reports
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Comprehensive financial analysis and reporting dashboard</p>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
            <?php if (!empty($error)): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-3">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="bi bi-exclamation-triangle text-red-400 text-sm"></i>
                        </div>
                        <div class="ml-2">
                            <p class="text-xs text-red-800"><?php echo htmlspecialchars($error); ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Key Financial Metrics -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Monthly Revenue -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-wallet2 text-green-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Monthly Revenue</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($monthlyRevenue, 0); ?></p>
                        </div>
                    </div>
                </div>
                
                <!-- Accounts Receivable -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-hourglass-split text-yellow-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Accounts Receivable</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($totalAR, 0); ?></p>
                        </div>
                    </div>
                </div>
                
                <!-- Occupancy Rate -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-house text-blue-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Occupancy Rate</p>
                            <p class="text-xl font-bold text-gray-900"><?php echo $occupancyRate; ?>%</p>
                        </div>
                    </div>
                </div>
                
                <!-- Collection Rate -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-graph-up text-primary-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Collection Rate</p>
                            <p class="text-xl font-bold text-gray-900"><?php echo $collectionRate; ?>%</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Essential Financial Reports -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">
                                <i class="bi bi-file-earmark-text text-primary-600 mr-2"></i>Essential Financial Reports
                            </h3>
                            <p class="text-gray-600 text-xs mt-1">Access comprehensive financial analysis and reporting tools</p>
                        </div>
                    </div>
                </div>
                
                <div class="p-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Rent Roll Report -->
                        <a href="report_rent_roll.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-primary-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center group-hover:bg-primary-200 transition-colors">
                                        <i class="bi bi-journal-text text-primary-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-primary-600 transition-colors">Rent Roll Report</h4>
                                    <p class="text-gray-600 text-xs mt-1">Complete rental income analysis and tracking</p>
                                    <div class="mt-2 flex items-center text-primary-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Accounts Receivable Aging -->
                        <a href="report_ar_aging.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-yellow-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center group-hover:bg-yellow-200 transition-colors">
                                        <i class="bi bi-hourglass-split text-yellow-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-yellow-600 transition-colors">Accounts Receivable Aging</h4>
                                    <p class="text-gray-600 text-xs mt-1">Outstanding payments by age and tenant</p>
                                    <div class="mt-2 flex items-center text-yellow-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Payment Collection Summary -->
                        <a href="report_payments_summary.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-green-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center group-hover:bg-green-200 transition-colors">
                                        <i class="bi bi-wallet2 text-green-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-green-600 transition-colors">Payment Collection Summary</h4>
                                    <p class="text-gray-600 text-xs mt-1">Cash flow analysis and payment trends</p>
                                    <div class="mt-2 flex items-center text-green-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Profit & Loss Statement -->
                        <a href="profit_loss_statement.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-blue-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center group-hover:bg-blue-200 transition-colors">
                                        <i class="bi bi-calculator text-blue-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-blue-600 transition-colors">Profit & Loss Statement</h4>
                                    <p class="text-gray-600 text-xs mt-1">Monthly and quarterly financial performance</p>
                                    <div class="mt-2 flex items-center text-blue-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Cash Flow Analysis -->
                        <a href="cash_flow_analysis.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-purple-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center group-hover:bg-purple-200 transition-colors">
                                        <i class="bi bi-arrow-left-right text-purple-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-purple-600 transition-colors">Cash Flow Analysis</h4>
                                    <p class="text-gray-600 text-xs mt-1">Incoming vs outgoing cash flow tracking</p>
                                    <div class="mt-2 flex items-center text-purple-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Outstanding Balances List -->
                        <a href="report_outstanding_balances.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-red-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-red-100 rounded-lg flex items-center justify-center group-hover:bg-red-200 transition-colors">
                                        <i class="bi bi-exclamation-triangle text-red-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-red-600 transition-colors">Outstanding Balances List</h4>
                                    <p class="text-gray-600 text-xs mt-1">Detailed list of all outstanding tenant balances and overdue amounts</p>
                                    <div class="mt-2 flex items-center text-red-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Income Reports per Property/Unit -->
                        <a href="report_income_by_property.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-cyan-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-cyan-100 rounded-lg flex items-center justify-center group-hover:bg-cyan-200 transition-colors">
                                        <i class="bi bi-building text-cyan-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-cyan-600 transition-colors">Income Reports per Property/Unit</h4>
                                    <p class="text-gray-600 text-xs mt-1">Revenue analysis by individual properties and units</p>
                                    <div class="mt-2 flex items-center text-cyan-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Tenant Ledger Summaries -->
                        <a href="report_tenant_ledger_summaries.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-pink-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-pink-100 rounded-lg flex items-center justify-center group-hover:bg-pink-200 transition-colors">
                                        <i class="bi bi-journal-bookmark text-pink-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-pink-600 transition-colors">Tenant Ledger Summaries</h4>
                                    <p class="text-gray-600 text-xs mt-1">Comprehensive tenant account summaries and transaction history</p>
                                    <div class="mt-2 flex items-center text-pink-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tenant Management Reports -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">
                                <i class="bi bi-people text-primary-600 mr-2"></i>Tenant Management Reports
                            </h3>
                            <p class="text-gray-600 text-xs mt-1">Comprehensive tenant information and management tools</p>
                        </div>
                    </div>
                </div>
                
                <div class="p-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- List of All Tenants -->
                        <a href="report_tenants_list.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-indigo-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-indigo-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-200 transition-colors">
                                        <i class="bi bi-person-lines-fill text-indigo-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-indigo-600 transition-colors">List of All Tenants</h4>
                                    <p class="text-gray-600 text-xs mt-1">Complete directory of all tenants with contact information and lease details</p>
                                    <div class="mt-2 flex items-center text-indigo-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Tenant Payment History -->
                        <a href="report_tenant_payments.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-emerald-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-emerald-100 rounded-lg flex items-center justify-center group-hover:bg-emerald-200 transition-colors">
                                        <i class="bi bi-clock-history text-emerald-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-emerald-600 transition-colors">Tenant Payment History</h4>
                                    <p class="text-gray-600 text-xs mt-1">Individual tenant payment patterns and history analysis</p>
                                    <div class="mt-2 flex items-center text-emerald-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Lease Expiration Report -->
                        <a href="report_lease_expirations.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-orange-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-orange-100 rounded-lg flex items-center justify-center group-hover:bg-orange-200 transition-colors">
                                        <i class="bi bi-calendar-x text-orange-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-orange-600 transition-colors">Lease Expiration Report</h4>
                                    <p class="text-gray-600 text-xs mt-1">Upcoming lease renewals and expiration tracking</p>
                                    <div class="mt-2 flex items-center text-orange-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                        
                        <!-- Tenant Communication Log -->
                        <a href="report_tenant_communications.php" class="group block p-4 bg-white border border-gray-200 rounded-xl hover:border-teal-300 hover:shadow-md transition-all duration-200">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <div class="w-10 h-10 bg-teal-100 rounded-lg flex items-center justify-center group-hover:bg-teal-200 transition-colors">
                                        <i class="bi bi-chat-dots text-teal-600 text-lg"></i>
                                    </div>
                                </div>
                                <div class="ml-3 flex-1">
                                    <h4 class="text-sm font-semibold text-gray-900 group-hover:text-teal-600 transition-colors">Tenant Communication Log</h4>
                                    <p class="text-gray-600 text-xs mt-1">Track all communications and interactions with tenants</p>
                                    <div class="mt-2 flex items-center text-teal-600 text-xs font-medium">
                                        <span>View Report</span>
                                        <i class="bi bi-arrow-right ml-1 group-hover:translate-x-1 transition-transform"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include __DIR__ . '/../app/views/footer.php'; ?>