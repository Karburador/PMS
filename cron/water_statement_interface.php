<?php
/**
 * Water Billing Statement Interface
 * Simple interface to generate water billing statements
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Water Billing Statements';

// Check if invoice ID is provided
if (isset($_GET['invoice_id'])) {
    $invoiceId = (int)$_GET['invoice_id'];
    
    // Include the water billing statement generator
    require_once __DIR__ . '/water_billing_statement.php';
    
    // Generate and display the statement
    echo generateWaterBillingStatement($invoiceId);
    exit;
}

// Get all water invoices for the interface
$db = Database::getInstance();
$invoices = $db->fetchAll("
    SELECT 
        i.id,
        i.invoice_no,
        i.invoice_type,
        i.total_due,
        i.issue_date,
        i.due_date,
        i.status,
        l.id as lease_id,
        u.unit_code,
        p.name as property_name,
        p.address,
        t.id as tenant_id,
        us.name as tenant_name
    FROM invoices i
    JOIN leases l ON i.lease_id = l.id
    JOIN units u ON l.unit_id = u.id
    JOIN properties p ON u.property_id = p.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users us ON t.user_id = us.id
    WHERE i.invoice_type = 'water'
    ORDER BY i.issue_date DESC
");

include __DIR__ . '/../views/header.php';
include __DIR__ . '/../views/sidebar.php';
?>

<div class="flex-1 p-2 bg-gray-50 min-h-screen">
    <div class="max-w-7xl mx-auto">
        <!-- Header Section -->
        <div class="mb-3">
            <div class="flex items-center justify-between">
                <div class="flex items-center">
                    <a href="javascript:history.back()" class="mr-3 inline-flex items-center px-2 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <svg class="h-3 w-3 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        Back
                    </a>
                    <div>
                        <h1 class="text-xl font-bold text-gray-900">Water Billing Statements</h1>
                        <p class="text-xs text-gray-600">Generate professional water billing statements</p>
                    </div>
                </div>
                <div class="flex items-center space-x-2">
                    <div class="bg-blue-50 rounded-lg px-3 py-2 border border-blue-200">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <svg class="h-5 w-5 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <div class="ml-2">
                                <p class="text-xs font-medium text-blue-800">Total Invoices</p>
                                <p class="text-lg font-bold text-blue-600"><?php echo count($invoices); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Water Invoices Card -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <!-- Card Header -->
            <div class="px-3 py-2 border-b border-gray-200 bg-gradient-to-r from-blue-50 to-indigo-50">
                <div class="flex items-center justify-between">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-4 w-4 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                            </svg>
                        </div>
                        <div class="ml-2">
                            <h2 class="text-sm font-semibold text-gray-900">Water Invoices</h2>
                            <p class="text-xs text-gray-600">Click "Generate Statement" to create billing statements</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Table Container -->
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Invoice</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Tenant</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Unit</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Property</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Issue</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Due</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Amount</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Status</th>
                            <th class="px-2 py-1 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Action</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($invoices)): ?>
                            <tr>
                                <td colspan="9" class="px-3 py-6 text-center">
                                    <div class="flex flex-col items-center">
                                        <svg class="h-8 w-8 text-gray-400 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                        <h3 class="text-sm font-medium text-gray-900 mb-1">No water invoices found</h3>
                                        <p class="text-xs text-gray-500">Water invoices will appear here once they are generated.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($invoices as $invoice): ?>
                                <tr class="hover:bg-gray-50 transition-colors duration-150">
                                    <td class="px-2 py-2 text-xs font-medium text-gray-900">
                                        <div class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($invoice['invoice_no']); ?></div>
                                    </td>
                                    <td class="px-2 py-2 text-xs text-gray-900">
                                        <div class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($invoice['tenant_name']); ?></div>
                                    </td>
                                    <td class="px-2 py-2 text-xs text-gray-900">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                            <?php echo htmlspecialchars($invoice['unit_code']); ?>
                                        </span>
                                    </td>
                                    <td class="px-2 py-2 text-xs text-gray-900">
                                        <div class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($invoice['property_name']); ?></div>
                                    </td>
                                    <td class="px-2 py-2 text-xs text-gray-900">
                                        <div class="text-xs text-gray-900"><?php echo date('M d', strtotime($invoice['issue_date'])); ?></div>
                                    </td>
                                    <td class="px-2 py-2 text-xs text-gray-900">
                                        <div class="text-xs text-gray-900"><?php echo date('M d', strtotime($invoice['due_date'])); ?></div>
                                    </td>
                                    <td class="px-2 py-2 text-xs text-gray-900">
                                        <div class="text-xs font-semibold text-gray-900">₱<?php echo number_format($invoice['total_due'], 0); ?></div>
                                    </td>
                                    <td class="px-2 py-2 text-xs">
                                        <?php
                                        $statusClass = '';
                                        $statusText = '';
                                        switch ($invoice['status']) {
                                            case 'paid':
                                                $statusClass = 'bg-green-100 text-green-800';
                                                $statusText = 'Paid';
                                                break;
                                            case 'overdue':
                                                $statusClass = 'bg-red-100 text-red-800';
                                                $statusText = 'Overdue';
                                                break;
                                            default:
                                                $statusClass = 'bg-yellow-100 text-yellow-800';
                                                $statusText = 'Pending';
                                                break;
                                        }
                                        ?>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium <?php echo $statusClass; ?>">
                                            <?php echo $statusText; ?>
                                        </span>
                                    </td>
                                    <td class="px-2 py-2 text-xs">
                                        <a href="?invoice_id=<?php echo $invoice['id']; ?>" 
                                           target="_blank"
                                           class="inline-flex items-center px-2 py-1 border border-transparent text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-500">
                                            Generate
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
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>