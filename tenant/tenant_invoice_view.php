<?php
/**
 * eLease - Tenant Invoice View
 * Tenant page for viewing invoice details
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require tenant access
requireTenant();

// Get invoice ID from URL
$invoiceId = $_GET['id'] ?? 0;

if (empty($invoiceId)) {
    setFlashMessage('error', 'Invoice ID is required.');
    redirect('tenant_invoices.php');
}

$pageTitle = 'Invoice Details';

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
    
    // Data cleanup: if tenant has unit_id but no active lease, clear it
    if ($tenant['unit_id']) {
        $activeLease = $db->fetch("SELECT id FROM leases WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$tenant['id']]);
        if (!$activeLease) {
            $stmt = $db->prepare("UPDATE tenants SET unit_id = NULL WHERE id = ?");
            $stmt->execute([$tenant['id']]);
            $tenant['unit_id'] = null;
            $tenant['unit_code'] = null;
            $tenant['monthly_rent'] = null;
        }
    }
    
    // Get invoice details with items
    $invoice = $db->fetch("
        SELECT i.*, l.rent_amount, l.advance_amount, l.deposit_amount, l.payment_anniversary_day
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        WHERE i.id = ? AND l.tenant_id = ?
    ", [$invoiceId, $tenant['id']]);
    
    if (!$invoice) {
        setFlashMessage('error', 'Invoice not found or you do not have permission to view it.');
        redirect('tenant_invoices.php');
    }
    
    // Get invoice items
    $invoiceItems = $db->fetchAll("
        SELECT * FROM invoice_items
        WHERE invoice_id = ?
        ORDER BY kind, created_at
    ", [$invoiceId]);
    
    // Get payments for this invoice
    $payments = $db->fetchAll("
        SELECT * FROM payments
        WHERE invoice_id = ?
        ORDER BY paid_at DESC
    ", [$invoiceId]);
    
    // Auto-check and apply penalty for water bills if overdue
    if ($invoice['invoice_type'] === 'water' && $invoice['status'] !== 'paid') {
        $dueDate = new DateTime($invoice['due_date']);
        $today = new DateTime();
        
        if ($today >= $dueDate->modify('+1 day')) {
            // Check if penalty already exists
            $existingPenalty = $db->fetch("
                SELECT COUNT(*) as penalty_count 
                FROM invoice_items 
                WHERE invoice_id = ? AND kind = 'penalty'
            ", [$invoiceId]);
            
            if ((int)($existingPenalty['penalty_count'] ?? 0) === 0) {
                // Apply penalty automatically
                require_once __DIR__ . '/../app/helpers/billing_functions.php';
                $penaltyResult = applyWaterBillPenalty($invoiceId);
                
                if ($penaltyResult['success'] && isset($penaltyResult['penalty_amount'])) {
                    // Refresh invoice items to show the new penalty
                    $invoiceItems = $db->fetchAll("
                        SELECT * FROM invoice_items
                        WHERE invoice_id = ?
                        ORDER BY kind, created_at
                    ", [$invoiceId]);
                    
                    // Update invoice totals
                    $updatedInvoice = $db->fetch("
                        SELECT total_due, balance_due FROM invoices WHERE id = ?
                    ", [$invoiceId]);
                    $invoice['total_due'] = $updatedInvoice['total_due'];
                    $invoice['balance_due'] = $updatedInvoice['balance_due'];
                }
            }
        }
    }
    
    // Compute totals and balance safely
    $invoiceTotal = isset($invoice['total_due'])
        ? (float)$invoice['total_due']
        : array_sum(array_map(function($i){ return (float)($i['total'] ?? 0); }, $invoiceItems));
    $totalPaid = array_sum(array_map(function($p){ return (float)($p['amount'] ?? 0); }, $payments));
    $balance = max(0, $invoiceTotal - $totalPaid);
} catch (Exception $e) {
    error_log('Tenant invoice view error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading invoice data.');
    redirect('tenant_invoices.php');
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
                        <i class="bi bi-receipt me-2 text-dark"></i>Invoice Details
                    </h1>
                    <p class="text-muted mb-0">
                        <i class="bi bi-house-door me-2"></i>
                        Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
                    </p>
                </div>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <a href="tenant_invoices.php" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Back to Invoices
                        </a>
                    </div>
                </div>
            </div>
            
            <?php displayFlashMessage(); ?>
            
            <!-- Invoice Details -->
            <div class="row">
                <div class="col-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold text-primary">
                                <i class="bi bi-receipt me-2"></i>Invoice #<?php echo htmlspecialchars($invoice['invoice_no']); ?>
                            </h6>
                            <div>
                                <?php echo getStatusBadge($invoice['status']); ?>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <h5 class="border-bottom pb-2">Invoice Information</h5>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Issue Date:</strong></div>
                                        <div class="col-sm-8"><?php echo formatDate($invoice['issue_date']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Due Date:</strong></div>
                                        <div class="col-sm-8">
                                            <?php 
                                            $dueDate = $invoice['due_date'];
                                            $isOverdue = isOverdue($dueDate);
                                            $dueClass = $isOverdue ? 'text-danger' : '';
                                            ?>
                                            <span class="<?php echo $dueClass; ?>">
                                                <?php echo formatDate($dueDate); ?>
                                                <?php if ($isOverdue): ?>
                                                    <i class="bi bi-exclamation-triangle ms-1"></i>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Total Due:</strong></div>
                                        <div class="col-sm-8 fw-bold"><?php echo formatCurrency($invoiceTotal); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Balance Due:</strong></div>
                                        <div class="col-sm-8 fw-bold"><?php echo formatCurrency($balance); ?></div>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <h5 class="border-bottom pb-2">Lease Information</h5>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Unit:</strong></div>
                                        <div class="col-sm-8"><?php echo htmlspecialchars($tenant['unit_code']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Monthly Rent:</strong></div>
                                        <div class="col-sm-8"><?php echo formatCurrency($invoice['rent_amount']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Advance:</strong></div>
                                        <div class="col-sm-8"><?php echo formatCurrency($invoice['advance_amount']); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4"><strong>Deposit:</strong></div>
                                        <div class="col-sm-8"><?php echo formatCurrency($invoice['deposit_amount']); ?></div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Payment Anniversary Information -->
                            <div class="row mb-4">
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle me-2"></i>
                                        <strong>Payment Information:</strong>
                                        Your rent is due on the
                                        <?php
                                        if (!is_null($invoice['payment_anniversary_day'])) {
                                            echo $invoice['payment_anniversary_day'] . date('S', mktime(0, 0, 0, 1, $invoice['payment_anniversary_day'], 2000));
                                        } else {
                                            echo 'determined by your first payment date';
                                        }
                                        ?>
                                        of each month. Future invoices will be generated on this date.
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Invoice Items -->
                            <div class="row mb-4">
                                <div class="col-12">
                                    <h5 class="border-bottom pb-2">Invoice Items</h5>
                                    <div class="table-responsive">
                                        <table class="table table-bordered">
                                            <thead>
                                                <tr>
                                                    <th>Type</th>
                                                    <th>Description</th>
                                                    <th class="text-end">Amount</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($invoiceItems as $item): ?>
                                                    <tr>
                                                        <td>
                                                            <?php echo getInvoiceTypeBadge($item['kind']); ?>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($item['description']); ?></td>
                                                        <td class="text-end fw-bold"><?php echo formatCurrency($item['total']); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <tr class="table-light">
                                                    <td colspan="2" class="text-end"><strong>Total:</strong></td>
                                                    <td class="text-end fw-bold"><?php echo formatCurrency($invoiceTotal); ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Payment History -->
                            <div class="row">
                                <div class="col-12">
                                    <h5 class="border-bottom pb-2">Payment History</h5>
                                    <?php if (!empty($payments)): ?>
                                        <div class="table-responsive">
                                            <table class="table table-bordered">
                                                <thead>
                                                    <tr>
                                                        <th>Date</th>
                                                        <th>Amount</th>
                                                        <th>Method</th>
                                                        <th>OR Number</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($payments as $payment): ?>
                                                        <tr>
                                                            <td><?php echo formatDate($payment['paid_at']); ?></td>
                                                            <td class="text-success fw-bold"><?php echo formatCurrency($payment['amount']); ?></td>
                                                            <td>
                                                                <span class="badge bg-secondary">
                                                                    <?php 
                                                                    $methodRaw = (string)$payment['method'];
                                                                    $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                                                    echo $methodLabel;
                                                                    ?>
                                                                </span>
                                                            </td>
                                                            <td><?php echo htmlspecialchars((string)($payment['reference_no'] ?? '')); ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    <tr class="table-light">
                                                        <td colspan="2" class="text-end"><strong>Total Paid:</strong></td>
                                                        <td colspan="2" class="fw-bold">
                                                            <?php 
                                                            $totalPaid = array_sum(array_column($payments, 'amount'));
                                                            echo formatCurrency($totalPaid);
                                                            ?>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-muted">No payments have been made for this invoice yet.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Payment Action -->
                            <?php if ($invoice['status'] !== 'paid' && $balance > 0): ?>
                                <div class="row mt-4">
                                    <div class="col-12">
                                        <div class="alert alert-warning">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <i class="bi bi-exclamation-triangle me-2"></i>
                                                    <strong>Outstanding Balance:</strong>
                                                    <?php echo formatCurrency($balance); ?>
                                                </div>
                                                <a href="tenant_payments.php" class="btn btn-success">
                                                    <i class="bi bi-credit-card me-2"></i>Make Payment
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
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
    color: inherit;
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
<!-- Override: Ensure tenant card headers use gradient background with white titles -->
<style>
/* Tenant override for card headers */
main .card-header {
    color: white !important;
    background: linear-gradient(135deg, #4e73df 0%, #2e59d9 100%) !important;
}
main .card-header h6 {
    color: white !important;
}
</style>