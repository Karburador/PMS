<?php
/**
 * eLease - Payment Submissions Management
 * Admin page to review, approve, or reject tenant-submitted payment proofs
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Payment Submissions';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getInstance();
        
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'approve':
    $submissionId = intval($_POST['id'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    if ($submissionId <= 0) {
        setFlashMessage('error', 'Invalid submission ID.');
                        break;
                    }
                    
                    // Get submission details
                    $submission = $db->fetch("
            SELECT ps.*,
                               i.invoice_no, i.total_due, i.status as invoice_status, i.lease_id,
                   l.id as lease_id,
                   t.user_id as tenant_user_id,
                               us.name as tenant_name, us.email as tenant_email,
                   u.unit_code
            FROM payment_submissions ps
            JOIN invoices i ON ps.invoice_id = i.id
            JOIN leases l ON ps.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
                        JOIN users us ON t.user_id = us.id
            JOIN units u ON l.unit_id = u.id
                        WHERE ps.id = ? AND ps.status = 'pending'
        ", [$submissionId]);

                    if (!$submission) {
                        setFlashMessage('error', 'Submission not found or already processed.');
                        break;
                    }
                    
                    $db->beginTransaction();
                    
                    // Create payment record
                    $paymentMethod = $submission['method'] ?? 'cash';
                    if ($paymentMethod === 'online' && !empty($submission['online_method'])) {
                        $paymentMethod = $submission['online_method'];
                    } elseif ($paymentMethod === 'check' && !empty($submission['check_number'])) {
                        $paymentMethod = 'check';
                    }
                    
                    $paymentData = [
                        'invoice_id' => $submission['invoice_id'],
                        'lease_id' => $submission['lease_id'],
                        'amount' => $submission['amount'],
                        'method' => $paymentMethod,
                        'payment_method' => $paymentMethod,
                        'reference_no' => $submission['reference_no'] ?? '',
                        'gcash_reference' => $submission['reference_no'] ?? '',
                        'paid_at' => date('Y-m-d H:i:s'),
                        'created_at' => date('Y-m-d H:i:s')
                    ];
                    
                    $stmt = $db->prepare("
                INSERT INTO payments (invoice_id, lease_id, amount, method, payment_method, reference_no, gcash_reference, paid_at, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute(array_values($paymentData));
                    $paymentId = $db->getConnection()->lastInsertId();
                    
                    // Create ledger entry
            createLedgerEntry(
                        $submission['lease_id'],
                'credit', 
                'payment', 
                        'Payment received - ' . ($submission['reference_no'] ?? 'SUB-' . $submissionId),
                        $submission['amount'],
                        $submission['invoice_id'],
                'invoice', 
                date('Y-m-d')
            );
            
                    // Update invoice status
                    $totalPaid = $db->fetch("SELECT SUM(amount) as total FROM payments WHERE invoice_id = ?", [$submission['invoice_id']])['total'] ?? 0;
                    $invoiceTotal = $submission['total_due'];

            $newStatus = 'unpaid';
                    if ($totalPaid >= $invoiceTotal) {
                $newStatus = 'paid';
            } elseif ($totalPaid > 0) {
                $newStatus = 'partial';
            }
                    
                    $db->query("UPDATE invoices SET status = ?, balance_due = ? WHERE id = ?", [
                        $newStatus,
                        max(0, $invoiceTotal - $totalPaid),
                        $submission['invoice_id']
                    ]);
                    
                    // Update submission status
            $db->query("
                UPDATE payment_submissions
                        SET status = 'approved', notes = ?, verified_by = ?, verified_at = NOW(), updated_at = NOW()
                WHERE id = ?
                    ", [$notes, $_SESSION['user_id'], $submissionId]);
                    
                    // Generate receipt
                    generateAcknowledgementReceipt($paymentId);

            // Notify tenant
                    if (function_exists('notifyUser')) {
                        notifyUser(
                            $submission['tenant_user_id'],
                            'Payment Approved',
                            "Your payment for invoice {$submission['invoice_no']} has been approved and processed.",
                            true
                        );
                    }
                    
                    $db->commit();
                    setFlashMessage('success', 'Payment submission approved and processed successfully.');
                    break;
                    
                case 'reject':
                    $submissionId = intval($_POST['id'] ?? 0);
                    $notes = trim($_POST['notes'] ?? '');
                    
                    if ($submissionId <= 0) {
                        setFlashMessage('error', 'Invalid submission ID.');
                        break;
                    }
                    
                    // Get submission details for notification
                    $submission = $db->fetch("
                        SELECT ps.*, i.invoice_no, t.user_id as tenant_user_id
                        FROM payment_submissions ps
                        JOIN invoices i ON ps.invoice_id = i.id
                        JOIN leases l ON ps.lease_id = l.id
                        JOIN tenants t ON l.tenant_id = t.id
                        WHERE ps.id = ? AND ps.status = 'pending'
                    ", [$submissionId]);
                    
                    if (!$submission) {
                        setFlashMessage('error', 'Submission not found or already processed.');
                        break;
                    }
                    
                    // Update submission status
            $db->query("
                UPDATE payment_submissions
                        SET status = 'rejected', notes = ?, verified_by = ?, verified_at = NOW(), updated_at = NOW()
                WHERE id = ?
                    ", [$notes, $_SESSION['user_id'], $submissionId]);

            // Notify tenant
                    if (function_exists('notifyUser')) {
                        $message = "Your payment submission for invoice {$submission['invoice_no']} has been rejected.";
                        if ($notes) {
                            $message .= " Reason: " . $notes;
                        }
                        notifyUser($submission['tenant_user_id'], 'Payment Rejected', $message, true);
                    }
                    
                    setFlashMessage('success', 'Payment submission rejected.');
                    break;
                    
                case 'bulk_approve':
                    $ids = array_filter(array_map('intval', explode(',', $_POST['ids'] ?? '')));
                    if (empty($ids)) {
                        setFlashMessage('error', 'No submissions selected.');
                        break;
                    }
                    
                    $processed = 0;
                    $errors = [];
                    
                    foreach ($ids as $id) {
                        try {
                            // Get full submission details (same as single approve)
                            $submission = $db->fetch("
                                SELECT ps.*,
                                       i.invoice_no, i.total_due, i.status as invoice_status, i.lease_id,
                                       l.id as lease_id,
                                       t.user_id as tenant_user_id,
                                       us.name as tenant_name, us.email as tenant_email,
                                       u.unit_code
                                FROM payment_submissions ps
                                JOIN invoices i ON ps.invoice_id = i.id
                                JOIN leases l ON ps.lease_id = l.id
                                JOIN tenants t ON l.tenant_id = t.id
                                JOIN users us ON t.user_id = us.id
                                JOIN units u ON l.unit_id = u.id
                                WHERE ps.id = ? AND ps.status = 'pending'
                            ", [$id]);
                            
                            if ($submission) {
                                $db->beginTransaction();
                                
                                // Create payment record (same as single approve)
                                $paymentMethod = $submission['method'] ?? 'cash';
                                if ($paymentMethod === 'online' && !empty($submission['online_method'])) {
                                    $paymentMethod = $submission['online_method'];
                                } elseif ($paymentMethod === 'check' && !empty($submission['check_number'])) {
                                    $paymentMethod = 'check';
                                }
                                
                                $paymentData = [
                                    'invoice_id' => $submission['invoice_id'],
                                    'lease_id' => $submission['lease_id'],
                                    'amount' => $submission['amount'],
                                    'method' => $paymentMethod,
                                    'payment_method' => $paymentMethod,
                                    'reference_no' => $submission['reference_no'] ?? '',
                                    'gcash_reference' => $submission['reference_no'] ?? '',
                                    'paid_at' => date('Y-m-d H:i:s'),
                                    'created_at' => date('Y-m-d H:i:s')
                                ];
                                
                                $stmt = $db->prepare("
                                    INSERT INTO payments (invoice_id, lease_id, amount, method, payment_method, reference_no, gcash_reference, paid_at, created_at)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->execute(array_values($paymentData));
                                $paymentId = $db->getConnection()->lastInsertId();
                                
                                // Create ledger entry
                                createLedgerEntry(
                                    $submission['lease_id'],
                                    'credit', 
                                    'payment', 
                                    'Payment received - ' . ($submission['reference_no'] ?? 'SUB-' . $id),
                                    $submission['amount'],
                                    $submission['invoice_id'],
                                    'invoice', 
                                    date('Y-m-d')
                                );
                                
                                // Update invoice status
                                $totalPaid = $db->fetch("SELECT SUM(amount) as total FROM payments WHERE invoice_id = ?", [$submission['invoice_id']])['total'] ?? 0;
                                $invoiceTotal = $submission['total_due'];

                                $newStatus = 'unpaid';
                                if ($totalPaid >= $invoiceTotal) {
                                    $newStatus = 'paid';
                                } elseif ($totalPaid > 0) {
                                    $newStatus = 'partial';
                                }
                                
                                $db->query("UPDATE invoices SET status = ?, balance_due = ? WHERE id = ?", [
                                    $newStatus,
                                    max(0, $invoiceTotal - $totalPaid),
                                    $submission['invoice_id']
                                ]);
                                
                                // Update submission status
                                $db->query("
                                    UPDATE payment_submissions
                                    SET status = 'approved', notes = ?, verified_by = ?, verified_at = NOW(), updated_at = NOW()
                                    WHERE id = ?
                                ", ['Bulk approved', $_SESSION['user_id'], $id]);
                                
                                // Generate receipt
                                generateAcknowledgementReceipt($paymentId);

                                // Notify tenant
                                if (function_exists('notifyUser')) {
                                    notifyUser(
                                        $submission['tenant_user_id'],
                                        'Payment Approved',
                                        "Your payment for invoice {$submission['invoice_no']} has been approved and processed.",
                                        true
                                    );
                                }
                                
                                $db->commit();
                                $processed++;
                            }
                        } catch (Exception $e) {
                            if ($db->inTransaction()) {
                                $db->rollback();
                            }
                            $errors[] = "Failed to process submission ID {$id}: " . $e->getMessage();
                        }
                    }
                    
                    if ($processed > 0) {
                        setFlashMessage('success', "Successfully approved and processed {$processed} payment submission(s). Payments created, invoices updated, and tenants notified.");
                    }
                    if (!empty($errors)) {
                        setFlashMessage('error', implode('<br>', $errors));
                    }
                    break;
            }
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        setFlashMessage('error', 'Error processing request: ' . $e->getMessage());
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Get filter parameters
$status = $_GET['status'] ?? 'pending';
$search = $_GET['search'] ?? '';
$method = $_GET['method'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

try {
    $db = Database::getInstance();

    // Build query
    $whereConditions = [];
    $params = [];

    if ($status && $status !== 'all') {
        $whereConditions[] = "ps.status = ?";
        $params[] = $status;
    }
    
    if ($search) {
        $whereConditions[] = "(us.name LIKE ? OR u.unit_code LIKE ? OR i.invoice_no LIKE ? OR ps.reference_no LIKE ?)";
        $searchTerm = "%{$search}%";
        $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    }
    
    if ($method) {
        $whereConditions[] = "ps.method = ?";
        $params[] = $method;
    }
    
    if ($dateFrom) {
        $whereConditions[] = "DATE(ps.created_at) >= ?";
        $params[] = $dateFrom;
    }
    
    if ($dateTo) {
        $whereConditions[] = "DATE(ps.created_at) <= ?";
        $params[] = $dateTo;
    }
    
    $whereClause = empty($whereConditions) ? '' : 'WHERE ' . implode(' AND ', $whereConditions);
    
    // Get total count
    $countSql = "
        SELECT COUNT(*) as total
        FROM payment_submissions ps
        JOIN invoices i ON ps.invoice_id = i.id
        JOIN leases l ON ps.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        JOIN units u ON l.unit_id = u.id
        {$whereClause}
    ";
    $totalCount = $db->fetch($countSql, $params)['total'] ?? 0;
    $totalPages = max(1, ceil($totalCount / $limit));
    
    // Get submissions
    $sql = "
        SELECT ps.*,
               i.invoice_no, i.total_due, i.due_date, i.status as invoice_status,
               us.name as tenant_name, us.email as tenant_email,
               u.unit_code,
               t.user_id as tenant_user_id,
               p.name as property_name,
               verifier.name as verified_by_name
        FROM payment_submissions ps
        JOIN invoices i ON ps.invoice_id = i.id
        JOIN leases l ON ps.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        LEFT JOIN users verifier ON ps.verified_by = verifier.id
        {$whereClause}
        ORDER BY ps.created_at DESC
        LIMIT ? OFFSET ?
    ";
    $submissions = $db->fetchAll($sql, array_merge($params, [$limit, $offset]));
    
    // Get statistics
    $stats = $db->fetch("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN ps.status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN ps.status = 'approved' THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN ps.status = 'rejected' THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN ps.status = 'approved' THEN ps.amount ELSE 0 END) as approved_amount
        FROM payment_submissions ps
        JOIN invoices i ON ps.invoice_id = i.id
        JOIN leases l ON ps.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        JOIN units u ON l.unit_id = u.id
    ");
    
} catch (Exception $e) {
    $error = 'Failed to load submissions: ' . $e->getMessage();
    $submissions = [];
    $totalCount = 0;
    $totalPages = 1;
    $stats = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'approved_amount' => 0];
}

include __DIR__ . '/../views/header.php';
?>

<!-- Main Content -->
<div class="flex-1 flex flex-col overflow-hidden">
    <!-- Header -->
    <div class="bg-white shadow-sm border-b border-gray-200 px-6 py-4">
        <div class="flex items-center justify-between">
            <div class="flex items-center space-x-4">
                <div class="flex items-center space-x-3">
                    <div class="p-2 bg-blue-100 rounded-lg">
                        <i class="bi bi-credit-card-2-back text-blue-600 text-xl"></i>
                    </div>
                <div>
                        <h1 class="text-2xl font-bold text-gray-900">Payment Submissions</h1>
                        <p class="text-sm text-gray-600">Review and process tenant payment submissions</p>
                    </div>
                </div>
            </div>
            <div class="flex items-center space-x-3">
                <button type="button" class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition-colors duration-200" 
                        onclick="exportSubmissions()">
                    <i class="bi bi-download mr-2"></i>Export
                </button>
                </div>
            </div>
        </div>
        
    <!-- Statistics Cards -->
    <div class="bg-gray-50 px-6 py-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="p-2 bg-blue-100 rounded-lg mr-3">
                        <i class="bi bi-collection text-blue-600"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-600">Total</p>
                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['total']); ?></p>
                    </div>
                </div>
        </div>

            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="p-2 bg-yellow-100 rounded-lg mr-3">
                        <i class="bi bi-clock text-yellow-600"></i>
                            </div>
                            <div>
                        <p class="text-sm font-medium text-gray-600">Pending</p>
                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['pending']); ?></p>
                            </div>
                        </div>
                            </div>
            
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="p-2 bg-green-100 rounded-lg mr-3">
                        <i class="bi bi-check-circle text-green-600"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-600">Approved</p>
                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['approved']); ?></p>
                        </div>
                    </div>
                </div>
                
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="p-2 bg-red-100 rounded-lg mr-3">
                        <i class="bi bi-x-circle text-red-600"></i>
                                            </div>
                    <div>
                        <p class="text-sm font-medium text-gray-600">Rejected</p>
                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['rejected']); ?></p>
                    </div>
                                        </div>
                                    </div>
                                    
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="p-2 bg-purple-100 rounded-lg mr-3">
                        <i class="bi bi-currency-dollar text-purple-600"></i>
                    </div>
                                    <div>
                        <p class="text-sm font-medium text-gray-600">Approved Amount</p>
                        <p class="text-2xl font-bold text-gray-900">₱<?php echo number_format($stats['approved_amount'], 2); ?></p>
                    </div>
                </div>
                                    </div>
                                </div>
                            </div>
                            
    <!-- Filters -->
    <div class="bg-white border-b border-gray-200 px-6 py-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-4">
                                    <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                       placeholder="Tenant, unit, invoice..." 
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm">
                    <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Status</option>
                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                            <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                        </select>
                                    </div>
                                    
                                    <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Method</label>
                <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm">
                    <option value="">All Methods</option>
                    <option value="cash" <?php echo $method === 'cash' ? 'selected' : ''; ?>>Cash</option>
                    <option value="online" <?php echo $method === 'online' ? 'selected' : ''; ?>>Online Payment</option>
                    <option value="check" <?php echo $method === 'check' ? 'selected' : ''; ?>>Check</option>
                </select>
                                    </div>
                                    
                                    <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">From Date</label>
                <input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>" 
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm">
                                    </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">To Date</label>
                <input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>" 
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm">
                            </div>
                            
            <div class="flex items-end space-x-2">
                <button type="submit" class="flex-1 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition-colors">
                    <i class="bi bi-search mr-1"></i>Filter
                                </button>
                <a href="<?php echo $_SERVER['PHP_SELF']; ?>" class="px-4 py-2 bg-gray-500 hover:bg-gray-600 text-white text-sm font-medium rounded-lg transition-colors">
                    <i class="bi bi-arrow-clockwise"></i>
                                </a>
                            </div>
                        </form>
                </div>
                
    <!-- Content Area -->
    <div class="flex-1 overflow-auto bg-gray-50 p-6">
        <?php displayFlashMessage(); ?>

        <!-- Submissions Table -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-6 py-4 border-b border-gray-200">
                <h2 class="text-lg font-semibold text-gray-900">Payment Submissions</h2>
                <p class="text-sm text-gray-600 mt-1">
                    Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalCount); ?> of <?php echo number_format($totalCount); ?> submissions
                </p>
        </div>
        
            <?php if (empty($submissions)): ?>
                <div class="px-6 py-12 text-center">
                    <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i class="bi bi-credit-card-2-back text-gray-400 text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-medium text-gray-900 mb-2">No Payment Submissions</h3>
                    <p class="text-gray-500">No payment submissions match your current filters.</p>
                    </div>
            <?php else: ?>
                <div class="overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gradient-to-r from-gray-50 to-gray-100">
                                <tr>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-hash text-gray-500 text-xs"></i>
                                            <span class="text-xs">Invoice</span>
                </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-person text-gray-500 text-xs"></i>
                                            <span class="text-xs">Tenant</span>
            </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-building text-gray-500 text-xs"></i>
                                            <span class="text-xs">Property</span>
        </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                            <span class="text-xs">Payment</span>
                    </div>
                                    </th>
                                    <th class="px-2 py-2 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        <div class="flex items-center justify-center space-x-1">
                                            <i class="bi bi-file-earmark text-gray-500 text-xs"></i>
                                            <span class="text-xs">Proof</span>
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
                                            <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                            <span class="text-xs">Submitted</span>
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
                                <?php foreach ($submissions as $submission): ?>
                                    <tr class="hover:bg-gradient-to-r hover:from-blue-50/30 hover:to-indigo-50/30 transition-all duration-200 group">
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900 group-hover:text-blue-600 transition-colors">
                                                    <?php echo htmlspecialchars($submission['invoice_no']); ?>
                                                    </div>
                                                <div class="text-xs text-gray-500 mt-1">
                                                    Due: ₱<?php echo number_format($submission['total_due'], 2); ?>
                                                </div>
                                                </div>
                                        </td>
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($submission['tenant_name']); ?></div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200 mt-1 w-fit">
                                                    <i class="bi bi-door-open mr-1 text-xs"></i>
                                                    <?php echo htmlspecialchars($submission['unit_code']); ?>
                                                </span>
                                            </div>
                                        </td>
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($submission['property_name']); ?></div>
                                                <div class="text-xs text-gray-500 flex items-center mt-1">
                                                    <i class="bi bi-geo-alt mr-1 text-xs"></i>
                                                    Property
                                                </div>
                                            </div>
                                        </td>
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900">
                                                    ₱<?php echo number_format($submission['amount'], 2); ?>
                                                </div>
                                                <?php
                                                // Display payment method with details
                                                $methodDisplay = '';
                                                $methodColor = 'gray';
                                                  $methodIcon = 'credit-card';
                                                  
                                                switch ($submission['method']) {
                                                    case 'cash':
                                                        $methodDisplay = 'Cash';
                                                    $methodColor = 'green';
                                                        $methodIcon = 'cash';
                                                        break;
                                                    case 'online':
                                                        $methodDisplay = 'Online';
                                                        if (!empty($submission['online_method'])) {
                                                            $methodDisplay .= ' (' . ucfirst(str_replace('_', ' ', $submission['online_method'])) . ')';
                                                        }
                                                    $methodColor = 'blue';
                                                        $methodIcon = 'phone';
                                                        break;
                                                    case 'check':
                                                        $methodDisplay = 'Check';
                                                        if (!empty($submission['check_number'])) {
                                                            $methodDisplay .= ' #' . $submission['check_number'];
                                                        }
                                                        $methodColor = 'purple';
                                                        $methodIcon = 'check2-square';
                                                        break;
                                                    default:
                                                        // Handle legacy methods from notes
                                                        if (strpos($submission['notes'], 'Method: ') !== false) {
                                                            preg_match('/Method: ([^|]+)/', $submission['notes'], $matches);
                                                            $methodDisplay = !empty($matches[1]) ? trim($matches[1]) : ucfirst($submission['method']);
                                                        } else {
                                                            $methodDisplay = ucfirst(str_replace('_', ' ', $submission['method']));
                                                        }
                                                    $methodColor = 'yellow';
                                                        break;
                                                }
                                                ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-<?php echo $methodColor; ?>-100 text-<?php echo $methodColor; ?>-800 border border-<?php echo $methodColor; ?>-200 mt-1 w-fit">
                                                    <i class="bi bi-<?php echo $methodIcon; ?> mr-1 text-xs"></i>
                                                    <?php echo $methodDisplay; ?>
                                                </span>
                                                <?php if (!empty($submission['bank_info'])): ?>
                                                    <div class="text-xs text-gray-500 mt-1"><?php echo htmlspecialchars($submission['bank_info']); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <div class="flex flex-col items-center space-y-1">
                                                <?php if ($submission['proof_file']): ?>
                                                    <a href="view_file.php?type=payment_proof&file=<?php echo rawurlencode($submission['proof_file']); ?>" 
                                                       target="_blank"
                                                       class="inline-flex items-center px-2 py-1 bg-gray-50 hover:bg-gray-100 text-gray-700 text-xs font-medium rounded border border-gray-200 transition-colors">
                                                        <i class="bi bi-eye mr-1"></i>View
                                                    </a>
                                                <?php endif; ?>
                                                <?php if ($submission['reference_no']): ?>
                                                    <div class="text-xs font-mono bg-gray-100 px-2 py-1 rounded">
                                                        <?php echo htmlspecialchars($submission['reference_no']); ?>
                                                </div>
                                            <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <?php
                                            $statusColors = [
                                                'pending' => 'yellow',
                                                'approved' => 'green',
                                                'rejected' => 'red'
                                            ];
                                            $statusIcons = [
                                                'pending' => 'clock',
                                                'approved' => 'check-circle',
                                                'rejected' => 'x-circle'
                                            ];
                                            $color = $statusColors[$submission['status']] ?? 'gray';
                                            $icon = $statusIcons[$submission['status']] ?? 'question-circle';
                                            ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-800 border border-<?php echo $color; ?>-200">
                                                <i class="bi bi-<?php echo $icon; ?> mr-1 text-xs"></i>
                                                <?php echo ucfirst($submission['status']); ?>
                                            </span>
                                        </td>
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <div class="flex flex-col items-center">
                                                <div class="text-xs font-bold text-gray-900">
                                                    <?php echo formatDate($submission['created_at'], 'M d, Y'); ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    <?php echo formatDate($submission['created_at'], 'g:i A'); ?>
                                                </div>
                                            </div>
                                        </td>
                                        
                                        <td class="px-2 py-2 whitespace-normal text-center">
                                            <?php if ($submission['status'] === 'pending'): ?>
                                                <div class="flex flex-col space-y-1">
                                                    <button onclick="approveSubmission(<?php echo $submission['id']; ?>)" 
                                                            class="inline-flex items-center px-2 py-1 bg-green-600 hover:bg-green-700 text-white text-xs font-medium rounded transition-colors">
                                                        <i class="bi bi-check mr-1"></i>Approve
                                                    </button>
                                                    <button onclick="rejectSubmission(<?php echo $submission['id']; ?>)" 
                                                            class="inline-flex items-center px-2 py-1 bg-red-600 hover:bg-red-700 text-white text-xs font-medium rounded transition-colors">
                                                        <i class="bi bi-x mr-1"></i>Reject
                                                    </button>
                                                </div>
                                            <?php else: ?>
                                                <div class="text-xs text-gray-500">
                                                    <?php if ($submission['verified_by_name']): ?>
                                                        By: <?php echo htmlspecialchars($submission['verified_by_name']); ?>
                                                    <?php else: ?>
                                                        Processed
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                    </div>
                        </div>

                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                    <div class="px-6 py-4 border-t border-gray-200">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-gray-700">
                                Page <?php echo $page; ?> of <?php echo $totalPages; ?>
                                </div>
                            <div class="flex space-x-2">
                                            <?php if ($page > 1): ?>
                                    <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query(array_filter($_GET, function($k) { return $k !== 'page'; }, ARRAY_FILTER_USE_KEY)); ?>" 
                                       class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm rounded-lg transition-colors">
                                                    <i class="bi bi-chevron-left"></i>
                                                </a>
                                            <?php endif; ?>
                                            
                                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <a href="?page=<?php echo $i; ?>&<?php echo http_build_query(array_filter($_GET, function($k) { return $k !== 'page'; }, ARRAY_FILTER_USE_KEY)); ?>" 
                                       class="px-3 py-2 text-sm rounded-lg transition-colors <?php echo $i == $page ? 'bg-blue-600 text-white' : 'bg-gray-100 hover:bg-gray-200 text-gray-700'; ?>">
                                                    <?php echo $i; ?>
                                                </a>
                                            <?php endfor; ?>
                                            
                                            <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query(array_filter($_GET, function($k) { return $k !== 'page'; }, ARRAY_FILTER_USE_KEY)); ?>" 
                                       class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm rounded-lg transition-colors">
                                                    <i class="bi bi-chevron-right"></i>
                                                </a>
                                            <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
</div>

<script>
// Single submission actions
function approveSubmission(id) {
    if (confirm('Are you sure you want to approve this payment submission?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="approve">
            <input type="hidden" name="id" value="${id}">
            <input type="hidden" name="notes" value="">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function rejectSubmission(id) {
    const reason = prompt('Enter rejection reason (optional):');
    if (reason !== null) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="id" value="${id}">
            <input type="hidden" name="notes" value="${reason}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Export submissions
function exportSubmissions() {
    // Simple CSV export
    const table = document.querySelector('table');
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    
    let csv = 'Invoice,Tenant,Unit,Amount,Method,Status,Submitted\n';
    
    rows.forEach(row => {
        const cells = row.querySelectorAll('td');
        if (cells.length > 1) {
            const invoice = cells[1].textContent.trim().replace(/\n/g, ' ');
            const tenant = cells[2].textContent.trim().replace(/\n/g, ' ');
            const property = cells[3].textContent.trim().replace(/\n/g, ' ');
            const payment = cells[4].textContent.trim().replace(/\n/g, ' ');
            const status = cells[6].textContent.trim().replace(/\n/g, ' ');
            const submitted = cells[7].textContent.trim().replace(/\n/g, ' ');
            
            csv += `"${invoice}","${tenant}","${property}","${payment}","${status}","${submitted}"\n`;
        }
    });
    
    // Download CSV
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.style.display = 'none';
    a.href = url;
    a.download = `payment_submissions_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    window.URL.revokeObjectURL(url);
    document.body.removeChild(a);
}

// Simple initialization
document.addEventListener('DOMContentLoaded', function() {
    console.log('Payment submissions page loaded');
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>