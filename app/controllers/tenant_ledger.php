<?php
/**
 * eLease - Tenant Payment History
 * Tenant page for viewing payment history
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Payment History';

// Get tenant information
try {
    $userId = $_SESSION['user_id'];
    $db = Database::getInstance();

    // Get tenant details
    $tenant = $db->fetch("
        SELECT t.*, u.unit_code, u.monthly_rent, user.name as tenant_name, user.email, user.phone
        FROM tenants t
        LEFT JOIN units u ON t.unit_id = u.id
        JOIN users user ON t.user_id = user.id
        WHERE t.user_id = ?
    ", [$userId]);
    
    if (!$tenant) {
        setFlashMessage('error', 'Tenant information not found.');
        redirect('login.php');
    }
    
    // Get active lease
    $lease = $db->fetch("
        SELECT * FROM leases 
        WHERE tenant_id = ? AND status = 'active'
        ORDER BY created_at DESC 
        LIMIT 1
    ", [$tenant['id']]);
    
    // Initialize arrays
    $payments = [];
    $totalPaid = 0;
    $runningBalance = 0;
    
    // Pagination parameters
    $page = max(1, intval($_GET['page'] ?? 1));
    $perPage = 15;
    $offset = ($page - 1) * $perPage;
    $totalEntries = 0;
    $totalPages = 0;
    
    if ($lease) {
        // Get total count for pagination
        $countResult = $db->fetch("
            SELECT COUNT(*) as total
            FROM ledger_entries le
            WHERE le.lease_id = ?
        ", [$lease['id']]);
        $totalEntries = $countResult['total'] ?? 0;
        $totalPages = max(1, ceil($totalEntries / $perPage));
        
        // Get paginated ledger entries
        $ledgerEntries = $db->fetchAll("
            SELECT 
                le.*,
                i.invoice_no,
                i.invoice_type,
                p.paid_at as payment_date,
                p.method as payment_method,
                p.reference_no,
                p.id as payment_id
            FROM ledger_entries le
            LEFT JOIN invoices i ON (
                i.lease_id = le.lease_id 
                AND i.invoice_type = le.type
                AND DATE_FORMAT(i.issue_date, '%Y-%m') = DATE_FORMAT(le.created_at, '%Y-%m')
            )
            LEFT JOIN payments p ON p.lease_id = le.lease_id 
                AND DATE(p.paid_at) = DATE(le.created_at)
                AND le.type = 'payment'
                AND p.id = (
                    SELECT p2.id FROM payments p2 
                    WHERE p2.lease_id = le.lease_id 
                    AND DATE(p2.paid_at) = DATE(le.created_at)
                    AND p2.amount = le.amount
                    ORDER BY p2.paid_at ASC 
                    LIMIT 1
                )
            WHERE le.lease_id = ?
            ORDER BY le.created_at ASC, le.id ASC
            LIMIT ? OFFSET ?
        ", [$lease['id'], $perPage, $offset]);
        
        // Calculate running balance and total paid (proper accounting: debits increase balance, credits decrease balance)
        // Get all entries for balance calculation
        $allEntriesForBalance = $db->fetchAll("
            SELECT le.*, le.amount, le.type, le.created_at
            FROM ledger_entries le
            WHERE le.lease_id = ?
            ORDER BY le.created_at ASC, le.id ASC
        ", [$lease['id']]);
        
        foreach ($allEntriesForBalance as $key => $entry) {
            if ($entry['type'] === 'payment') {
                $runningBalance -= $entry['amount']; // Credits (payments) reduce what tenant owes
                $totalPaid += $entry['amount'];
            } else {
                $runningBalance += $entry['amount']; // Debits (charges) increase what tenant owes
            }
        }
        
        // Apply running balance to current page entries
        $currentBalance = 0;
        foreach ($allEntriesForBalance as $entry) {
            if ($entry['type'] === 'payment') {
                $currentBalance -= $entry['amount'];
            } else {
                $currentBalance += $entry['amount'];
            }
            
            // Check if this entry is in our current page
            foreach ($ledgerEntries as $key => $pageEntry) {
                if ($pageEntry['id'] == $entry['id']) {
                    $ledgerEntries[$key]['running_balance'] = $currentBalance;
                    break;
                }
            }
        }
        
        // Get all payments for this lease (for display)
        $payments = $db->fetchAll("
            SELECT p.*, i.invoice_no, i.total_due, i.issue_date, i.due_date, i.status as invoice_status
            FROM payments p
            JOIN invoices i ON p.invoice_id = i.id
            WHERE p.lease_id = ?
            ORDER BY p.paid_at DESC
        ", [$lease['id']]);
        
        // Also get ledger entries for advance payment consumption tracking
        $ledgerDisplay = $db->fetchAll("
            SELECT 
                le.*,
                i.invoice_no,
                i.invoice_type,
                p.paid_at as payment_date,
                p.method as payment_method,
                p.reference_no,
                p.or_number,
                p.id as payment_id
            FROM ledger_entries le
            LEFT JOIN invoices i ON (
                i.lease_id = le.lease_id 
                AND i.invoice_type = le.type
                AND le.description LIKE CONCAT('%[Invoice: ', i.invoice_no, ']%')
            )
            LEFT JOIN payments p ON p.lease_id = le.lease_id 
                AND DATE(p.paid_at) = DATE(le.created_at)
                AND le.type = 'payment'
                AND p.id = (
                    SELECT p2.id FROM payments p2 
                    WHERE p2.lease_id = le.lease_id 
                    AND DATE(p2.paid_at) = DATE(le.created_at)
                    AND p2.amount = le.amount
                    ORDER BY p2.paid_at ASC 
                    LIMIT 1
                )
            WHERE le.lease_id = ?
            ORDER BY le.created_at ASC, le.id ASC
        ", [$lease['id']]);
    }
    
} catch (Exception $e) {
    error_log('Tenant ledger error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading payment history data.');
    $payments = [];
}

include __DIR__ . '/../views/header.php';
?>

<div class="container mx-auto px-6 py-8">
<!-- Dashboard Header -->
<div class="mb-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                <i class="bi bi-journal-text mr-2 text-blue-600"></i>Payment History
            </h1>
            <p class="mt-1 text-sm text-gray-600 flex items-center">
                <i class="bi bi-house-door mr-2"></i>
                Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
                <?php if (isset($tenant['monthly_rent'])): ?>
                    • <?php echo formatCurrency($tenant['monthly_rent']); ?>/month
                <?php endif; ?>
            </p>
        </div>
        <div class="mt-2 sm:mt-0">
            <button type="button" onclick="refreshPage()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-clockwise mr-1"></i>Refresh
            </button>
        </div>
    </div>
</div>
            
<?php displayFlashMessage(); ?>

<!-- Payment History Summary -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
    <!-- Total Payments -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Total Payments</p>
                <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo formatCurrency($totalPaid); ?></p>
            </div>
            <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-wallet2 text-green-600 text-lg"></i>
            </div>
        </div>
    </div>

    <!-- Payments Count -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Payments Count</p>
                <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo count($payments); ?></p>
            </div>
            <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-receipt text-blue-600 text-lg"></i>
            </div>
        </div>
    </div>

    <!-- Current Balance -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Current Balance</p>
                <p class="text-2xl font-bold mt-1 <?php echo $runningBalance > 0 ? 'text-red-600' : ($runningBalance < 0 ? 'text-green-600' : 'text-gray-600'); ?>">
                    <?php 
                    if ($runningBalance > 0) {
                        echo formatCurrency($runningBalance);
                    } elseif ($runningBalance < 0) {
                        echo formatCurrency(abs($runningBalance));
                    } else {
                        echo formatCurrency(0);
                    }
                    ?>
                </p>
                <p class="text-xs text-gray-500 mt-1">
                    <?php 
                    if ($runningBalance > 0) {
                        echo 'Amount Owed';
                    } elseif ($runningBalance < 0) {
                        echo 'Credit Balance';
                    } else {
                        echo 'Account Current';
                    }
                    ?>
                </p>
            </div>
            <div class="w-10 h-10 bg-cyan-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-wallet2 text-cyan-600 text-lg"></i>
            </div>
        </div>
    </div>
</div>
            
<!-- Payment Proof Action -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 text-center">
        <h5 class="text-lg font-semibold text-gray-900 mb-2">Submit Payment Proof</h5>
        <p class="text-gray-600 mb-4">Upload your payment receipts or deposit slips for verification.</p>
        <a href="tenant_payments.php" class="inline-flex items-center px-6 py-3 border border-transparent text-base font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
            <i class="bi bi-upload mr-2"></i>Submit Payment Proof
        </a>
    </div>
</div>
            
<!-- Payment History List -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                <i class="bi bi-list mr-2 text-blue-600"></i>Payment Transactions
            </h6>
        </div>
        <div class="p-4">
            <?php if (!empty($payments)): ?>
                <div class="overflow-x-auto">
                    <table class="w-full table-modern" style="min-width: 100%;" id="paymentsTable">
                        <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                            <tr>
                                <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                        <span class="text-xs">Date</span>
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
                                        <i class="bi bi-calendar-event text-gray-500 text-xs"></i>
                                        <span class="text-xs">Issue Date</span>
                                    </div>
                                </th>
                                <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-calendar-check text-gray-500 text-xs"></i>
                                        <span class="text-xs">Due Date</span>
                                    </div>
                                </th>
                                <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                        <span class="text-xs">Amount Paid</span>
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
                                        <i class="bi bi-receipt text-gray-500 text-xs"></i>
                                        <span class="text-xs">Reference #</span>
                                    </div>
                                </th>
                                <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-file-earmark-text text-gray-500 text-xs"></i>
                                        <span class="text-xs">Acknowledgement Receipt</span>
                                    </div>
                                </th>
                                <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    <div class="flex items-center justify-center space-x-1">
                                        <i class="bi bi-flag text-gray-500 text-xs"></i>
                                        <span class="text-xs">Invoice Status</span>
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
                                    <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?php echo formatDate($payment['paid_at']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <strong class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($payment['invoice_no']); ?></strong>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?php echo formatDate($payment['issue_date']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?php echo formatDate($payment['due_date']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-green-600"><?php echo formatCurrency($payment['amount']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                            <?php 
                                            $methodRaw = (string)$payment['method'];
                                            $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                            echo $methodLabel;
                                            ?>
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?php echo htmlspecialchars($payment['reference_no']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <?php if (!empty($payment['receipt_number'])):
                                            $href = '../uploads/receipts/' . rawurlencode($payment['receipt_number']) . '.html';
                                        ?>
                                            <a class="inline-flex items-center px-2 py-1 border border-green-300 text-xs font-medium rounded text-green-700 bg-white hover:bg-green-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500" href="<?php echo $href; ?>" target="_blank" title="View Acknowledgement Receipt">
                                                <i class="bi bi-printer mr-1"></i> AR <?php echo htmlspecialchars($payment['receipt_number']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-sm text-gray-500">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap"><?php echo getStatusBadge($payment['invoice_status']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <a href="tenant_payment_view.php?id=<?php echo $payment['id']; ?>" class="inline-flex items-center px-2 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" title="View Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-8">
                    <i class="bi bi-journal-text text-gray-400 text-4xl"></i>
                    <h5 class="mt-3 text-sm font-medium text-gray-900">No Payment History</h5>
                    <p class="text-sm text-gray-500">You haven't made any payments yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Ledger Entries Section -->
    <?php if (!empty($ledgerDisplay)): ?>
    <div class="bg-white shadow rounded-lg mb-6">
        <div class="px-4 py-5 sm:p-6">
            <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">
                <i class="bi bi-journal-text mr-2"></i>Account Ledger
            </h3>
            <p class="text-sm text-gray-600 mb-4">Complete transaction history including advance payment consumption.</p>
            
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Running Balance</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        <?php 
                        $runningBalance = 0;
                        foreach ($ledgerDisplay as $entry): 
                            if ($entry['type'] === 'payment') {
                                $runningBalance -= $entry['amount']; // Credits (payments) reduce what tenant owes
                            } else {
                                $runningBalance += $entry['amount']; // Debits (charges) increase what tenant owes
                            }
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors duration-200">
                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="text-xs text-gray-900"><?php echo formatDate($entry['created_at']); ?></div>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium <?php 
                                    if ($entry['type'] === 'payment') {
                                        echo 'bg-teal-100 text-teal-800';
                                    } elseif ($entry['type'] === 'rent') {
                                        echo 'bg-blue-100 text-blue-800';
                                    } elseif ($entry['type'] === 'advance') {
                                        echo 'bg-green-100 text-green-800';
                                    } elseif ($entry['type'] === 'deposit') {
                                        echo 'bg-yellow-100 text-yellow-800';
                                    } elseif ($entry['type'] === 'water') {
                                        echo 'bg-blue-100 text-blue-800';
                                    } elseif ($entry['type'] === 'cusa') {
                                        echo 'bg-orange-100 text-orange-800';
                                    } elseif ($entry['type'] === 'parking') {
                                        echo 'bg-violet-100 text-violet-800';
                                    } else {
                                        echo 'bg-gray-100 text-gray-800';
                                    }
                                ?>">
                                    <?php 
                                    if ($entry['type'] === 'advance') {
                                        echo 'Advance';
                                    } elseif ($entry['type'] === 'deposit') {
                                        echo 'Deposit';
                                    } elseif ($entry['type'] === 'cusa') {
                                        echo 'CUSA';
                                    } elseif ($entry['type'] === 'parking') {
                                        echo 'Parking';
                                    } else {
                                        echo ucfirst($entry['type']);
                                    }
                                    ?>
                                </span>
                            </td>
                            <td class="px-3 py-2">
                                <div class="text-xs text-gray-900"><?php 
                                // Remove invoice reference from description
                                $cleanDescription = preg_replace('/\s*\[Invoice: [^\]]+\]/', '', $entry['description']);
                                echo htmlspecialchars($cleanDescription); 
                                ?></div>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="text-xs font-medium <?php echo $entry['amount'] < 0 ? 'text-green-600' : 'text-gray-900'; ?>">
                                    <?php echo $entry['amount'] < 0 ? '-' : '+'; ?>₱<?php echo number_format(abs($entry['amount']), 2); ?>
                                </span>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="text-xs font-medium <?php echo $runningBalance > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                    ₱<?php echo number_format($runningBalance, 2); ?>
                                </span>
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
                        <span>Showing <?php echo min(($page - 1) * $perPage + 1, $totalEntries); ?> to <?php echo min($page * $perPage, $totalEntries); ?> of <?php echo $totalEntries; ?> entries</span>
                    </div>
                    <div class="flex items-center space-x-2">
                        <!-- Previous Button -->
                        <?php if ($page > 1): ?>
                            <a href="?page=<?php echo $page - 1; ?>" 
                               class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-chevron-left mr-1"></i>Previous
                            </a>
                        <?php else: ?>
                            <span class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                <i class="bi bi-chevron-left mr-1"></i>Previous
                            </span>
                        <?php endif; ?>
                        
                        <!-- Page Numbers -->
                        <div class="flex items-center space-x-1">
                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            
                            if ($startPage > 1): ?>
                                <a href="?page=1" 
                                   class="inline-flex items-center px-2 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">1</a>
                                <?php if ($startPage > 2): ?>
                                    <span class="px-2 text-gray-500">...</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            
                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                <?php if ($i == $page): ?>
                                    <span class="inline-flex items-center px-2 py-1.5 border border-primary-500 rounded-md text-xs font-medium text-white bg-primary-600">
                                        <?php echo $i; ?>
                                    </span>
                                <?php else: ?>
                                    <a href="?page=<?php echo $i; ?>" 
                                       class="inline-flex items-center px-2 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                        <?php echo $i; ?>
                                    </a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($endPage < $totalPages): ?>
                                <?php if ($endPage < $totalPages - 1): ?>
                                    <span class="px-2 text-gray-500">...</span>
                                <?php endif; ?>
                                <a href="?page=<?php echo $totalPages; ?>" 
                                   class="inline-flex items-center px-2 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                    <?php echo $totalPages; ?>
                                </a>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Next Button -->
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?php echo $page + 1; ?>" 
                               class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                Next<i class="bi bi-chevron-right ml-1"></i>
                            </a>
                        <?php else: ?>
                            <span class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                Next<i class="bi bi-chevron-right ml-1"></i>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<style>
/* Enhanced dropdown menu fixes */
.dropdown-menu {
    display: none !important;
    position: absolute !important;
    z-index: 1000 !important;
    min-width: 10rem !important;
    padding: 0.5rem 0 !important;
    margin: 0 !important;
    font-size: 1rem !important;
    color: #212529 !important;
    text-align: left !important;
    list-style: none !important;
    background-color: #fff !important;
    background-clip: padding-box !important;
    border: 1px solid rgba(0,0,0,.15) !important;
    border-radius: 0.375rem !important;
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,.175) !important;
}

