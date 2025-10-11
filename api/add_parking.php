<?php
/**
 * Add Parking to Existing Lease
 * Admin page for adding parking space to existing leases
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Add Parking to Lease';
$leaseId = intval($_GET['lease_id'] ?? 0);
$error = '';
$success = '';

// Get lease details
if (!$leaseId) {
    setFlashMessage('error', 'Invalid lease ID.');
    header('Location: leases.php');
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get lease details with tenant and unit info
    $stmt = $db->prepare("
        SELECT l.*, u_tenant.name as tenant_name, u.unit_code, p.name as property_name
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users u_tenant ON t.user_id = u_tenant.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        WHERE l.id = ? AND l.status = 'active'
    ");
    $stmt->execute([$leaseId]);
    $lease = $stmt->fetch();
    
    if (!$lease) {
        setFlashMessage('error', 'Lease not found or not active.');
        header('Location: leases.php');
        exit;
    }
    
    // Check if lease already has parking
    $stmt = $db->prepare("
        SELECT pa.*, ps.code, ps.type
        FROM parking_assignments pa
        JOIN parking_spaces ps ON pa.parking_space_id = ps.id
        WHERE pa.lease_id = ? AND pa.status = 'active'
    ");
    $stmt->execute([$leaseId]);
    $existingParking = $stmt->fetch();
    
    if ($existingParking) {
        setFlashMessage('error', 'This lease already has an active parking assignment.');
        header('Location: lease_view.php?id=' . $leaseId);
        exit;
    }
    
    // Get available parking slots
    $availableCarSlots = [];
    $availableMotorcycleSlots = [];
    
    $stmt = $db->prepare("SELECT id, code, type, status FROM parking_spaces WHERE type = 'car' AND status = 'available' ORDER BY code");
    $stmt->execute();
    $availableCarSlots = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $db->prepare("SELECT id, code, type, status FROM parking_spaces WHERE type = 'motorcycle' AND status = 'available' ORDER BY code");
    $stmt->execute();
    $availableMotorcycleSlots = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $parking_type = $_POST['parking_type'] ?? '';
        $parking_space_id = intval($_POST['parking_space_id'] ?? 0);
        
        // Validation
        $errors = [];
        if (empty($parking_type)) $errors[] = 'Parking type is required.';
        if (!$parking_space_id) $errors[] = 'Parking slot selection is required.';
        if (!in_array($parking_type, ['car', 'motorcycle'])) $errors[] = 'Invalid parking type selected.';
        
        if (empty($errors)) {
            try {
                $db->getConnection()->beginTransaction();
                
                // Get parking fee based on type
                $parking_fee = ($parking_type === 'car') ? 2500.00 : 800.00;
                
                // Reserve parking space
                $stmt = $db->prepare("
                    UPDATE parking_spaces 
                    SET status = 'reserved' 
                    WHERE id = ? AND status = 'available'
                ");
                $stmt->execute([$parking_space_id]);
                
                if ($stmt->rowCount() > 0) {
                    // Create parking assignment
                    $stmt = $db->prepare("
                        INSERT INTO parking_assignments (lease_id, parking_space_id, start_date, monthly_fee, status, created_at, updated_at)
                        VALUES (?, ?, CURDATE(), ?, 'active', NOW(), NOW())
                    ");
                    $stmt->execute([$leaseId, $parking_space_id, $parking_fee]);
                    $parkingAssignmentId = $db->getConnection()->lastInsertId();
                    
                    // Create parking invoice
                    $invNoParking = generateInvoiceNumber('parking');
                    $stmt = $db->prepare("
                        INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                        VALUES (?, ?, CURDATE(), CURDATE(), 'unpaid', ?, ?, 'parking', 'Parking Fee Invoice', NOW())
                    ");
                    $stmt->execute([
                        $leaseId,
                        $invNoParking,
                        $parking_fee,
                        $parking_fee
                    ]);
                    $parkingInvoiceId = $db->getConnection()->lastInsertId();
                    
                    // Add parking invoice item
                    $stmt = $db->prepare("
                        INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                        VALUES (?, 'parking', ?, 1, ?, ?, NOW())
                    ");
                    $description = "Parking Fee - " . ucfirst($parking_type) . " (₱" . number_format($parking_fee, 0) . "/month)";
                    $stmt->execute([$parkingInvoiceId, $description, $parking_fee, $parking_fee]);
                    
                    // Create ledger entry for parking invoice
                    createLedgerEntry($leaseId, 'debit', 'parking', $description, $parking_fee, $parkingInvoiceId, 'invoice', date('Y-m-d'));
                    
                    // Note: Notification system not implemented yet
                    
                    $db->getConnection()->commit();
                    
                    logAction($_SESSION['user_id'], 'create', 'parking_assignments', $parkingAssignmentId, 
                        "Added parking space to lease for tenant: {$lease['tenant_name']}");
                    
                    setFlashMessage('success', 'Parking space added successfully! Invoice created.');
                    header('Location: lease_view.php?id=' . $leaseId);
                    exit;
                    
                } else {
                    $error = 'Selected parking slot is no longer available.';
                }
                
            } catch (Exception $e) {
                $db->getConnection()->rollBack();
                $error = 'Failed to add parking space: ' . $e->getMessage();
            }
        } else {
            $error = implode('<br>', $errors);
        }
    }
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load data: ' . $e->getMessage());
    header('Location: leases.php');
    exit;
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <div class="flex-1 flex flex-col overflow-hidden">
        <!-- Header -->
        <div class="bg-white shadow-sm border-b border-gray-200">
            <div class="px-6 py-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">Add Parking Space</h1>
                        <p class="text-sm text-gray-600 mt-1">Add parking space to existing lease</p>
                    </div>
                    <div class="flex items-center space-x-3">
                        <a href="lease_view.php?id=<?php echo $leaseId; ?>" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                            <i class="bi bi-arrow-left mr-2"></i>Back to Lease
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto">
            <div class="max-w-4xl mx-auto px-6 py-8">
                
                <?php if ($error): ?>
                <div class="mb-6 bg-red-50 border border-red-200 rounded-lg p-4">
                    <div class="flex">
                        <i class="bi bi-exclamation-circle text-red-400 mr-3 mt-0.5"></i>
                        <div class="text-sm text-red-700"><?php echo $error; ?></div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                <div class="mb-6 bg-green-50 border border-green-200 rounded-lg p-4">
                    <div class="flex">
                        <i class="bi bi-check-circle text-green-400 mr-3 mt-0.5"></i>
                        <div class="text-sm text-green-700"><?php echo $success; ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Lease Information -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-6">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-900">Lease Information</h3>
                    </div>
                    <div class="px-6 py-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="text-sm font-medium text-gray-500">Tenant</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($lease['tenant_name']); ?></p>
                            </div>
                            <div>
                                <label class="text-sm font-medium text-gray-500">Unit</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($lease['unit_code']); ?> - <?php echo htmlspecialchars($lease['property_name']); ?></p>
                            </div>
                            <div>
                                <label class="text-sm font-medium text-gray-500">Monthly Rent</label>
                                <p class="text-sm text-gray-900">₱<?php echo number_format($lease['rent_amount'], 2); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Parking Selection Form -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-900">Select Parking Space</h3>
                        <p class="text-sm text-gray-600 mt-1">Choose a parking space for this lease</p>
                    </div>
                    
                    <form method="POST" class="px-6 py-6">
                        <div class="space-y-6">
                            <!-- Parking Type Selection -->
                            <div>
                                <label for="parking_type" class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="bi bi-car-front mr-1 text-gray-500"></i>Parking Type
                                </label>
                                <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" 
                                        id="parking_type" name="parking_type" required>
                                    <option value="">Select Type</option>
                                    <option value="car" data-fee="2500">Car (₱2,500/month) - <?php echo count($availableCarSlots); ?> available</option>
                                    <option value="motorcycle" data-fee="800">Motorcycle (₱800/month) - <?php echo count($availableMotorcycleSlots); ?> available</option>
                                </select>
                            </div>
                            
                            <!-- Available Slots -->
                            <div>
                                <label for="parking_space_id" class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="bi bi-geo-alt mr-1 text-gray-500"></i>Available Slots
                                </label>
                                <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" 
                                        id="parking_space_id" name="parking_space_id" required>
                                    <option value="">Select Slot</option>
                                </select>
                            </div>
                            
                            <!-- Fee Display -->
                            <div id="parking_fee_display" class="hidden bg-blue-50 border border-blue-200 rounded-lg p-4">
                                <div class="flex items-center">
                                    <i class="bi bi-info-circle text-blue-500 mr-2"></i>
                                    <div>
                                        <p class="text-sm font-medium text-blue-900">Monthly Parking Fee</p>
                                        <p class="text-lg font-semibold text-blue-900" id="parking_fee_amount">₱0</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="flex items-center justify-end space-x-3 mt-8 pt-6 border-t border-gray-200">
                            <a href="lease_view.php?id=<?php echo $leaseId; ?>" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500">
                                Cancel
                            </a>
                            <button type="submit" class="px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-plus-circle mr-2"></i>Add Parking Space
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const parkingTypeSelect = document.getElementById('parking_type');
    const parkingSpaceSelect = document.getElementById('parking_space_id');
    const parkingFeeDisplay = document.getElementById('parking_fee_display');
    const parkingFeeAmount = document.getElementById('parking_fee_amount');

    // Parking slots data from PHP
    const parkingSlots = {
        car: <?php echo json_encode($availableCarSlots); ?>,
        motorcycle: <?php echo json_encode($availableMotorcycleSlots); ?>
    };

    // Load available parking slots when type is selected
    parkingTypeSelect.addEventListener('change', function() {
        const selectedType = this.value;
        const selectedOption = this.options[this.selectedIndex];
        const fee = selectedOption.dataset.fee;
        
        // Clear previous options
        parkingSpaceSelect.innerHTML = '<option value="">Select Slot</option>';
        
        if (selectedType) {
            // Show fee
            parkingFeeAmount.textContent = '₱' + fee;
            parkingFeeDisplay.classList.remove('hidden');
            
            // Load available slots
            if (parkingSlots[selectedType] && parkingSlots[selectedType].length > 0) {
                parkingSlots[selectedType].forEach(slot => {
                    const option = document.createElement('option');
                    option.value = slot.id;
                    option.textContent = slot.code + ' (' + slot.status + ')';
                    parkingSpaceSelect.appendChild(option);
                });
            } else {
                parkingSpaceSelect.innerHTML = '<option value="">No slots available</option>';
            }
        } else {
            parkingFeeDisplay.classList.add('hidden');
        }
    });
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
