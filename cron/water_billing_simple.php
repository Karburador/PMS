<?php
/**
 * Simple Water Billing Management
 * Clean, working implementation of water billing
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Water Billing Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getInstance();
        
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'process_monthly_billing':
                    $billing_date = $_POST['billing_date'] ?? date('Y-m-d');
                    $water_rate = floatval($_POST['water_rate'] ?? getEffectiveWaterRate());
                    $selected_units = $_POST['selected_units'] ?? [];
                    $readings = $_POST['readings'] ?? [];
                    
                    if (empty($selected_units)) {
                        setFlashMessage('error', 'No units selected for monthly billing.');
                        break;
                    }
                    
                    $db->beginTransaction();
                    $processed = 0;
                    $errors = [];
                    
                    foreach ($selected_units as $lease_id) {
                        $lease_id = intval($lease_id);
                        $reading_data = $readings[$lease_id] ?? [];
                        $current_reading = floatval($reading_data['reading'] ?? 0);
                        
                        // Debug logging
                        error_log("Processing lease ID: $lease_id, reading data: " . print_r($reading_data, true) . ", current reading: $current_reading");
                        
                        if ($current_reading < 0) {
                            $errors[] = "Invalid reading for lease ID {$lease_id}: reading cannot be negative";
                            continue;
                        }
                        
                        if ($current_reading == 0) {
                            // Skip units with zero readings instead of treating as error
                            continue;
                        }
                        
                        // Get lease details
                        $lease = $db->fetch("
                            SELECT l.*, u.unit_code, t.id as tenant_id, us.id as user_id, us.name as tenant_name, us.email
                            FROM leases l
                            JOIN units u ON l.unit_id = u.id
                            JOIN tenants t ON l.tenant_id = t.id
                            JOIN users us ON t.user_id = us.id
                            WHERE l.id = ? AND l.status = 'active'
                            AND u.unit_type != 'transient'
                            AND (l.lease_type IS NULL OR l.lease_type != 'transient')
                        ", [$lease_id]);
                        
                        if (!$lease) {
                            $errors[] = "Active lease not found for ID {$lease_id}";
                            continue;
                        }
                        
                        // Get previous reading
                        $lastReading = $db->fetch("
                            SELECT current_reading FROM water_readings 
                            WHERE unit_id = ? 
                            ORDER BY reading_date DESC 
                            LIMIT 1
                        ", [$lease['unit_id']]);
                        
                        $previous_reading = $lastReading ? $lastReading['current_reading'] : ($lease['initial_water_reading'] ?? 0);
                        
                        if ($current_reading < $previous_reading) {
                            $errors[] = "Invalid reading for unit {$lease['unit_code']}: current {$current_reading} < previous {$previous_reading}";
                            continue;
                        }
                        
                        $consumption = $current_reading - $previous_reading;
                        $water_charge = $consumption * $water_rate;
                        
                        // Record water reading
                        $stmt = $db->prepare("
                            INSERT INTO water_readings (unit_id, reading_date, previous_reading, current_reading, consumption, rate_per_unit, total_amount, created_by, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $stmt->execute([
                            $lease['unit_id'],
                            $billing_date,
                            $previous_reading,
                            $current_reading,
                            $consumption,
                            $water_rate,
                            $water_charge,
                            $_SESSION['user_id']
                        ]);
                        
                        // Create invoice if there's a charge
                        if ($water_charge > 0) {
                            $invoiceNo = generateInvoiceNumber('water');
                            $dueDate = date('Y-m-d', strtotime('+7 days', strtotime($billing_date)));
                            
                            $stmt = $db->prepare("
                                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes, invoice_type)
                                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, ?, 'water')
                            ");
                            $stmt->execute([
                                $lease_id,
                                $invoiceNo,
                                $billing_date,
                                $dueDate,
                                $water_charge,
                                $water_charge,
                                'Water Consumption - ' . date('F Y', strtotime($billing_date))
                            ]);
                            $invoiceId = $db->getConnection()->lastInsertId();
                            
                            // Create invoice item
                            $stmt = $db->prepare("
                                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                                VALUES (?, 'water', ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $invoiceId,
                                'Water Consumption - ' . date('F Y', strtotime($billing_date)),
                                $consumption,
                                $water_rate,
                                $water_charge
                            ]);
                            
                            // Create ledger entry
                            createLedgerEntry($lease_id, 'debit', 'water', 'Water Consumption - ' . date('F Y', strtotime($billing_date)), $water_charge, $invoiceId, 'invoice', $billing_date);
                        }
                        
                        // Update lease
                        $db->query("
                            UPDATE leases 
                            SET last_water_reading = ?, updated_at = NOW()
                            WHERE id = ?
                        ", [$current_reading, $lease_id]);
                        
                        $processed++;
                    }
                    
                    if (!empty($errors)) {
                        $db->rollback();
                        setFlashMessage('error', 'Validation errors: ' . implode(', ', $errors));
                        break;
                    }
                    
                    if ($processed == 0) {
                        $db->rollback();
                        setFlashMessage('error', 'No units were processed. Please select units and enter valid readings.');
                        break;
                    }
                    
                    $db->commit();
                    setFlashMessage('success', "Monthly water billing completed successfully! {$processed} units processed for " . date('F Y', strtotime($billing_date)));
                    break;
                    
                case 'record_single_reading':
                    $lease_id = intval($_POST['lease_id'] ?? 0);
                    $current_reading = floatval($_POST['current_reading'] ?? 0);
                    $reading_date = $_POST['reading_date'] ?? date('Y-m-d');
                    
                    // Debug logging
                    error_log("Single reading - Lease ID: $lease_id, Current reading: $current_reading, Date: $reading_date");
                    error_log("POST data: " . print_r($_POST, true));
                    
                    if (!$lease_id) {
                        setFlashMessage('error', 'Please select a unit.');
                        break;
                    }
                    
                    if ($current_reading < 0) {
                        setFlashMessage('error', 'Reading value cannot be negative.');
                        break;
                    }
                    
                    if ($current_reading == 0) {
                        setFlashMessage('error', 'Please enter a valid reading value.');
                        break;
                    }
                    
                    // Get lease details
                    $lease = $db->fetch("
                        SELECT l.*, u.unit_code, t.id as tenant_id, us.id as user_id, us.name as tenant_name, us.email
                        FROM leases l
                        JOIN units u ON l.unit_id = u.id
                        JOIN tenants t ON l.tenant_id = t.id
                        JOIN users us ON t.user_id = us.id
                        WHERE l.id = ? AND l.status = 'active'
                        AND u.unit_type != 'transient'
                        AND (l.lease_type IS NULL OR l.lease_type != 'transient')
                    ", [$lease_id]);
                    
                    if (!$lease) {
                        setFlashMessage('error', 'Active lease not found.');
                        break;
                    }
                    
                    $db->beginTransaction();
                    
                    // Get previous reading
                    $lastReading = $db->fetch("
                        SELECT current_reading FROM water_readings 
                        WHERE unit_id = ? 
                        ORDER BY reading_date DESC 
                        LIMIT 1
                    ", [$lease['unit_id']]);
                    
                    $previous_reading = $lastReading ? $lastReading['current_reading'] : ($lease['initial_water_reading'] ?? 0);
                    
                    if ($current_reading < $previous_reading) {
                        setFlashMessage('error', "Invalid reading. Current reading ({$current_reading}) cannot be less than previous reading ({$previous_reading}).");
                        $db->rollback();
                        break;
                    }
                    
                    $consumption = $current_reading - $previous_reading;
                    $rate = getEffectiveWaterRate();
                    $water_charge = $consumption * $rate;
                    
                    // Record water reading
                    $stmt = $db->prepare("
                        INSERT INTO water_readings (unit_id, reading_date, previous_reading, current_reading, consumption, rate_per_unit, total_amount, created_by, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([
                        $lease['unit_id'],
                        $reading_date,
                        $previous_reading,
                        $current_reading,
                        $consumption,
                        $rate,
                        $water_charge,
                        $_SESSION['user_id']
                    ]);
                    
                    // Create invoice if there's a charge
                    if ($water_charge > 0) {
                        $invoiceNo = generateInvoiceNumber('water');
                        $dueDate = date('Y-m-d', strtotime('+7 days', strtotime($reading_date)));
                        
                        $stmt = $db->prepare("
                            INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes, invoice_type)
                            VALUES (?, ?, ?, ?, 'unpaid', ?, ?, ?, 'water')
                        ");
                        $stmt->execute([
                            $lease_id,
                            $invoiceNo,
                            $reading_date,
                            $dueDate,
                            $water_charge,
                            $water_charge,
                            'Water Consumption - ' . date('F Y', strtotime($reading_date))
                        ]);
                        $invoiceId = $db->getConnection()->lastInsertId();
                        
                        // Create invoice item
                        $stmt = $db->prepare("
                            INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                            VALUES (?, 'water', ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $invoiceId,
                            'Water Consumption - ' . date('F Y', strtotime($reading_date)),
                            $consumption,
                            $rate,
                            $water_charge
                        ]);
                        
                        // Create ledger entry
                        createLedgerEntry($lease_id, 'debit', 'water', 'Water Consumption - ' . date('F Y', strtotime($reading_date)), $water_charge, $invoiceId, 'invoice', $reading_date);
                    }
                    
                    // Update lease
                    $db->query("
                        UPDATE leases 
                        SET last_water_reading = ?, updated_at = NOW()
                        WHERE id = ?
                    ", [$current_reading, $lease_id]);
                    
                    $db->commit();
                    setFlashMessage('success', "Water reading recorded successfully. Consumption: {$consumption} units, Charge: ₱{$water_charge}");
                    break;
            }
        }
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        setFlashMessage('error', 'Error: ' . $e->getMessage());
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Get active leases
$db = Database::getInstance();
$activeLeases = $db->fetchAll("
    SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name
    FROM leases l
    JOIN units u ON l.unit_id = u.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users us ON t.user_id = us.id
    WHERE l.status = 'active'
    AND u.unit_type != 'transient'
    AND (l.lease_type IS NULL OR l.lease_type != 'transient')
    ORDER BY u.unit_code
");

// Get recent water readings
$recentReadings = $db->fetchAll("
    SELECT wr.*, u.unit_code, us.name as tenant_name
    FROM water_readings wr
    JOIN units u ON wr.unit_id = u.id
    JOIN leases l ON l.unit_id = u.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users us ON t.user_id = us.id
    WHERE l.status = 'active'
    ORDER BY wr.reading_date DESC, wr.created_at DESC
    LIMIT 20
");

include __DIR__ . '/../views/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../views/sidebar.php'; ?>

        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between align-items-center pt-3 pb-2 mb-4">
                <div>
                    <h1 class="h2 mb-1">
                        <i class="bi bi-droplet me-2 text-primary"></i>Water Billing Management
                    </h1>
                    <p class="text-muted mb-0">Simple and reliable water billing system</p>
                </div>
                <div>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#monthlyBillingModal">
                        <i class="bi bi-calendar-month me-1"></i>Monthly Billing
                    </button>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#singleReadingModal">
                        <i class="bi bi-plus-circle me-1"></i>Single Reading
                    </button>
                </div>
            </div>

            <?php displayFlashMessage(); ?>

            <!-- Active Leases -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">Active Leases</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Unit</th>
                                    <th>Tenant</th>
                                    <th>Last Reading</th>
                                    <th>Lease Duration</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activeLeases as $lease): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($lease['unit_code']); ?></td>
                                        <td><?php echo htmlspecialchars($lease['tenant_name']); ?></td>
                                        <td><?php echo number_format($lease['last_water_reading'], 2); ?> m³</td>
                                        <td>
                                            <?php
                                            $startDate = new DateTime($lease['start_date']);
                                            $now = new DateTime();
                                            $diff = $startDate->diff($now);
                                            $months = ($diff->y * 12) + $diff->m;
                                            $days = $diff->d;
                                            
                                            if ($months > 0) {
                                                echo $months . ' months';
                                                if ($days > 0) {
                                                    echo ' ' . $days . ' days';
                                                }
                                            } else {
                                                echo $days . ' days';
                                            }
                                            ?>
                                        </td>
                                        <td><span class="badge bg-success">Active</span></td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-outline-primary" 
                                                    onclick="recordSingleReading(<?php echo $lease['id']; ?>, '<?php echo htmlspecialchars($lease['unit_code']); ?>', <?php echo $lease['last_water_reading']; ?>)">
                                                <i class="bi bi-droplet me-1"></i>Record Reading
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Recent Water Readings -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Recent Water Readings</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Unit</th>
                                    <th>Tenant</th>
                                    <th>Previous</th>
                                    <th>Current</th>
                                    <th>Consumption</th>
                                    <th>Rate</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentReadings)): ?>
                                    <tr><td colspan="8" class="text-center text-muted">No water readings found</td></tr>
                                <?php else: ?>
                                    <?php foreach ($recentReadings as $reading): ?>
                                        <tr>
                                            <td><?php echo formatDate($reading['reading_date']); ?></td>
                                            <td><?php echo htmlspecialchars($reading['unit_code']); ?></td>
                                            <td><?php echo htmlspecialchars($reading['tenant_name']); ?></td>
                                            <td><?php echo number_format($reading['previous_reading'], 2); ?></td>
                                            <td><?php echo number_format($reading['current_reading'], 2); ?></td>
                                            <td><?php echo number_format($reading['consumption'], 2); ?></td>
                                            <td>₱<?php echo number_format($reading['rate_per_unit'], 2); ?></td>
                                            <td>₱<?php echo number_format($reading['total_amount'], 2); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Monthly Billing Modal -->
<div class="modal fade" id="monthlyBillingModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" id="monthlyBillingForm">
                <input type="hidden" name="action" value="process_monthly_billing">
                
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Monthly Water Billing</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="billing_date" class="form-label">Billing Date</label>
                            <input type="date" class="form-control" id="billing_date" name="billing_date" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="water_rate" class="form-label">Water Rate (per m³)</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" class="form-control" id="water_rate" name="water_rate" 
                                       value="<?php echo getEffectiveWaterRate(); ?>" step="0.01" min="0" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Select Units to Process</label>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th width="5%">
                                            <input type="checkbox" id="select_all" onchange="toggleAllUnits()">
                                        </th>
                                        <th>Unit</th>
                                        <th>Tenant</th>
                                        <th>Last Reading</th>
                                        <th>Current Reading</th>
                                        <th>Consumption</th>
                                        <th>Charge</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($activeLeases as $lease): ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" class="unit-checkbox" name="selected_units[]" 
                                                       value="<?php echo $lease['id']; ?>" onchange="updateCalculations()">
                                            </td>
                                            <td><?php echo htmlspecialchars($lease['unit_code']); ?></td>
                                            <td><?php echo htmlspecialchars($lease['tenant_name']); ?></td>
                                            <td>
                                                <span id="last-reading-<?php echo $lease['id']; ?>">
                                                    <?php echo number_format($lease['last_water_reading'], 2); ?>
                                                </span> m³
                                            </td>
                                            <td>
                                                <input type="number" class="form-control form-control-sm current-reading" 
                                                       name="readings[<?php echo $lease['id']; ?>][reading]"
                                                       step="0.01" min="0" 
                                                       data-lease-id="<?php echo $lease['id']; ?>"
                                                       data-last-reading="<?php echo $lease['last_water_reading']; ?>"
                                                       onchange="calculateReading(<?php echo $lease['id']; ?>)">
                                            </td>
                                            <td>
                                                <span id="consumption-<?php echo $lease['id']; ?>">-</span>
                                            </td>
                                            <td>
                                                <span id="charge-<?php echo $lease['id']; ?>">-</span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <strong>Summary:</strong>
                        <span id="selected-count">0</span> units selected, 
                        <span id="total-charge">₱0.00</span> total charge
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="processBtn" disabled onclick="confirmMonthlyBilling()">
                        <i class="bi bi-play-circle me-1"></i>Process Monthly Billing
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Single Reading Modal -->
<div class="modal fade" id="singleReadingModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="singleReadingForm">
                <input type="hidden" name="action" value="record_single_reading">
                
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Record Single Water Reading</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="single_lease_id" class="form-label">Select Unit</label>
                        <select class="form-select" id="single_lease_id" name="lease_id" required>
                            <option value="">Choose unit...</option>
                            <?php foreach ($activeLeases as $lease): ?>
                                <option value="<?php echo $lease['id']; ?>" 
                                        data-last-reading="<?php echo $lease['last_water_reading']; ?>"
                                        data-unit-code="<?php echo htmlspecialchars($lease['unit_code']); ?>">
                                    <?php echo htmlspecialchars($lease['unit_code'] . ' - ' . $lease['tenant_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="single_reading_date" class="form-label">Reading Date</label>
                        <input type="date" class="form-control" id="single_reading_date" name="reading_date" 
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="single_current_reading" class="form-label">Current Reading (m³)</label>
                        <input type="number" class="form-control" id="single_current_reading" name="current_reading" 
                               step="0.01" min="0" required>
                        <div class="form-text">
                            Last reading: <span id="single_last_reading">-</span> m³
                        </div>
                    </div>
                    
                    <div class="alert alert-info" id="single_calculation" style="display: none;">
                        <strong>Calculation:</strong>
                        <div>Consumption: <span id="single_consumption">-</span> m³</div>
                        <div>Rate: ₱<span id="single_rate">-</span> per m³</div>
                        <div>Total Charge: ₱<span id="single_charge">-</span></div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-circle me-1"></i>Record Reading
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Simple and reliable JavaScript functions
function toggleAllUnits() {
    const selectAll = document.getElementById('select_all');
    const checkboxes = document.querySelectorAll('.unit-checkbox');
    
    checkboxes.forEach(checkbox => {
        checkbox.checked = selectAll.checked;
    });
    
    updateCalculations();
}

function updateCalculations() {
    const selectedUnits = document.querySelectorAll('.unit-checkbox:checked');
    const processBtn = document.getElementById('processBtn');
    
    // Enable/disable process button
    processBtn.disabled = selectedUnits.length === 0;
    
    // Update selected count
    document.getElementById('selected-count').textContent = selectedUnits.length;
    
    // Calculate total charge
    let totalCharge = 0;
    selectedUnits.forEach(checkbox => {
        const leaseId = checkbox.value;
        const chargeElement = document.getElementById('charge-' + leaseId);
        if (chargeElement && chargeElement.textContent !== '-') {
            const charge = parseFloat(chargeElement.textContent.replace('₱', '').replace(',', '')) || 0;
            totalCharge += charge;
        }
    });
    
    document.getElementById('total-charge').textContent = '₱' + totalCharge.toFixed(2);
}

function calculateReading(leaseId) {
    const input = document.querySelector(`input[data-lease-id="${leaseId}"]`);
    const lastReading = parseFloat(input.dataset.lastReading) || 0;
    const currentReading = parseFloat(input.value) || 0;
    const waterRate = parseFloat(document.getElementById('water_rate').value) || 80;
    
    // Check for invalid reading (current below last)
    if (currentReading > 0 && currentReading < lastReading) {
        // Highlight the input field to show error
        input.style.borderColor = '#dc3545';
        input.style.backgroundColor = '#fff5f5';
        
        // Show error message
        const consumptionElement = document.getElementById('consumption-' + leaseId);
        const chargeElement = document.getElementById('charge-' + leaseId);
        
        if (consumptionElement) consumptionElement.textContent = '❌ Invalid';
        if (chargeElement) chargeElement.textContent = '❌ Invalid';
        
        return;
    } else {
        // Reset styling if valid
        input.style.borderColor = '';
        input.style.backgroundColor = '';
    }
    
    if (currentReading > 0) {
        const consumption = Math.max(0, currentReading - lastReading);
        const charge = consumption * waterRate;
        
        document.getElementById('consumption-' + leaseId).textContent = consumption.toFixed(2);
        document.getElementById('charge-' + leaseId).textContent = '₱' + charge.toFixed(2);
    } else {
        document.getElementById('consumption-' + leaseId).textContent = '-';
        document.getElementById('charge-' + leaseId).textContent = '-';
    }
    
    updateCalculations();
}

function recordSingleReading(leaseId, unitCode, lastReading) {
    // Fill the single reading modal
    document.getElementById('single_lease_id').value = leaseId;
    document.getElementById('single_last_reading').textContent = lastReading.toFixed(2);
    
    // Show the modal
    const modal = new bootstrap.Modal(document.getElementById('singleReadingModal'));
    modal.show();
}

// Single reading modal handlers
document.getElementById('single_lease_id').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const lastReading = parseFloat(selectedOption.dataset.lastReading) || 0;
    document.getElementById('single_last_reading').textContent = lastReading.toFixed(2);
    document.getElementById('single_current_reading').value = '';
    document.getElementById('single_calculation').style.display = 'none';
});

document.getElementById('single_current_reading').addEventListener('input', function() {
    const leaseSelect = document.getElementById('single_lease_id');
    const selectedOption = leaseSelect.options[leaseSelect.selectedIndex];
    const lastReading = parseFloat(selectedOption.dataset.lastReading) || 0;
    const currentReading = parseFloat(this.value) || 0;
    const waterRate = 80; // Default rate
    
    if (currentReading > 0) {
        const consumption = Math.max(0, currentReading - lastReading);
        const charge = consumption * waterRate;
        
        document.getElementById('single_consumption').textContent = consumption.toFixed(2);
        document.getElementById('single_rate').textContent = waterRate.toFixed(2);
        document.getElementById('single_charge').textContent = charge.toFixed(2);
        document.getElementById('single_calculation').style.display = 'block';
    } else {
        document.getElementById('single_calculation').style.display = 'none';
    }
});

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    console.log('Water billing page loaded successfully');
    updateCalculations();
});

// Confirmation function for monthly billing
function confirmMonthlyBilling() {
    const selectedCount = document.getElementById('selected-count').textContent;
    const totalCharge = document.getElementById('total-charge').textContent;
    
    if (selectedCount === '0') {
        alert('Please select at least one unit to process.');
        return;
    }
    
    // Check for invalid readings (current reading below last reading)
    const selectedUnits = document.querySelectorAll('.unit-checkbox:checked');
    let invalidReadings = [];
    
    selectedUnits.forEach(checkbox => {
        const leaseId = checkbox.value;
        const row = checkbox.closest('tr');
        const lastReadingElement = row.querySelector('.last-reading');
        const currentReadingInput = row.querySelector('input[name*="readings"]');
        
        if (lastReadingElement && currentReadingInput) {
            const lastReading = parseFloat(lastReadingElement.textContent.replace(' m³', '')) || 0;
            const currentReading = parseFloat(currentReadingInput.value) || 0;
            
            if (currentReading < lastReading) {
                const unitCode = row.querySelector('td:first-child').textContent.trim();
                invalidReadings.push(`Unit ${unitCode}: Current reading (${currentReading}) is below last reading (${lastReading})`);
            }
        }
    });
    
    if (invalidReadings.length > 0) {
        alert('❌ Invalid readings detected:\n\n' + invalidReadings.join('\n') + '\n\nPlease check the meter readings. Current reading cannot be below the last reading.');
        return;
    }
    
    const confirmationMessage = `Are you sure you want to process monthly water billing?\n\n` +
        `📊 Summary:\n` +
        `• Units selected: ${selectedCount}\n` +
        `• Total charge: ${totalCharge}\n\n` +
        `This will create invoices for all selected units and cannot be undone.`;
    
    if (confirm(confirmationMessage)) {
        // Prevent double submission
        const submitButton = document.getElementById('processBtn');
        if (submitButton.disabled) {
            return; // Already submitting
        }
        
        // Disable the submit button to prevent double submission
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="bi bi-hourglass-split mr-2"></i>Processing...';
        
        // Submit the form
        document.getElementById('monthlyBillingForm').submit();
    }
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
