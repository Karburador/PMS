<?php
/**
 * Tenant Ledger - Admin View
 * Comprehensive ledger view for property managers
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenant Ledger';

// Get tenant ID from URL
$tenantId = intval($_GET['tenant_id'] ?? 0);

if (empty($tenantId)) {
    header('Location: tenants_management.php');
    exit;
}

$db = Database::getInstance();

// Get tenant details
$tenant = $db->fetch("
    SELECT t.*, u.unit_code, u.monthly_rent, usr.name as tenant_name, usr.email, usr.phone
    FROM tenants t
    LEFT JOIN units u ON t.unit_id = u.id
    JOIN users usr ON t.user_id = usr.id
    WHERE t.id = ?
", [$tenantId]);

if (!$tenant) {
    setFlashMessage('error', 'Tenant not found.');
    header('Location: tenants_management.php');
    exit;
}

// Get active lease
$lease = $db->fetch("
    SELECT * FROM leases 
    WHERE tenant_id = ? AND status = 'active'
    ORDER BY created_at DESC 
    LIMIT 1
", [$tenantId]);

// Pagination parameters
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = max(10, min(100, intval($_GET['per_page'] ?? 20))); // Allow 10-100 items per page
$offset = ($page - 1) * $perPage;

// Get all ledger entries for this lease
$ledgerEntries = [];
$runningBalance = 0;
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
            p.or_number,
            p.id as payment_id,
            pi.invoice_type as payment_invoice_type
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
        LEFT JOIN invoices pi ON p.invoice_id = pi.id
        WHERE le.lease_id = ?
        ORDER BY le.created_at ASC, le.id ASC
        LIMIT ? OFFSET ?
    ", [$lease['id'], $perPage, $offset]);
    
    // Calculate running balance (proper accounting: debits increase balance, credits decrease balance)
    // Note: For pagination, we need to calculate running balance from the beginning
    // This is a simplified approach - for production, consider calculating running balance differently
    $allEntriesForBalance = $db->fetchAll("
        SELECT le.*, le.amount, le.type, le.created_at
        FROM ledger_entries le
        WHERE le.lease_id = ?
        ORDER BY le.created_at ASC, le.id ASC
    ", [$lease['id']]);
    
    foreach ($allEntriesForBalance as $key => $entry) {
        if ($entry['type'] === 'payment') {
            $runningBalance -= $entry['amount']; // Credits (payments) reduce what tenant owes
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
}

// Get current outstanding invoices
$outstandingInvoices = $db->fetchAll("
    SELECT i.*, 
           (SELECT COALESCE(SUM(ii.total), 0) FROM invoice_items ii WHERE ii.invoice_id = i.id) as item_total
    FROM invoices i
    WHERE i.lease_id = ? AND i.status IN ('unpaid', 'partial')
    ORDER BY i.due_date ASC
", [$lease['id'] ?? 0]);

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
                        <i class="bi bi-journal-text mr-2 text-primary-600"></i>
                        Tenant Ledger
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Comprehensive financial ledger for <?php echo htmlspecialchars($tenant['tenant_name']); ?></p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <a href="tenants.php" class="inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-arrow-left mr-1"></i>Back to Tenants
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
            
        <!-- Tenant Information -->
        <div class="px-4 mb-2">
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-2 py-1.5 border-b border-gray-200">
                    <div class="flex items-center">
                        <div class="w-5 h-5 bg-blue-100 rounded flex items-center justify-center mr-1.5">
                            <i class="bi bi-person text-blue-600 text-xs"></i>
                        </div>
                        <h3 class="text-xs font-semibold text-gray-900">Tenant Information</h3>
                    </div>
                </div>
                <div class="p-2">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-1.5">
                        <div class="space-y-1">
                            <div class="flex items-center p-1.5 bg-gray-50 rounded">
                                <i class="bi bi-person text-blue-500 mr-1.5 text-xs"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-500">Name</div>
                                    <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['tenant_name']); ?></div>
                                </div>
                            </div>
                            <div class="flex items-center p-1.5 bg-gray-50 rounded">
                                <i class="bi bi-envelope text-blue-500 mr-1.5 text-xs"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-500">Email</div>
                                    <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['email']); ?></div>
                                </div>
                            </div>
                            <div class="flex items-center p-1.5 bg-gray-50 rounded">
                                <i class="bi bi-telephone text-blue-500 mr-1.5 text-xs"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-500">Phone</div>
                                    <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['phone']); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="space-y-1">
                            <div class="flex items-center p-1.5 bg-gray-50 rounded">
                                <i class="bi bi-building text-green-500 mr-1.5 text-xs"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-500">Unit</div>
                                    <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['unit_code']); ?></div>
                                </div>
                            </div>
                            <div class="flex items-center p-1.5 bg-gray-50 rounded">
                                <i class="bi bi-currency-peso text-green-500 mr-1.5 text-xs"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-500">Monthly Rent</div>
                                    <div class="text-xs font-semibold text-gray-900"><?php echo formatCurrency($tenant['monthly_rent']); ?></div>
                                </div>
                            </div>
                            <div class="flex items-center p-1.5 bg-gray-50 rounded">
                                <i class="bi bi-bank <?php echo $runningBalance > 0 ? 'text-red-500' : ($runningBalance < 0 ? 'text-green-500' : 'text-gray-500'); ?> mr-1.5 text-xs"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-500">Current Balance</div>
                                    <div class="text-xs font-semibold <?php echo $runningBalance > 0 ? 'text-red-600' : ($runningBalance < 0 ? 'text-green-600' : 'text-gray-600'); ?>">
                                        <?php 
                                        if ($runningBalance > 0) {
                                            echo formatCurrency($runningBalance);
                                        } elseif ($runningBalance < 0) {
                                            echo formatCurrency(abs($runningBalance)) . ' (credit)';
                                        } else {
                                            echo formatCurrency(0) . ' (paid)';
                                        }
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
            
        <!-- Outstanding Invoices -->
        <?php if (!empty($outstandingInvoices)): ?>
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <div class="flex items-center">
                        <div class="w-8 h-8 bg-red-100 rounded-lg flex items-center justify-center mr-2">
                            <i class="bi bi-exclamation-triangle text-red-600 text-sm"></i>
                        </div>
                        <h3 class="text-base font-semibold text-gray-900">Outstanding Invoices</h3>
                    </div>
                </div>
                <div class="p-0">
                    <div class="overflow-x-auto">
                        <table class="w-full table-modern" style="min-width: 100%;">
                            <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                                <tr>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-hash text-gray-500 text-xs"></i>
                                            <span class="text-xs">Invoice #</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                            <span class="text-xs">Due Date</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                            <span class="text-xs">Amount</span>
                                        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-flag text-gray-500 text-xs"></i>
                                            <span class="text-xs">Status</span>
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
                                <?php foreach ($outstandingInvoices as $invoice): ?>
                                <tr class="hover:bg-gray-50 transition-colors duration-200">
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <div class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($invoice['invoice_no']); ?></div>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <div class="text-xs text-gray-900"><?php echo formatDate($invoice['due_date']); ?></div>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <div class="text-xs font-semibold text-gray-900"><?php echo formatCurrency($invoice['total_due']); ?></div>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <?php echo getStatusBadge($invoice['status']); ?>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <a href="payments.php?invoice_id=<?php echo $invoice['id']; ?>" 
                                           class="inline-flex items-center px-2 py-1 text-xs font-medium text-white bg-primary-600 border border-transparent rounded hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                                            <i class="bi bi-credit-card mr-1"></i>Process Payment
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
            
        <!-- Ledger Entries -->
        <div class="px-4 mb-3">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-3 py-2 border-b border-gray-200">
                    <div class="flex items-center">
                        <div class="w-6 h-6 bg-green-100 rounded-lg flex items-center justify-center mr-1.5">
                            <i class="bi bi-journal-text text-green-600 text-xs"></i>
                        </div>
                        <h3 class="text-sm font-semibold text-gray-900">Ledger Entries</h3>
                    </div>
                </div>
                <div class="p-0">
                    <?php if (!empty($ledgerEntries)): ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-100">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice #</th>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">OR Number</th>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Debit</th>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Credit</th>
                                        <th class="px-2 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Running Balance</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-100">
                                    <?php foreach ($ledgerEntries as $entry): ?>
                                    <tr class="hover:bg-gray-50 transition-colors duration-200">
                                        <td class="px-2 py-1.5 whitespace-nowrap">
                                            <div class="text-xs text-gray-900"><?php echo formatDate($entry['created_at']); ?></div>
                                        </td>
                                        <td class="px-2 py-1.5 whitespace-nowrap">
                                            <?php 
                                            // For payment entries, show the invoice type being paid
                                            if ($entry['type'] === 'payment' && !empty($entry['payment_invoice_type'])) {
                                                echo getInvoiceTypeBadge($entry['payment_invoice_type']);
                                            } else {
                                                echo getInvoiceTypeBadge($entry['type']);
                                            }
                                            ?>
                                        </td>
                                        <td class="px-2 py-1.5">
                                            <div class="text-xs text-gray-900"><?php 
                                            // Remove invoice reference from description
                                            $cleanDescription = preg_replace('/\s*\[Invoice: [^\]]+\]/', '', $entry['description']);
                                            echo htmlspecialchars($cleanDescription); 
                                            ?></div>
                                        </td>
                                        <td class="px-2 py-1.5 whitespace-nowrap">
                                            <?php 
                                            // Extract invoice number from description if present
                                            $invoiceNo = '';
                                            $isTransientPayment = false;
                                            
                                            if (preg_match('/\[Invoice: ([^\]]+)\]/', $entry['description'], $matches)) {
                                                $invoiceNo = $matches[1];
                                            } elseif (!empty($entry['invoice_no'])) {
                                                $invoiceNo = $entry['invoice_no'];
                                            }
                                            
                                            // Check if this is a transient payment by looking at the invoice type
                                            if (!empty($entry['invoice_type']) && $entry['invoice_type'] === 'transient') {
                                                $isTransientPayment = true;
                                            }
                                            
                                            // For transient payments, show the invoice number with a special color
                                            if ($isTransientPayment && !empty($invoiceNo)) {
                                                echo '<span class="inline-flex items-center px-1 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800">' . htmlspecialchars($invoiceNo) . '</span>';
                                            } elseif (!empty($invoiceNo)) {
                                                // Use distinct colors for invoice badges (different from type badges)
                                                $badgeClasses = 'inline-flex items-center px-1 py-0.5 rounded-full text-xs font-medium ';
                                                if ($entry['type'] === 'advance') {
                                                    $badgeClasses .= 'bg-green-100 text-green-800';
                                                } elseif ($entry['type'] === 'deposit') {
                                                    $badgeClasses .= 'bg-yellow-100 text-yellow-800';
                                                } elseif ($entry['type'] === 'rent') {
                                                    $badgeClasses .= 'bg-indigo-100 text-indigo-800';
                                                } elseif ($entry['type'] === 'water') {
                                                    $badgeClasses .= 'bg-blue-100 text-blue-800';
                                                } elseif ($entry['type'] === 'cusa') {
                                                    $badgeClasses .= 'bg-orange-100 text-orange-800';
                                                } elseif ($entry['type'] === 'parking') {
                                                    $badgeClasses .= 'bg-violet-100 text-violet-800';
                                                } elseif ($entry['type'] === 'payment') {
                                                    $badgeClasses .= 'bg-emerald-100 text-emerald-800';
                                                } else {
                                                    $badgeClasses .= 'bg-slate-100 text-slate-800';
                                                }
                                                echo '<span class="' . $badgeClasses . '">' . htmlspecialchars($invoiceNo) . '</span>';
                                            } else {
                                                echo '<span class="text-xs text-gray-400">—</span>';
                                            }
                                            ?>
                                        </td>
                                        <td class="px-2 py-1.5 whitespace-nowrap">
                                            <?php 
                                            if (!empty($entry['or_number'])) {
                                                echo '<span class="inline-flex items-center px-1 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">' . htmlspecialchars($entry['or_number']) . '</span>';
                                            } else {
                                                echo '<span class="text-xs text-gray-400">—</span>';
                                            }
                                            ?>
                                        </td>
                                        <td class="px-2 py-1.5 whitespace-nowrap">
                                            <?php if (in_array($entry['type'], ['advance', 'deposit', 'rent', 'water', 'cusa', 'parking'])): ?>
                                                <div class="text-xs font-semibold text-red-600"><?php echo formatCurrency($entry['amount']); ?></div>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-400">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-2 py-1.5 whitespace-nowrap">
                                            <?php if ($entry['type'] === 'payment'): ?>
                                                <div class="text-xs font-semibold text-green-600"><?php echo formatCurrency($entry['amount']); ?></div>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-400">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-2 py-1.5 whitespace-nowrap">
                                            <div class="text-xs font-semibold <?php echo $entry['running_balance'] > 0 ? 'text-red-600' : ($entry['running_balance'] < 0 ? 'text-green-600' : 'text-gray-600'); ?>">
                                                <?php 
                                                if ($entry['running_balance'] > 0) {
                                                    echo formatCurrency($entry['running_balance']);
                                                } elseif ($entry['running_balance'] < 0) {
                                                    echo formatCurrency(abs($entry['running_balance'])) . ' (credit)';
                                                } else {
                                                    echo formatCurrency(0) . ' (paid)';
                                                }
                                                ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-6">
                            <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                <i class="bi bi-journal-text text-lg text-gray-400"></i>
                            </div>
                            <h5 class="text-sm font-medium text-gray-900 mb-1">No Ledger Entries</h5>
                            <p class="text-xs text-gray-500">No ledger entries found for this tenant.</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Pagination Controls -->
                <?php if ($totalPages > 1): ?>
                <div class="px-3 py-2 border-t border-gray-200 bg-gray-50">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between space-y-2 lg:space-y-0">
                        <!-- Page Info and Items Per Page -->
                        <div class="flex flex-col sm:flex-row sm:items-center space-y-2 sm:space-y-0 sm:space-x-4">
                            <div class="flex items-center text-xs text-gray-700">
                                <span>Showing <?php echo min(($page - 1) * $perPage + 1, $totalEntries); ?> to <?php echo min($page * $perPage, $totalEntries); ?> of <?php echo $totalEntries; ?> entries</span>
                            </div>
                            
                            <!-- Items Per Page Selector -->
                            <div class="flex items-center space-x-2">
                                <label for="perPage" class="text-xs text-gray-600">Show:</label>
                                <select id="perPage" onchange="changePerPage(this.value)" class="text-xs border border-gray-300 rounded px-2 py-1 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                                    <option value="10" <?php echo $perPage == 10 ? 'selected' : ''; ?>>10</option>
                                    <option value="20" <?php echo $perPage == 20 ? 'selected' : ''; ?>>20</option>
                                    <option value="50" <?php echo $perPage == 50 ? 'selected' : ''; ?>>50</option>
                                    <option value="100" <?php echo $perPage == 100 ? 'selected' : ''; ?>>100</option>
                                </select>
                                <span class="text-xs text-gray-600">per page</span>
                            </div>
                        </div>
                        
                        <!-- Navigation Controls -->
                        <div class="flex items-center space-x-1">
                            <!-- First Page Button -->
                            <?php if ($page > 1): ?>
                                <a href="?tenant_id=<?php echo $tenantId; ?>&page=1&per_page=<?php echo $perPage; ?>" 
                                   class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500"
                                   title="First Page">
                                    <i class="bi bi-chevron-double-left"></i>
                                </a>
                            <?php else: ?>
                                <span class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                    <i class="bi bi-chevron-double-left"></i>
                                </span>
                            <?php endif; ?>
                            
                            <!-- Previous Button -->
                            <?php if ($page > 1): ?>
                                <a href="?tenant_id=<?php echo $tenantId; ?>&page=<?php echo $page - 1; ?>&per_page=<?php echo $perPage; ?>" 
                                   class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500"
                                   title="Previous Page">
                                    <i class="bi bi-chevron-left mr-1"></i>Prev
                                </a>
                            <?php else: ?>
                                <span class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                    <i class="bi bi-chevron-left mr-1"></i>Prev
                                </span>
                            <?php endif; ?>
                            
                            <!-- Page Numbers -->
                            <div class="flex items-center space-x-1">
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                
                                if ($startPage > 1): ?>
                                    <a href="?tenant_id=<?php echo $tenantId; ?>&page=1&per_page=<?php echo $perPage; ?>" 
                                       class="inline-flex items-center px-1.5 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">1</a>
                                    <?php if ($startPage > 2): ?>
                                        <span class="px-1 text-gray-500">...</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <?php if ($i == $page): ?>
                                        <span class="inline-flex items-center px-1.5 py-1 border border-primary-500 rounded-md text-xs font-medium text-white bg-primary-600">
                                            <?php echo $i; ?>
                                        </span>
                                    <?php else: ?>
                                        <a href="?tenant_id=<?php echo $tenantId; ?>&page=<?php echo $i; ?>&per_page=<?php echo $perPage; ?>" 
                                           class="inline-flex items-center px-1.5 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                            <?php echo $i; ?>
                                        </a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                
                                <?php if ($endPage < $totalPages): ?>
                                    <?php if ($endPage < $totalPages - 1): ?>
                                        <span class="px-1 text-gray-500">...</span>
                                    <?php endif; ?>
                                    <a href="?tenant_id=<?php echo $tenantId; ?>&page=<?php echo $totalPages; ?>&per_page=<?php echo $perPage; ?>" 
                                       class="inline-flex items-center px-1.5 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                        <?php echo $totalPages; ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Next Button -->
                            <?php if ($page < $totalPages): ?>
                                <a href="?tenant_id=<?php echo $tenantId; ?>&page=<?php echo $page + 1; ?>&per_page=<?php echo $perPage; ?>" 
                                   class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500"
                                   title="Next Page">
                                    Next<i class="bi bi-chevron-right ml-1"></i>
                                </a>
                            <?php else: ?>
                                <span class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                    Next<i class="bi bi-chevron-right ml-1"></i>
                                </span>
                            <?php endif; ?>
                            
                            <!-- Last Page Button -->
                            <?php if ($page < $totalPages): ?>
                                <a href="?tenant_id=<?php echo $tenantId; ?>&page=<?php echo $totalPages; ?>&per_page=<?php echo $perPage; ?>" 
                                   class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500"
                                   title="Last Page">
                                    <i class="bi bi-chevron-double-right"></i>
                                </a>
                            <?php else: ?>
                                <span class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                    <i class="bi bi-chevron-double-right"></i>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Page Jump -->
                    <div class="mt-2 flex items-center justify-center space-x-2">
                        <span class="text-xs text-gray-600">Go to page:</span>
                        <input type="number" id="pageJump" min="1" max="<?php echo $totalPages; ?>" value="<?php echo $page; ?>" 
                               class="w-16 text-xs border border-gray-300 rounded px-2 py-1 text-center focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                        <button onclick="jumpToPage()" 
                                class="inline-flex items-center px-2 py-1 text-xs font-medium text-white bg-primary-600 border border-transparent rounded hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                            Go
                        </button>
                    </div>
                </div>
                <?php endif; ?>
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
    padding: 0.25rem 0.5rem;
    position: relative;
    white-space: nowrap;
}

.table-modern tbody td {
    padding: 0.25rem 0.5rem;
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
        padding: 0.125rem 0.25rem;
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

<script>
// Pass PHP variables to JavaScript
const tenantId = <?php echo json_encode($tenantId); ?>;
const perPage = <?php echo json_encode($perPage); ?>;
const totalPages = <?php echo json_encode($totalPages); ?>;
const currentPage = <?php echo json_encode($page); ?>;

// Enhanced pagination functionality
function changePerPage(perPage) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', perPage);
    url.searchParams.set('page', '1'); // Reset to first page when changing items per page
    window.location.href = url.toString();
}

function jumpToPage() {
    const pageInput = document.getElementById('pageJump');
    const page = parseInt(pageInput.value);
    const maxPage = parseInt(pageInput.getAttribute('max'));
    
    if (page >= 1 && page <= maxPage) {
        const url = new URL(window.location);
        url.searchParams.set('page', page);
        window.location.href = url.toString();
    } else {
        alert(`Please enter a page number between 1 and ${maxPage}`);
        pageInput.focus();
    }
}

// Allow Enter key to trigger page jump
document.addEventListener('DOMContentLoaded', function() {
    const pageInput = document.getElementById('pageJump');
    if (pageInput) {
        pageInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                jumpToPage();
            }
        });
    }
});

// Keyboard navigation
document.addEventListener('keydown', function(e) {
    // Only handle keyboard navigation when not in input fields
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT') {
        return;
    }
    
    const currentPage = <?php echo $page; ?>;
    const totalPages = <?php echo $totalPages; ?>;
    const tenantId = <?php echo $tenantId; ?>;
    const perPage = <?php echo $perPage; ?>;
    
    if (e.key === 'ArrowLeft' && currentPage > 1) {
        // Previous page
        window.location.href = `?tenant_id=${tenantId}&page=${currentPage - 1}&per_page=${perPage}`;
    } else if (e.key === 'ArrowRight' && currentPage < totalPages) {
        // Next page
        window.location.href = `?tenant_id=${tenantId}&page=${currentPage + 1}&per_page=${perPage}`;
    } else if (e.key === 'Home' && currentPage > 1) {
        // First page
        window.location.href = `?tenant_id=${tenantId}&page=1&per_page=${perPage}`;
    } else if (e.key === 'End' && currentPage < totalPages) {
        // Last page
        window.location.href = `?tenant_id=${tenantId}&page=${totalPages}&per_page=${perPage}`;
    }
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
