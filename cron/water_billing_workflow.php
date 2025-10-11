<?php
/**
 * Water Billing Workflow Test Script
 * This script demonstrates the complete water billing workflow
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Water Billing Workflow Test';

// Handle workflow actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $db = Database::getInstance();
        
        switch ($_POST['action']) {
            case 'run_monthly_billing':
                // Run monthly water billing (like cron job)
                $result = runMonthlyWaterBilling();
                setFlashMessage('success', $result['message']);
                break;
                
            case 'test_reading_entry':
                // Test water reading entry
                $leaseId = intval($_POST['lease_id'] ?? 0);
                $currentReading = floatval($_POST['current_reading'] ?? 0);
                $readingDate = $_POST['reading_date'] ?? date('Y-m-d');
                
                if ($leaseId && $currentReading > 0) {
                    $result = testWaterReadingEntry($leaseId, $currentReading, $readingDate);
                    if ($result['success']) {
                        setFlashMessage('success', $result['message']);
                    } else {
                        setFlashMessage('error', $result['error']);
                    }
                } else {
                    setFlashMessage('error', 'Invalid lease ID or reading value');
                }
                break;
                
            case 'update_pending_bills':
                // Update pending bills with actual readings
                $result = updatePendingWaterBills();
                setFlashMessage('success', $result['message']);
                break;
        }
        
    } catch (Exception $e) {
        setFlashMessage('error', 'Error: ' . $e->getMessage());
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Get active leases for testing
$db = Database::getInstance();
$leases = $db->fetchAll("
    SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name
    FROM leases l
    JOIN units u ON l.unit_id = u.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users us ON t.user_id = us.id
    WHERE l.status = 'active'
    ORDER BY u.unit_code
");

// Get pending water bills
$pendingBills = $db->fetchAll("
    SELECT i.*, u.unit_code, us.name as tenant_name
    FROM invoices i
    JOIN leases l ON i.lease_id = l.id
    JOIN units u ON l.unit_id = u.id
    JOIN tenants t ON l.tenant_id = t.id
    JOIN users us ON t.user_id = us.id
    WHERE i.invoice_type = 'water' 
    AND i.status = 'unpaid'
    AND i.total_due = 0
    ORDER BY i.issue_date DESC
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
                        <i class="bi bi-droplet me-2 text-primary"></i>Water Billing Workflow Test
                    </h1>
                    <p class="text-muted mb-0">Test and demonstrate the complete water billing workflow</p>
                </div>
            </div>

            <?php displayFlashMessage(); ?>

            <!-- Workflow Actions -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">1. Run Monthly Billing</h5>
                        </div>
                        <div class="card-body">
                            <p class="card-text">Generate monthly water bills for all active leases (like cron job)</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="run_monthly_billing">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-play-circle me-1"></i>Run Monthly Billing
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">2. Test Reading Entry</h5>
                        </div>
                        <div class="card-body">
                            <p class="card-text">Test water reading entry for a specific lease</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="test_reading_entry">
                                <div class="mb-2">
                                    <select name="lease_id" class="form-select" required>
                                        <option value="">Select Lease</option>
                                        <?php foreach ($leases as $lease): ?>
                                            <option value="<?php echo $lease['id']; ?>">
                                                <?php echo htmlspecialchars($lease['unit_code'] . ' - ' . $lease['tenant_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <input type="number" name="current_reading" class="form-control" 
                                           placeholder="Current Reading" step="0.01" required>
                                </div>
                                <div class="mb-2">
                                    <input type="date" name="reading_date" class="form-control" 
                                           value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-plus-circle me-1"></i>Test Reading Entry
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">3. Update Pending Bills</h5>
                        </div>
                        <div class="card-body">
                            <p class="card-text">Update pending water bills with actual consumption</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_pending_bills">
                                <button type="submit" class="btn btn-warning">
                                    <i class="bi bi-arrow-clockwise me-1"></i>Update Pending Bills
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pending Water Bills -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">Pending Water Bills (₱0.00)</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($pendingBills)): ?>
                        <p class="text-muted">No pending water bills found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Invoice No</th>
                                        <th>Unit</th>
                                        <th>Tenant</th>
                                        <th>Issue Date</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pendingBills as $bill): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($bill['invoice_no']); ?></td>
                                            <td><?php echo htmlspecialchars($bill['unit_code']); ?></td>
                                            <td><?php echo htmlspecialchars($bill['tenant_name']); ?></td>
                                            <td><?php echo formatDate($bill['issue_date']); ?></td>
                                            <td><?php echo formatDate($bill['due_date']); ?></td>
                                            <td><?php echo getStatusBadge($bill['status']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Water Readings -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Recent Water Readings</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($recentReadings)): ?>
                        <p class="text-muted">No water readings found.</p>
                    <?php else: ?>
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
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mt-3">
                <a href="<?php echo SITE_URL; ?>billing_water.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Back to Water Billing
                </a>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>

<?php
/**
 * Run monthly water billing (like cron job)
 */
