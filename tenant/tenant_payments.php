<?php
/**
 * eLease - Tenant Payments
 * Tenant page for viewing invoices and uploading payment proof
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Make Payment';

// Handle payment proof submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_payment') {
    requireTenant();
    try {
        $db = Database::getInstance();
        $userId = (int)($_SESSION['user_id'] ?? 0);

        // Basic fields
        $invoiceId = (int)($_POST['invoice_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        $paymentMethod = trim((string)($_POST['payment_method'] ?? ''));
        $reference = trim((string)($_POST['reference_no'] ?? ''));

        if ($amount <= 0 || empty($paymentMethod)) {
            setFlashMessage('error', 'Amount and payment method are required.');
            redirect('tenant_payments.php');
        }

        // Resolve tenant + lease from current user
        $leaseRow = $db->fetch("
            SELECT l.id AS lease_id, t.id AS tenant_id
            FROM tenants t
            JOIN leases l ON l.tenant_id = t.id
            WHERE t.user_id = ? AND l.status = 'active'
            ORDER BY l.created_at DESC
            LIMIT 1
        ", [$userId]);

        if (!$leaseRow) {
            setFlashMessage('error', 'No active lease found. Please contact your property administrator to set up your lease agreement.');
            redirect('tenant_payments.php');
        }

        // Handle manual payments (no specific invoice)
        $inv = null;
        if ($invoiceId > 0) {
            // Verify invoice belongs to this lease and compute balance
            $inv = $db->fetch("
                SELECT i.id, i.invoice_no, i.lease_id, i.total_due, i.status,
                       GREATEST(i.total_due - COALESCE(paid.total_paid, 0), 0) AS balance
                FROM invoices i
                LEFT JOIN (
                    SELECT invoice_id, SUM(amount) AS total_paid
                    FROM payments
                    GROUP BY invoice_id
                ) paid ON paid.invoice_id = i.id
                WHERE i.id = ? AND i.lease_id = ?
                LIMIT 1
            ", [$invoiceId, (int)$leaseRow['lease_id']]);

            if (!$inv) {
                setFlashMessage('error', 'Invoice not found for your lease.');
                redirect('tenant_payments.php');
            }

            if (!in_array((string)$inv['status'], ['unpaid', 'partial'], true)) {
                setFlashMessage('error', 'Invoice is not payable.');
                redirect('tenant_payments.php');
            }

            $balance = (float)($inv['balance'] ?? 0);
            if ($amount > $balance + 0.0001) {
                setFlashMessage('error', 'Amount exceeds invoice balance.');
                redirect('tenant_payments.php');
            }
        } else {
            // Manual payment - create a dummy invoice record for tracking
            $inv = [
                'id' => 0,
                'invoice_no' => 'MANUAL-' . date('Ymd-His'),
                'lease_id' => (int)$leaseRow['lease_id']
            ];
        }

        // Required proof upload
        $proofFile = null;
        if (!isset($_FILES['proof_file']) || empty($_FILES['proof_file']['name'])) {
            setFlashMessage('error', 'Payment proof is required. Please upload a receipt, deposit slip, or screenshot.');
            redirect('tenant_payments.php');
        }

        $dir = rtrim(UPLOAD_PATH, '/\\') . DIRECTORY_SEPARATOR . 'payment_proofs';
        $upload = handleFileUpload($_FILES['proof_file'], $dir);
        if (!$upload['success']) {
            $msg = !empty($upload['errors']) ? implode('; ', (array)$upload['errors']) : 'Upload failed';
            setFlashMessage('error', 'Proof upload error: ' . $msg);
            redirect('tenant_payments.php');
        }
        $proofFile = $upload['filename'];

        // Validate payment method
        $validMethods = ['cash', 'online', 'check'];
        if (!in_array($paymentMethod, $validMethods)) {
            setFlashMessage('error', 'Invalid payment method selected.');
            redirect('tenant_payments.php');
        }
        
        // Get additional payment details
        $onlineMethod = '';
        $checkNumber = '';
        $bankInfo = '';
        
        if ($paymentMethod === 'online') {
            $onlineMethod = trim((string)($_POST['online_method'] ?? ''));
            if (empty($onlineMethod)) {
                setFlashMessage('error', 'Please specify the online payment method.');
                redirect('tenant_payments.php');
            }
        } elseif ($paymentMethod === 'check') {
            $checkNumber = trim((string)($_POST['check_number'] ?? ''));
            $bankInfo = trim((string)($_POST['bank_info'] ?? ''));
            if (empty($checkNumber)) {
                setFlashMessage('error', 'Check number is required for check payments.');
                redirect('tenant_payments.php');
            }
        }
        
        // Build notes for display
        $notes = "Method: " . ucfirst($paymentMethod);
        if ($paymentMethod === 'online' && $onlineMethod) {
            $notes .= " (" . ucfirst($onlineMethod) . ")";
        } elseif ($paymentMethod === 'check' && $checkNumber) {
            $notes .= " (Check #" . $checkNumber . ")";
            if ($bankInfo) {
                $notes .= " - " . $bankInfo;
            }
        }
        if (!empty($reference)) {
            $notes .= " | Reference: " . $reference;
        }

        // Insert submission
        $db->query("
            INSERT INTO payment_submissions (invoice_id, lease_id, submitted_by, method, online_method, check_number, bank_info, amount, reference_no, status, notes, proof_file, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
        ", [
            $invoiceId > 0 ? (int)$inv['id'] : null,
            (int)$leaseRow['lease_id'],
            $userId,
            $paymentMethod,
            $onlineMethod ?: null,
            $checkNumber ?: null,
            $bankInfo ?: null,
            $amount,
            $reference ?: null,
            $notes,
            $proofFile
        ]);

        // Notify admins
        try {
            $title = 'New Payment Submission';
            if ($invoiceId > 0) {
                $body = "A tenant submitted a payment proof for invoice {$inv['invoice_no']} amounting to " . formatCurrency($amount) . " via {$paymentMethod}.";
            } else {
                $body = "A tenant submitted a manual payment proof amounting to " . formatCurrency($amount) . " via {$paymentMethod}.";
            }
            notifyAudience('admin', $title, $body, true);
        } catch (Throwable $e) {
            // non-fatal
        }

        setFlashMessage('success', 'Payment proof submitted successfully! Our admin will verify and process your payment within 1-2 business days.');
        redirect('tenant_payments.php');
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to submit payment: ' . $e->getMessage());
        redirect('tenant_payments.php');
    }
}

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
    
    // Fallback: derive unit assignment from active lease if tenant record lacks unit
    if (empty($tenant['unit_id']) || empty($tenant['unit_code'])) {
        $leaseUnit = $db->fetch("
            SELECT l.unit_id, u.unit_code, u.monthly_rent
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            WHERE l.tenant_id = ? AND l.status = 'active'
            ORDER BY l.created_at DESC
            LIMIT 1
        ", [$tenant['id']]);
        if ($leaseUnit) {
            $tenant['unit_id'] = $tenant['unit_id'] ?: $leaseUnit['unit_id'];
            $tenant['unit_code'] = $tenant['unit_code'] ?? $leaseUnit['unit_code'];
            $tenant['monthly_rent'] = $tenant['monthly_rent'] ?? $leaseUnit['monthly_rent'];
        }
    }
    
    // Get active lease
    $lease = $db->fetch("
        SELECT * FROM leases 
        WHERE tenant_id = ? AND status = 'active'
        ORDER BY created_at DESC 
        LIMIT 1
    ", [$tenant['id']]);
    
    // Initialize arrays
    $openInvoices = [];
    $totalDue = 0;
    $noActiveLease = !$lease;
    
    if ($lease) {
        // Get open invoices (one row per invoice) with kinds and balances
        $openInvoices = $db->fetchAll("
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
            WHERE i.lease_id = ? AND i.status IN ('unpaid', 'partial')
            ORDER BY i.due_date ASC
        ", [$lease['id']]);
        
        // Calculate total due as sum of balances
        foreach ($openInvoices as $invoice) {
            $totalDue += (float)($invoice['balance'] ?? 0);
        }
        
        // Get recent payment submissions for this tenant
        $recentSubmissions = $db->fetchAll("
            SELECT 
                ps.*,
                i.invoice_no,
                i.total_due as invoice_total,
                CASE 
                    WHEN ps.status = 'pending' THEN 'Pending Review'
                    WHEN ps.status = 'approved' THEN 'Approved & Processed'
                    WHEN ps.status = 'rejected' THEN 'Rejected'
                    ELSE 'Unknown'
                END as status_text,
                CASE 
                    WHEN ps.status = 'pending' THEN 'bg-yellow-100 text-yellow-800'
                    WHEN ps.status = 'approved' THEN 'bg-green-100 text-green-800'
                    WHEN ps.status = 'rejected' THEN 'bg-red-100 text-red-800'
                    ELSE 'bg-gray-100 text-gray-800'
                END as status_class
            FROM payment_submissions ps
            LEFT JOIN invoices i ON ps.invoice_id = i.id
            WHERE ps.lease_id = ?
            ORDER BY ps.created_at DESC
            LIMIT 10
        ", [$lease['id']]);
    }
    
} catch (Exception $e) {
    error_log('Tenant payments error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading payment data.');
    $openInvoices = [];
    $recentSubmissions = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="container mx-auto px-4 py-4">
    <!-- Page Header -->
    <div class="mb-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-upload mr-2 text-blue-600 text-sm"></i>Submit Payment Proof
                </h1>
                <p class="mt-1 text-xs text-gray-600 flex items-center">
                    <i class="bi bi-house-door mr-1"></i>
                    Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
                </p>
            </div>
            <div class="mt-2 sm:mt-0">
                <button type="button" onclick="refreshPage()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-arrow-clockwise mr-1 text-xs"></i>
                    Refresh
                </button>
            </div>
        </div>
    </div>
    
    <?php displayFlashMessage(); ?>
    
    <!-- Payment Instructions -->
    <div class="mb-4">
        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-lg shadow-sm border border-blue-200 p-3">
            <div class="flex items-center mb-2">
                <i class="bi bi-info-circle text-blue-600 text-sm mr-2"></i>
                <h3 class="text-sm font-semibold text-gray-900">How to Submit Payment</h3>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <!-- Step 1 -->
                <div class="text-center">
                    <div class="bg-white rounded-lg p-2 shadow-sm border border-blue-100">
                        <div class="w-8 h-8 bg-blue-600 text-white rounded-full flex items-center justify-center mx-auto mb-2">
                            <span class="text-xs font-bold">1</span>
                        </div>
                        <h4 class="text-xs font-medium text-gray-900 mb-1">Make Payment</h4>
                        <p class="text-xs text-gray-600">Pay using any method: Bank transfer, GCash, PayMaya, or cash deposit</p>
                    </div>
                </div>
                
                <!-- Step 2 -->
                <div class="text-center">
                    <div class="bg-white rounded-lg p-2 shadow-sm border border-blue-100">
                        <div class="w-8 h-8 bg-blue-600 text-white rounded-full flex items-center justify-center mx-auto mb-2">
                            <span class="text-xs font-bold">2</span>
                        </div>
                        <h4 class="text-xs font-medium text-gray-900 mb-1">Take Photo/Screenshot</h4>
                        <p class="text-xs text-gray-600">Capture your receipt, deposit slip, or transaction confirmation</p>
                    </div>
                </div>
                
                <!-- Step 3 -->
                <div class="text-center">
                    <div class="bg-white rounded-lg p-2 shadow-sm border border-blue-100">
                        <div class="w-8 h-8 bg-blue-600 text-white rounded-full flex items-center justify-center mx-auto mb-2">
                            <span class="text-xs font-bold">3</span>
                        </div>
                        <h4 class="text-xs font-medium text-gray-900 mb-1">Upload Here</h4>
                        <p class="text-xs text-gray-600">Submit your proof below and we'll verify within 1-2 business days</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Methods Info -->
    <div class="mb-4">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
            <h3 class="text-sm font-semibold text-gray-900 mb-2 flex items-center">
                <i class="bi bi-credit-card mr-1 text-green-600 text-sm"></i>
                Accepted Payment Methods
            </h3>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-2">
                <!-- Bank Transfer -->
                <div class="border border-gray-200 rounded-lg p-2 text-center hover:shadow-md transition-shadow">
                    <i class="bi bi-bank text-lg text-blue-600 mb-1"></i>
                    <h4 class="text-xs font-medium text-gray-900">Bank Transfer</h4>
                    <p class="text-xs text-gray-600 mt-1">Online banking or over-the-counter</p>
                </div>
                
                <!-- GCash -->
                <div class="border border-gray-200 rounded-lg p-2 text-center hover:shadow-md transition-shadow">
                    <i class="bi bi-phone text-lg text-blue-600 mb-1"></i>
                    <h4 class="text-xs font-medium text-gray-900">GCash</h4>
                    <p class="text-xs text-gray-600 mt-1">Send Money or Pay Bills</p>
                </div>
                
                <!-- PayMaya -->
                <div class="border border-gray-200 rounded-lg p-2 text-center hover:shadow-md transition-shadow">
                    <i class="bi bi-wallet2 text-lg text-green-600 mb-1"></i>
                    <h4 class="text-xs font-medium text-gray-900">PayMaya</h4>
                    <p class="text-xs text-gray-600 mt-1">Send Money or Pay Bills</p>
                </div>
                
                <!-- Cash -->
                <div class="border border-gray-200 rounded-lg p-2 text-center hover:shadow-md transition-shadow">
                    <i class="bi bi-cash-coin text-lg text-green-600 mb-1"></i>
                    <h4 class="text-xs font-medium text-gray-900">Cash Deposit</h4>
                    <p class="text-xs text-gray-600 mt-1">Bank deposit or office payment</p>
                </div>
            </div>
        </div>
    </div>

    <!-- No Active Lease Warning -->
    <?php if ($noActiveLease): ?>
    <div class="mb-4">
        <div class="bg-red-50 border border-red-200 rounded-lg p-4 text-center">
            <i class="bi bi-exclamation-triangle text-3xl text-red-500 mb-2"></i>
            <h3 class="text-sm font-semibold text-red-900 mb-1">No Active Lease Found</h3>
            <p class="text-xs text-red-700 mb-2">
                You don't have an active lease agreement on file. This is required to access payment features.
            </p>
            <div class="bg-white border border-red-200 rounded-lg p-2 mb-2">
                <h4 class="text-xs font-medium text-red-900 mb-1">What you can do:</h4>
                <ul class="text-xs text-red-700 space-y-1 text-left">
                    <li>• Contact your property administrator or landlord</li>
                    <li>• Request them to create your lease agreement in the system</li>
                    <li>• Provide your account details: <strong><?php echo htmlspecialchars($tenant['tenant_name'] ?? 'N/A'); ?></strong></li>
                    <li>• Email: <strong><?php echo htmlspecialchars($tenant['email'] ?? 'N/A'); ?></strong></li>
                </ul>
            </div>
            <div class="flex flex-col sm:flex-row gap-2 justify-center">
                <a href="tenant_debug.php" class="inline-flex items-center px-3 py-1.5 border border-red-300 rounded-md shadow-sm text-xs font-medium text-red-700 bg-white hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                    <i class="bi bi-bug mr-1"></i>View Debug Info
                </a>
                <a href="tenant_dashboard.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-arrow-left mr-1"></i>Back to Dashboard
                </a>
            </div>
        </div>
    </div>
    <?php elseif (!empty($openInvoices)): ?>
    <!-- Outstanding Invoices -->
    <div class="mb-4">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="bg-gradient-to-r from-red-500 to-red-600 px-4 py-2">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                    <h3 class="text-sm font-semibold text-white flex items-center">
                        <i class="bi bi-exclamation-triangle mr-1 text-xs"></i>
                        Outstanding Invoices
                    </h3>
                    <div class="flex items-center">
                        <span class="bg-white bg-opacity-90 text-red-600 px-2 py-1 rounded text-xs font-bold shadow-sm">
                            Total Due: <?php echo formatCurrency($totalDue); ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Paid</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($openInvoices as $invoice): ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="flex items-center">
                                    <i class="bi bi-receipt text-gray-400 mr-1 text-xs"></i>
                                    <span class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($invoice['invoice_no']); ?></span>
                                </div>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                    <?php echo htmlspecialchars($invoice['kinds'] ?: 'General'); ?>
                                </span>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                <?php 
                                $dueDate = new DateTime($invoice['due_date']);
                                $isOverdue = $dueDate < new DateTime();
                                ?>
                                <span class="<?php echo $isOverdue ? 'text-red-600 font-medium' : 'text-gray-900'; ?>">
                                    <?php echo $dueDate->format('M j, Y'); ?>
                                </span>
                                <?php if ($isOverdue): ?>
                                    <span class="block text-xs text-red-500">Overdue</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                <?php echo formatCurrency($invoice['total_due']); ?>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                <?php echo formatCurrency($invoice['paid_amount']); ?>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                    <?php echo formatCurrency($invoice['balance']); ?>
                                </span>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-xs font-medium">
                                <?php if ($invoice['balance'] > 0): ?>
                                <button type="button" 
                                        onclick="openSubmitPaymentModal(this)"
                                        data-invoice-id="<?php echo $invoice['id']; ?>"
                                        data-invoice-no="<?php echo htmlspecialchars($invoice['invoice_no']); ?>"
                                        data-balance="<?php echo $invoice['balance']; ?>"
                                        class="inline-flex items-center px-2 py-1 border border-transparent text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                                    <i class="bi bi-upload mr-1"></i>
                                    Submit Proof
                                </button>
                                <?php else: ?>
                                <span class="text-green-600 text-xs font-medium">
                                    <i class="bi bi-check-circle mr-1"></i>Paid
                                </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="mb-4">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <div class="text-center mb-3">
                <i class="bi bi-check-circle text-3xl text-green-500 mb-2"></i>
                <h3 class="text-sm font-semibold text-gray-900 mb-1">All Caught Up!</h3>
                <p class="text-xs text-gray-600 mb-2">You have no outstanding invoices at this time.</p>
            </div>
            
            <!-- Manual Payment Submission -->
            <div class="border-t border-gray-200 pt-3">
                <h4 class="text-xs font-medium text-gray-900 mb-2 text-center">Need to Submit a Payment?</h4>
                <p class="text-xs text-gray-600 text-center mb-2">
                    If you made a payment for a future invoice, advance payment, or other charges, you can still submit your payment proof here.
                </p>
                <div class="text-center">
                    <button type="button" 
                            onclick="openManualPaymentModal()" 
                            class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                        <i class="bi bi-upload mr-1"></i>
                        Submit Payment Proof
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Debug Information (remove in production) -->
    <?php if (defined('DEBUG') && DEBUG): ?>
    <div class="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
        <h4 class="font-medium text-yellow-800 mb-2">Debug Information:</h4>
        <div class="text-xs text-yellow-700 space-y-1">
            <p><strong>Tenant ID:</strong> <?php echo $tenant['id'] ?? 'Not found'; ?></p>
            <p><strong>User ID:</strong> <?php echo $_SESSION['user_id'] ?? 'Not set'; ?></p>
            <p><strong>Unit Code:</strong> <?php echo $tenant['unit_code'] ?? 'Not assigned'; ?></p>
            <p><strong>Active Lease:</strong> <?php echo $lease ? 'Found (ID: ' . $lease['id'] . ')' : 'Not found'; ?></p>
            <p><strong>Open Invoices Count:</strong> <?php echo count($openInvoices); ?></p>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Recent Payment Submissions -->
<?php if ($lease && !empty($recentSubmissions)): ?>
<div class="bg-white shadow-sm rounded-lg overflow-hidden mb-4">
    <div class="bg-gradient-to-r from-blue-600 to-blue-700 px-4 py-2">
        <div class="flex items-center justify-between">
            <div class="flex items-center">
                <i class="bi bi-clock-history text-white text-sm mr-2"></i>
                <h2 class="text-sm font-bold text-white">Recent Payment Submissions</h2>
            </div>
            <span class="bg-blue-500 text-white px-2 py-1 rounded text-xs font-medium">
                Last 10 submissions
            </span>
        </div>
    </div>
    
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date Submitted</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">OR Number</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Proof</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($recentSubmissions as $submission): ?>
                <tr class="hover:bg-gray-50 transition-colors duration-200">
                    <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                        <div class="flex items-center">
                            <i class="bi bi-calendar3 text-gray-400 mr-1 text-xs"></i>
                            <?php echo date('M j, Y g:i A', strtotime($submission['created_at'])); ?>
                        </div>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                        <?php if ($submission['invoice_no']): ?>
                            <div class="flex items-center">
                                <i class="bi bi-receipt text-blue-500 mr-1 text-xs"></i>
                                <span class="font-medium"><?php echo htmlspecialchars($submission['invoice_no']); ?></span>
                            </div>
                        <?php else: ?>
                            <div class="flex items-center">
                                <i class="bi bi-cash text-green-500 mr-1 text-xs"></i>
                                <span class="text-gray-500 italic">Manual Payment</span>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap text-xs font-medium text-gray-900">
                        <?php echo formatCurrency($submission['amount']); ?>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                        <?php 
                        // Extract actual method from notes if available
                        $displayMethod = $submission['method'];
                        if (strpos($submission['notes'], 'Method: ') !== false) {
                            preg_match('/Method: ([^|]+)/', $submission['notes'], $matches);
                            if (!empty($matches[1])) {
                                $displayMethod = trim($matches[1]);
                            }
                        }
                        ?>
                        <div class="flex items-center">
                            <i class="bi bi-credit-card text-purple-500 mr-1 text-xs"></i>
                            <?php echo ucfirst(str_replace('_', ' ', $displayMethod)); ?>
                        </div>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                        <?php if ($submission['reference_no']): ?>
                            <span class="font-mono text-xs bg-gray-100 px-1 py-0.5 rounded">
                                <?php echo htmlspecialchars($submission['reference_no']); ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400 italic">No reference</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium <?php echo $submission['status_class']; ?>">
                            <?php if ($submission['status'] === 'pending'): ?>
                                <i class="bi bi-clock mr-1 text-xs"></i>
                            <?php elseif ($submission['status'] === 'approved'): ?>
                                <i class="bi bi-check-circle mr-1 text-xs"></i>
                            <?php elseif ($submission['status'] === 'rejected'): ?>
                                <i class="bi bi-x-circle mr-1 text-xs"></i>
                            <?php endif; ?>
                            <?php echo $submission['status_text']; ?>
                        </span>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap text-xs font-medium">
                        <?php if ($submission['proof_file']): ?>
                            <a href="view_file.php?type=payment_proof&file=<?php echo urlencode($submission['proof_file']); ?>" 
                               target="_blank"
                               class="inline-flex items-center px-2 py-1 border border-transparent text-xs font-medium rounded text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                <i class="bi bi-eye mr-1 text-xs"></i>
                                View
                            </a>
                        <?php else: ?>
                            <span class="text-gray-400 italic">No file</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Summary Footer -->
    <div class="bg-gray-50 px-6 py-4 border-t border-gray-200">
        <div class="flex items-center justify-between text-sm text-gray-600">
            <div class="flex items-center">
                <i class="bi bi-info-circle mr-2"></i>
                <span>Showing your most recent payment submissions</span>
            </div>
            <div class="flex items-center space-x-4">
                <?php 
                $pendingCount = 0;
                $approvedCount = 0;
                foreach ($recentSubmissions as $sub) {
                    if ($sub['status'] === 'pending') $pendingCount++;
                    if ($sub['status'] === 'approved') $approvedCount++;
                }
                ?>
                <?php if ($pendingCount > 0): ?>
                    <span class="flex items-center">
                        <span class="w-2 h-2 bg-yellow-400 rounded-full mr-1"></span>
                        <?php echo $pendingCount; ?> Pending
                    </span>
                <?php endif; ?>
                <?php if ($approvedCount > 0): ?>
                    <span class="flex items-center">
                        <span class="w-2 h-2 bg-green-400 rounded-full mr-1"></span>
                        <?php echo $approvedCount; ?> Approved
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Submit Payment Modal -->
<div id="submitPaymentModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-10 mx-auto p-4 border w-11/12 max-w-lg shadow-lg rounded-lg bg-white">
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="submit_payment">
            <?php echo getCsrfTokenField(); ?>

            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-2 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-upload mr-2 text-blue-600 text-sm"></i>
                    Submit Payment Proof for Invoice <span id="sp_invoice_no" class="text-blue-600">#</span>
                </h3>
                <button type="button" onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="bi bi-x-lg text-sm"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="py-2 space-y-2">
                <input type="hidden" id="sp_invoice_id" name="invoice_id" value="">
                
                <!-- Outstanding Balance Display -->
                <div class="p-2 bg-red-50 border border-red-200 rounded">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-red-800">Outstanding Balance:</span>
                        <span id="sp_invoice_balance" class="text-sm font-bold text-red-600">₱0.00</span>
                    </div>
                </div>

                <!-- Form Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <!-- Payment Method -->
                    <div>
                        <label for="sp_payment_method" class="block text-xs font-medium text-gray-700 mb-1">Payment Method *</label>
                        <select id="sp_payment_method" name="payment_method" required onchange="togglePaymentFields()" class="block w-full px-2 py-1.5 text-xs border border-gray-300 rounded focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select method...</option>
                            <option value="cash">Cash</option>
                            <option value="online">Online Payment</option>
                            <option value="check">Check</option>
                        </select>
                    </div>

                    <!-- Online Payment Method -->
                    <div id="sp_online_method_div" style="display: none;">
                        <label for="sp_online_method" class="block text-xs font-medium text-gray-700 mb-1">Online Payment Method *</label>
                        <select id="sp_online_method" name="online_method" class="block w-full px-2 py-1.5 text-xs border border-gray-300 rounded focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select online method...</option>
                            <option value="gcash">GCash</option>
                            <option value="maya">Maya</option>
                            <option value="bdo_online">BDO Online</option>
                            <option value="bpi_online">BPI Online</option>
                            <option value="metrobank_online">Metrobank Online</option>
                            <option value="others">Others</option>
                        </select>
                    </div>

                    <!-- Check Details -->
                    <div id="sp_check_details" style="display: none;">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <label for="sp_check_number" class="block text-xs font-medium text-gray-700 mb-1">Check Number *</label>
                                <input type="text" id="sp_check_number" name="check_number" class="block w-full px-2 py-1.5 text-xs border border-gray-300 rounded focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="Check #">
                            </div>
                            <div>
                                <label for="sp_bank_info" class="block text-xs font-medium text-gray-700 mb-1">Bank Info</label>
                                <input type="text" id="sp_bank_info" name="bank_info" class="block w-full px-2 py-1.5 text-xs border border-gray-300 rounded focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="Bank name">
                            </div>
                        </div>
                    </div>

                    <!-- Amount Paid -->
                    <div>
                        <label for="sp_amount" class="block text-xs font-medium text-gray-700 mb-1">Amount Paid *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                <span class="text-gray-500 text-xs">₱</span>
                            </div>
                            <input type="number" class="block w-full pl-5 pr-2 py-1.5 text-xs border border-gray-300 rounded focus:outline-none focus:ring-blue-500 focus:border-blue-500" id="sp_amount" name="amount" step="0.01" min="0.01" required>
                        </div>
                    </div>
                </div>

                <!-- Reference Number -->
                <div>
                    <label for="sp_reference_no" class="block text-xs font-medium text-gray-700 mb-1">Transaction Reference (optional)</label>
                    <input type="text" class="block w-full px-2 py-1.5 text-xs border border-gray-300 rounded focus:outline-none focus:ring-blue-500 focus:border-blue-500" id="sp_reference_no" name="reference_no" placeholder="Reference number or transaction ID">
                </div>

                <!-- Payment Proof Upload -->
                <div>
                    <label for="sp_proof_file" class="block text-xs font-medium text-gray-700 mb-1">Upload Payment Proof *</label>
                    <div class="relative">
                        <div class="flex justify-center px-3 py-3 border-2 border-gray-300 border-dashed rounded hover:border-blue-400 transition-colors cursor-pointer" onclick="document.getElementById('sp_proof_file').click()">
                            <div class="text-center">
                                <i class="bi bi-cloud-upload text-lg text-gray-400 mb-1"></i>
                                <div class="text-xs text-gray-600">
                                    <span class="font-medium text-blue-600 hover:text-blue-500" id="sp_file_label">Upload file</span>
                                    <span class="ml-1">or drag and drop</span>
                                </div>
                                <p class="text-xs text-gray-500 mt-1">PNG, JPG, PDF up to 10MB</p>
                            </div>
                        </div>
                        <input id="sp_proof_file" name="proof_file" type="file" class="hidden" accept="image/*,application/pdf" required>
                    </div>
                    <div class="mt-1 text-xs text-gray-600">
                        <strong>Required:</strong> Bank slip, GCash/PayMaya receipt, or cash payment receipt
                    </div>
                </div>

                <!-- Important Notice -->
                <div class="bg-blue-50 border border-blue-200 rounded p-2">
                    <div class="flex">
                        <i class="bi bi-info-circle text-blue-400 mr-2 flex-shrink-0 mt-0.5 text-xs"></i>
                        <div class="text-xs text-blue-800">
                            <p class="font-medium">Verification within 1-2 business days. Ensure proof shows amount and date clearly.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-gray-200">
                <button type="button" onclick="closeModal()" class="px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-blue-600 border border-transparent rounded hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-upload mr-1"></i>Submit Proof
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Manual Payment Modal (for when no outstanding invoices) -->
<div id="manualPaymentModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-11/12 max-w-2xl shadow-lg rounded-xl bg-white">
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="submit_payment">
            <input type="hidden" name="invoice_id" value="0">
            <?php echo getCsrfTokenField(); ?>

            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-4 border-b border-gray-200">
                <h3 class="text-xl font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-upload mr-2 text-blue-600"></i>
                    Submit Payment Proof
                </h3>
                <button type="button" onclick="closeManualModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                    <i class="bi bi-x-lg text-xl"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="py-6">
                <!-- Payment Method -->
                <div class="mb-4">
                    <label for="manual_payment_method" class="block text-sm font-medium text-gray-700 mb-2">Payment Method Used *</label>
                    <select id="manual_payment_method" name="payment_method" required onchange="toggleManualPaymentFields()" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Select payment method...</option>
                        <option value="cash">Cash</option>
                        <option value="online">Online Payment</option>
                        <option value="check">Check</option>
                    </select>
                </div>

                <!-- Online Payment Method -->
                <div id="manual_online_method_div" class="mb-4" style="display: none;">
                    <label for="manual_online_method" class="block text-sm font-medium text-gray-700 mb-2">Online Payment Method *</label>
                    <select id="manual_online_method" name="online_method" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Select online method...</option>
                        <option value="gcash">GCash</option>
                        <option value="maya">Maya</option>
                        <option value="bdo_online">BDO Online</option>
                        <option value="bpi_online">BPI Online</option>
                        <option value="metrobank_online">Metrobank Online</option>
                        <option value="others">Others</option>
                    </select>
                </div>

                <!-- Check Details -->
                <div id="manual_check_details" class="mb-4" style="display: none;">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="manual_check_number" class="block text-sm font-medium text-gray-700 mb-2">Check Number *</label>
                            <input type="text" id="manual_check_number" name="check_number" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="Check #">
                        </div>
                        <div>
                            <label for="manual_bank_info" class="block text-sm font-medium text-gray-700 mb-2">Bank Info</label>
                            <input type="text" id="manual_bank_info" name="bank_info" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="Bank name">
                        </div>
                    </div>
                </div>

                <!-- Amount Paid -->
                <div class="mb-4">
                    <label for="manual_amount" class="block text-sm font-medium text-gray-700 mb-2">Amount Paid *</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <span class="text-gray-500 sm:text-sm">₱</span>
                        </div>
                        <input type="number" class="block w-full pl-8 pr-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500" id="manual_amount" name="amount" step="0.01" min="0.01" required>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Enter the exact amount you paid.</p>
                </div>

                <!-- Reference Number -->
                <div class="mb-4">
                    <label for="manual_reference_no" class="block text-sm font-medium text-gray-700 mb-2">Transaction Reference (optional)</label>
                    <input type="text" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500" id="manual_reference_no" name="reference_no" placeholder="Enter reference number, transaction ID, or confirmation code">
                    <p class="mt-1 text-xs text-gray-500">Any reference number from your payment receipt or confirmation.</p>
                </div>

                <!-- Payment Proof Upload -->
                <div class="mb-6">
                    <label for="manual_proof_file" class="block text-sm font-medium text-gray-700 mb-2">Upload Payment Proof *</label>
                    <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 border-dashed rounded-md hover:border-blue-400 transition-colors">
                        <div class="space-y-1 text-center">
                            <i class="bi bi-cloud-upload text-4xl text-gray-400"></i>
                            <div class="flex text-sm text-gray-600">
                                <label for="manual_proof_file" class="relative cursor-pointer bg-white rounded-md font-medium text-blue-600 hover:text-blue-500 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-blue-500">
                                    <span>Upload a file</span>
                                    <input id="manual_proof_file" name="proof_file" type="file" class="sr-only" accept="image/*,application/pdf" required>
                                </label>
                                <p class="pl-1">or drag and drop</p>
                            </div>
                            <p class="text-xs text-gray-500">PNG, JPG, PDF up to 10MB</p>
                        </div>
                    </div>
                </div>

                <!-- Important Notice -->
                <div class="bg-blue-50 border border-blue-200 rounded-md p-4">
                    <div class="flex">
                        <i class="bi bi-info-circle text-blue-400 mr-2 mt-0.5"></i>
                        <div class="text-sm text-blue-800">
                            <p class="font-medium mb-1">Note:</p>
                            <p>This payment will be reviewed by admin and applied to your account accordingly. Please include any relevant details in the reference field.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="flex items-center justify-end space-x-3 pt-4 border-t border-gray-200">
                <button type="button" onclick="closeManualModal()" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-6 py-2 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-upload mr-2"></i>Submit Payment Proof
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Modal functions
function openModal() {
    document.getElementById('submitPaymentModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('submitPaymentModal').classList.add('hidden');
}

// Manual payment modal functions
function openManualPaymentModal() {
    document.getElementById('manualPaymentModal').classList.remove('hidden');
}

function closeManualModal() {
    document.getElementById('manualPaymentModal').classList.add('hidden');
}

// Close modal when clicking outside
document.addEventListener('click', function(e) {
    const modal = document.getElementById('submitPaymentModal');
    const manualModal = document.getElementById('manualPaymentModal');
    
    if (e.target === modal) {
        closeModal();
    }
    if (e.target === manualModal) {
        closeManualModal();
    }
});

function formatPeso(n) {
    const v = parseFloat(n || 0);
    return '₱' + v.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

// Toggle payment method fields
function togglePaymentFields() {
    const method = document.getElementById('sp_payment_method').value;
    const onlineDiv = document.getElementById('sp_online_method_div');
    const checkDiv = document.getElementById('sp_check_details');
    const onlineSelect = document.getElementById('sp_online_method');
    const checkNumber = document.getElementById('sp_check_number');
    
    // Hide all additional fields
    onlineDiv.style.display = 'none';
    checkDiv.style.display = 'none';
    
    // Clear required attributes
    onlineSelect.removeAttribute('required');
    checkNumber.removeAttribute('required');
    
    // Show relevant fields based on method
    if (method === 'online') {
        onlineDiv.style.display = 'block';
        onlineSelect.setAttribute('required', 'required');
    } else if (method === 'check') {
        checkDiv.style.display = 'block';
        checkNumber.setAttribute('required', 'required');
    }
}

function toggleManualPaymentFields() {
    const method = document.getElementById('manual_payment_method').value;
    const onlineDiv = document.getElementById('manual_online_method_div');
    const checkDiv = document.getElementById('manual_check_details');
    const onlineSelect = document.getElementById('manual_online_method');
    const checkNumber = document.getElementById('manual_check_number');
    
    // Hide all additional fields
    onlineDiv.style.display = 'none';
    checkDiv.style.display = 'none';
    
    // Clear required attributes
    onlineSelect.removeAttribute('required');
    checkNumber.removeAttribute('required');
    
    // Show relevant fields based on method
    if (method === 'online') {
        onlineDiv.style.display = 'block';
        onlineSelect.setAttribute('required', 'required');
    } else if (method === 'check') {
        checkDiv.style.display = 'block';
        checkNumber.setAttribute('required', 'required');
    }
}

function openSubmitPaymentModal(btn) {
    const invId = parseInt(btn.getAttribute('data-invoice-id') || '0', 10);
    const invNo = btn.getAttribute('data-invoice-no') || '';
    const balance = parseFloat(btn.getAttribute('data-balance') || '0') || 0;

    document.getElementById('sp_invoice_id').value = invId;
    document.getElementById('sp_invoice_no').textContent = invNo;
    document.getElementById('sp_invoice_balance').textContent = formatPeso(balance);

    const amt = document.getElementById('sp_amount');
    amt.value = balance.toFixed(2);
    amt.max = balance.toFixed(2);
    amt.min = (balance > 0 ? '0.01' : '0.00');

    // Reset form
    document.getElementById('sp_payment_method').value = '';
    document.getElementById('sp_online_method').value = '';
    document.getElementById('sp_check_number').value = '';
    document.getElementById('sp_bank_info').value = '';
    document.getElementById('sp_reference_no').value = '';
    document.getElementById('sp_proof_file').value = '';
    
    // Hide additional fields
    togglePaymentFields();

    // Wire up change handler for amount validation
    amt.oninput = function() {
        let val = parseFloat(amt.value || '0') || 0;
        const max = parseFloat(amt.max || '0') || 0;
        if (val > max) {
            amt.setCustomValidity(`Amount cannot exceed ${formatPeso(max)}`);
        } else if (val <= 0) {
            amt.setCustomValidity('Amount must be greater than 0');
        } else {
            amt.setCustomValidity('');
        }
    };

    // Open the modal
    openModal();
}

// Refresh page function
function refreshPage() {
    location.reload();
}

// File upload preview and drag & drop functionality
document.addEventListener('DOMContentLoaded', function() {
    const fileInput = document.getElementById('sp_proof_file');
    const fileLabel = document.getElementById('sp_file_label');
    const uploadArea = fileInput.parentElement.querySelector('.cursor-pointer');
    
    if (fileInput && fileLabel && uploadArea) {
        // File input change handler
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const fileSize = (file.size / 1024 / 1024).toFixed(2); // MB
                if (fileSize > 10) {
                    alert('File size must be less than 10MB');
                    e.target.value = '';
                    fileLabel.textContent = 'Upload file';
                    return;
                }
                
                // Update the label to show selected file
                fileLabel.textContent = file.name;
                uploadArea.classList.add('border-blue-400', 'bg-blue-50');
            }
        });
        
        // Drag and drop functionality
        uploadArea.addEventListener('dragover', function(e) {
            e.preventDefault();
            uploadArea.classList.add('border-blue-400', 'bg-blue-50');
        });
        
        uploadArea.addEventListener('dragleave', function(e) {
            e.preventDefault();
            uploadArea.classList.remove('border-blue-400', 'bg-blue-50');
        });
        
        uploadArea.addEventListener('drop', function(e) {
            e.preventDefault();
            uploadArea.classList.remove('border-blue-400', 'bg-blue-50');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                const file = files[0];
                const fileSize = (file.size / 1024 / 1024).toFixed(2); // MB
                
                if (fileSize > 10) {
                    alert('File size must be less than 10MB');
                    return;
                }
                
                // Check file type
                const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
                if (!allowedTypes.includes(file.type)) {
                    alert('Please upload only PNG, JPG, or PDF files');
                    return;
                }
                
                // Set the file
                fileInput.files = files;
                fileLabel.textContent = file.name;
            }
        });
    }
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>