<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Tenant Ledger Summaries';

try {
    $db = Database::getInstance();
    
    // Get tenant ledger summaries
    $stmt = $db->prepare("
        SELECT 
            t.id as tenant_id,
            u_users.name as tenant_name,
            u_users.email,
            u_users.phone,
            u.unit_code,
            p.name as property_name,
            l.id as lease_id,
            l.rent_amount,
            l.start_date,
            l.end_date,
            l.status as lease_status,
            COALESCE(SUM(pay.amount), 0) as total_paid,
            COUNT(pay.id) as payment_count,
            MAX(pay.paid_at) as last_payment_date,
            COALESCE(SUM(i.total_due), 0) as total_invoiced,
            COUNT(i.id) as invoice_count,
            COALESCE(SUM(CASE WHEN i.status IN ('unpaid', 'partial') THEN i.total_due ELSE 0 END), 0) - 
            COALESCE(SUM(CASE WHEN i.status IN ('unpaid', 'partial') THEN COALESCE(p2_sum.total_paid, 0) ELSE 0 END), 0) as outstanding_balance
        FROM tenants t
        LEFT JOIN users u_users ON t.user_id = u_users.id
        LEFT JOIN leases l ON t.id = l.tenant_id
        LEFT JOIN units u ON l.unit_id = u.id
        LEFT JOIN properties p ON u.property_id = p.id
        LEFT JOIN payments pay ON l.id = pay.lease_id
        LEFT JOIN invoices i ON l.id = i.lease_id
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) as total_paid 
            FROM payments 
            GROUP BY invoice_id
        ) p2_sum ON i.id = p2_sum.invoice_id
        WHERE l.status = 'active'
        GROUP BY t.id, u_users.name, u_users.email, u_users.phone, u.unit_code, p.name, l.id, l.rent_amount, l.start_date, l.end_date, l.status
        ORDER BY u_users.name
    ");
    $stmt->execute();
    $tenantLedgers = $stmt->fetchAll();
    
    // Calculate summary statistics
    $totalTenants = count($tenantLedgers);
    $totalRent = array_sum(array_column($tenantLedgers, 'rent_amount'));
    $totalPaid = array_sum(array_column($tenantLedgers, 'total_paid'));
    $totalOutstanding = array_sum(array_column($tenantLedgers, 'outstanding_balance'));
    $totalInvoiced = array_sum(array_column($tenantLedgers, 'total_invoiced'));
    
    // Calculate collection rate
    $collectionRate = $totalInvoiced > 0 ? round(($totalPaid / $totalInvoiced) * 100, 1) : 0;
    
} catch (Exception $e) {
    $error = $e->getMessage();
    $tenantLedgers = [];
    $totalTenants = $totalRent = $totalPaid = $totalOutstanding = $totalInvoiced = 0;
    $collectionRate = 0;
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
                        <i class="bi bi-journal-bookmark mr-2 text-pink-600"></i>
                        Tenant Ledger Summaries
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Comprehensive tenant account summaries and transaction history</p>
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
                            <div class="w-10 h-10 bg-pink-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-people text-pink-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Active Tenants</p>
                            <p class="text-xl font-bold text-gray-900"><?php echo $totalTenants; ?></p>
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
                            <p class="text-xs font-medium text-gray-500">Total Collected</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($totalPaid, 0); ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-hourglass-split text-yellow-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Outstanding</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($totalOutstanding, 0); ?></p>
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
                            <p class="text-xs font-medium text-gray-500">Collection Rate</p>
                            <p class="text-xl font-bold text-gray-900"><?php echo $collectionRate; ?>%</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tenant Ledger Summaries Table -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-900">Tenant Account Summaries</h3>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Property</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rent Amount</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Invoiced</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Paid</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outstanding</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Last Payment</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($tenantLedgers)): ?>
                                <tr>
                                    <td colspan="9" class="px-4 py-8 text-center text-gray-500">
                                        <i class="bi bi-people text-gray-400 text-2xl mb-2"></i>
                                        <p class="text-sm">No active tenant ledgers found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($tenantLedgers as $ledger): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div>
                                                <div class="text-sm font-medium text-gray-900">
                                                    <?php echo htmlspecialchars($ledger['tenant_name']); ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    <?php echo htmlspecialchars($ledger['email']); ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo htmlspecialchars($ledger['unit_code']); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo htmlspecialchars($ledger['property_name']); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($ledger['rent_amount'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($ledger['total_invoiced'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            ₱<?php echo number_format($ledger['total_paid'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <?php if ($ledger['outstanding_balance'] > 0): ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                    ₱<?php echo number_format($ledger['outstanding_balance'], 2); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-500">₱0.00</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            <?php if ($ledger['last_payment_date']): ?>
                                                <?php echo date('M d, Y', strtotime($ledger['last_payment_date'])); ?>
                                            <?php else: ?>
                                                <span class="text-gray-400">No payments</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                                            <div class="flex space-x-2">
                                                <a href="tenant_ledger_admin.php?tenant_id=<?php echo $ledger['tenant_id']; ?>" class="text-primary-600 hover:text-primary-900">
                                                    View Ledger
                                                </a>
                                                <a href="tenant_view.php?id=<?php echo $ledger['tenant_id']; ?>" class="text-gray-600 hover:text-gray-900">
                                                    View Tenant
                                                </a>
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

        <!-- Detailed Transaction History (if needed) -->
        <?php if (!empty($tenantLedgers)): ?>
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-900">Quick Stats</h3>
                </div>
                
                <div class="p-4">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="text-center">
                            <div class="text-2xl font-bold text-gray-900"><?php echo $totalInvoiced > 0 ? round(($totalPaid / $totalInvoiced) * 100, 1) : 0; ?>%</div>
                            <div class="text-xs text-gray-500">Collection Rate</div>
                        </div>
                        <div class="text-center">
                            <div class="text-2xl font-bold text-gray-900">₱<?php echo number_format($totalRent, 0); ?></div>
                            <div class="text-xs text-gray-500">Total Monthly Rent</div>
                        </div>
                        <div class="text-center">
                            <div class="text-2xl font-bold text-gray-900"><?php echo array_sum(array_column($tenantLedgers, 'payment_count')); ?></div>
                            <div class="text-xs text-gray-500">Total Payments</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </main>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>
