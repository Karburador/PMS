<?php
/**
 * eLease - Tenant Payment View
 * Tenant page for viewing payment details
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require tenant access
requireTenant();

// Get payment ID from URL
$paymentId = $_GET['id'] ?? 0;

if (empty($paymentId)) {
    setFlashMessage('error', 'Payment ID is required.');
    redirect('tenant_ledger.php');
}

$pageTitle = 'Payment Details';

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
    
    // Get payment details with invoice information
    $payment = $db->fetch("
        SELECT p.*, i.invoice_no, i.total_due, i.issue_date, i.due_date, i.status as invoice_status,
               ii.kind, ii.description as item_description, ii.total as item_total
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN invoice_items ii ON i.id = ii.invoice_id
        JOIN leases l ON p.lease_id = l.id
        WHERE p.id = ? AND l.tenant_id = ?
    ", [$paymentId, $tenant['id']]);
    
    if (!$payment) {
        setFlashMessage('error', 'Payment not found or you do not have permission to view it.');
        redirect('tenant_ledger.php');
    }
    
} catch (Exception $e) {
    error_log('Tenant payment view error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading payment data.');
    redirect('tenant_ledger.php');
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-md-12 px-md-4">
            <!-- Welcome Header -->
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-4 border-bottom">
                <div>
                    <h1 class="h2 mb-1 text-dark">
                        <i class="bi bi-credit-card me-2 text-dark"></i>Payment Details
                    </h1>
                    <p class="text-muted mb-0">
                        <i class="bi bi-house-door me-2"></i>
                        Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
                    </p>
                </div>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <a href="tenant_ledger.php" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Back to Payments
                        </a>
                    </div>
                </div>
            </div>
            
            <?php displayFlashMessage(); ?>
            
            <!-- Payment Details -->
            <div class="row">
                <div class="col-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold text-primary">
                                <i class="bi bi-receipt me-2"></i>Payment #<?php echo htmlspecialchars($payment['id']); ?>
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <h5 class="border-bottom pb-2">Payment Information</h5>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Date:</strong></div>
                                        <div class="col-sm-8"><?php echo formatDate($payment['paid_at']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Amount:</strong></div>
                                        <div class="col-sm-8 text-success fw-bold"><?php echo formatCurrency((float)($payment['amount'] ?? 0)); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Method:</strong></div>
                                        <div class="col-sm-8">
                                            <span class="badge bg-secondary">
                                                <?php 
                                                $methodRaw = (string)($payment['method'] ?? 'n/a');
                                                $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                                echo $methodLabel;
                                                ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>OR Number:</strong></div>
                                        <div class="col-sm-8"><?php echo htmlspecialchars((string)($payment['reference_no'] ?? '—')); ?></div>
                                    </div>
                                    <?php if (!empty($payment['receipt_number'])): ?>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Acknowledgement Receipt:</strong></div>
                                        <div class="col-sm-8">
                                            <?php
                                                $href = '../uploads/receipts/' . rawurlencode($payment['receipt_number']) . '.html';
                                            ?>
                                            <a class="btn btn-sm btn-success" href="<?php echo $href; ?>" target="_blank" title="View Acknowledgement Receipt">
                                                <i class="bi bi-printer"></i> AR <?php echo htmlspecialchars($payment['receipt_number']); ?>
                                            </a>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="col-md-6 mb-4">
                                    <h5 class="border-bottom pb-2">Invoice Information</h5>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Invoice #:</strong></div>
                                        <div class="col-sm-8"><?php echo htmlspecialchars($payment['invoice_no']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Issue Date:</strong></div>
                                        <div class="col-sm-8"><?php echo formatDate($payment['issue_date']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Due Date:</strong></div>
                                        <div class="col-sm-8"><?php echo formatDate($payment['due_date']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Total Due:</strong></div>
                                        <div class="col-sm-8"><?php echo formatCurrency((float)($payment['total_due'] ?? 0)); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Status:</strong></div>
                                        <div class="col-sm-8"><?php echo getStatusBadge($payment['invoice_status']); ?></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-12">
                                    <h5 class="border-bottom pb-2">Item Details</h5>
                                    <div class="table-responsive">
                                        <table class="table table-bordered">
                                            <thead>
                                                <tr>
                                                    <th>Type</th>
                                                    <th>Description</th>
                                                    <th>Amount</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>
                                                        <?php
                                                        $typeColors = [
                                                            'rent' => 'primary',
                                                            'water' => 'info', 
                                                            'cusa' => 'warning',
                                                            'parking' => 'secondary',
                                                            'advance' => 'success',
                                                            'deposit' => 'warning'
                                                        ];
                                                        $kind = $payment['kind'] ?? 'other';
                                                        $color = $typeColors[$kind] ?? 'secondary';
                                                        ?>
                                                        <span class="badge bg-<?php echo $color; ?>">
                                                            <?php echo ucfirst((string)$kind); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo htmlspecialchars((string)($payment['item_description'] ?? '')); ?></td>
                                                    <td class="fw-bold"><?php echo formatCurrency((float)($payment['item_total'] ?? 0)); ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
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
/* White background and clean layout */
body {
    background-color: #f8f9fa;
}

/* Sidebar styling */
.sidebar {
    background-color: #ffffff !important;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
}

.sidebar .nav-link {
    color: #495057;
    padding: 0.75rem 1rem;
    border-radius: 0.375rem;
    margin-bottom: 0.25rem;
    transition: all 0.2s;
}

.sidebar .nav-link:hover {
    color: #4e73df;
    background-color: #f8f9fc;
}

.sidebar .nav-link.active {
    color: #4e73df;
    background-color: #eef2ff;
    font-weight: 600;
}

/* Card styling */
.card {
    border: none;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15) !important;
    border-radius: 0.5rem;
}

.card-header {
    background-color: #ffffff;
    border-bottom: 1px solid #e3e6f0;
    padding: 1rem 1.25rem;
}

.card-header h6 {
    font-size: 1.1rem;
    font-weight: 700;
    color: #ffffff !important;
    margin: 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Border bottom styling */
.border-bottom {
    border-bottom: 1px solid #e3e6f0 !important;
}

/* Text styling */
.h5 {
    font-size: 1.25rem;
    font-weight: 700;
}

/* Table styling */
.table thead th {
    background-color: #f8f9fc;
    border-bottom: 2px solid #dee2e6;
    font-weight: 600;
    color: #495057;
    text-transform: uppercase;
    font-size: 0.85rem;
    letter-spacing: 0.5px;
}

.table td {
    vertical-align: middle;
}

/* Badge styling */
.badge {
    font-size: 0.75rem;
    font-weight: 600;
    padding: 0.5em 0.75em;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .sidebar {
        position: fixed;
        top: 0;
        bottom: 0;
        left: 0;
        z-index: 100;
        padding: 48px 0 0;
        box-shadow: inset -1px 0 0 rgba(0, 0, 0, .1);
    }
    
    .card-header h6 {
        font-size: 1rem;
    }
}
</style>

<?php include __DIR__ . '/../app/views/footer.php'; ?>