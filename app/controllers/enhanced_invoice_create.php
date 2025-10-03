<?php
/**
 * eLease - Enhanced Manual Invoice Creation
 * Advanced invoice creation with specialized fields for different charge types
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Create Manual Invoice';

$errors = [];
$success = '';

// Get active leases for dropdown
try {
    $db = Database::getInstance();
    $activeLeases = $db->fetchAll("
        SELECT l.id, l.tenant_id, t.name as tenant_name, u.unit_code, l.status
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        WHERE l.status = 'active'
        ORDER BY t.name, u.unit_code
    ");
} catch (Exception $e) {
    $activeLeases = [];
    $errors[] = 'Failed to load leases: ' . $e->getMessage();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $leaseId = intval($_POST['lease_id'] ?? 0);
    $invoiceType = $_POST['invoice_type'] ?? '';
    $amount = floatval($_POST['amount'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $dueDate = $_POST['due_date'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    
    // Enhanced fields based on invoice type
    $priority = $_POST['priority'] ?? 'normal';
    $category = $_POST['category'] ?? '';
    $referenceId = $_POST['reference_id'] ?? '';
    $violationType = $_POST['violation_type'] ?? '';
    $violationDate = $_POST['violation_date'] ?? '';
    $damageDescription = $_POST['damage_description'] ?? '';
    $workOrderRef = $_POST['work_order_ref'] ?? '';
    $vendorInfo = $_POST['vendor_info'] ?? '';
    $emergencyFlag = isset($_POST['emergency_flag']) ? 1 : 0;
    $requiresApproval = isset($_POST['requires_approval']) ? 1 : 0;
    
    // Validation
    if (!$leaseId || empty($invoiceType) || $amount <= 0 || empty($description) || empty($dueDate)) {
        $errors[] = 'Please fill in all required fields.';
    }
    
    // Type-specific validation
    if ($invoiceType === 'maintenance' && empty($category)) {
        $errors[] = 'Maintenance category is required.';
    }
    
    if ($invoiceType === 'penalty' && empty($violationType)) {
        $errors[] = 'Violation type is required for penalty charges.';
    }
    
    if ($invoiceType === 'damage' && empty($damageDescription)) {
        $errors[] = 'Damage description is required for damage charges.';
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Get tenant and lease information
            $stmt = $db->prepare("
                SELECT t.*, u.name as tenant_name, u.email, l.id as lease_id, l.status as lease_status,
                       un.unit_code, un.monthly_rent
                FROM tenants t
                JOIN users u ON t.user_id = u.id
                LEFT JOIN leases l ON t.id = l.tenant_id AND l.status = 'active'
                LEFT JOIN units un ON l.unit_id = un.id
                WHERE l.id = ?
            ");
            $stmt->execute([$leaseId]);
            $tenant = $stmt->fetch();
            
            if (!$tenant) {
                throw new Exception('Lease not found.');
            }
            
            // Generate invoice number
            $invoiceNo = generateInvoiceNumber($invoiceType);
            
            // Enhanced description based on type
            $enhancedDescription = $description;
            if ($invoiceType === 'maintenance') {
                $enhancedDescription = "[{$category}] " . $description;
                if ($workOrderRef) {
                    $enhancedDescription .= " (WO: {$workOrderRef})";
                }
                if ($vendorInfo) {
                    $enhancedDescription .= " - Vendor: {$vendorInfo}";
                }
            } elseif ($invoiceType === 'penalty') {
                $enhancedDescription = "[{$violationType}] " . $description;
                if ($violationDate) {
                    $enhancedDescription .= " (Date: {$violationDate})";
                }
            } elseif ($invoiceType === 'damage') {
                $enhancedDescription = "[DAMAGE] " . $description;
                if ($damageDescription) {
                    $enhancedDescription .= " - {$damageDescription}";
                }
            }
            
            if ($emergencyFlag) {
                $enhancedDescription = "[EMERGENCY] " . $enhancedDescription;
            }
            
            // Create invoice with enhanced metadata
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                VALUES (?, ?, CURDATE(), ?, 'unpaid', ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $leaseId,
                $invoiceNo,
                $dueDate,
                $amount,
                $amount,
                $invoiceType,
                $notes
            ]);
            
            $invoiceId = $db->getConnection()->lastInsertId();
            
            // Add invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                VALUES (?, ?, ?, 1, ?, ?, NOW())
            ");
            $stmt->execute([
                $invoiceId,
                $invoiceType,
                $enhancedDescription,
                $amount,
                $amount
            ]);
            
            // Create enhanced ledger entry
            $ledgerDescription = $enhancedDescription;
            if ($referenceId) {
                $ledgerDescription .= " (Ref: {$referenceId})";
            }
            
            createLedgerEntry($leaseId, 'debit', $invoiceType, $ledgerDescription, $amount, $invoiceId, 'invoice', date('Y-m-d'));
            
            // Store additional metadata in notes or custom fields
            $metadata = [
                'priority' => $priority,
                'category' => $category,
                'reference_id' => $referenceId,
                'violation_type' => $violationType,
                'violation_date' => $violationDate,
                'damage_description' => $damageDescription,
                'work_order_ref' => $workOrderRef,
                'vendor_info' => $vendorInfo,
                'emergency_flag' => $emergencyFlag,
                'requires_approval' => $requiresApproval
            ];
            
            // Update invoice with metadata
            $stmt = $db->prepare("
                UPDATE invoices 
                SET notes = CONCAT(COALESCE(notes, ''), '\n\nMetadata: ', ?)
                WHERE id = ?
            ");
            $stmt->execute([json_encode($metadata), $invoiceId]);
            
            $db->commit();
            
            // Notify tenant
            notifyUser(
                $tenant['user_id'],
                "New Invoice Generated",
                "A new {$invoiceType} invoice ({$invoiceNo}) has been generated for your unit {$tenant['unit_code']}. Amount: " . formatCurrency($amount) . ". Due date: " . formatDate($dueDate),
                true
            );
            
            logAction($_SESSION['user_id'], 'create', 'invoices', $invoiceId, "Created enhanced {$invoiceType} invoice: {$invoiceNo}");
            setFlashMessage('success', "Enhanced invoice created successfully! Invoice #{$invoiceNo}");
            
            // Redirect to avoid resubmission
            header('Location: invoices.php');
            exit;
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            $errors[] = 'Failed to create invoice: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../views/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="bi bi-plus-circle mr-2"></i>Create Enhanced Manual Invoice
                </h1>
                <a href="invoices.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left mr-1"></i>Back to Invoices
                </a>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-body">
                    <form method="POST" id="enhancedInvoiceForm">
                        <div class="row">
                            <!-- Basic Information -->
                            <div class="col-md-6 mb-3">
                                <label for="lease_id" class="form-label">Lease *</label>
                                <select class="form-select" id="lease_id" name="lease_id" required>
                                    <option value="">Select a lease...</option>
                                    <?php foreach ($activeLeases as $lease): ?>
                                        <option value="<?php echo $lease['id']; ?>" <?php echo (isset($_POST['lease_id']) && $_POST['lease_id'] == $lease['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($lease['tenant_name']); ?> - 
                                            <?php echo htmlspecialchars($lease['unit_code']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="invoice_type" class="form-label">Invoice Type *</label>
                                <select class="form-select" id="invoice_type" name="invoice_type" required onchange="toggleSpecializedFields()">
                                    <option value="">Select type...</option>
                                    <option value="maintenance" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'maintenance') ? 'selected' : ''; ?>>Maintenance</option>
                                    <option value="penalty" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'penalty') ? 'selected' : ''; ?>>Penalty</option>
                                    <option value="damage" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'damage') ? 'selected' : ''; ?>>Damage Charge</option>
                                    <option value="late_fee" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'late_fee') ? 'selected' : ''; ?>>Late Fee</option>
                                    <option value="violation" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'violation') ? 'selected' : ''; ?>>Violation Fee</option>
                                    <option value="emergency" <?php echo (isset($_POST['invoice_type']) && $_POST['invoice_type'] == 'emergency') ? 'selected' : ''; ?>>Emergency Charge</option>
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
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="priority" class="form-label">Priority</label>
                                <select class="form-select" id="priority" name="priority">
                                    <option value="normal" <?php echo (isset($_POST['priority']) && $_POST['priority'] == 'normal') ? 'selected' : ''; ?>>Normal</option>
                                    <option value="high" <?php echo (isset($_POST['priority']) && $_POST['priority'] == 'high') ? 'selected' : ''; ?>>High</option>
                                    <option value="emergency" <?php echo (isset($_POST['priority']) && $_POST['priority'] == 'emergency') ? 'selected' : ''; ?>>Emergency</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="reference_id" class="form-label">Reference ID</label>
                                <input type="text" class="form-control" id="reference_id" name="reference_id" 
                                       placeholder="Related invoice, work order, etc."
                                       value="<?php echo htmlspecialchars($_POST['reference_id'] ?? ''); ?>">
                            </div>
                        </div>
                        
                        <!-- Maintenance-specific fields -->
                        <div id="maintenance_fields" class="specialized-fields" style="display: none;">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="category" class="form-label">Maintenance Category *</label>
                                    <select class="form-select" id="category" name="category">
                                        <option value="">Select category...</option>
                                        <option value="plumbing">Plumbing</option>
                                        <option value="electrical">Electrical</option>
                                        <option value="hvac">HVAC</option>
                                        <option value="appliance">Appliance</option>
                                        <option value="structural">Structural</option>
                                        <option value="cleaning">Cleaning</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="work_order_ref" class="form-label">Work Order Reference</label>
                                    <input type="text" class="form-control" id="work_order_ref" name="work_order_ref" 
                                           placeholder="WO-2024-001"
                                           value="<?php echo htmlspecialchars($_POST['work_order_ref'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="vendor_info" class="form-label">Vendor Information</label>
                                    <input type="text" class="form-control" id="vendor_info" name="vendor_info" 
                                           placeholder="Company name, contact person"
                                           value="<?php echo htmlspecialchars($_POST['vendor_info'] ?? ''); ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <div class="form-check mt-4">
                                        <input class="form-check-input" type="checkbox" id="emergency_flag" name="emergency_flag" value="1" 
                                               <?php echo (isset($_POST['emergency_flag'])) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="emergency_flag">
                                            Emergency Maintenance
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Penalty-specific fields -->
                        <div id="penalty_fields" class="specialized-fields" style="display: none;">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="violation_type" class="form-label">Violation Type *</label>
                                    <select class="form-select" id="violation_type" name="violation_type">
                                        <option value="">Select violation type...</option>
                                        <option value="late_payment">Late Payment</option>
                                        <option value="noise_violation">Noise Violation</option>
                                        <option value="property_damage">Property Damage</option>
                                        <option value="rule_violation">Rule Violation</option>
                                        <option value="unauthorized_occupant">Unauthorized Occupant</option>
                                        <option value="pet_violation">Pet Violation</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="violation_date" class="form-label">Violation Date</label>
                                    <input type="date" class="form-control" id="violation_date" name="violation_date" 
                                           value="<?php echo htmlspecialchars($_POST['violation_date'] ?? date('Y-m-d')); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Damage-specific fields -->
                        <div id="damage_fields" class="specialized-fields" style="display: none;">
                            <div class="row">
                                <div class="col-md-12 mb-3">
                                    <label for="damage_description" class="form-label">Damage Description *</label>
                                    <textarea class="form-control" id="damage_description" name="damage_description" rows="3" 
                                              placeholder="Detailed description of the damage..."><?php echo htmlspecialchars($_POST['damage_description'] ?? ''); ?></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="description" class="form-label">Description *</label>
                            <input type="text" class="form-control" id="description" name="description" 
                                   placeholder="Brief description of the charge"
                                   value="<?php echo htmlspecialchars($_POST['description'] ?? ''); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="notes" class="form-label">Notes (Optional)</label>
                            <textarea class="form-control" id="notes" name="notes" rows="3" 
                                      placeholder="Additional notes or comments..."><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="requires_approval" name="requires_approval" value="1" 
                                           <?php echo (isset($_POST['requires_approval'])) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="requires_approval">
                                        Requires Manager Approval
                                    </label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-end">
                            <a href="invoices.php" class="btn btn-secondary me-2">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-plus-circle mr-1"></i>Create Enhanced Invoice
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleSpecializedFields() {
    const invoiceType = document.getElementById('invoice_type').value;
    const maintenanceFields = document.getElementById('maintenance_fields');
    const penaltyFields = document.getElementById('penalty_fields');
    const damageFields = document.getElementById('damage_fields');
    
    // Hide all specialized fields
    maintenanceFields.style.display = 'none';
    penaltyFields.style.display = 'none';
    damageFields.style.display = 'none';
    
    // Show relevant fields based on type
    if (invoiceType === 'maintenance') {
        maintenanceFields.style.display = 'block';
    } else if (invoiceType === 'penalty') {
        penaltyFields.style.display = 'block';
    } else if (invoiceType === 'damage') {
        damageFields.style.display = 'block';
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    toggleSpecializedFields();
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
