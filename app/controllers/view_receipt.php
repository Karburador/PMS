<?php
/**
 * View Receipt - Professional Receipt Viewer
 * Modern admin page for viewing and printing acknowledgement receipts
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/receipt_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'View Receipt';

// Get receipt ID from URL
$receiptId = intval($_GET['receipt_id'] ?? 0);

if (empty($receiptId)) {
    header('Location: payments.php');
    exit;
}

// Get receipt details with enhanced information
$db = Database::getInstance();
$receipt = $db->fetch("
    SELECT r.*, p.paid_at as payment_date, p.method, p.reference_no, p.notes, p.or_number as payment_no,
           l.tenant_id, t.user_id, usr.name as tenant_name, usr.email as tenant_email, usr.phone as tenant_phone,
           u.unit_code, prop.name as property_name, prop.property_type, prop.address as property_address
    FROM receipts r
    JOIN payments p ON r.payment_id = p.id
    JOIN leases l ON r.lease_id = l.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users usr ON t.user_id = usr.id
    JOIN units u ON l.unit_id = u.id
    JOIN properties prop ON u.property_id = prop.id
    WHERE r.id = ?
", [$receiptId]);

if (!$receipt) {
    header('Location: payments.php');
    exit;
}

// Handle email sending
$emailMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_email'])) {
    $result = sendReceiptEmail($receiptId);
    if ($result['success']) {
        $emailMessage = '<div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6">
            <div class="flex items-center">
                <i class="bi bi-check-circle text-green-600 mr-2"></i>
                <span class="text-green-800 font-medium">Receipt sent successfully to ' . htmlspecialchars($receipt['tenant_email']) . '</span>
            </div>
        </div>';
    } else {
        $emailMessage = '<div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
            <div class="flex items-center">
                <i class="bi bi-exclamation-circle text-red-600 mr-2"></i>
                <span class="text-red-800 font-medium">Failed to send email: ' . htmlspecialchars($result['error']) . '</span>
            </div>
        </div>';
    }
}

// Generate HTML receipt
$htmlReceipt = generateReceiptHtml($receipt);

include __DIR__ . '/../views/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="flex">
        <?php include __DIR__ . '/../views/sidebar.php'; ?>
        
        <main class="flex-1 lg:ml-64">
            <!-- Header -->
            <div class="bg-white shadow-sm border-b border-gray-200">
                <div class="px-6 py-4">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <div class="p-2 bg-blue-100 rounded-lg">
                                <i class="bi bi-receipt text-blue-600 text-xl"></i>
                            </div>
                            <div>
                                <h1 class="text-2xl font-bold text-gray-900"><?php echo $pageTitle; ?></h1>
                                <p class="text-sm text-gray-600">Receipt #<?php echo htmlspecialchars($receipt['receipt_number']); ?></p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-3">
                            <a href="payments.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                                <i class="bi bi-arrow-left mr-2"></i>Back to Payments
                            </a>
                            <button onclick="window.print()" class="inline-flex items-center px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                                <i class="bi bi-printer mr-2"></i>Print Receipt
                            </button>
                            <?php if (!empty($receipt['tenant_email'])): ?>
                                <form method="POST" class="inline">
                                    <button type="submit" name="send_email" class="inline-flex items-center px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                        <i class="bi bi-envelope mr-2"></i>Email Receipt
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="p-6">
                <?php echo $emailMessage; ?>
                
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Receipt Preview -->
                    <div class="lg:col-span-2">
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-800">
                                <div class="flex items-center justify-between">
                                    <h3 class="text-lg font-semibold text-white">Receipt Preview</h3>
                                    <div class="flex items-center space-x-2">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                            <i class="bi bi-check-circle mr-1"></i>Paid
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div class="p-6">
                                <div class="receipt-preview bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                                    <?php echo $htmlReceipt; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Receipt Details Sidebar -->
                    <div class="space-y-6">
                        <!-- Receipt Information -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                                <h3 class="text-lg font-semibold text-gray-900">Receipt Information</h3>
                            </div>
                            <div class="p-6 space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Receipt Number</label>
                                    <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($receipt['receipt_number']); ?></p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Payment Number</label>
                                    <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($receipt['payment_no']); ?></p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Payment Date</label>
                                    <p class="text-sm font-semibold text-gray-900"><?php echo formatDate($receipt['payment_date']); ?></p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Payment Method</label>
                                    <div class="flex items-center">
                                        <?php 
                                        $methodRaw = (string)$receipt['method'];
                                        $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                        $methodColor = match($methodRaw) {
                                            'cash' => 'bg-green-100 text-green-800',
                                            'online' => 'bg-blue-100 text-blue-800',
                                            'check' => 'bg-purple-100 text-purple-800',
                                            default => 'bg-gray-100 text-gray-800'
                                        };
                                        ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $methodColor; ?>">
                                            <?php echo $methodLabel; ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <?php if ($receipt['reference_no']): ?>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-500 mb-1">Due Date</label>
                                        <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($receipt['reference_no']); ?></p>
                                    </div>
                                <?php endif; ?>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Total Amount</label>
                                    <p class="text-2xl font-bold text-green-600">₱<?php echo number_format($receipt['total_amount'], 2); ?></p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Generated</label>
                                    <p class="text-sm font-semibold text-gray-900"><?php echo formatDate($receipt['created_at']); ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Tenant Information -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                                <h3 class="text-lg font-semibold text-gray-900">Tenant Information</h3>
                            </div>
                            <div class="p-6 space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Name</label>
                                    <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($receipt['tenant_name']); ?></p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Email</label>
                                    <p class="text-sm text-gray-900"><?php echo htmlspecialchars($receipt['tenant_email']); ?></p>
                                </div>
                                
                                <?php if ($receipt['tenant_phone']): ?>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-500 mb-1">Phone</label>
                                        <p class="text-sm text-gray-900"><?php echo htmlspecialchars($receipt['tenant_phone']); ?></p>
                                    </div>
                                <?php endif; ?>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Property</label>
                                    <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($receipt['property_name']); ?></p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-500 mb-1">Unit</label>
                                    <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($receipt['unit_code']); ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Payment Breakdown -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                                <h3 class="text-lg font-semibold text-gray-900">Payment Breakdown</h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-3">
                                    <?php if ($receipt['rent_amount'] > 0): ?>
                                        <div class="flex justify-between items-center py-2">
                                            <span class="text-sm text-gray-600">Monthly Rent</span>
                                            <span class="text-sm font-semibold text-gray-900">₱<?php echo number_format($receipt['rent_amount'], 2); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($receipt['water_amount'] > 0): ?>
                                        <div class="flex justify-between items-center py-2">
                                            <span class="text-sm text-gray-600">Water Bill</span>
                                            <span class="text-sm font-semibold text-gray-900">₱<?php echo number_format($receipt['water_amount'], 2); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($receipt['penalty_amount'] > 0): ?>
                                        <div class="flex justify-between items-center py-2">
                                            <span class="text-sm text-gray-600">Overdue Penalty</span>
                                            <span class="text-sm font-semibold text-red-600">₱<?php echo number_format($receipt['penalty_amount'], 2); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($receipt['advance_amount'] > 0): ?>
                                        <div class="flex justify-between items-center py-2">
                                            <span class="text-sm text-gray-600">Advance Rent</span>
                                            <span class="text-sm font-semibold text-gray-900">₱<?php echo number_format($receipt['advance_amount'], 2); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($receipt['deposit_amount'] > 0): ?>
                                        <div class="flex justify-between items-center py-2">
                                            <span class="text-sm text-gray-600">Security Deposit</span>
                                            <span class="text-sm font-semibold text-gray-900">₱<?php echo number_format($receipt['deposit_amount'], 2); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="border-t border-gray-200 pt-3">
                                        <div class="flex justify-between items-center">
                                            <span class="text-base font-bold text-gray-900">Total</span>
                                            <span class="text-lg font-bold text-green-600">₱<?php echo number_format($receipt['total_amount'], 2); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<style>
/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }
    
    .receipt-preview {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
    }
    
    body {
        background: white !important;
    }
    
    .bg-gray-50 {
        background: white !important;
    }
}

/* Receipt preview styling */
.receipt-preview {
    max-width: 100%;
    font-family: 'Arial', sans-serif;
}

.receipt-preview .receipt-container {
    max-width: 100%;
    margin: 0;
    padding: 0;
}

.receipt-preview .print-button {
    display: none;
}
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>


