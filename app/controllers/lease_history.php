<?php
/**
 * eLease - Lease History
 * Admin page for viewing tenant's complete lease history
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Lease History';
$tenantId = intval($_GET['tenant_id'] ?? 0);

if (!$tenantId) {
    setFlashMessage('error', 'Invalid tenant ID.');
    header('Location: tenants.php');
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get tenant details
    $stmt = $db->prepare("
        SELECT t.*, u.name, u.email, u.phone, u.created_at as user_created_at
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ");
    $stmt->execute([$tenantId]);
    $tenant = $stmt->fetch();
    
    if (!$tenant) {
        setFlashMessage('error', 'Tenant not found.');
        header('Location: tenants.php');
        exit;
    }
    
    // Handle CSV export before HTML output
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        // Get all leases for export
        $stmt = $db->prepare("
            SELECT l.*, 
                   u.unit_code, 
                   u.monthly_rent,
                   p.name as property_name,
                   p.property_type,
                   DATEDIFF(l.end_date, l.start_date) as duration_days,
                   CASE 
                       WHEN l.status = 'active' AND l.end_date < CURDATE() THEN 'expired'
                       WHEN l.status = 'active' AND DATEDIFF(l.end_date, CURDATE()) <= 30 THEN 'expiring_soon'
                       ELSE l.status 
                   END as display_status,
                   (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status = 'paid') as paid_invoices,
                   (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as unpaid_invoices,
                   (SELECT SUM(i.total_due - COALESCE(p.total_paid, 0)) FROM invoices i LEFT JOIN (SELECT invoice_id, SUM(amount) as total_paid FROM payments GROUP BY invoice_id) p ON p.invoice_id = i.id WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as outstanding_amount
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            WHERE l.tenant_id = ?
            ORDER BY l.start_date DESC
        ");
        $stmt->execute([$tenantId]);
        $leasesForExport = $stmt->fetchAll();
        
        // Get payment summary for each lease
        foreach ($leasesForExport as &$lease) {
            $stmt = $db->prepare("
                SELECT 
                    COUNT(*) as total_payments,
                    SUM(amount) as total_paid,
                    MIN(paid_at) as first_payment,
                    MAX(paid_at) as last_payment
                FROM payments 
                WHERE lease_id = ?
            ");
            $stmt->execute([$lease['id']]);
            $paymentSummary = $stmt->fetch();
            
            $lease['payment_summary'] = $paymentSummary;
        }
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="lease_history_' . $tenant['name'] . '_' . date('Y-m-d') . '.csv"');
        
        echo "Lease Period,Property,Unit,Duration (Days),Duration (Months),Covered Month,Rent Amount,Status,Total Paid,Payments Count,Outstanding\n";
        
        foreach ($leasesForExport as $lease) {
            $startDate = formatDate($lease['start_date']);
            $endDate = formatDate($lease['end_date']);
            $durationMonths = round($lease['duration_days'] / 30, 1);
            $totalPaid = $lease['payment_summary']['total_paid'] ?? 0;
            $paymentsCount = $lease['payment_summary']['total_payments'] ?? 0;
            $outstanding = $lease['outstanding_amount'] ?? 0;
            
            $coveredMonth = getCoveredMonth($lease['start_date'], $lease['end_date']);
            
            echo "\"$startDate to $endDate\",";
            echo "\"" . htmlspecialchars($lease['property_name']) . "\",";
            echo "\"" . htmlspecialchars($lease['unit_code']) . "\",";
            echo $lease['duration_days'] . ",";
            echo $durationMonths . ",";
            echo "\"" . $coveredMonth . "\",";
            echo $lease['rent_amount'] . ",";
            echo "\"" . $lease['display_status'] . "\",";
            echo $totalPaid . ",";
            echo $paymentsCount . ",";
            echo $outstanding . "\n";
        }
        exit;
    }
    
    // Get all leases with detailed information
    $stmt = $db->prepare("
        SELECT l.*, 
               u.unit_code, 
               u.monthly_rent,
               p.name as property_name,
               p.property_type,
               DATEDIFF(l.end_date, l.start_date) as duration_days,
               CASE 
                   WHEN l.status = 'active' AND l.end_date < CURDATE() THEN 'expired'
                   WHEN l.status = 'active' AND DATEDIFF(l.end_date, CURDATE()) <= 30 THEN 'expiring_soon'
                   ELSE l.status 
               END as display_status,
               (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status = 'paid') as paid_invoices,
               (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as unpaid_invoices,
               (SELECT SUM(i.total_due - COALESCE(p.total_paid, 0)) FROM invoices i LEFT JOIN (SELECT invoice_id, SUM(amount) as total_paid FROM payments GROUP BY invoice_id) p ON p.invoice_id = i.id WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as outstanding_amount
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        WHERE l.tenant_id = ?
        ORDER BY l.start_date DESC
    ");
    $stmt->execute([$tenantId]);
    $leases = $stmt->fetchAll();
    
    // Get payment summary for each lease
    foreach ($leases as &$lease) {
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_payments,
                SUM(amount) as total_paid,
                MIN(paid_at) as first_payment,
                MAX(paid_at) as last_payment
            FROM payments 
            WHERE lease_id = ?
        ");
        $stmt->execute([$lease['id']]);
        $paymentSummary = $stmt->fetch();
        
        $lease['payment_summary'] = $paymentSummary;
    }
    
} catch (Exception $e) {
    setFlashMessage('error', 'Database error: ' . $e->getMessage());
    header('Location: tenants.php');
    exit;
}

include __DIR__ . '/../views/header.php';
?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0 text-gray-800">
                <i class="bi bi-clock-history me-2"></i>Lease History
            </h1>
            <p class="text-muted mb-0">Complete lease history for <?php echo htmlspecialchars($tenant['name']); ?></p>
        </div>
        <div>
            <a href="tenant_view.php?id=<?php echo $tenantId; ?>" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>Back to Tenant
            </a>
            <a href="tenants.php" class="btn btn-primary">
                <i class="bi bi-house me-1"></i>All Tenants
            </a>
        </div>
    </div>

    <!-- Tenant Summary Card -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">
                        <i class="bi bi-person me-2"></i>Tenant Information
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <strong>Name:</strong><br>
                            <span class="text-primary"><?php echo htmlspecialchars($tenant['name']); ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Email:</strong><br>
                            <span><?php echo htmlspecialchars($tenant['email']); ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Phone:</strong><br>
                            <span><?php echo htmlspecialchars($tenant['phone']); ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Member Since:</strong><br>
                            <span><?php echo formatDate($tenant['user_created_at']); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Lease History -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="bi bi-file-earmark-text me-2"></i>Lease History
                        <span class="badge bg-primary ms-2"><?php echo count($leases); ?> Total</span>
                    </h5>
                    <div class="btn-group">
                        <button class="btn btn-outline-primary btn-sm" onclick="exportLeaseHistory()">
                            <i class="bi bi-download me-1"></i>Export
                        </button>
                        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i>Print
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($leases)): ?>
                        <div class="text-center py-5">
                            <i class="bi bi-file-earmark-text fs-1 text-muted"></i>
                            <h5 class="text-muted mt-3">No Lease History</h5>
                            <p class="text-muted">This tenant has no lease records yet.</p>
                            <a href="lease_create.php?tenant_id=<?php echo $tenantId; ?>" class="btn btn-primary">
                                <i class="bi bi-plus me-1"></i>Create First Lease
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Lease Period</th>
                                        <th>Property & Unit</th>
                                        <th>Duration</th>
                                        <th>Covered Month</th>
                                        <th>Rent Amount</th>
                                        <th>Status</th>
                                        <th>Payment Summary</th>
                                        <th>Outstanding</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($leases as $lease): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex flex-column">
                                                    <strong class="text-primary">
                                                        <?php echo formatDate($lease['start_date']); ?>
                                                    </strong>
                                                    <small class="text-muted">
                                                        to <?php echo formatDate($lease['end_date']); ?>
                                                    </small>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="bg-primary bg-opacity-10 rounded-circle p-2 me-2">
                                                        <i class="bi bi-building text-primary"></i>
                                                    </div>
                                                    <div>
                                                        <h6 class="mb-0 fw-bold text-primary">
                                                            <?php echo htmlspecialchars($lease['property_name']); ?>
                                                        </h6>
                                                        <small class="text-muted">
                                                            <?php echo htmlspecialchars($lease['unit_code']); ?>
                                                        </small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="text-center">
                                                    <span class="badge bg-info">
                                                        <?php echo $lease['duration_days']; ?> days
                                                    </span>
                                                    <small class="text-muted d-block">
                                                        <?php echo round($lease['duration_days'] / 30, 1); ?> months
                                                    </small>
                                                </div>
                                            </td>
                                            <td>
                                                <?php echo getCoveredMonthBadge($lease['start_date'], $lease['end_date'], true); ?>
                                            </td>
                                            <td>
                                                <div class="text-end">
                                                    <h6 class="mb-0 fw-bold text-success">
                                                        ₱<?php echo number_format($lease['rent_amount'], 2); ?>
                                                    </h6>
                                                    <small class="text-muted">per month</small>
                                                </div>
                                            </td>
                                            <td>
                                                <?php
                                                $statusClass = '';
                                                $statusIcon = '';
                                                $statusText = '';
                                                
                                                switch($lease['display_status']) {
                                                    case 'active':
                                                        $statusClass = 'success';
                                                        $statusIcon = 'bi-check-circle';
                                                        $statusText = 'Active';
                                                        break;
                                                    case 'expired':
                                                        $statusClass = 'danger';
                                                        $statusIcon = 'bi-exclamation-triangle';
                                                        $statusText = 'Expired';
                                                        break;
                                                    case 'expiring_soon':
                                                        $statusClass = 'warning';
                                                        $statusIcon = 'bi-clock';
                                                        $statusText = 'Expiring Soon';
                                                        break;
                                                    case 'terminated':
                                                        $statusClass = 'secondary';
                                                        $statusIcon = 'bi-x-circle';
                                                        $statusText = 'Terminated';
                                                        break;
                                                    default:
                                                        $statusClass = 'secondary';
                                                        $statusIcon = 'bi-question-circle';
                                                        $statusText = ucfirst($lease['display_status']);
                                                }
                                                ?>
                                                <span class="badge bg-<?php echo $statusClass; ?> bg-opacity-10 text-<?php echo $statusClass; ?> border border-<?php echo $statusClass; ?>">
                                                    <i class="bi <?php echo $statusIcon; ?> me-1"></i><?php echo $statusText; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="text-center">
                                                    <div class="fw-bold text-success">
                                                        ₱<?php echo number_format($lease['payment_summary']['total_paid'] ?? 0, 2); ?>
                                                    </div>
                                                    <small class="text-muted">
                                                        <?php echo $lease['payment_summary']['total_payments'] ?? 0; ?> payments
                                                    </small>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="text-end">
                                                    <?php if (($lease['outstanding_amount'] ?? 0) > 0): ?>
                                                        <span class="badge bg-danger">
                                                            ₱<?php echo number_format($lease['outstanding_amount'], 2); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success">Paid</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="d-flex gap-1">
                                                    <button class="btn btn-sm btn-outline-primary" onclick="viewLease(<?php echo $lease['id']; ?>)" title="View Lease">
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <?php if ($lease['display_status'] === 'active'): ?>
                                                        <button class="btn btn-sm btn-outline-warning" onclick="editLease(<?php echo $lease['id']; ?>)" title="Edit Lease">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <button class="btn btn-sm btn-outline-info" onclick="viewPayments(<?php echo $lease['id']; ?>)" title="View Payments">
                                                        <i class="bi bi-credit-card"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Summary Statistics -->
    <?php if (!empty($leases)): ?>
    <div class="row mt-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="bi bi-file-earmark-text fs-1 text-primary"></i>
                    <h4 class="mt-2"><?php echo count($leases); ?></h4>
                    <p class="text-muted mb-0">Total Leases</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="bi bi-check-circle fs-1 text-success"></i>
                    <h4 class="mt-2"><?php echo count(array_filter($leases, fn($l) => $l['display_status'] === 'active')); ?></h4>
                    <p class="text-muted mb-0">Active Leases</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="bi bi-wallet2 fs-1 text-info"></i>
                    <h4 class="mt-2">₱<?php echo number_format(array_sum(array_column($leases, 'rent_amount')), 2); ?></h4>
                    <p class="text-muted mb-0">Total Rent</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="bi bi-graph-up fs-1 text-warning"></i>
                    <h4 class="mt-2">₱<?php echo number_format(array_sum(array_column(array_column($leases, 'payment_summary'), 'total_paid')), 2); ?></h4>
                    <p class="text-muted mb-0">Total Paid</p>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function viewLease(leaseId) {
    window.open(`lease_view.php?id=${leaseId}`, '_blank');
}

function editLease(leaseId) {
    window.location.href = `lease_create.php?edit=${leaseId}`;
}

function viewPayments(leaseId) {
    window.open(`payments.php?lease_id=${leaseId}`, '_blank');
}

function exportLeaseHistory() {
    // Export lease history to CSV
    const url = `lease_history.php?export=csv&tenant_id=<?php echo $tenantId; ?>`;
    window.open(url, '_blank');
}
</script>

<?php include __DIR__ . '/../views/footer.php';
?>
