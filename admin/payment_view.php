<?php
/**
 * eLease - View Payment
 * Admin page for viewing detailed payment information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Payment Details';
$paymentId = intval($_GET['id'] ?? 0);

if (!$paymentId) {
    setFlashMessage('error', 'Invalid payment ID.');
    header('Location: payments.php');
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get payment details with invoice and tenant information
    $stmt = $db->prepare("
        SELECT p.*,
               i.invoice_no,
               i.invoice_type,
               i.total_due as invoice_total,
               i.status as invoice_status,
               i.issue_date,
               i.due_date,
               l.id as lease_id,
               l.rent_amount,
               t.id as tenant_id,
               u.name as tenant_name,
               u.email as tenant_email,
               u.phone as tenant_phone,
               unit.unit_code,
               unit.monthly_rent as unit_rent,
               r.receipt_number,
               (SELECT COALESCE(SUM(iiw.total),0) FROM invoice_items iiw WHERE iiw.invoice_id = i.id AND iiw.kind = 'water') AS water_total,
               (SELECT COALESCE(SUM(iip.total),0) FROM invoice_items iip WHERE iip.invoice_id = i.id AND iip.kind = 'penalty') AS penalty_total
        FROM payments p
        LEFT JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN receipts r ON p.id = r.payment_id
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users u ON t.user_id = u.id
        JOIN units unit ON l.unit_id = unit.id
        WHERE p.id = ?
    ");
    $stmt->execute([$paymentId]);
    $payment = $stmt->fetch();
    
    // Get invoice items if payment is associated with an invoice
    $invoiceItems = [];
    if ($payment['invoice_id']) {
        $stmt = $db->prepare("
            SELECT ii.*, ii.description, ii.qty, ii.unit_price, ii.total, ii.kind
            FROM invoice_items ii
            WHERE ii.invoice_id = ?
            ORDER BY ii.kind, ii.id
        ");
        $stmt->execute([$payment['invoice_id']]);
        $invoiceItems = $stmt->fetchAll();
    }
    
    if (!$payment) {
        setFlashMessage('error', 'Payment not found.');
        header('Location: payments.php');
        exit;
    }
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load payment data: ' . $e->getMessage());
    header('Location: payments.php');
    exit;
}

include __DIR__ . '/../views/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="flex">
        <?php include __DIR__ . '/../views/sidebar.php'; ?>
        
        <main class="flex-1 p-1">
            <!-- Header Section -->
            <div class="mb-1">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-base font-bold text-gray-900 flex items-center">
                            <i class="bi bi-credit-card text-primary-600 mr-1"></i>Payment Details
                        </h1>
                        <p class="text-gray-600 text-xs">#<?php echo $paymentId; ?></p>
                    </div>
                    <div class="flex items-center space-x-1">
                        <a href="payments.php" class="inline-flex items-center px-1.5 py-0.5 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-offset-1 focus:ring-primary-500 transition-colors">
                            <i class="bi bi-arrow-left mr-1"></i>Back
                        </a>
                        <?php if ($payment['invoice_id']): ?>
                        <a href="invoice_view.php?id=<?php echo $payment['invoice_id']; ?>" class="inline-flex items-center px-1.5 py-0.5 border border-transparent rounded text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-1 focus:ring-offset-1 focus:ring-primary-500 transition-colors">
                            <i class="bi bi-receipt mr-1"></i>Invoice
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <?php displayFlashMessage(); ?>
            
            <!-- Payment Summary -->
            <div class="mb-1">
                <!-- Payment Details -->
                <div>
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-2 py-1 border-b border-gray-200 bg-gray-50">
                            <h3 class="text-xs font-semibold text-gray-900 flex items-center">
                                <i class="bi bi-credit-card text-primary-600 mr-1"></i>Payment Summary
                            </h3>
                        </div>
                        <div class="p-2">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-1">
                                <div class="space-y-0.5">
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Payment ID</label>
                                        <p class="text-xs text-gray-900 font-semibold">#<?php echo $paymentId; ?></p>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Tenant</label>
                                        <p class="text-xs text-gray-900"><?php echo htmlspecialchars($payment['tenant_name']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Email</label>
                                        <p class="text-xs text-gray-900"><?php echo htmlspecialchars($payment['tenant_email']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Phone</label>
                                        <p class="text-xs text-gray-900"><?php echo htmlspecialchars($payment['tenant_phone']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Unit</label>
                                        <p class="text-xs text-gray-900"><?php echo htmlspecialchars($payment['unit_code']); ?></p>
                                    </div>
                                </div>
                                <div class="space-y-0.5">
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Amount</label>
                                        <p class="text-base font-bold text-green-600"><?php echo formatCurrency($payment['amount']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Payment Method</label>
                                        <p class="text-xs text-gray-900">
                                            <?php 
                                            $methodRaw = (string)$payment['method'];
                                            $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                            echo $methodLabel;
                                            ?>
                                        </p>
                                    </div>
                                    <?php if ($payment['method'] === 'check' && (!empty($payment['check_number']) || !empty($payment['bank_name']))): ?>
                                    <div class="bg-blue-50 border border-blue-200 rounded p-2">
                                        <h4 class="text-xs font-semibold text-blue-900 mb-1 flex items-center">
                                            <i class="bi bi-bank text-blue-600 mr-1"></i>Check Details
                                        </h4>
                                        <?php if (!empty($payment['check_number'])): ?>
                                        <div class="mb-1">
                                            <label class="text-xs font-medium text-blue-700">Check Number</label>
                                            <p class="text-xs font-semibold text-blue-900"><?php echo htmlspecialchars($payment['check_number']); ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($payment['bank_name'])): ?>
                                        <div>
                                            <label class="text-xs font-medium text-blue-700">Bank Name</label>
                                            <p class="text-xs font-semibold text-blue-900"><?php echo htmlspecialchars($payment['bank_name']); ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Payment Date</label>
                                        <p class="text-xs text-gray-900"><?php echo formatDateTime($payment['paid_at']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-xs font-medium text-gray-500">Recorded</label>
                                        <p class="text-xs text-gray-900"><?php echo formatDateTime($payment['created_at']); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Payment Breakdown -->
            <?php if ($payment['invoice_id'] && !empty($invoiceItems)): ?>
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden mb-1">
                <div class="px-3 py-2 border-b border-gray-200 bg-gray-50">
                    <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-list-ul text-primary-600 mr-1"></i>What This Payment Was For
                    </h3>
                </div>
                <div class="p-3">
                    <div class="bg-green-50 border border-green-200 rounded p-2 mb-3">
                        <div class="flex items-start">
                            <i class="bi bi-check-circle text-green-600 text-sm mr-2 mt-0.5"></i>
                            <div>
                                <h4 class="text-sm font-semibold text-green-900 mb-1">Payment Applied To:</h4>
                                <p class="text-sm text-green-800 mb-2">
                                    This payment of <span class="font-bold"><?php echo formatCurrency($payment['amount']); ?></span> 
                                    was made on <span class="font-bold"><?php echo formatDateTime($payment['paid_at']); ?></span> 
                                    using <span class="font-bold">
                                        <?php 
                                        $methodRaw = (string)$payment['method'];
                                        $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                        echo $methodLabel;
                                        ?>
                                    </span> 
                                    with OR Number <span class="font-bold"><?php echo htmlspecialchars($payment['or_number']); ?></span> 
                                    for the following items:
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Item</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($invoiceItems as $item): ?>
                                <tr>
                                    <td class="px-3 py-2 text-sm text-gray-900">
                                        <?php echo htmlspecialchars($item['description']); ?>
                                    </td>
                                    <td class="px-3 py-2 text-sm">
                                        <?php
                                        $typeColor = 'gray';
                                        switch(strtolower($item['kind'])) {
                                            case 'rent':
                                                $typeColor = 'blue';
                                                break;
                                            case 'water':
                                                $typeColor = 'cyan';
                                                break;
                                            case 'penalty':
                                                $typeColor = 'red';
                                                break;
                                            case 'maintenance':
                                                $typeColor = 'yellow';
                                                break;
                                            case 'cusa':
                                                $typeColor = 'orange';
                                                break;
                                            case 'parking':
                                                $typeColor = 'purple';
                                                break;
                                        }
                                        ?>
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-<?php echo $typeColor; ?>-100 text-<?php echo $typeColor; ?>-800">
                                            <?php echo ucfirst($item['kind']); ?>
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-sm font-semibold text-gray-900 text-right">
                                        <?php echo formatCurrency($item['total']); ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="bg-gray-50">
                                <tr>
                                    <td colspan="2" class="px-3 py-2 text-sm font-semibold text-gray-900 text-right">Invoice Total:</td>
                                    <td class="px-3 py-2 text-sm font-bold text-gray-900 text-right">
                                        <?php echo formatCurrency($payment['invoice_total']); ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="2" class="px-3 py-2 text-sm font-semibold text-green-600 text-right">Payment Amount:</td>
                                    <td class="px-3 py-2 text-sm font-bold text-green-600 text-right">
                                        <?php echo formatCurrency($payment['amount']); ?>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Payment Notes -->
            <?php if (!empty($payment['notes'])): ?>
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-3 py-2 border-b border-gray-200 bg-blue-50">
                    <h3 class="text-sm font-semibold text-blue-900 flex items-center">
                        <i class="bi bi-sticky text-blue-600 mr-1"></i>Payment Notes
                    </h3>
                </div>
                <div class="p-3">
                    <div class="bg-blue-50 border border-blue-200 rounded p-3">
                        <div class="flex items-start">
                            <i class="bi bi-chat-text text-blue-600 text-sm mr-2 mt-0.5"></i>
                            <div>
                                <h4 class="text-sm font-semibold text-blue-900 mb-1">Additional Information:</h4>
                                <div class="text-sm text-blue-800 whitespace-pre-wrap">
                                    <?php echo nl2br(htmlspecialchars($payment['notes'])); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Cancellation Information (if voided) -->
            <?php if ($payment['status'] === 'void' && !empty($payment['notes'])): ?>
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-3 py-2 border-b border-gray-200 bg-red-50">
                    <h3 class="text-sm font-semibold text-red-900 flex items-center">
                        <i class="bi bi-exclamation-triangle text-red-600 mr-1"></i>Cancellation Information
                    </h3>
                </div>
                <div class="p-3">
                    <div class="bg-red-50 border border-red-200 rounded p-2">
                        <div class="flex items-start">
                            <i class="bi bi-x-circle text-red-600 text-xs mr-1 mt-0.5"></i>
                            <div>
                                <h4 class="text-xs font-semibold text-red-900 mb-0.5">Payment Cancelled</h4>
                                <p class="text-xs text-red-800 mb-1">
                                    This payment has been voided and is no longer valid. The reason for cancellation is shown below:
                                </p>
                                <div class="bg-white border border-red-300 rounded p-1.5">
                                    <p class="text-xs text-gray-800 font-medium">Cancellation Reason:</p>
                                    <p class="text-xs text-gray-700 mt-0.5"><?php echo nl2br(htmlspecialchars($payment['notes'])); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>
</div>


<?php include __DIR__ . '/../views/footer.php'; ?>