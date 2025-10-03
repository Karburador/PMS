<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Income Reports per Property/Unit';

try {
    $db = Database::getInstance();
    
    // Get income data by property and unit
    $stmt = $db->prepare("
        SELECT 
            u.id as unit_id,
            u.unit_code,
            p.name as property_name,
            u.status as unit_status,
            l.rent_amount,
            l.status as lease_status,
            u_users.name as tenant_name,
            COALESCE(SUM(pay.amount), 0) as total_collected,
            COUNT(pay.id) as payment_count,
            MAX(pay.paid_at) as last_payment_date,
            COALESCE(SUM(CASE WHEN pay.paid_at >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH) THEN pay.amount ELSE 0 END), 0) as monthly_income,
            COALESCE(SUM(CASE WHEN pay.paid_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH) THEN pay.amount ELSE 0 END), 0) as quarterly_income,
            COALESCE(SUM(CASE WHEN pay.paid_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) THEN pay.amount ELSE 0 END), 0) as yearly_income
        FROM units u
        LEFT JOIN properties p ON u.property_id = p.id
        LEFT JOIN leases l ON u.id = l.unit_id AND l.status = 'active'
        LEFT JOIN tenants t ON l.tenant_id = t.id
        LEFT JOIN users u_users ON t.user_id = u_users.id
        LEFT JOIN payments pay ON l.id = pay.lease_id
        GROUP BY u.id, u.unit_code, p.name, u.status, l.rent_amount, l.status, u_users.name
        ORDER BY p.name, u.unit_code
    ");
    $stmt->execute();
    $incomeData = $stmt->fetchAll();
    
    // Calculate property-level summaries
    $propertySummaries = [];
    foreach ($incomeData as $unit) {
        $property = $unit['property_name'];
        if (!isset($propertySummaries[$property])) {
            $propertySummaries[$property] = [
                'units' => 0,
                'occupied_units' => 0,
                'total_rent' => 0,
                'total_collected' => 0,
                'monthly_income' => 0,
                'quarterly_income' => 0,
                'yearly_income' => 0
            ];
        }
        
        $propertySummaries[$property]['units']++;
        if ($unit['lease_status'] === 'active') {
            $propertySummaries[$property]['occupied_units']++;
            $propertySummaries[$property]['total_rent'] += $unit['rent_amount'];
        }
        $propertySummaries[$property]['total_collected'] += $unit['total_collected'];
        $propertySummaries[$property]['monthly_income'] += $unit['monthly_income'];
        $propertySummaries[$property]['quarterly_income'] += $unit['quarterly_income'];
        $propertySummaries[$property]['yearly_income'] += $unit['yearly_income'];
    }
    
    // Calculate overall totals
    $totalUnits = count($incomeData);
    $occupiedUnits = count(array_filter($incomeData, function($unit) {
        return $unit['lease_status'] === 'active';
    }));
    $totalRent = array_sum(array_column($incomeData, 'rent_amount'));
    $totalCollected = array_sum(array_column($incomeData, 'total_collected'));
    $totalMonthlyIncome = array_sum(array_column($incomeData, 'monthly_income'));
    $totalQuarterlyIncome = array_sum(array_column($incomeData, 'quarterly_income'));
    $totalYearlyIncome = array_sum(array_column($incomeData, 'yearly_income'));
    
} catch (Exception $e) {
    $error = $e->getMessage();
    $incomeData = [];
    $propertySummaries = [];
    $totalUnits = $occupiedUnits = 0;
    $totalRent = $totalCollected = $totalMonthlyIncome = $totalQuarterlyIncome = $totalYearlyIncome = 0;
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-building mr-2 text-cyan-600"></i>
                        Income Reports per Property/Unit
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Revenue analysis by individual properties and units</p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <button onclick="window.print()" class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="bi bi-printer mr-1"></i>
                        Print Report
                    </button>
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

        <!-- Summary Cards -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-cyan-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-building text-cyan-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Total Units</p>
                            <p class="text-xl font-bold text-gray-900"><?php echo $totalUnits; ?></p>
                            <p class="text-xs text-gray-500"><?php echo $occupiedUnits; ?> occupied</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-wallet2 text-green-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Monthly Income</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($totalMonthlyIncome, 0); ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-graph-up text-blue-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Quarterly Income</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($totalQuarterlyIncome, 0); ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-calendar text-purple-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Yearly Income</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($totalYearlyIncome, 0); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Property Summaries -->
        <?php if (!empty($propertySummaries)): ?>
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-900">Property Summary</h3>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Property</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Units</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Occupied</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Monthly Income</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quarterly Income</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Yearly Income</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Collected</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($propertySummaries as $property => $summary): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 whitespace-nowrap text-sm font-medium text-gray-900">
                                        <?php echo htmlspecialchars($property); ?>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                        <?php echo $summary['units']; ?>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                        <?php echo $summary['occupied_units']; ?>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                        ₱<?php echo number_format($summary['monthly_income'], 2); ?>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                        ₱<?php echo number_format($summary['quarterly_income'], 2); ?>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                        ₱<?php echo number_format($summary['yearly_income'], 2); ?>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                        ₱<?php echo number_format($summary['total_collected'], 2); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Unit Details -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-900">Unit Details</h3>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Property</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rent Amount</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Monthly Income</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quarterly Income</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Yearly Income</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Collected</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Last Payment</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($incomeData)): ?>
                                <tr>
                                    <td colspan="10" class="px-4 py-8 text-center text-gray-500">
                                        <i class="bi bi-building text-gray-400 text-2xl mb-2"></i>
                                        <p class="text-sm">No income data found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($incomeData as $unit): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($unit['unit_code']); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo htmlspecialchars($unit['property_name']); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            <?php if ($unit['tenant_name']): ?>
                                                <?php echo htmlspecialchars($unit['tenant_name']); ?>
                                            <?php else: ?>
                                                <span class="text-gray-400">Vacant</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                <?php echo $unit['lease_status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                                                <?php echo ucfirst($unit['lease_status'] ?: 'vacant'); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($unit['rent_amount'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($unit['monthly_income'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($unit['quarterly_income'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($unit['yearly_income'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($unit['total_collected'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            <?php if ($unit['last_payment_date']): ?>
                                                <?php echo date('M d, Y', strtotime($unit['last_payment_date'])); ?>
                                            <?php else: ?>
                                                <span class="text-gray-400">No payments</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>
