<?php
/**
 * eLease - Unit View
 * Detailed view of a specific unit
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Unit Details';

// Get unit ID from URL
$unitId = $_GET['id'] ?? 0;

if (!$unitId) {
    setFlashMessage('error', 'Unit ID is required.');
    header('Location: units.php');
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get unit details with property and occupancy information
    $sql = "
        SELECT u.*,
               p.name as property_name,
               p.property_type,
               p.address as property_address,
               p.description as property_description,
               p.notes as property_notes,
               CASE WHEN l.id IS NOT NULL THEN 'Occupied' ELSE 'Available' END as occupancy_status,
               l.start_date as lease_start,
               l.end_date as lease_end,
               l.rent_amount as lease_rent,
               l.monthly_rent as lease_monthly_rent,
               l.deposit_amount as lease_deposit,
               l.advance_amount as lease_advance,
               l.cusa_amount as lease_cusa,
               l.initial_water_reading as lease_initial_water,
               l.last_water_reading as lease_last_water,
               l.payment_anniversary_day as lease_payment_day,
               l.lease_type as lease_type,
               usr.name as tenant_name,
               usr.email as tenant_email,
               usr.phone as tenant_phone,
               t.emergency_contact_name as tenant_emergency_name,
               t.emergency_contact_phone as tenant_emergency_phone,
               t.id_document_path as tenant_id_document,
               DATEDIFF(CURDATE(), l.start_date) as occupancy_days,
               DATEDIFF(l.end_date, CURDATE()) as days_until_expiry
        FROM units u
        LEFT JOIN properties p ON u.property_id = p.id
        LEFT JOIN leases l ON u.id = l.unit_id AND l.status = 'active'
        LEFT JOIN tenants t ON l.tenant_id = t.id
        LEFT JOIN users usr ON t.user_id = usr.id
        WHERE u.id = ?
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([$unitId]);
    $unit = $stmt->fetch();
    
    // Get statistics separately
    $pendingMaintenance = 0;
    $maintenance30d = 0;
    $pendingInvoices = 0;
    $pendingAmount = 0;
    
    try {
        // Get maintenance statistics
        $stmt = $db->prepare("SELECT COUNT(*) FROM maintenance_requests WHERE unit_id = ? AND status IN ('open', 'in_progress')");
        $stmt->execute([$unitId]);
        $pendingMaintenance = $stmt->fetchColumn();
        
        $stmt = $db->prepare("SELECT COUNT(*) FROM maintenance_requests WHERE unit_id = ? AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
        $stmt->execute([$unitId]);
        $maintenance30d = $stmt->fetchColumn();
        
        // Get invoice statistics
        $stmt = $db->prepare("SELECT COUNT(*) FROM invoices i JOIN leases l ON i.lease_id = l.id WHERE l.unit_id = ? AND i.status = 'unpaid'");
        $stmt->execute([$unitId]);
        $pendingInvoices = $stmt->fetchColumn();
        
        $stmt = $db->prepare("SELECT SUM(i.balance_due) FROM invoices i JOIN leases l ON i.lease_id = l.id WHERE l.unit_id = ? AND i.status = 'unpaid'");
        $stmt->execute([$unitId]);
        $pendingAmount = $stmt->fetchColumn() ?: 0;
    } catch (Exception $e) {
        // If statistics queries fail, use default values
    }
    
    if (!$unit) {
        setFlashMessage('error', 'Unit not found.');
        header('Location: units.php');
        exit;
    }
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load unit details: ' . $e->getMessage());
    header('Location: units.php');
    exit;
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-2 py-1">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-base font-bold text-gray-900 flex items-center">
                    <i class="bi bi-house mr-1 text-primary-600"></i>
                    Unit Details: <?php echo htmlspecialchars($unit['unit_code']); ?>
                </h1>
                <p class="text-xs text-gray-600"><?php echo htmlspecialchars($unit['property_name'] ?? 'Unknown Property'); ?></p>
            </div>
            <div class="mt-1 sm:mt-0 flex space-x-2">
                <a href="units.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Units
                </a>
                <div class="flex space-x-2">
                    <?php if ($unit['occupancy_status'] === 'Available'): ?>
                    <button type="button" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="editUnit(<?php echo htmlspecialchars(json_encode($unit)); ?>)">
                        <i class="bi bi-pencil mr-1"></i>
                        Edit Unit
                    </button>
                    <a href="tenant_add.php?unit_id=<?php echo $unit['id']; ?>" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                        <i class="bi bi-person-plus mr-1"></i>
                        Assign Tenant
                    </a>
                    <?php else: ?>
                    <button type="button" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" disabled>
                        <i class="bi bi-lock mr-1"></i>
                        Unit Occupied
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-2 py-1">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Main Content -->
    <div class="px-2 pb-2">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-2">
            <!-- Unit Information Card -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                    <div class="px-2 py-1 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-info-circle mr-1 text-primary-600"></i>
                            Unit Information
                        </h3>
                    </div>
                    <div class="p-2">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Unit No.</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['unit_code']); ?></p>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Property</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['property_name'] ?? 'Unknown'); ?></p>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Unit Type</label>
                                <p class="text-sm text-gray-900">
                                    <?php 
                                    switch($unit['unit_type']) {
                                        case 'residential_2br':
                                            echo 'Residential 2BR';
                                            break;
                                        case 'commercial':
                                            echo 'Commercial';
                                            break;
                                        case 'studio_type':
                                            echo 'Studio Type';
                                            break;
                                        case 'transient':
                                            echo 'Transient (Daily)';
                                            break;
                                        default:
                                            echo ucfirst($unit['unit_type']);
                                    }
                                    ?>
                                </p>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $unit['occupancy_status'] === 'Available' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                                    <i class="bi bi-<?php echo $unit['occupancy_status'] === 'Available' ? 'house-check' : 'house-door'; ?> mr-1"></i>
                                    <?php echo $unit['occupancy_status']; ?>
                                </span>
                            </div>
                            <?php if (!empty($unit['size_sqm']) && $unit['size_sqm'] > 0): ?>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Unit Area</label>
                                <p class="text-sm text-gray-900"><?php echo number_format($unit['size_sqm'], 1); ?> sqm</p>
                            </div>
                            <?php endif; ?>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Billing Frequency</label>
                                <p class="text-sm text-gray-900"><?php echo ucfirst($unit['billing_frequency']); ?></p>
                            </div>
                            <?php if (!empty($unit['electricity_meter_no'])): ?>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Electricity Meter No.</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['electricity_meter_no']); ?></p>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($unit['water_meter_no'])): ?>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Water Meter No.</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['water_meter_no']); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Rent Information -->
                        <div class="mt-2 pt-2 border-t border-gray-200">
                            <h4 class="text-sm font-semibold text-gray-900 mb-1">Rent Information</h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                <?php if ($unit['billing_frequency'] === 'monthly'): ?>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Monthly Rent</label>
                                    <p class="text-lg font-bold text-primary-600">₱<?php echo number_format($unit['monthly_rent'], 2); ?></p>
                                </div>
                                <?php else: ?>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Daily Rate</label>
                                    <p class="text-lg font-bold text-primary-600">₱<?php echo number_format($unit['daily_rate'], 2); ?></p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                
                <!-- Property Information Card -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 mt-2">
                    <div class="px-2 py-1 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-building mr-1 text-primary-600"></i>
                            Property Information
                        </h3>
                    </div>
                    <div class="p-2">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Property Name</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['property_name'] ?? 'Unknown'); ?></p>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Property Type</label>
                                <p class="text-sm text-gray-900"><?php echo ucfirst($unit['property_type'] ?? 'Unknown'); ?></p>
                            </div>
                            <?php if (!empty($unit['property_address'])): ?>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">Address</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['property_address']); ?></p>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($unit['property_description'])): ?>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">Description</label>
                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['property_description']); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Occupancy & Statistics Card -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                    <div class="px-2 py-1 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-people mr-1 text-primary-600"></i>
                            Occupancy & Statistics
                        </h3>
                    </div>
                    <div class="p-2">
                        <?php if ($unit['occupancy_status'] === 'Occupied' && $unit['tenant_name']): ?>
                            <div class="mb-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">Current Tenant</label>
                                <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($unit['tenant_name']); ?></p>
                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($unit['tenant_email']); ?></p>
                                <?php if (!empty($unit['tenant_phone'])): ?>
                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($unit['tenant_phone']); ?></p>
                                <?php endif; ?>
                                
                                <?php if (!empty($unit['tenant_emergency_name']) || !empty($unit['tenant_emergency_phone'])): ?>
                                <div class="mt-1 p-1 bg-red-50 border border-red-200 rounded-md">
                                    <label class="block text-xs font-medium text-red-700 mb-1">Emergency Contact</label>
                                    <?php if (!empty($unit['tenant_emergency_name'])): ?>
                                    <p class="text-xs text-red-800 font-semibold"><?php echo htmlspecialchars($unit['tenant_emergency_name']); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($unit['tenant_emergency_phone'])): ?>
                                    <p class="text-xs text-red-800"><?php echo htmlspecialchars($unit['tenant_emergency_phone']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="mb-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">Lease Period</label>
                                <p class="text-sm text-gray-900">
                                    <?php echo date('M d, Y', strtotime($unit['lease_start'])); ?> - 
                                    <?php echo date('M d, Y', strtotime($unit['lease_end'])); ?>
                                </p>
                                <p class="text-xs text-gray-500">
                                    <?php echo $unit['occupancy_days']; ?> days occupied
                                </p>
                                <?php if (!empty($unit['lease_payment_day'])): ?>
                                <p class="text-xs text-gray-500">
                                    Payment due on day <?php echo $unit['lease_payment_day']; ?> of each month
                                </p>
                                <?php endif; ?>
                                <?php if (!empty($unit['lease_type'])): ?>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $unit['lease_type'] === 'transient' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800'; ?>">
                                    <?php echo ucfirst($unit['lease_type']); ?> Lease
                                </span>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Lease Financial Details -->
                            <div class="mb-3 p-2 bg-blue-50 border border-blue-200 rounded-md">
                                <label class="block text-xs font-medium text-blue-700 mb-1">Lease Financial Details</label>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <?php if (!empty($unit['lease_deposit'])): ?>
                                    <div>
                                        <span class="text-blue-600">Deposit:</span>
                                        <span class="font-semibold text-blue-800">₱<?php echo number_format($unit['lease_deposit'], 2); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($unit['lease_advance'])): ?>
                                    <div>
                                        <span class="text-blue-600">Advance:</span>
                                        <span class="font-semibold text-blue-800">₱<?php echo number_format($unit['lease_advance'], 2); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($unit['lease_cusa'])): ?>
                                    <div>
                                        <span class="text-blue-600">CUSA:</span>
                                        <span class="font-semibold text-blue-800">₱<?php echo number_format($unit['lease_cusa'], 2); ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Water Reading Information -->
                            <?php if (!empty($unit['lease_initial_water']) || !empty($unit['lease_last_water'])): ?>
                            <div class="mb-3 p-2 bg-green-50 border border-green-200 rounded-md">
                                <label class="block text-xs font-medium text-green-700 mb-1">Water Readings</label>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <?php if (!empty($unit['lease_initial_water'])): ?>
                                    <div>
                                        <span class="text-green-600">Initial:</span>
                                        <span class="font-semibold text-green-800"><?php echo number_format($unit['lease_initial_water'], 2); ?> cu.m</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($unit['lease_last_water'])): ?>
                                    <div>
                                        <span class="text-green-600">Last:</span>
                                        <span class="font-semibold text-green-800"><?php echo number_format($unit['lease_last_water'], 2); ?> cu.m</span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($unit['days_until_expiry'] <= 30): ?>
                            <div class="mb-3 p-2 bg-yellow-50 border border-yellow-200 rounded-md">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <i class="bi bi-exclamation-triangle text-yellow-400 text-sm"></i>
                                    </div>
                                    <div class="ml-2">
                                        <p class="text-xs text-yellow-800">
                                            Lease expires in <?php echo $unit['days_until_expiry']; ?> days
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-house text-gray-400 text-3xl mb-2"></i>
                                <p class="text-sm text-gray-500">Unit is available for rent</p>
                                <a href="tenant_add.php?unit_id=<?php echo $unit['id']; ?>" class="inline-flex items-center px-3 py-1 mt-2 border border-transparent rounded-md text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                    <i class="bi bi-person-plus mr-1"></i>
                                    Assign Tenant
                                </a>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Statistics -->
                        <div class="mt-4 pt-3 border-t border-gray-200">
                            <h4 class="text-sm font-semibold text-gray-900 mb-2">Statistics</h4>
                            <div class="space-y-1">
                                <div class="flex justify-between items-center">
                                    <span class="text-xs text-gray-600">Pending Maintenance</span>
                                    <span class="text-xs font-semibold <?php echo $pendingMaintenance > 0 ? 'text-yellow-600' : 'text-gray-600'; ?>">
                                        <?php echo $pendingMaintenance; ?>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-xs text-gray-600">Maintenance This Month</span>
                                    <span class="text-xs font-semibold text-blue-600"><?php echo $maintenance30d; ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-xs text-gray-600">Pending Invoices</span>
                                    <span class="text-xs font-semibold <?php echo $pendingInvoices > 0 ? 'text-red-600' : 'text-gray-600'; ?>">
                                        <?php echo $pendingInvoices; ?>
                                    </span>
                                </div>
                                <?php if ($pendingAmount > 0): ?>
                                <div class="flex justify-between items-center">
                                    <span class="text-xs text-gray-600">Pending Amount</span>
                                    <span class="text-xs font-semibold text-red-600">₱<?php echo number_format($pendingAmount, 2); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Include the edit modal from units.php -->
<script>
function editUnit(unit) {
    // Redirect to units.php with edit parameter
    window.location.href = 'units.php?edit=' + unit.id;
}
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
