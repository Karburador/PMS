<?php
/**
 * Parking Management
 * Admin page for managing parking spaces and assignments
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Parking Management';

try {
    $db = Database::getInstance();
    
    // First, get all parking spaces
    $stmt = $db->prepare("SELECT * FROM parking_spaces ORDER BY type, code");
    $stmt->execute();
    $parkingSpaces = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Debug: Log the count
    // error_log("Parking spaces loaded: " . count($parkingSpaces));
    
    // Get parking assignments separately (exclude cancelled invoices)
    $stmt = $db->prepare("
        SELECT pa.*, usr.name as tenant_name, l.unit_id, u.unit_code
        FROM parking_assignments pa
        JOIN leases l ON pa.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        LEFT JOIN invoices i ON l.id = i.lease_id AND i.invoice_type = 'parking'
        WHERE pa.status = 'active' 
        AND (i.id IS NULL OR i.status != 'void')
    ");
    $stmt->execute();
    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Create assignment lookup
    $assignmentLookup = [];
    foreach ($assignments as $assignment) {
        $assignmentLookup[$assignment['parking_space_id']] = $assignment;
    }
    
    // Merge parking spaces with assignments
    foreach ($parkingSpaces as $index => $space) {
        if (isset($assignmentLookup[$space['id']])) {
            $assignment = $assignmentLookup[$space['id']];
            $parkingSpaces[$index]['lease_id'] = $assignment['lease_id'];
            $parkingSpaces[$index]['monthly_fee'] = $assignment['monthly_fee'];
            $parkingSpaces[$index]['start_date'] = $assignment['start_date'];
            $parkingSpaces[$index]['assignment_status'] = $assignment['status'];
            $parkingSpaces[$index]['tenant_name'] = $assignment['tenant_name'];
            $parkingSpaces[$index]['unit_id'] = $assignment['unit_id'];
            $parkingSpaces[$index]['unit_code'] = $assignment['unit_code'];
        } else {
            $parkingSpaces[$index]['lease_id'] = null;
            $parkingSpaces[$index]['monthly_fee'] = null;
            $parkingSpaces[$index]['start_date'] = null;
            $parkingSpaces[$index]['assignment_status'] = null;
            $parkingSpaces[$index]['tenant_name'] = null;
            $parkingSpaces[$index]['unit_id'] = null;
            $parkingSpaces[$index]['unit_code'] = null;
        }
    }
    
    // Group by type
    $carSpaces = [];
    $motorcycleSpaces = [];
    
    foreach ($parkingSpaces as $space) {
        if ($space['type'] === 'car') {
            $carSpaces[] = $space;
        } elseif ($space['type'] === 'motorcycle') {
            $motorcycleSpaces[] = $space;
        }
    }
    
    // Get statistics
    $availableCarCount = 0;
    $availableMotorcycleCount = 0;
    
    foreach ($carSpaces as $space) {
        if ($space['status'] === 'available') {
            $availableCarCount++;
        }
    }
    
    foreach ($motorcycleSpaces as $space) {
        if ($space['status'] === 'available') {
            $availableMotorcycleCount++;
        }
    }
    
    $stats = [
        'total_car' => count($carSpaces),
        'available_car' => $availableCarCount,
        'total_motorcycle' => count($motorcycleSpaces),
        'available_motorcycle' => $availableMotorcycleCount,
    ];
    
    // Debug: Log statistics
    // error_log("Stats: " . json_encode($stats));
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load parking data: ' . $e->getMessage());
    $parkingSpaces = [];
    $carSpaces = [];
    $motorcycleSpaces = [];
    $stats = ['total_car' => 0, 'available_car' => 0, 'total_motorcycle' => 0, 'available_motorcycle' => 0];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
    
    <div class="flex-1 flex flex-col overflow-hidden">
        <!-- Header -->
        <div class="bg-white shadow-sm border-b border-gray-200">
            <div class="px-3 py-2">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-lg font-bold text-gray-900">Parking</h1>
                        <p class="text-xs text-gray-600 mt-0.5">Manage parking spaces and assignments</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto">
            <div class="max-w-7xl mx-auto px-3 py-4">
                
                <!-- Statistics Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-4">
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-car-front text-blue-600 text-sm"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-xs font-medium text-gray-500">Total Car Slots</p>
                                <p class="text-xl font-semibold text-gray-900"><?php echo $stats['total_car']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-green-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-check-circle text-green-600 text-sm"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-xs font-medium text-gray-500">Available Car Slots</p>
                                <p class="text-xl font-semibold text-gray-900"><?php echo $stats['available_car']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-orange-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-bicycle text-orange-600 text-sm"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-xs font-medium text-gray-500">Total Motorcycle Slots</p>
                                <p class="text-xl font-semibold text-gray-900"><?php echo $stats['total_motorcycle']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-green-100 rounded-lg flex items-center justify-center">
                                <i class="bi bi-check-circle text-green-600 text-sm"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-xs font-medium text-gray-500">Available Motorcycle Slots</p>
                                <p class="text-xl font-semibold text-gray-900"><?php echo $stats['available_motorcycle']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Add Parking Spaces Section -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-4">
                    <div class="px-3 py-2 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-plus-circle text-green-600 mr-1"></i>Add Parking Spaces
                        </h3>
                    </div>
                    <div class="p-3">
                        <form method="POST" action="add_parking_spaces.php" class="space-y-3">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label for="car_count" class="block text-xs font-medium text-gray-700 mb-1">Add Car Spaces</label>
                                    <div class="flex items-center space-x-2">
                                        <input type="number" id="car_count" name="car_count" min="0" max="20" value="0" class="w-16 px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-xs">
                                        <span class="text-xs text-gray-500">spaces (CAR09, CAR10, etc.)</span>
                                    </div>
                                </div>
                                <div>
                                    <label for="motorcycle_count" class="block text-xs font-medium text-gray-700 mb-1">Add Motorcycle Spaces</label>
                                    <div class="flex items-center space-x-2">
                                        <input type="number" id="motorcycle_count" name="motorcycle_count" min="0" max="20" value="0" class="w-16 px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-xs">
                                        <span class="text-xs text-gray-500">spaces (MC11, MC12, etc.)</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                    <i class="bi bi-plus-circle mr-1"></i>Add Spaces
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Car Parking Spaces -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-4">
                    <div class="px-3 py-2 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-car-front text-blue-600 mr-1"></i>Car Parking Spaces
                        </h3>
                    </div>
                    <div class="p-3">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                            <?php foreach ($carSpaces as $space): ?>
                            <div class="border border-gray-200 rounded-lg p-2 <?php echo $space['status'] === 'available' ? 'bg-green-50 border-green-200' : 'bg-red-50 border-red-200'; ?>">
                                <div class="flex items-center justify-between mb-1">
                                    <h4 class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($space['code']); ?></h4>
                                    <div class="flex items-center space-x-1">
                                        <span class="px-1 py-0.5 text-xs font-medium rounded-full <?php echo $space['status'] === 'available' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                            <?php echo ucfirst($space['status']); ?>
                                        </span>
                                        <?php if ($space['status'] === 'available' && $space['assignment_status'] !== 'active'): ?>
                                        <button onclick="deleteParkingSpace('<?php echo $space['id']; ?>', '<?php echo htmlspecialchars($space['code']); ?>')" class="text-red-600 hover:text-red-800 transition-colors" title="Delete Space">
                                            <i class="bi bi-trash text-sm"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <?php if ($space['assignment_status'] === 'active'): ?>
                                    <div class="text-xs text-gray-600">
                                        <p><strong>Tenant:</strong> <?php echo htmlspecialchars($space['tenant_name']); ?></p>
                                        <p><strong>Unit:</strong> <?php echo htmlspecialchars($space['unit_code']); ?></p>
                                        <p><strong>Fee:</strong> ₱<?php echo number_format($space['monthly_fee'], 0); ?>/month</p>
                                        <p><strong>Since:</strong> <?php echo formatDate($space['start_date']); ?></p>
                                    </div>
                                <?php else: ?>
                                    <div class="text-xs text-gray-500">
                                        <p>Available for assignment</p>
                                        <p class="font-medium text-green-600">₱2,500/month</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Motorcycle Parking Spaces -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                    <div class="px-3 py-2 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-bicycle text-orange-600 mr-1"></i>Motorcycle Parking Spaces
                        </h3>
                    </div>
                    <div class="p-3">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
                            <?php foreach ($motorcycleSpaces as $space): ?>
                            <div class="border border-gray-200 rounded-lg p-2 <?php echo $space['status'] === 'available' ? 'bg-green-50 border-green-200' : 'bg-red-50 border-red-200'; ?>">
                                <div class="flex items-center justify-between mb-1">
                                    <h4 class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($space['code']); ?></h4>
                                    <div class="flex items-center space-x-1">
                                        <span class="px-1 py-0.5 text-xs font-medium rounded-full <?php echo $space['status'] === 'available' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                            <?php echo ucfirst($space['status']); ?>
                                        </span>
                                        <?php if ($space['status'] === 'available' && $space['assignment_status'] !== 'active'): ?>
                                        <button onclick="deleteParkingSpace('<?php echo $space['id']; ?>', '<?php echo htmlspecialchars($space['code']); ?>')" class="text-red-600 hover:text-red-800 transition-colors" title="Delete Space">
                                            <i class="bi bi-trash text-sm"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <?php if ($space['assignment_status'] === 'active'): ?>
                                    <div class="text-xs text-gray-600">
                                        <p><strong>Tenant:</strong> <?php echo htmlspecialchars($space['tenant_name']); ?></p>
                                        <p><strong>Unit:</strong> <?php echo htmlspecialchars($space['unit_code']); ?></p>
                                        <p><strong>Fee:</strong> ₱<?php echo number_format($space['monthly_fee'], 0); ?>/month</p>
                                        <p><strong>Since:</strong> <?php echo formatDate($space['start_date']); ?></p>
                                    </div>
                                <?php else: ?>
                                    <div class="text-xs text-gray-500">
                                        <p>Available for assignment</p>
                                        <p class="font-medium text-green-600">₱800/month</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function deleteParkingSpace(spaceId, spaceCode) {
    if (confirm(`Are you sure you want to delete parking space ${spaceCode}? This action cannot be undone.`)) {
        // Create a form and submit it
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'delete_parking_space.php';
        
        const spaceIdInput = document.createElement('input');
        spaceIdInput.type = 'hidden';
        spaceIdInput.name = 'space_id';
        spaceIdInput.value = spaceId;
        
        const spaceCodeInput = document.createElement('input');
        spaceCodeInput.type = 'hidden';
        spaceCodeInput.name = 'space_code';
        spaceCodeInput.value = spaceCode;
        
        form.appendChild(spaceIdInput);
        form.appendChild(spaceCodeInput);
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
