<?php
/**
 * eLease - Tenant Invoices
 * Tenant page for viewing invoices
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'My Invoices';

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
    $invoices = [];
    $totalDue = 0;
    
    if ($lease) {
        // Get invoices summary (one row per invoice) with paid/balance and aggregated kinds
        $invoices = $db->fetchAll("
            SELECT
                i.*,
                COALESCE(paid.total_paid, 0) AS paid_amount,
                GREATEST(i.total_due - COALESCE(paid.total_paid, 0), 0) AS balance,
                (SELECT GROUP_CONCAT(DISTINCT ii.kind ORDER BY ii.kind SEPARATOR ', ')
                   FROM invoice_items ii
                  WHERE ii.invoice_id = i.id) AS kinds
            FROM invoices i
            LEFT JOIN (
                SELECT invoice_id, SUM(amount) AS total_paid
                FROM payments
                GROUP BY invoice_id
            ) paid ON paid.invoice_id = i.id
            WHERE i.lease_id = ?
            ORDER BY i.due_date DESC, i.created_at DESC
        ", [$lease['id']]);

        // Calculate total due (sum of balances for unpaid/partial invoices)
        foreach ($invoices as $invoice) {
            if (in_array($invoice['status'], ['unpaid','partial'])) {
                $totalDue += (float)($invoice['balance'] ?? 0);
            }
        }
    }
    
} catch (Exception $e) {
    error_log('Tenant invoices error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading invoices data.');
    $invoices = [];
}

include __DIR__ . '/../views/header.php';
?>

<div class="container mx-auto px-6 py-8">
<!-- Dashboard Header -->
<div class="mb-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                <i class="bi bi-receipt mr-2 text-blue-600"></i>My Invoices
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

<!-- Invoices Summary -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
    <!-- Total Invoices -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Total Invoices</p>
                <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo count($invoices); ?></p>
            </div>
            <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-receipt text-blue-600 text-lg"></i>
            </div>
        </div>
    </div>

    <!-- Total Due -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600">Total Due</p>
                <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo formatCurrency($totalDue); ?></p>
            </div>
            <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-wallet2 text-yellow-600 text-lg"></i>
            </div>
        </div>
    </div>
</div>
            
<?php if ($totalDue > 0): ?>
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
<?php else: ?>
<!-- All Paid Message -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 text-center">
        <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <i class="bi bi-check-circle text-green-600 text-2xl"></i>
        </div>
        <h5 class="text-lg font-semibold text-gray-900 mb-2">All Caught Up!</h5>
        <p class="text-gray-600">You have no outstanding invoices. Great job staying current with your payments!</p>
    </div>
</div>
<?php endif; ?>
            
<!-- Invoices List -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                <i class="bi bi-list mr-2 text-blue-600"></i>All Invoices
            </h6>
        </div>
        <div class="p-4">
            <?php if (!empty($invoices)): ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200" id="invoicesTable">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice #</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Issue Date</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($invoices as $invoice): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <strong class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['invoice_no']); ?></strong>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <?php
                                            // Check for new invoice_type first, then fall back to kinds
                                            $invoiceType = $invoice['invoice_type'] ?? '';
                                            $kinds = array_filter(array_map('trim', explode(',', (string)($invoice['kinds'] ?? ''))));
                                            
                                            if (!empty($invoiceType)) {
                                                // Use new invoice_type system
                                                $color = 'gray';
                                                $label = $invoiceType;
                                                
                                                switch ($invoiceType) {
                                                    case 'rent':
                                                        $color = 'blue';
                                                        $label = 'Rent';
                                                        break;
                                                    case 'water':
                                                        $color = 'cyan';
                                                        $label = 'Water';
                                                        break;
                                                    case 'advance':
                                                        $color = 'green';
                                                        $label = 'Advance';
                                                        break;
                                                    case 'deposit':
                                                        $color = 'yellow';
                                                        $label = 'Deposit';
                                                        break;
                                                    case 'cusa':
                                                        $color = 'orange';
                                                        $label = 'CUSA (Common Use Service Area)';
                                                        break;
                                                    case 'parking':
                                                        $color = 'purple';
                                                        $label = 'Parking';
                                                        break;
                                                    case 'maintenance':
                                                        $color = 'gray';
                                                        $label = 'Maintenance';
                                                        break;
                                                    case 'penalty':
                                                        $color = 'red';
                                                        $label = 'Penalty';
                                                        break;
                                                    default:
                                                        $color = 'gray';
                                                        $label = ucfirst($invoiceType);
                                                }
                                                
                                                echo '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-' . $color . '-100 text-' . $color . '-800">' . htmlspecialchars($label) . '</span>';
                                            } elseif (!empty($kinds)) {
                                                // Fall back to old kinds system
                                                foreach ($kinds as $k) {
                                                    $color = 'gray'; // default
                                                    switch($k) {
                                                        case 'rent':
                                                            $color = 'blue';
                                                            break;
                                                        case 'water':
                                                            $color = 'cyan';
                                                            break;
                                                        case 'advance':
                                                            $color = 'green';
                                                            break;
                                                        case 'deposit':
                                                            $color = 'yellow';
                                                            break;
                                                        case 'maintenance':
                                                            $color = 'gray';
                                                            break;
                                                        case 'penalty':
                                                            $color = 'red';
                                                            break;
                                                    }
                                                    echo '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-' . $color . '-100 text-' . $color . '-800 mr-1">' . htmlspecialchars(ucfirst($k)) . '</span>';
                                                }
                                            } else {
                                                echo '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">—</span>';
                                            }
                                        ?>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500">—</td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?php echo formatDate($invoice['issue_date']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <?php 
                                        $dueDate = $invoice['due_date'];
                                        $isOverdue = isOverdue($dueDate);
                                        $dueClass = $isOverdue ? 'text-red-600' : 'text-gray-900';
                                        ?>
                                        <span class="text-sm <?php echo $dueClass; ?>">
                                            <?php echo formatDate($dueDate); ?>
                                            <?php if ($isOverdue): ?>
                                                <i class="bi bi-exclamation-triangle ml-1"></i>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-gray-900"><?php echo formatCurrency($invoice['total_due']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap"><?php echo getStatusBadge($invoice['status']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <a href="tenant_invoice_view.php?id=<?php echo $invoice['id']; ?>" class="inline-flex items-center px-2 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" title="View Details">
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
                    <i class="bi bi-receipt text-gray-400 text-4xl"></i>
                    <h5 class="mt-3 text-sm font-medium text-gray-900">No Invoices Found</h5>
                    <p class="text-sm text-gray-500">You don't have any invoices yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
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

</div> <!-- Close container -->

<?php include __DIR__ . '/../views/footer.php'; ?>