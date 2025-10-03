<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Outstanding Balances Report';

try {
    $db = Database::getInstance();
    
    // Get outstanding balances with tenant and unit information
    $stmt = $db->prepare("
        SELECT 
            i.id as invoice_id,
            i.invoice_no,
            i.issue_date,
            i.due_date,
            i.total_due,
            GREATEST(i.total_due - COALESCE(p_sum.total_paid, 0), 0) AS outstanding_balance,
            DATEDIFF(CURDATE(), i.due_date) AS days_overdue,
            u_users.name as tenant_name,
            u_users.email,
            u_users.phone,
            u.unit_code,
            p.name as property_name,
            l.rent_amount,
            i.invoice_type,
            i.notes
        FROM invoices i
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) as total_paid 
            FROM payments 
            GROUP BY invoice_id
        ) p_sum ON i.id = p_sum.invoice_id
        LEFT JOIN leases l ON i.lease_id = l.id
        LEFT JOIN tenants t ON l.tenant_id = t.id
        LEFT JOIN users u_users ON t.user_id = u_users.id
        LEFT JOIN units u ON l.unit_id = u.id
        LEFT JOIN properties p ON u.property_id = p.id
        WHERE i.status IN ('unpaid', 'partial')
        HAVING outstanding_balance > 0
        ORDER BY days_overdue DESC, outstanding_balance DESC
    ");
    $stmt->execute();
    $outstandingBalances = $stmt->fetchAll();
    
    // Calculate totals
    $totalOutstanding = array_sum(array_column($outstandingBalances, 'outstanding_balance'));
    $totalInvoices = count($outstandingBalances);
    $overdueCount = count(array_filter($outstandingBalances, function($item) {
        return $item['days_overdue'] > 0;
    }));
    
} catch (Exception $e) {
    $error = $e->getMessage();
    $outstandingBalances = [];
    $totalOutstanding = 0;
    $totalInvoices = 0;
    $overdueCount = 0;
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
                        <i class="bi bi-exclamation-triangle mr-2 text-red-600"></i>
                        Outstanding Balances Report
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Detailed list of all outstanding tenant balances and overdue amounts</p>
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
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-red-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-exclamation-triangle text-red-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Total Outstanding</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($totalOutstanding, 2); ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-file-text text-yellow-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Outstanding Invoices</p>
                            <p class="text-xl font-bold text-gray-900"><?php echo $totalInvoices; ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 bg-orange-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-clock text-orange-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-3 flex-1">
                            <p class="text-xs font-medium text-gray-500">Overdue Invoices</p>
                            <p class="text-xl font-bold text-gray-900"><?php echo $overdueCount; ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Outstanding Balances Table -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-900">Outstanding Balances Details</h3>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full table-modern" style="min-width: 100%;">
                        <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Days Overdue</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outstanding</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <?php if (empty($outstandingBalances)): ?>
                                <tr>
                                    <td colspan="8" class="px-4 py-8 text-center text-gray-500">
                                        <i class="bi bi-check-circle text-green-500 text-2xl mb-2"></i>
                                        <p class="text-sm">No outstanding balances found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($outstandingBalances as $balance): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div>
                                                <div class="text-sm font-medium text-gray-900">
                                                    <?php echo htmlspecialchars($balance['tenant_name']); ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    <?php echo htmlspecialchars($balance['email']); ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div class="text-sm text-gray-900"><?php echo htmlspecialchars($balance['unit_code']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($balance['property_name']); ?></div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($balance['invoice_no']); ?></div>
                                            <div class="text-xs text-gray-500">₱<?php echo number_format($balance['total_due'], 2); ?></div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                <?php 
                                                switch($balance['invoice_type']) {
                                                    case 'rent': echo 'bg-blue-100 text-blue-800'; break;
                                                    case 'water': echo 'bg-cyan-100 text-cyan-800'; break;
                                                    case 'advance': echo 'bg-green-100 text-green-800'; break;
                                                    case 'deposit': echo 'bg-yellow-100 text-yellow-800'; break;
                                                    case 'cusa': echo 'bg-orange-100 text-orange-800'; break;
                                                    case 'parking': echo 'bg-purple-100 text-purple-800'; break;
                                                    default: echo 'bg-gray-100 text-gray-800';
                                                }
                                                ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $balance['invoice_type'])); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo date('M d, Y', strtotime($balance['due_date'])); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <?php if ($balance['days_overdue'] > 0): ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                    <?php echo $balance['days_overdue']; ?> days
                                                </span>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-500">Not overdue</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm font-medium text-gray-900">
                                            ₱<?php echo number_format($balance['outstanding_balance'], 2); ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                                            <a href="invoice_view.php?id=<?php echo $balance['invoice_id']; ?>" class="text-primary-600 hover:text-primary-900">
                                                View Invoice
                                            </a>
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