function runMonthlyWaterBilling()
{
    $db = Database::getInstance();
    
    try {
        $db->beginTransaction();
        
        // Get all active leases
        $leases = $db->fetchAll("
            SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name, us.email, us.id as user_id
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users us ON t.user_id = us.id
            WHERE l.status = 'active'
            AND u.unit_type != 'transient'
            AND (l.lease_type IS NULL OR l.lease_type != 'transient')
        ");
        
        $generatedBills = 0;
        $errors = [];
        
        foreach ($leases as $lease) {
            try {
                // Check if water bill already exists for this month
                $existingBill = $db->fetch("
                    SELECT id FROM invoices 
                    WHERE lease_id = ? 
                    AND invoice_type = 'water' 
                    AND YEAR(issue_date) = ? 
                    AND MONTH(issue_date) = ?
                ", [$lease['id'], date('Y'), date('m')]);
                
                if ($existingBill) {
                    continue; // Skip if bill already exists
                }
                
                // Get the last water reading for this unit
                $lastReading = $db->fetch("
                    SELECT current_reading FROM water_readings 
                    WHERE unit_id = ? 
                    ORDER BY reading_date DESC 
                    LIMIT 1
                ", [$lease['unit_id']]);
                
                $previousReading = $lastReading ? $lastReading['current_reading'] : ($lease['initial_water_reading'] ?? 0);
                $currentReading = $previousReading; // Same as previous until actual reading is taken
                $consumption = 0; // Will be updated when actual reading is taken
                $waterRate = getEffectiveWaterRate();
                $waterAmount = 0; // No charge until actual reading is taken
                
                // Calculate due date (13th of current month)
                $issueDate = date('Y-m-d');
                $today = new DateTime();
                $dueDate = $today->setDate($today->format('Y'), $today->format('m'), 13)->format('Y-m-d');
                
                // Create water bill invoice
                $invoiceNo = generateInvoiceNumber('water');
                $stmt = $db->prepare("
                    INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                    VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'water', ?, NOW())
                ");
                $stmt->execute([
                    $lease['id'],
                    $invoiceNo,
                    $issueDate,
                    $dueDate,
                    $waterAmount,
                    $waterAmount,
                    'Water Bill - ' . date('F Y')
                ]);
                $invoiceId = $db->getConnection()->lastInsertId();
                
                // Create invoice item
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                    VALUES (?, 'water', ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $invoiceId,
                    'Water Consumption - ' . date('F Y') . ' (Pending Reading)',
                    0, // qty will be updated when actual reading is taken
                    $waterRate,
                    $waterAmount
                ]);
                
                // Create ledger entry
                createLedgerEntry(
                    $lease['id'], 
                    'debit', 
                    'water', 
                    'Water Bill - ' . date('F Y'), 
                    $waterAmount, 
                    $invoiceId, 
                    'invoice', 
                    $issueDate
                );
                
                $generatedBills++;
                
            } catch (Exception $e) {
                $errors[] = "Failed to generate water bill for lease {$lease['id']}: " . $e->getMessage();
            }
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => "Generated {$generatedBills} water bills. Errors: " . count($errors)
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Test water reading entry
 */
function testWaterReadingEntry($leaseId, $currentReading, $readingDate)
{
    $db = Database::getInstance();
    
    try {
        $db->beginTransaction();
        
        // Get lease details
        $lease = $db->fetch("
            SELECT l.*, u.unit_code, t.id as tenant_id, us.id as user_id, us.name as tenant_name, us.email
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users us ON t.user_id = us.id
            WHERE l.id = ? AND l.status = 'active'
        ", [$leaseId]);
        
        if (!$lease) {
            throw new Exception('Active lease not found');
        }
        
        // Get the last water reading
        $lastReading = $db->fetch("
            SELECT current_reading FROM water_readings 
            WHERE unit_id = ? 
            ORDER BY reading_date DESC 
            LIMIT 1
        ", [$lease['unit_id']]);
        
        $previousReading = $lastReading ? $lastReading['current_reading'] : ($lease['initial_water_reading'] ?? 0);
        
        // Validate reading
        if ($currentReading < $previousReading) {
            throw new Exception("Current reading ({$currentReading}) cannot be less than previous reading ({$previousReading})");
        }
        
        $consumption = $currentReading - $previousReading;
        $rate = getEffectiveWaterRate();
        $waterCharge = $consumption * $rate;
        
        // Record water reading
        $stmt = $db->prepare("
            INSERT INTO water_readings (unit_id, reading_date, previous_reading, current_reading, consumption, rate_per_unit, total_amount, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $lease['unit_id'],
            $readingDate,
            $previousReading,
            $currentReading,
            $consumption,
            $rate,
            $waterCharge,
            $_SESSION['user_id']
        ]);
        
        // Update or create invoice
        $existingInvoice = $db->fetch("
            SELECT i.id, i.invoice_no, i.total_due, i.balance_due
            FROM invoices i
            WHERE i.lease_id = ? 
            AND i.invoice_type = 'water' 
            AND YEAR(i.issue_date) = ? 
            AND MONTH(i.issue_date) = ?
            ORDER BY i.created_at DESC
            LIMIT 1
        ", [$leaseId, date('Y', strtotime($readingDate)), date('m', strtotime($readingDate))]);
        
        if ($existingInvoice) {
            // Update existing invoice
            $newTotal = $waterCharge;
            $newBalance = $newTotal - $existingInvoice['total_due'] + $existingInvoice['balance_due'];
            
            $db->query("
                UPDATE invoices 
                SET total_due = ?, balance_due = ?, notes = ?, updated_at = NOW()
                WHERE id = ?
            ", [
                $newTotal,
                $newBalance,
                'Water Consumption - ' . date('F Y', strtotime($readingDate)),
                $existingInvoice['id']
            ]);
            
            // Update invoice item
            $db->query("
                UPDATE invoice_items 
                SET qty = ?, total = ?, description = ?
                WHERE invoice_id = ? AND kind = 'water'
            ", [
                $consumption,
                $waterCharge,
                'Water Consumption - ' . date('F Y', strtotime($readingDate)),
                $existingInvoice['id']
            ]);
            
            $invoiceId = $existingInvoice['id'];
            $invoiceNo = $existingInvoice['invoice_no'];
        } else {
            // Create new invoice
            $invoiceNo = generateInvoiceNumber('water');
            $stmt = $db->prepare("
                INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes, invoice_type)
                VALUES (?, ?, ?, ?, 'unpaid', ?, ?, ?, 'water')
            ");
            $dueDate = date('Y-m-d', strtotime('+7 days', strtotime($readingDate)));
            $stmt->execute([
                $leaseId,
                $invoiceNo,
                $readingDate,
                $dueDate,
                $waterCharge,
                $waterCharge,
                'Water Consumption - ' . date('F Y', strtotime($readingDate))
            ]);
            $invoiceId = $db->getConnection()->lastInsertId();
            
            // Create invoice item
            $stmt = $db->prepare("
                INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                VALUES (?, 'water', ?, ?, ?, ?)
            ");
            $stmt->execute([
                $invoiceId,
                'Water Consumption - ' . date('F Y', strtotime($readingDate)),
                $consumption,
                $rate,
                $waterCharge
            ]);
        }
        
        // Update ledger entry
        $db->query("
            UPDATE ledger_entries 
            SET amount = ?, description = ?
            WHERE lease_id = ? AND type = 'water' AND description LIKE ?
        ", [
            $waterCharge,
            'Water Consumption - ' . date('F Y', strtotime($readingDate)),
            $leaseId,
            '%Water Consumption%'
        ]);
        
        // Update lease
        $db->query("
            UPDATE leases 
            SET last_water_reading = ?, updated_at = NOW()
            WHERE id = ?
        ", [$currentReading, $leaseId]);
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => "Water reading recorded successfully for unit {$lease['unit_code']}. Consumption: {$consumption} units, Charge: ₱{$waterCharge}"
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Update pending water bills with actual consumption
 */
function updatePendingWaterBills()
{
    $db = Database::getInstance();
    
    try {
        // Get pending water bills
        $pendingBills = $db->fetchAll("
            SELECT i.*, l.unit_id, u.unit_code
            FROM invoices i
            JOIN leases l ON i.lease_id = l.id
            JOIN units u ON l.unit_id = u.id
            WHERE i.invoice_type = 'water' 
            AND i.status = 'unpaid'
            AND i.total_due = 0
        ");
        
        $updatedBills = 0;
        $errors = [];
        
        foreach ($pendingBills as $bill) {
            try {
                // Get the latest water reading for this unit
                $reading = $db->fetch("
                    SELECT * FROM water_readings 
                    WHERE unit_id = ? 
                    ORDER BY reading_date DESC 
                    LIMIT 1
                ", [$bill['unit_id']]);
                
                if (!$reading || $reading['total_amount'] == 0) {
                    continue; // Skip if no reading or zero amount
                }
                
                // Check if bill is overdue and calculate penalty
                $penaltyAmount = 0;
                $dueDate = new DateTime($bill['due_date']);
                $today = new DateTime();
                
                if ($today > $dueDate) {
                    $penaltyAmount = round($reading['total_amount'] * 0.05, 2); // 5% penalty on water amount only
                    
                    // Check if penalty already exists to avoid duplicates
                    $existingPenalty = $db->fetch("
                        SELECT COUNT(*) as penalty_count 
                        FROM invoice_items 
                        WHERE invoice_id = ? AND kind = 'penalty'
                    ", [$bill['id']]);
                    
                    if ((int)$existingPenalty['penalty_count'] === 0) {
                        // Add penalty item
                        $db->query("
                            INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                            VALUES (?, 'penalty', ?, 1, ?, ?, NOW())
                        ", [
                            $bill['id'],
                            'Late Payment Penalty (5%) - Water Bill',
                            $penaltyAmount,
                            $penaltyAmount
                        ]);
                        
                        // Update invoice penalty amount
                        $db->query("
                            UPDATE invoices 
                            SET penalty_amount = COALESCE(penalty_amount, 0) + ?, is_overdue = 1
                            WHERE id = ?
                        ", [$penaltyAmount, $bill['id']]);
                    }
                }
                
                // Update invoice notes first
                $db->query("
                    UPDATE invoices 
                    SET notes = ?, updated_at = NOW()
                    WHERE id = ?
                ", [
                    'Water Consumption - ' . date('F Y', strtotime($reading['reading_date'])),
                    $bill['id']
                ]);
                
                // Update invoice item
                $db->query("
                    UPDATE invoice_items 
                    SET qty = ?, total = ?, description = ?
                    WHERE invoice_id = ? AND kind = 'water'
                ", [
                    $reading['consumption'],
                    $reading['total_amount'],
                    'Water Consumption - ' . date('F Y', strtotime($reading['reading_date'])),
                    $bill['id']
                ]);
                
                // Recalculate invoice totals from all items
                $totalFromItems = $db->fetch("
                    SELECT SUM(total) as total_amount 
                    FROM invoice_items 
                    WHERE invoice_id = ?
                ", [$bill['id']]);
                
                $newTotal = (float)($totalFromItems['total_amount'] ?? 0);
                
                // Update invoice with recalculated totals
                $db->query("
                    UPDATE invoices 
                    SET total_due = ?, balance_due = ?
                    WHERE id = ?
                ", [$newTotal, $newTotal, $bill['id']]);
                
                // Update ledger entry
                $db->query("
                    UPDATE ledger_entries 
                    SET amount = ?, description = ?
                    WHERE lease_id = ? AND type = 'water' AND description LIKE ?
                ", [
                    $reading['total_amount'],
                    'Water Consumption - ' . date('F Y', strtotime($reading['reading_date'])),
                    $bill['lease_id'],
                    '%Water Consumption%'
                ]);
                
                $updatedBills++;
                
            } catch (Exception $e) {
                $errors[] = "Failed to update bill {$bill['invoice_no']}: " . $e->getMessage();
            }
        }
        
        return [
            'success' => true,
            'message' => "Updated {$updatedBills} pending water bills. Errors: " . count($errors)
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}
?>
