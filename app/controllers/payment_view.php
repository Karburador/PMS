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
        
        <main class="flex-1 p-6">
            <!-- Header Section -->
            <div class="mb-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                            <i class="bi bi-credit-card text-primary-600 mr-3"></i>Payment Details
                        </h1>
                        <p class="text-gray-600 text-sm mt-1">View detailed information for payment #<?php echo $paymentId; ?></p>
                    </div>
                    <div class="flex items-center space-x-3">
                        <a href="payments.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                            <i class="bi bi-arrow-left mr-2"></i>Back to Payments
                        </a>
                        <?php if ($payment['invoice_id']): ?>
                        <a href="invoice_view.php?id=<?php echo $payment['invoice_id']; ?>" class="inline-flex items-center px-4 py-2 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                            <i class="bi bi-receipt mr-2"></i>View Invoice
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <?php displayFlashMessage(); ?>
            
            <!-- Payment Summary -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <!-- Payment Details -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                            <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                                <i class="bi bi-credit-card text-primary-600 mr-2"></i>Payment Summary
                            </h3>
                        </div>
                        <div class="p-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="space-y-4">
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Payment ID</label>
                                        <p class="text-sm text-gray-900 font-semibold">#<?php echo $paymentId; ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Tenant</label>
                                        <p class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['tenant_name']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Email</label>
                                        <p class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['tenant_email']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Phone</label>
                                        <p class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['tenant_phone']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Unit</label>
                                        <p class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['unit_code']); ?></p>
                                    </div>
                                </div>
                                <div class="space-y-4">
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Amount</label>
                                        <p class="text-2xl font-bold text-green-600"><?php echo formatCurrency($payment['amount']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Payment Method</label>
                                        <p class="text-sm text-gray-900">
                                            <?php 
                                            $methodRaw = (string)$payment['method'];
                                            $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                            echo $methodLabel;
                                            ?>
                                        </p>
                                    </div>
                                    <?php if ($payment['method'] === 'check' && (!empty($payment['check_number']) || !empty($payment['bank_name']))): ?>
                                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                                        <h4 class="text-sm font-semibold text-blue-900 mb-2 flex items-center">
                                            <i class="bi bi-bank text-blue-600 mr-2"></i>Check Details
                                        </h4>
                                        <?php if (!empty($payment['check_number'])): ?>
                                        <div class="mb-2">
                                            <label class="text-xs font-medium text-blue-700">Check Number</label>
                                            <p class="text-sm font-semibold text-blue-900"><?php echo htmlspecialchars($payment['check_number']); ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($payment['bank_name'])): ?>
                                        <div>
                                            <label class="text-xs font-medium text-blue-700">Bank Name</label>
                                            <p class="text-sm font-semibold text-blue-900"><?php echo htmlspecialchars($payment['bank_name']); ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($payment['gcash_reference'] ?? '')): ?>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Online Reference</label>
                                        <p class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['gcash_reference']); ?></p>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Due Date Number</label>
                                        <p class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['reference_no']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Receipt</label>
                                        <div class="mt-1">
                                            <?php if (!empty($payment['receipt_number'] ?? '')): ?>
                                                <a class="inline-flex items-center px-3 py-2 border border-green-300 rounded-lg text-sm font-medium text-green-700 bg-green-50 hover:bg-green-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors"
                                                   href="../uploads/receipts/<?php echo rawurlencode($payment['receipt_number']); ?>.html"
                                                   target="_blank">
                                                    <i class="bi bi-printer mr-2"></i>AR <?php echo htmlspecialchars($payment['receipt_number']); ?>
                                                </a>
                                            <?php else: ?>
                                                <form method="POST" action="payments.php" class="inline">
                                                    <?php echo getCsrfTokenField(); ?>
                                                    <input type="hidden" name="action" value="generate_receipt">
                                                    <input type="hidden" name="payment_id" value="<?php echo (int)$paymentId; ?>">
                                                    <button type="submit" class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                                                        <i class="bi bi-printer mr-2"></i>Generate
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Payment Date</label>
                                        <p class="text-sm text-gray-900"><?php echo formatDateTime($payment['paid_at']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Recorded</label>
                                        <p class="text-sm text-gray-900"><?php echo formatDateTime($payment['created_at']); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Invoice Information -->
                <div>
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                            <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                                <i class="bi bi-receipt text-primary-600 mr-2"></i>Invoice Information
                            </h3>
                        </div>
                        <div class="p-6">
                            <?php if ($payment['invoice_id']): ?>
                                <div class="space-y-4">
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Invoice Number</label>
                                        <p class="text-sm text-gray-900 font-semibold"><?php echo htmlspecialchars($payment['invoice_no']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Invoice Total</label>
                                        <p class="text-sm text-gray-900"><?php echo formatCurrency($payment['invoice_total']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Issue Date</label>
                                        <p class="text-sm text-gray-900"><?php echo formatDate($payment['issue_date']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Due Date</label>
                                        <p class="text-sm text-gray-900"><?php echo formatDate($payment['due_date']); ?></p>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Status</label>
                                        <div class="mt-1"><?php echo getStatusBadge($payment['invoice_status']); ?></div>
                                    </div>
                                    <?php if (!empty($payment['water_total']) && (float)$payment['water_total'] > 0): ?>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Water</label>
                                        <p class="text-sm text-gray-900"><?php echo formatCurrency((float)$payment['water_total']); ?></p>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($payment['penalty_total']) && (float)$payment['penalty_total'] > 0): ?>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Penalty</label>
                                        <p class="text-sm text-gray-900"><?php echo formatCurrency((float)$payment['penalty_total']); ?></p>
                                    </div>
                                    <?php endif; ?>
                                    <?php
                                        $overdueDays = 0;
                                        if (!empty($payment['due_date']) && isOverdue($payment['due_date']) && $payment['invoice_status'] !== 'paid') {
                                            $overdueDays = abs(getDaysUntilDue($payment['due_date']));
                                        }
                                        if ($overdueDays > 0):
                                    ?>
                                    <div>
                                        <label class="text-sm font-medium text-gray-500">Days Overdue</label>
                                        <p class="text-sm text-red-600 font-semibold"><?php echo $overdueDays; ?> days</p>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-sm">This payment is not associated with a specific invoice.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Payment Context -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-info-circle text-primary-600 mr-2"></i>Payment Context
                    </h3>
                </div>
                <div class="p-6">
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
                        <div class="flex items-start">
                            <i class="bi bi-info-circle text-blue-600 text-lg mr-3 mt-0.5"></i>
                            <div>
                                <h4 class="text-sm font-semibold text-blue-900 mb-1">Payment Information</h4>
                                <p class="text-sm text-blue-800">
                                    This payment of <span class="font-semibold"><?php echo formatCurrency($payment['amount']); ?></span> 
                                    was recorded on <span class="font-semibold"><?php echo formatDateTime($payment['paid_at']); ?></span> using 
                                    <span class="font-semibold"><?php 
                                    $methodRaw = (string)$payment['method'];
                                    $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                    echo $methodLabel;
                                    ?></span>.
                                    <?php if ($payment['invoice_id']): ?>
                                        It was applied to invoice <span class="font-semibold">#<?php echo htmlspecialchars($payment['invoice_no']); ?></span>.
                                    <?php else: ?>
                                        It was recorded as a general payment for lease <span class="font-semibold">#<?php echo $payment['lease_id']; ?></span>.
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div>
                        <h4 class="text-lg font-semibold text-gray-900 mb-4 flex items-center">
                            <i class="bi bi-clock-history text-primary-600 mr-2"></i>Payment History for this Lease
                        </h4>
                        <?php
                        // Get all payments for this lease
                        $stmt = $db->prepare("
                            SELECT p.*, i.invoice_no, p.check_number, p.bank_name
                            FROM payments p
                            LEFT JOIN invoices i ON p.invoice_id = i.id
                            WHERE p.lease_id = ?
                            ORDER BY p.paid_at DESC
                            LIMIT 10
                        ");
                        $stmt->execute([$payment['lease_id']]);
                        $leasePayments = $stmt->fetchAll();
                        ?>
                        
                        <?php if (!empty($leasePayments)): ?>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($leasePayments as $leasePayment): ?>
                                            <tr class="hover:bg-gray-50">
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                                    <?php echo formatDate($leasePayment['paid_at']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                                                    <?php echo formatCurrency($leasePayment['amount']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                                    <?php 
                                                    $methodRaw = (string)$leasePayment['method'];
                                                    $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                                    echo $methodLabel;
                                                    ?>
                                                    <?php if ($leasePayment['method'] === 'check' && (!empty($leasePayment['check_number']) || !empty($leasePayment['bank_name']))): ?>
                                                        <div class="text-xs text-gray-500 mt-1">
                                                            <?php if (!empty($leasePayment['check_number'])): ?>
                                                                Check #<?php echo htmlspecialchars($leasePayment['check_number']); ?>
                                                            <?php endif; ?>
                                                            <?php if (!empty($leasePayment['bank_name'])): ?>
                                                                (<?php echo htmlspecialchars($leasePayment['bank_name']); ?>)
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                                    <?php echo htmlspecialchars($leasePayment['invoice_no'] ?? 'N/A'); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                    <?php echo htmlspecialchars($leasePayment['reference_no']); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-8">
                                <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="bi bi-clock-history text-xl text-gray-400"></i>
                                </div>
                                <p class="text-gray-500 text-sm">No other payments found for this lease.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>


<?php include __DIR__ . '/../views/footer.php'; ?>