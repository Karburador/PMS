<?php
/**
 * eLease - Create Manual Invoice
 * Admin page for creating manual invoices for tenants
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Create Manual Invoice';
$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenantId = intval($_POST['tenant_id'] ?? 0);
    $invoiceType = $_POST['invoice_type'] ?? '';
    $amount = floatval($_POST['amount'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $dueDate = $_POST['due_date'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    
    // Validation
    if (!$tenantId) {
        $error = 'Please select a tenant.';
    } elseif (empty($invoiceType)) {
        $error = 'Please select an invoice type.';
    } elseif ($amount <= 0) {
        $error = 'Amount must be greater than 0.';
    } elseif (empty($description)) {
        $error = 'Description is required.';
    } elseif (empty($dueDate)) {
        $error = 'Due date is required.';
    } else {
        try {
            $db = Database::getInstance();
            $db->beginTransaction();
            
            // Get tenant and lease information
            $stmt = $db->prepare("
                SELECT t.*, u.name as tenant_name, u.email, l.id as lease_id, l.status as lease_status,
                       un.unit_code, un.monthly_rent
                FROM tenants t
                JOIN users u ON t.user_id = u.id
                LEFT JOIN leases l ON t.id = l.tenant_id AND l.status = 'active'
                LEFT JOIN units un ON l.unit_id = un.id
                WHERE t.id = ?
            ");
            $stmt->execute([$tenantId]);
            $tenant = $stmt->fetch();
            
            if (!$tenant) {
                throw new Exception('Tenant not found.');
            }
            
            if (!$tenant['lease_id']) {
                throw new Exception('Tenant does not have an active lease. Please create a lease first.');
            }
            
            // Generate invoice number using the new template
            $invoiceNo = generateInvoiceNumber('manual');
            
            // Create invoice
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes)
                VALUES (?, ?, CURDATE(), ?, 'unpaid', ?, ?, ?)
            ");
            $stmt->execute([
                $tenant['lease_id'],
                $invoiceNo,
                $dueDate,
                $amount,
                $amount,
                $notes
            ]);
            
            $invoiceId = $db->getConnection()->lastInsertId();
            
            // Add invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, ?, ?, 1, ?, ?)
            ");
            $stmt->execute([
                $invoiceId,
                $invoiceType,
                $description,
                $amount,
                $amount
            ]);
            
            $db->commit();
            
            $success = "Manual invoice created successfully! Invoice #{$invoiceNo} for {$tenant['tenant_name']} - ₱" . number_format($amount, 2);
            
            // Clear form data
            $_POST = [];
            
        } catch (Exception $e) {
            $db->rollback();
            $error = 'Failed to create invoice: ' . $e->getMessage();
        }
    }
}

// Get active tenants for dropdown
$tenants = [];
try {
    $db = Database::getInstance();
    $stmt = $db->prepare("
        SELECT t.id, u.name, u.email, un.unit_code, l.status as lease_status, l.id as lease_id
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        JOIN leases l ON t.id = l.tenant_id AND l.status = 'active'
        LEFT JOIN units un ON l.unit_id = un.id
        ORDER BY u.name
    ");
    $stmt->execute();
    $tenants = $stmt->fetchAll();
} catch (Exception $e) {
    $error = 'Failed to load tenants: ' . $e->getMessage();
}

include __DIR__ . '/../views/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../views/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="bi bi-plus-circle me-2"></i>Create Manual Invoice
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="invoices.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i>Back to Invoices
                    </a>
                </div>
            </div>
            
            <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            </div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="bi bi-receipt me-2"></i>Invoice Details
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="tenant_id" class="form-label">Tenant *</label>
                                        <select class="form-select" id="tenant_id" name="tenant_id" required>
                                            <option value="">Select a tenant...</option>
                                            <?php foreach ($tenants as $tenant): ?>
                                            <option value="<?php echo $tenant['id']; ?>" 
                                                    <?php echo (isset($_POST['tenant_id']) && $_POST['tenant_id'] == $tenant['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($tenant['name']); ?> 
                                                (<?php echo htmlspecialchars($tenant['unit_code']); ?>)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="invoice_type" class="form-label">Invoice Type *</label>
                                        <select class="form-select" id="invoice_type" name="invoice_type" required>
                                            <option value="">Select type...</option>
                                            <option value="rent" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'rent') ? 'selected' : ''; ?>>Rent</option>
                                            <option value="water" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'water') ? 'selected' : ''; ?>>Water Bill</option>
                                            <option value="advance" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'advance') ? 'selected' : ''; ?>>Advance Payment</option>
                                            <option value="deposit" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'deposit') ? 'selected' : ''; ?>>Security Deposit</option>
                                            <option value="maintenance" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'maintenance') ? 'selected' : ''; ?>>Maintenance</option>
                                            <option value="penalty" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'penalty') ? 'selected' : ''; ?>>Penalty</option>
                                            <option value="other" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'other') ? 'selected' : ''; ?>>Other</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="amount" class="form-label">Amount (₱) *</label>
                                        <input type="number" class="form-control" id="amount" name="amount" 
                                               step="0.01" min="0.01" 
                                               value="<?php echo htmlspecialchars($_POST['amount'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="due_date" class="form-label">Due Date *</label>
                                        <input type="date" class="form-control" id="due_date" name="due_date" 
                                               value="<?php echo htmlspecialchars($_POST['due_date'] ?? date('Y-m-d', strtotime('+7 days'))); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Description *</label>
                                    <input type="text" class="form-control" id="description" name="description" 
                                           placeholder="e.g., Monthly Rent - January 2024, Water Bill - December 2023"
                                           value="<?php echo htmlspecialchars($_POST['description'] ?? ''); ?>" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="notes" class="form-label">Notes (Optional)</label>
                                    <textarea class="form-control" id="notes" name="notes" rows="3" 
                                              placeholder="Additional notes or comments..."><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                    <a href="invoices.php" class="btn btn-outline-secondary me-md-2">Cancel</a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-plus-circle me-1"></i>Create Invoice
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="bi bi-info-circle me-2"></i>Payment Information
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info">
                                <h6><i class="bi bi-wallet2 me-1"></i>Accepted Payment Methods:</h6>
                                <ul class="mb-0">
                                    <li><strong>Cash</strong> - Direct cash payment</li>
                                    <li><strong>GCash QR</strong> - Digital payment via GCash</li>
                                </ul>
                            </div>
                            
                            <div class="alert alert-warning">
                                <h6><i class="bi bi-exclamation-triangle me-1"></i>Important Notes:</h6>
                                <ul class="mb-0 small">
                                    <li>Invoices are created as "unpaid" status</li>
                                    <li>Tenants can view and pay invoices in their portal</li>
                                    <li>Payments can be processed through the Payments page</li>
                                    <li>Receipts are automatically generated upon payment</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card mt-3">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="bi bi-lightning me-2"></i>Quick Actions
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <a href="billing_rent.php" class="btn btn-outline-primary">
                                    <i class="bi bi-lightning-charge me-1"></i>Generate Rent Invoices
                                </a>
                                <a href="billing_water.php" class="btn btn-outline-success">
                                    <i class="bi bi-droplet me-1"></i>Process Water Billing
                                </a>
                                <a href="payments.php" class="btn btn-outline-info">
                                    <i class="bi bi-credit-card me-1"></i>Process Payments
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
// Auto-fill description based on invoice type
document.getElementById('invoice_type').addEventListener('change', function() {
    const type = this.value;
    const descriptionField = document.getElementById('description');
    const currentDate = new Date();
    const monthYear = currentDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    
    if (type && !descriptionField.value) {
        switch(type) {
            case 'rent':
                descriptionField.value = `Monthly Rent - ${monthYear}`;
                break;
            case 'water':
                descriptionField.value = `Water Bill - ${monthYear}`;
                break;
            case 'advance':
                descriptionField.value = `Advance Payment - ${monthYear}`;
                break;
            case 'deposit':
                descriptionField.value = `Security Deposit - ${monthYear}`;
                break;
            case 'maintenance':
                descriptionField.value = `Maintenance Fee - ${monthYear}`;
                break;
            case 'penalty':
                descriptionField.value = `Late Payment Penalty - ${monthYear}`;
                break;
        }
    }
});

// Set default due date to 7 days from now
document.addEventListener('DOMContentLoaded', function() {
    const dueDateField = document.getElementById('due_date');
    if (!dueDateField.value) {
        const today = new Date();
        const dueDate = new Date(today.getTime() + (7 * 24 * 60 * 60 * 1000));
        dueDateField.value = dueDate.toISOString().split('T')[0];
    }
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
