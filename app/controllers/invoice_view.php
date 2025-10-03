<?php
/**
 * eLease - View Invoice
 * Admin page for viewing detailed invoice information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Invoice Details';
$invoiceId = intval($_GET['id'] ?? 0);

if (!$invoiceId) {
    setFlashMessage('error', 'Invalid invoice ID.');
    header('Location: invoices.php');
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get invoice details with tenant and unit information
    $stmt = $db->prepare("
        SELECT i.*,
               l.id as lease_id,
               l.rent_amount,
               l.payment_anniversary_day,
               t.id as tenant_id,
               u.name as tenant_name,
               u.email as tenant_email,
               u.phone as tenant_phone,
               unit.unit_code,
               unit.monthly_rent as unit_rent
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users u ON t.user_id = u.id
        JOIN units unit ON l.unit_id = unit.id
        WHERE i.id = ?
    ");
    $stmt->execute([$invoiceId]);
    $invoice = $stmt->fetch();
    
    if (!$invoice) {
        setFlashMessage('error', 'Invoice not found.');
        header('Location: invoices.php');
        exit;
    }
    
    // Get invoice items
    $stmt = $db->prepare("
        SELECT * FROM invoice_items
        WHERE invoice_id = ?
        ORDER BY id ASC
    ");
    $stmt->execute([$invoiceId]);
    $invoiceItems = $stmt->fetchAll();
    
    // Get payments for this invoice
    $stmt = $db->prepare("
        SELECT * FROM payments
        WHERE invoice_id = ?
        ORDER BY paid_at DESC
    ");
    $stmt->execute([$invoiceId]);
    $payments = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load invoice data: ' . $e->getMessage());
    header('Location: invoices.php');
    exit;
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <div class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-6 py-4">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                        <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-receipt text-primary-600"></i>
                        </div>
                        Invoice Details
                    </h1>
                    <p class="text-sm text-gray-600 mt-1">View detailed information for invoice #<?php echo htmlspecialchars($invoice['invoice_no']); ?></p>
                </div>
                <div class="flex items-center space-x-3">
                    <a href="invoices.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-arrow-left mr-2"></i>
                        Back to Invoices
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-6 py-4">
            <?php displayFlashMessage(); ?>
        </div>
            
        <!-- Main Content -->
        <div class="px-6 pb-6">
            <!-- Invoice Summary -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <!-- Invoice Details -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-6 py-4 bg-white border-b border-gray-200">
                            <div class="flex items-center">
                                <div class="w-6 h-6 bg-blue-100 rounded flex items-center justify-center mr-2">
                                    <i class="bi bi-receipt text-blue-600"></i>
                                </div>
                                <h3 class="text-lg font-semibold text-gray-900">Invoice Summary</h3>
                            </div>
                        </div>
                        <div class="p-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="space-y-3">
                                    <div class="flex items-center">
                                        <i class="bi bi-hash text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Invoice #:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['invoice_no']); ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="bi bi-person text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Tenant:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['tenant_name']); ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="bi bi-envelope text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Email:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['tenant_email']); ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="bi bi-telephone text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Phone:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['tenant_phone']); ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="bi bi-building text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Unit:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($invoice['unit_code']); ?></span>
                                    </div>
                                </div>
                                <div class="space-y-3">
                                    <div class="flex items-center">
                                        <i class="bi bi-circle-fill text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Status:</span>
                                        <span class="ml-2"><?php echo getStatusBadge($invoice['status']); ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="bi bi-calendar-event text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Issue Date:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900"><?php echo formatDate($invoice['issue_date']); ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="bi bi-calendar-check text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Due Date:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900"><?php echo formatDate($invoice['due_date']); ?></span>
                                    </div>
                                    <?php if (isOverdue($invoice['due_date']) && $invoice['status'] !== 'paid'): ?>
                                        <div class="flex items-center">
                                            <i class="bi bi-exclamation-triangle text-red-400 mr-2"></i>
                                            <span class="text-sm font-medium text-gray-500">Days Overdue:</span>
                                            <span class="ml-2 text-sm font-semibold text-red-600"><?php echo abs(getDaysUntilDue($invoice['due_date'])); ?> days</span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="flex items-center">
                                        <i class="bi bi-credit-card text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Total Due:</span>
                                        <span class="ml-2 text-sm font-bold text-gray-900"><?php echo formatCurrency($invoice['total_due']); ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="bi bi-calendar-day text-gray-400 mr-2"></i>
                                        <span class="text-sm font-medium text-gray-500">Payment Day:</span>
                                        <span class="ml-2 text-sm font-semibold text-gray-900">
                                            <?php
                                            if (!is_null($invoice['payment_anniversary_day'])) {
                                                echo $invoice['payment_anniversary_day'] . date('S', mktime(0, 0, 0, 1, $invoice['payment_anniversary_day'], 2000)) . ' of each month';
                                            } else {
                                                echo 'Not set (will be set on first payment)';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Payment Summary -->
                <div>
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-6 py-4 bg-white border-b border-gray-200">
                            <div class="flex items-center">
                                <div class="w-6 h-6 bg-green-100 rounded flex items-center justify-center mr-2">
                                    <i class="bi bi-credit-card text-green-600"></i>
                                </div>
                                <h3 class="text-lg font-semibold text-gray-900">Payment Summary</h3>
                            </div>
                        </div>
                        <div class="p-6">
                            <?php
                            $totalPaid = 0;
                            foreach ($payments as $payment) {
                                $totalPaid += $payment['amount'];
                            }
                            $balance = $invoice['total_due'] - $totalPaid;
                            ?>
                            <div class="space-y-4">
                                <div class="flex justify-between items-center">
                                    <span class="text-sm font-medium text-gray-500">Total Paid:</span>
                                    <span class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($totalPaid); ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-sm font-medium text-gray-500">Balance:</span>
                                    <span class="text-sm font-semibold <?php echo $balance > 0 ? 'text-red-600' : 'text-green-600'; ?>"><?php echo formatCurrency($balance); ?></span>
                                </div>
                                <div class="border-t border-gray-200 pt-4">
                                    <?php if ($totalPaid > 0): ?>
                                        <div class="flex items-center text-green-600">
                                            <i class="bi bi-check-circle mr-2"></i>
                                            <span class="text-sm font-medium">Payments received</span>
                                        </div>
                                    <?php else: ?>
                                        <div class="flex items-center text-yellow-600">
                                            <i class="bi bi-exclamation-circle mr-2"></i>
                                            <span class="text-sm font-medium">No payments received</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Invoice Items -->
            <div class="mb-6">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 bg-white border-b border-gray-200">
                        <div class="flex items-center">
                            <div class="w-6 h-6 bg-purple-100 rounded flex items-center justify-center mr-2">
                                <i class="bi bi-list-ul text-purple-600"></i>
                            </div>
                            <h3 class="text-lg font-semibold text-gray-900">Invoice Items</h3>
                        </div>
                    </div>
                    <div class="p-6">
                        <?php if (!empty($invoiceItems)): ?>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit Price</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($invoiceItems as $item): ?>
                                            <tr class="hover:bg-gray-50 transition-colors duration-200">
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <?php
                                                    $typeColors = [
                                                        'rent' => 'blue',
                                                        'water' => 'cyan', 
                                                        'cusa' => 'orange',
                                                        'parking' => 'violet',
                                                        'advance' => 'green',
                                                        'deposit' => 'yellow'
                                                    ];
                                                    $typeIcons = [
                                                        'rent' => 'house',
                                                        'water' => 'droplet',
                                                        'cusa' => 'building',
                                                        'parking' => 'car-front',
                                                        'advance' => 'calendar-check',
                                                        'deposit' => 'shield-check'
                                                    ];
                                                    $color = $typeColors[$item['kind']] ?? 'gray';
                                                    $icon = $typeIcons[$item['kind']] ?? 'tag';
                                                    ?>
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-800">
                                                        <i class="bi bi-<?php echo $icon; ?> mr-1"></i>
                                                        <?php echo ucfirst($item['kind']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-4 py-3 text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($item['description']); ?></td>
                                                <td class="px-4 py-3 text-sm text-gray-500"><?php echo formatCurrency($item['unit_price']); ?></td>
                                                <td class="px-4 py-3 text-sm font-semibold text-gray-900"><?php echo formatCurrency($item['total']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr class="bg-gray-50">
                                            <td colspan="3" class="px-4 py-3 text-right text-sm font-semibold text-gray-900">Total Due:</td>
                                            <td class="px-4 py-3 text-sm font-bold text-gray-900"><?php echo formatCurrency($invoice['total_due']); ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-8">
                                <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                    <i class="bi bi-list-ul text-2xl text-gray-400"></i>
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-1">No Invoice Items</h3>
                                <p class="text-sm text-gray-500">No items found for this invoice.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Payment History -->
            <div class="mb-6">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 bg-white border-b border-gray-200">
                        <div class="flex items-center">
                            <div class="w-6 h-6 bg-orange-100 rounded flex items-center justify-center mr-2">
                                <i class="bi bi-clock-history text-orange-600"></i>
                            </div>
                            <h3 class="text-lg font-semibold text-gray-900">Payment History</h3>
                        </div>
                    </div>
                    <div class="p-6">
                        <?php if (!empty($payments)): ?>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($payments as $payment): ?>
                                            <tr class="hover:bg-gray-50 transition-colors duration-200">
                                                <td class="px-4 py-3 whitespace-nowrap text-sm font-semibold text-gray-900"><?php echo formatDate($payment['paid_at']); ?></td>
                                                <td class="px-4 py-3 whitespace-nowrap text-sm font-semibold text-gray-900"><?php echo formatCurrency($payment['amount']); ?></td>
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <?php 
                                                    $methodRaw = (string)$payment['method'];
                                                    $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                                    $methodColor = ($methodRaw === 'online') ? 'blue' : 'green';
                                                    ?>
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-<?php echo $methodColor; ?>-100 text-<?php echo $methodColor; ?>-800">
                                                        <i class="bi bi-<?php echo $methodRaw === 'online' ? 'phone' : 'cash'; ?> mr-1"></i>
                                                        <?php echo $methodLabel; ?>
                                                    </span>
                                                </td>
                                                <td class="px-4 py-3 text-sm text-gray-500">
                                                    <?php if (!empty($payment['reference_no'])): ?>
                                                        <div class="font-semibold text-gray-900"><?php echo htmlspecialchars((string)$payment['reference_no']); ?></div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($payment['gcash_reference'])): ?>
                                                        <div class="text-xs text-gray-500 mt-1">
                                                            <i class="bi bi-phone mr-1"></i>Online: <?php echo htmlspecialchars($payment['gcash_reference']); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-8">
                                <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                    <i class="bi bi-clock-history text-2xl text-gray-400"></i>
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-1">No Payment History</h3>
                                <p class="text-sm text-gray-500">No payments recorded for this invoice.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>


<?php include __DIR__ . '/../views/footer.php'; ?>