.dropdown-menu.show {
    display: block !important;
}

.dropdown-menu-end {
    right: 0 !important;
    left: auto !important;
}

.dropdown-item {
    display: block !important;
    width: 100% !important;
    padding: 0.25rem 1rem !important;
    clear: both !important;
    font-weight: 400 !important;
    color: #212529 !important;
    text-align: inherit !important;
    text-decoration: none !important;
    white-space: nowrap !important;
    background-color: transparent !important;
    border: 0 !important;
    cursor: pointer !important;
}

.dropdown-item:hover,
.dropdown-item:focus {
    color: #1e2125 !important;
    background-color: #e9ecef !important;
}

.dropdown-item.active,
.dropdown-item:active {
    color: #fff !important;
    text-decoration: none !important;
    background-color: #0d6efd !important;
}

/* Ensure dropdown buttons are clickable */
[data-bs-toggle="dropdown"] {
    cursor: pointer !important;
    pointer-events: auto !important;
}
</style>

<script>
// Refresh page function
function refreshPage() {
    location.reload();
}

// Simple dropdown fix - just make it work!
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Simple dropdown fix starting...');
    
    // Simple function to toggle dropdown
    function toggleDropdown(button, menu) {
        const isVisible = menu.style.display === 'block';
        
        // Close all other dropdowns
        document.querySelectorAll('.dropdown-menu').forEach(m => {
            m.style.display = 'none';
        });
        
        // Toggle current dropdown
        menu.style.display = isVisible ? 'none' : 'block';
        console.log(`Dropdown ${isVisible ? 'closed' : 'opened'}`);
    }
    
    // Setup notification dropdown
    const notificationBtn = document.getElementById('notificationsDropdown');
    const notificationMenu = notificationBtn?.nextElementSibling;
    
    if (notificationBtn && notificationMenu) {
        console.log('✅ Setting up notification dropdown');
        notificationBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(notificationBtn, notificationMenu);
        });
    }
    
    // Setup user dropdown
    const userBtn = document.getElementById('userDropdown');
    const userMenu = userBtn?.nextElementSibling;
    
    if (userBtn && userMenu) {
        console.log('✅ Setting up user dropdown');
        userBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(userBtn, userMenu);
        });
    }
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.relative')) {
            document.querySelectorAll('.dropdown-menu').forEach(menu => {
                menu.style.display = 'none';
            });
        }
    });
    
    // Add simple CSS
    const style = document.createElement('style');
    style.textContent = `
        .dropdown-menu {
            display: none !important;
            position: absolute !important;
            z-index: 1000 !important;
            background: white !important;
            border: 1px solid #ddd !important;
            border-radius: 8px !important;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15) !important;
            min-width: 200px !important;
        }
        
        .dropdown-menu-end {
            right: 0 !important;
            left: auto !important;
        }
        
        [data-bs-toggle="dropdown"] {
            cursor: pointer !important;
        }
        
        .dropdown-menu a {
            display: block !important;
            padding: 8px 16px !important;
            color: #333 !important;
            text-decoration: none !important;
        }
        
        .dropdown-menu a:hover {
            background-color: #f5f5f5 !important;
        }
    `;
    document.head.appendChild(style);
    
    console.log('🎉 Simple dropdown fix complete!');
});

// Auto-refresh every 5 minutes
setInterval(function() {
    console.log('Page refresh interval reached');
}, 300000);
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

</div> <!-- Close container -->

<?php include __DIR__ . '/../views/footer.php'; ?>