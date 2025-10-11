<?php
/**
 * Transient Management Controller
 * Handles daily transient unit bookings and billing
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Check authentication
if (!isLoggedIn()) {
    redirect(SITE_URL . 'login.php');
}

// Check if user has permission
if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'staff') {
    setFlashMessage('error', 'You do not have permission to access this page.');
    redirect(SITE_URL . 'dashboard.php');
}

$db = Database::getInstance();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'check_in':
                $unitId = $_POST['unit_id'] ?? 0;
                $tenantId = $_POST['tenant_id'] ?? 0;
                $checkInDate = $_POST['check_in_date'] ?? '';
                $checkOutDate = $_POST['check_out_date'] ?? '';
                $checkInTime = $_POST['check_in_time'] ?? '15:00';
                $checkOutTime = $_POST['check_out_time'] ?? '12:00';
                $notes = trim($_POST['notes'] ?? '');
                
                if (empty($unitId) || empty($tenantId) || empty($checkInDate) || empty($checkOutDate)) {
                    setFlashMessage('error', 'All required fields must be filled.');
                } else {
                    try {
                        // Get unit details
                        $unit = $db->fetch("SELECT * FROM units WHERE id = ? AND unit_type = 'transient'", [$unitId]);
                        if (!$unit) {
                            setFlashMessage('error', 'Invalid transient unit selected.');
                        } else {
                            // Calculate total days and amount
                            $checkIn = new DateTime($checkInDate);
                            $checkOut = new DateTime($checkOutDate);
                            $totalDays = $checkIn->diff($checkOut)->days;
                            $totalAmount = $totalDays * $unit['daily_rate'];
                            
                            // Create occupancy record
                            $stmt = $db->prepare("
                                INSERT INTO transient_occupancy 
                                (unit_id, tenant_id, check_in_date, check_out_date, check_in_time, check_out_time, 
                                 daily_rate, total_days, total_amount, notes) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $unitId, $tenantId, $checkInDate, $checkOutDate, $checkInTime, $checkOutTime,
                                $unit['daily_rate'], $totalDays, $totalAmount, $notes
                            ]);
                            
                            $occupancyId = $db->getConnection()->lastInsertId();
                            
                            // Create single consolidated billing record for the entire stay
                            $stmt = $db->prepare("
                                INSERT INTO transient_billing 
                                (occupancy_id, unit_id, tenant_id, billing_date, daily_rate, amount, status, billing_type) 
                                VALUES (?, ?, ?, ?, ?, ?, 'pending', 'consolidated')
                            ");
                            $stmt->execute([
                                $occupancyId, $unitId, $tenantId, $checkInDate, 
                                $unit['daily_rate'], $totalAmount
                            ]);
                            
                            // Update unit status to occupied
                            $db->query("UPDATE units SET status = 'occupied' WHERE id = ?", [$unitId]);
                            
                            logAction($_SESSION['user_id'], 'create', 'transient_occupancy', $occupancyId, 
                                "Checked in tenant to transient unit {$unit['unit_code']} for {$totalDays} days");
                            
                            setFlashMessage('success', 'Guest checked in successfully. Daily billing has been set up.');
                            header('Location: transient_management.php');
                            exit;
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to check in guest: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'check_out':
                $occupancyId = $_POST['occupancy_id'] ?? 0;
                
                if (empty($occupancyId)) {
                    setFlashMessage('error', 'Invalid occupancy record.');
                } else {
                    try {
                        // Update occupancy status
                        $db->query("UPDATE transient_occupancy SET status = 'completed' WHERE id = ?", [$occupancyId]);
                        
                        // Get unit ID to update status
                        $occupancy = $db->fetch("SELECT unit_id FROM transient_occupancy WHERE id = ?", [$occupancyId]);
                        if ($occupancy) {
                            $db->query("UPDATE units SET status = 'available' WHERE id = ?", [$occupancy['unit_id']]);
                        }
                        
                        logAction($_SESSION['user_id'], 'update', 'transient_occupancy', $occupancyId, 'Guest checked out');
                        
                        setFlashMessage('success', 'Guest checked out successfully.');
                        header('Location: transient_management.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to check out guest: ' . $e->getMessage());
                    }
                }
                break;
        }
    }
}

// Get transient units
$transientUnits = $db->fetchAll("
    SELECT u.*, p.name as property_name 
    FROM units u 
    LEFT JOIN properties p ON u.property_id = p.id 
    WHERE u.unit_type = 'transient' 
    ORDER BY u.unit_code
");

// Get active occupancies
$activeOccupancies = $db->fetchAll("
    SELECT t.*, u.unit_code, u.daily_rate, p.name as property_name,
           tn.name as tenant_name, tn.phone, tn.email
    FROM transient_occupancy t
    LEFT JOIN units u ON t.unit_id = u.id
    LEFT JOIN properties p ON u.property_id = p.id
    LEFT JOIN tenants tn ON t.tenant_id = tn.id
    WHERE t.status = 'active'
    ORDER BY t.check_in_date DESC
");

// Get tenants for check-in form
$tenants = $db->fetchAll("
    SELECT t.*, u.name as user_name, u.email as user_email
    FROM tenants t
    LEFT JOIN users u ON t.user_id = u.id
    ORDER BY t.name
");

// Get billing summary (exclude cancelled transactions)
$billingSummary = $db->fetch("
    SELECT 
        COUNT(*) as total_occupancies,
        SUM(total_amount) as total_revenue,
        AVG(total_amount) as avg_stay_amount,
        COUNT(CASE WHEN status = 'active' THEN 1 END) as active_occupancies
    FROM transient_occupancy 
    WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    AND status != 'cancelled'
");

// Get recent transactions
$recentTransactions = $db->fetchAll("
    SELECT tb.*, t.check_in_date, t.check_out_date, u.unit_code, tn.name as tenant_name
    FROM transient_billing tb
    LEFT JOIN transient_occupancy t ON tb.occupancy_id = t.id
    LEFT JOIN units u ON tb.unit_id = u.id
    LEFT JOIN tenants tn ON tb.tenant_id = tn.id
    ORDER BY tb.created_at DESC
    LIMIT 10
");

include __DIR__ . '/../views/header.php';
?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2">Transient Management</h1>
        <div class="btn-toolbar mb-2 mb-md-0">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#checkInModal">
                <i class="bi bi-plus-circle me-1"></i>Check In Guest
            </button>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="card-title"><?php echo $billingSummary['total_occupancies'] ?? 0; ?></h4>
                            <p class="card-text">Total Occupancies (30 days)</p>
                        </div>
                        <div class="align-self-center">
                            <i class="bi bi-calendar-check fs-1"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="card-title">₱<?php echo number_format($billingSummary['total_revenue'] ?? 0, 2); ?></h4>
                            <p class="card-text">Total Revenue (30 days)</p>
                        </div>
                        <div class="align-self-center">
                            <i class="bi bi-wallet2 fs-1"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6">
            <div class="card bg-warning text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="card-title"><?php echo $billingSummary['active_occupancies'] ?? 0; ?></h4>
                            <p class="card-text">Active Occupancies</p>
                        </div>
                        <div class="align-self-center">
                            <i class="bi bi-house-door fs-1"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="card-title">₱<?php echo number_format($billingSummary['avg_stay_amount'] ?? 0, 2); ?></h4>
                            <p class="card-text">Avg Stay Amount</p>
                        </div>
                        <div class="align-self-center">
                            <i class="bi bi-graph-up fs-1"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Active Occupancies -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Active Occupancies</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($activeOccupancies)): ?>
                        <div class="text-center py-4">
                            <i class="bi bi-house-door fs-1 text-muted"></i>
                            <p class="text-muted mt-2">No active occupancies</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Unit</th>
                                        <th>Guest</th>
                                        <th>Check In</th>
                                        <th>Check Out</th>
                                        <th>Days</th>
                                        <th>Total Amount</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($activeOccupancies as $occupancy): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($occupancy['unit_code']); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($occupancy['property_name']); ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($occupancy['tenant_name']); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($occupancy['phone']); ?></small>
                                            </td>
                                            <td>
                                                <?php echo date('M j, Y', strtotime($occupancy['check_in_date'])); ?>
                                                <br><small class="text-muted"><?php echo $occupancy['check_in_time']; ?></small>
                                            </td>
                                            <td>
                                                <?php echo date('M j, Y', strtotime($occupancy['check_out_date'])); ?>
                                                <br><small class="text-muted"><?php echo $occupancy['check_out_time']; ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-primary"><?php echo $occupancy['total_days']; ?> days</span>
                                            </td>
                                            <td>
                                                <strong>₱<?php echo number_format($occupancy['total_amount'], 2); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-success">Active</span>
                                            </td>
                                            <td>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="check_out">
                                                    <input type="hidden" name="occupancy_id" value="<?php echo $occupancy['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" 
                                                            onclick="return confirm('Check out this guest?')">
                                                        <i class="bi bi-box-arrow-right"></i> Check Out
                                                    </button>
                                                </form>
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

    <!-- Transient Units -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Transient Units</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php foreach ($transientUnits as $unit): ?>
                            <div class="col-md-4 mb-3">
                                <div class="card border <?php echo $unit['status'] === 'available' ? 'border-success' : 'border-warning'; ?>">
                                    <div class="card-body">
                                        <h6 class="card-title">
                                            <?php echo htmlspecialchars($unit['unit_code']); ?>
                                            <span class="badge bg-<?php echo $unit['status'] === 'available' ? 'success' : 'warning'; ?> ms-2">
                                                <?php echo ucfirst($unit['status']); ?>
                                            </span>
                                        </h6>
                                        <p class="card-text">
                                            <strong>Property:</strong> <?php echo htmlspecialchars($unit['property_name']); ?><br>
                                            <strong>Daily Rate:</strong> ₱<?php echo number_format($unit['daily_rate'], 2); ?><br>
                                            <strong>Type:</strong> <?php echo ucfirst($unit['unit_type']); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Check In Modal -->
<div class="modal fade" id="checkInModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Check In Guest</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="checkInForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="check_in">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="unit_id" class="form-label">Transient Unit *</label>
                            <select class="form-select" id="unit_id" name="unit_id" required>
                                <option value="">Select Unit</option>
                                <?php foreach ($transientUnits as $unit): ?>
                                    <?php if ($unit['status'] === 'available'): ?>
                                        <option value="<?php echo $unit['id']; ?>" data-daily-rate="<?php echo $unit['daily_rate']; ?>">
                                            <?php echo htmlspecialchars($unit['unit_code'] . ' - ' . $unit['property_name'] . ' (₱' . number_format($unit['daily_rate'], 2) . '/day)'); ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="tenant_id" class="form-label">Guest *</label>
                            <select class="form-select" id="tenant_id" name="tenant_id" required>
                                <option value="">Select Guest</option>
                                <?php foreach ($tenants as $tenant): ?>
                                    <option value="<?php echo $tenant['id']; ?>">
                                        <?php echo htmlspecialchars($tenant['name'] . ' (' . $tenant['phone'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="check_in_date" class="form-label">Check In Date *</label>
                            <input type="date" class="form-control" id="check_in_date" name="check_in_date" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="check_out_date" class="form-label">Check Out Date *</label>
                            <input type="date" class="form-control" id="check_out_date" name="check_out_date" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="check_in_time" class="form-label">Check In Time</label>
                            <input type="time" class="form-control" id="check_in_time" name="check_in_time" value="15:00">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="check_out_time" class="form-label">Check Out Time</label>
                            <input type="time" class="form-control" id="check_out_time" name="check_out_time" value="12:00">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="notes" class="form-label">Notes</label>
                        <textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Additional notes..."></textarea>
                    </div>
                    
                    <div class="alert alert-info">
                        <strong>Billing Information:</strong>
                        <div id="billing-info">
                            Select a unit and dates to see billing details.
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="confirmCheckIn()">Check In Guest</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    Confirm Check-In
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info">
                    <strong>Please review the following details before proceeding:</strong>
                </div>
                <div id="confirmationDetails"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" onclick="proceedWithCheckIn()">
                    <i class="bi bi-check-circle me-1"></i>
                    Confirm Check-In
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const unitSelect = document.getElementById('unit_id');
    const checkInDate = document.getElementById('check_in_date');
    const checkOutDate = document.getElementById('check_out_date');
    const billingInfo = document.getElementById('billing-info');
    
    function updateBillingInfo() {
        const selectedUnit = unitSelect.options[unitSelect.selectedIndex];
        const dailyRate = selectedUnit.dataset.dailyRate;
        const checkIn = new Date(checkInDate.value);
        const checkOut = new Date(checkOutDate.value);
        
        if (dailyRate && checkIn && checkOut && checkOut > checkIn) {
            const days = Math.ceil((checkOut - checkIn) / (1000 * 60 * 60 * 24));
            const totalAmount = days * parseFloat(dailyRate);
            
            billingInfo.innerHTML = `
                <strong>Daily Rate:</strong> ₱${parseFloat(dailyRate).toFixed(2)}<br>
                <strong>Duration:</strong> ${days} day(s)<br>
                <strong>Total Amount:</strong> ₱${totalAmount.toFixed(2)}
            `;
        } else {
            billingInfo.innerHTML = 'Select a unit and dates to see billing details.';
        }
    }
    
    unitSelect.addEventListener('change', updateBillingInfo);
    checkInDate.addEventListener('change', updateBillingInfo);
    checkOutDate.addEventListener('change', updateBillingInfo);
});

function confirmCheckIn() {
    // Get form data
    const unitSelect = document.getElementById('unit_id');
    const tenantSelect = document.getElementById('tenant_id');
    const checkInDate = document.getElementById('check_in_date').value;
    const checkOutDate = document.getElementById('check_out_date').value;
    const checkInTime = document.getElementById('check_in_time').value;
    const checkOutTime = document.getElementById('check_out_time').value;
    const notes = document.getElementById('notes').value;
    
    // Validate required fields
    if (!unitSelect.value || !tenantSelect.value || !checkInDate || !checkOutDate) {
        alert('Please fill in all required fields.');
        return;
    }
    
    // Get selected unit and tenant details
    const selectedUnit = unitSelect.options[unitSelect.selectedIndex];
    const selectedTenant = tenantSelect.options[tenantSelect.selectedIndex];
    const unitCode = selectedUnit.text.split(' - ')[0];
    const tenantName = selectedTenant.text.split(' (')[0];
    const dailyRate = parseFloat(selectedUnit.dataset.dailyRate);
    
    // Calculate duration and total
    const checkIn = new Date(checkInDate);
    const checkOut = new Date(checkOutDate);
    const days = Math.ceil((checkOut - checkIn) / (1000 * 60 * 60 * 24));
    const totalAmount = days * dailyRate;
    
    // Create confirmation details HTML
    const confirmationHTML = `
        <div class="row">
            <div class="col-md-6">
                <h6 class="text-primary">Unit Information</h6>
                <p><strong>Unit:</strong> ${unitCode}</p>
                <p><strong>Daily Rate:</strong> ₱${dailyRate.toFixed(2)}</p>
            </div>
            <div class="col-md-6">
                <h6 class="text-primary">Guest Information</h6>
                <p><strong>Guest:</strong> ${tenantName}</p>
            </div>
        </div>
        
        <hr>
        
        <div class="row">
            <div class="col-md-6">
                <h6 class="text-primary">Check-In Details</h6>
                <p><strong>Date:</strong> ${checkInDate}</p>
                <p><strong>Time:</strong> ${checkInTime}</p>
            </div>
            <div class="col-md-6">
                <h6 class="text-primary">Check-Out Details</h6>
                <p><strong>Date:</strong> ${checkOutDate}</p>
                <p><strong>Time:</strong> ${checkOutTime}</p>
            </div>
        </div>
        
        <hr>
        
        <div class="row">
            <div class="col-md-6">
                <h6 class="text-primary">Booking Summary</h6>
                <p><strong>Duration:</strong> ${days} day(s)</p>
                <p><strong>Total Amount:</strong> <span class="text-success fw-bold">₱${totalAmount.toFixed(2)}</span></p>
            </div>
            <div class="col-md-6">
                ${notes ? `
                <h6 class="text-primary">Notes</h6>
                <p><em>${notes}</em></p>
                ` : ''}
            </div>
        </div>
    `;
    
    // Populate confirmation modal
    document.getElementById('confirmationDetails').innerHTML = confirmationHTML;
    
    // Show confirmation modal
    const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
    confirmModal.show();
}

function proceedWithCheckIn() {
    // Close confirmation modal
    const confirmModal = bootstrap.Modal.getInstance(document.getElementById('confirmModal'));
    confirmModal.hide();
    
    // Submit the form
    document.getElementById('checkInForm').submit();
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
