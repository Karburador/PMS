<?php
/**
 * Billing Dashboard
 * Shows billing schedule, advance payments, and upcoming bills
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Billing Dashboard';

$db = Database::getInstance();

// Get billing schedule for the next 3 months
$billingSchedule = $db->fetchAll("
    SELECT bs.*, l.rent_amount, l.payment_anniversary_day, l.start_date,
           u.unit_code, t.user_id, usr.name as tenant_name, usr.email as tenant_email,
           i.invoice_no, i.status as invoice_status
    FROM billing_schedule bs
    JOIN leases l ON bs.lease_id = l.id
    JOIN units u ON l.unit_id = u.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users usr ON t.user_id = usr.id
    LEFT JOIN invoices i ON bs.invoice_id = i.id
    WHERE bs.billing_date >= CURDATE() - INTERVAL 1 MONTH
    AND bs.billing_date <= CURDATE() + INTERVAL 3 MONTH
    AND l.status = 'active'
    ORDER BY bs.billing_date ASC, l.id ASC
");

// Get advance payment status using ledger entries
$advancePayments = $db->fetchAll("
    SELECT 
        l.id as lease_id,
        l.rent_amount,
        u.unit_code,
        usr.name as tenant_name,
        COALESCE(SUM(le.amount), 0) as advance_balance,
        MAX(le.created_at) as last_advance_date
    FROM leases l
    JOIN units u ON l.unit_id = u.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users usr ON t.user_id = usr.id
    LEFT JOIN ledger_entries le ON l.id = le.lease_id AND le.type = 'advance'
    WHERE l.status = 'active'
    GROUP BY l.id, l.rent_amount, u.unit_code, usr.name
    HAVING advance_balance > 0
    ORDER BY advance_balance DESC, last_advance_date ASC
");

// Get overdue invoices
$overdueInvoices = $db->fetchAll("
    SELECT i.*, l.rent_amount, u.unit_code, usr.name as tenant_name
    FROM invoices i
    JOIN leases l ON i.lease_id = l.id
    JOIN units u ON l.unit_id = u.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users usr ON t.user_id = usr.id
    WHERE i.status IN ('unpaid', 'partial') 
    AND i.due_date < CURDATE()
    AND l.status = 'active'
    ORDER BY i.due_date ASC
");

include __DIR__ . '/../views/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../views/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="bi bi-calendar-check me-2"></i>Billing Dashboard
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <button type="button" class="btn btn-primary" onclick="runBillingAutomation()">
                        <i class="bi bi-play-circle me-1"></i>Run Billing Automation
                    </button>
                </div>
            </div>
            
            <?php displayFlashMessage(); ?>
            
            <!-- Summary Cards -->
            <div class="row mb-4">
                <div class="col-md-3 mb-3">
                    <div class="card border-left-primary shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                        Upcoming Bills
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo count(array_filter($billingSchedule, function($bill) { 
                                            return $bill['status'] === 'pending' && $bill['billing_date'] >= date('Y-m-d'); 
                                        })); ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="bi bi-calendar-event text-primary" style="font-size: 2rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 mb-3">
                    <div class="card border-left-success shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                        Available Advances
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo count(array_filter($advancePayments, function($adv) { 
                                            return $adv['status'] === 'available'; 
                                        })); ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="bi bi-wallet2 text-success" style="font-size: 2rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 mb-3">
                    <div class="card border-left-warning shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                        Overdue Invoices
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo count($overdueInvoices); ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="bi bi-exclamation-triangle text-warning" style="font-size: 2rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 mb-3">
                    <div class="card border-left-info shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                        Total Advance Value
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        ₱<?php echo number_format(array_sum(array_column(array_filter($advancePayments, function($adv) { 
                                            return $adv['status'] === 'available'; 
                                        }), 'amount')), 2); ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="bi bi-wallet2 text-info" style="font-size: 2rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Billing Schedule -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card shadow">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="bi bi-calendar3 me-2"></i>Billing Schedule (Next 3 Months)
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Tenant</th>
                                            <th>Unit</th>
                                            <th>Amount</th>
                                            <th>Advance Applied</th>
                                            <th>Status</th>
                                            <th>Invoice</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($billingSchedule as $bill): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($bill['billing_date'])); ?></td>
                                            <td><?php echo htmlspecialchars($bill['tenant_name']); ?></td>
                                            <td><?php echo htmlspecialchars($bill['unit_code']); ?></td>
                                            <td>₱<?php echo number_format($bill['amount'], 2); ?></td>
                                            <td>
                                                <?php if ($bill['advance_applied'] > 0): ?>
                                                    <span class="badge bg-success">₱<?php echo number_format($bill['advance_applied'], 2); ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $statusClass = '';
                                                switch ($bill['status']) {
                                                    case 'pending': $statusClass = 'bg-warning'; break;
                                                    case 'generated': $statusClass = 'bg-info'; break;
                                                    case 'paid': $statusClass = 'bg-success'; break;
                                                    case 'overdue': $statusClass = 'bg-danger'; break;
                                                }
                                                ?>
                                                <span class="badge <?php echo $statusClass; ?>">
                                                    <?php echo ucfirst($bill['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($bill['invoice_no']): ?>
                                                    <a href="invoice_view.php?id=<?php echo $bill['invoice_id']; ?>" class="btn btn-sm btn-outline-primary">
                                                        <?php echo htmlspecialchars($bill['invoice_no']); ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">Not generated</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Advance Payments -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card shadow">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="bi bi-wallet2 me-2"></i>Advance Payment Status
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Tenant</th>
                                            <th>Unit</th>
                                            <th>Advance Balance</th>
                                            <th>Monthly Rent</th>
                                            <th>Months Covered</th>
                                            <th>Last Updated</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($advancePayments as $advance): ?>
                                        <?php 
                                        $monthsCovered = $advance['advance_balance'] > 0 ? floor($advance['advance_balance'] / $advance['rent_amount']) : 0;
                                        $statusClass = $advance['advance_balance'] > 0 ? 'bg-success' : 'bg-secondary';
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($advance['tenant_name']); ?></td>
                                            <td><?php echo htmlspecialchars($advance['unit_code']); ?></td>
                                            <td>
                                                <strong>₱<?php echo number_format($advance['advance_balance'], 2); ?></strong>
                                            </td>
                                            <td>₱<?php echo number_format($advance['rent_amount'], 2); ?></td>
                                            <td>
                                                <span class="badge <?php echo $statusClass; ?>">
                                                    <?php echo $monthsCovered; ?> month<?php echo $monthsCovered != 1 ? 's' : ''; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $advance['last_advance_date'] ? date('M d, Y', strtotime($advance['last_advance_date'])) : 'N/A'; ?></td>
                                            <td>
                                                <a href="tenant_view.php?id=<?php echo $advance['lease_id']; ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i> View Details
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
function runBillingAutomation() {
    if (confirm('This will process all pending bills and apply advance payments. Continue?')) {
        // Create a simple AJAX request to run the billing automation
        fetch('run_billing_automation.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Billing automation completed successfully!');
                location.reload();
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            alert('Error running billing automation: ' + error);
        });
    }
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
