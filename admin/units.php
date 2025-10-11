<?php
/**
 * eLease - Units Management
 * Admin page for managing rental units
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Units Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $propertyId = $_POST['property_id'] ?? 0;
                $unitCode = trim($_POST['unit_code'] ?? '');
                $sizeSqm = max(0, floatval($_POST['size_sqm'] ?? 0));
                $electricityMeterNo = trim($_POST['electricity_meter_no'] ?? '');
                $waterMeterNo = trim($_POST['water_meter_no'] ?? '');
                $unitType = $_POST['unit_type'] ?? 'residential_2br';
                $billingFrequency = $_POST['billing_frequency'] ?? 'monthly';
                $monthlyRent = max(0, floatval($_POST['monthly_rent'] ?? 0));
                $dailyRate = max(0, floatval($_POST['daily_rate'] ?? 0));
                $status = $_POST['status'] ?? 'available';
                
                // Validate based on unit type and billing frequency
                $errors = [];
                if (empty($unitCode) || $propertyId <= 0) {
                    $errors[] = 'Property and unit code are required.';
                }
                
                if ($unitType === 'transient' && $billingFrequency === 'daily' && $dailyRate <= 0) {
                    $errors[] = 'Daily rate is required for transient units.';
                } elseif ($billingFrequency === 'monthly' && $monthlyRent <= 0) {
                    $errors[] = 'Monthly rent is required for monthly billing.';
                }
                
                if (empty($errors)) {
                    try {
                        $db = Database::getInstance();
                        
                        // Check if unit code already exists
                        $stmt = $db->prepare("SELECT COUNT(*) as count FROM units WHERE unit_code = ?");
                        $stmt->execute([$unitCode]);
                        if ($stmt->fetch()['count'] > 0) {
                            setFlashMessage('error', 'Unit code already exists.');
                        } else {
                            $stmt = $db->prepare("INSERT INTO units (property_id, unit_code, size_sqm, electricity_meter_no, water_meter_no, unit_type, billing_frequency, monthly_rent, daily_rate, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                            $stmt->execute([$propertyId, $unitCode, $sizeSqm, $electricityMeterNo, $waterMeterNo, $unitType, $billingFrequency, $monthlyRent, $dailyRate, $status]);
                            
                            $unitId = $db->getConnection()->lastInsertId();
                            logAction($_SESSION['user_id'], 'create', 'units', $unitId, "Created unit: $unitCode");
                            
                            setFlashMessage('success', 'Unit added successfully.');
                            header('Location: units.php');
                            exit;
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to add unit: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'edit':
                $id = $_POST['id'] ?? 0;
                $propertyId = $_POST['property_id'] ?? 0;
                $unitCode = trim($_POST['unit_code'] ?? '');
                $sizeSqm = max(0, floatval($_POST['size_sqm'] ?? 0));
                $electricityMeterNo = trim($_POST['electricity_meter_no'] ?? '');
                $waterMeterNo = trim($_POST['water_meter_no'] ?? '');
                $unitType = $_POST['unit_type'] ?? 'residential_2br';
                $billingFrequency = $_POST['billing_frequency'] ?? 'monthly';
                $monthlyRent = max(0, floatval($_POST['monthly_rent'] ?? 0));
                $dailyRate = max(0, floatval($_POST['daily_rate'] ?? 0));
                $status = $_POST['status'] ?? 'available';
                
                // Validate based on unit type and billing frequency
                $errors = [];
                if (empty($unitCode) || $propertyId <= 0) {
                    $errors[] = 'Property and unit code are required.';
                }
                
                if ($unitType === 'transient' && $billingFrequency === 'daily' && $dailyRate <= 0) {
                    $errors[] = 'Daily rate is required for transient units.';
                } elseif ($billingFrequency === 'monthly' && $monthlyRent <= 0) {
                    $errors[] = 'Monthly rent is required for monthly billing.';
                }
                
                if (empty($errors)) {
                    try {
                        $db = Database::getInstance();
                        
                        // Check if unit is currently occupied
                        $stmt = $db->prepare("
                            SELECT COUNT(*) as count 
                            FROM leases l 
                            WHERE l.unit_id = ? AND l.status = 'active'
                        ");
                        $stmt->execute([$id]);
                        $isOccupied = $stmt->fetch()['count'] > 0;
                        
                        if ($isOccupied) {
                            setFlashMessage('error', 'Cannot edit occupied unit. Please wait until the lease expires or is terminated.');
                        } else {
                            // Check if unit code already exists (excluding current unit)
                            $stmt = $db->prepare("SELECT COUNT(*) as count FROM units WHERE unit_code = ? AND id != ?");
                            $stmt->execute([$unitCode, $id]);
                            if ($stmt->fetch()['count'] > 0) {
                                setFlashMessage('error', 'Unit code already exists.');
                            } else {
                                $stmt = $db->prepare("UPDATE units SET property_id = ?, unit_code = ?, size_sqm = ?, electricity_meter_no = ?, water_meter_no = ?, unit_type = ?, billing_frequency = ?, monthly_rent = ?, daily_rate = ?, status = ? WHERE id = ?");
                                $stmt->execute([$propertyId, $unitCode, $sizeSqm, $electricityMeterNo, $waterMeterNo, $unitType, $billingFrequency, $monthlyRent, $dailyRate, $status, $id]);
                                
                                logAction($_SESSION['user_id'], 'update', 'units', $id, "Updated unit: $unitCode");
                                
                                setFlashMessage('success', 'Unit updated successfully.');
                                header('Location: units.php');
                                exit;
                            }
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update unit: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'delete':
                $id = $_POST['id'] ?? 0;
                try {
                    $db = Database::getInstance();
                    
                    // Check if unit has active leases
                    $stmt = $db->prepare("SELECT COUNT(*) as count FROM leases WHERE unit_id = ? AND status = 'active'");
                    $stmt->execute([$id]);
                    $leaseCount = $stmt->fetch()['count'];
                    
                    if ($leaseCount > 0) {
                        setFlashMessage('error', 'Cannot delete unit with active leases.');
                    } else {
                        $stmt = $db->prepare("DELETE FROM units WHERE id = ?");
                        $stmt->execute([$id]);
                        
                        logAction($_SESSION['user_id'], 'delete', 'units', $id, 'Unit deleted');
                        setFlashMessage('success', 'Unit deleted successfully.');
                    }
                    
                    header('Location: units.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Failed to delete unit: ' . $e->getMessage());
                }
                break;
        }
    }
}

// Get property filter
$selectedPropertyId = $_GET['property_id'] ?? '';

// Get properties list for dropdown
try {
    $db = Database::getInstance();
    
    $stmt = $db->prepare("SELECT id, name, property_type FROM properties ORDER BY name");
    $stmt->execute();
    $properties = $stmt->fetchAll();
    
    // Get units list and statistics
    $whereClause = '';
    $params = [];
    
    if ($selectedPropertyId) {
        $whereClause = 'WHERE u.property_id = ?';
        $params[] = $selectedPropertyId;
    }
    
    // Get units with occupancy status and property information
    $sql = "
        SELECT u.*,
               p.name as property_name,
               p.property_type,
               CASE WHEN l.id IS NOT NULL THEN 'Occupied' ELSE 'Available' END as occupancy_status,
               l.start_date as lease_start,
               l.end_date as lease_end,
               usr.name as tenant_name,
               DATEDIFF(CURDATE(), l.start_date) as occupancy_days,
               DATEDIFF(l.end_date, CURDATE()) as days_until_expiry,
               (SELECT COUNT(*) FROM maintenance_requests mr WHERE mr.unit_id = u.id AND mr.status IN ('open', 'in_progress')) as pending_maintenance,
               (SELECT COUNT(*) FROM maintenance_requests mr WHERE mr.unit_id = u.id AND DATE(mr.created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) as maintenance_30d
        FROM units u
        LEFT JOIN properties p ON u.property_id = p.id
        LEFT JOIN leases l ON u.id = l.unit_id AND l.status = 'active'
        LEFT JOIN tenants t ON l.tenant_id = t.id
        LEFT JOIN users usr ON t.user_id = usr.id
        $whereClause
        ORDER BY p.name, u.unit_code
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $units = $stmt->fetchAll();
    
    // Calculate statistics
    $totalUnits = count($units);
    $availableUnits = count(array_filter($units, fn($u) => $u['occupancy_status'] === 'Available'));
    $occupiedUnits = $totalUnits - $availableUnits;
    $totalRent = array_sum(array_column($units, 'monthly_rent'));
    $averageRent = $totalUnits > 0 ? $totalRent / $totalUnits : 0;
    
} catch (Exception $e) {
    $error = 'Failed to load data: ' . $e->getMessage();
    $units = [];
    $totalUnits = $availableUnits = $occupiedUnits = $totalRent = $averageRent = 0;
}

include __DIR__ . '/../app/views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-3 py-2">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-lg font-bold text-gray-900 flex items-center">
                    <i class="bi bi-house mr-1 text-primary-600"></i>
                    Units Management
                    <?php if ($selectedPropertyId): ?>
                        <?php 
                        $selectedProperty = array_filter($properties, fn($p) => $p['id'] == $selectedPropertyId);
                        $selectedProperty = reset($selectedProperty);
                        ?>
                        <span class="text-sm font-normal text-gray-600 ml-1">- <?php echo htmlspecialchars($selectedProperty['name'] ?? 'Unknown Property'); ?></span>
                    <?php endif; ?>
                </h1>
                <p class="mt-0.5 text-xs text-gray-600">Manage your rental units and monitor occupancy</p>
            </div>
            <div class="mt-1 sm:mt-0">
                <button type="button" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-toggle="modal" data-bs-target="#addUnitModal">
                    <i class="bi bi-plus-circle mr-1"></i>
                    Add Unit
                </button>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-3 py-1">
        <?php displayFlashMessage(); ?>
        
        <?php if (!empty($error)): ?>
            <div class="bg-red-50 border border-red-200 rounded-md p-3 mb-3">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="bi bi-exclamation-triangle text-red-400"></i>
                    </div>
                    <div class="ml-2">
                        <p class="text-xs text-red-800"><?php echo htmlspecialchars($error); ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Statistics Cards -->
    <div class="px-3 pb-3">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
            <!-- Total Units -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Units</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $totalUnits; ?></p>
                        <p class="text-xs text-gray-500">All rental units</p>
                    </div>
                    <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-houses text-blue-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Available Units -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Available Units</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $availableUnits; ?></p>
                        <p class="text-xs text-gray-500">Ready for rent</p>
                    </div>
                    <div class="w-8 h-8 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-house-check text-green-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Occupied Units -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Occupied Units</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $occupiedUnits; ?></p>
                        <p class="text-xs text-gray-500">Currently rented</p>
                    </div>
                    <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-house-door text-yellow-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Total Properties -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Properties</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo count($properties); ?></p>
                        <p class="text-xs text-gray-500">Properties managed</p>
                    </div>
                    <div class="w-8 h-8 bg-indigo-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-building text-indigo-600 text-sm"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Property Filter -->
        <?php if (!empty($properties)): ?>
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-3">
            <div class="px-3 py-2 border-b border-gray-200 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-building mr-1 text-primary-600"></i>
                    Property Filter
                </h3>
                <button type="button" class="inline-flex items-center px-2 py-1 border border-primary-300 rounded-md text-xs font-medium text-primary-700 bg-primary-50 hover:bg-primary-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors duration-200" onclick="toggleSection('propertyFilterBody', this)">
                    <i class="bi bi-chevron-down mr-1"></i>
                    Show
                </button>
            </div>
            <div class="p-3 hidden" id="propertyFilterBody">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label for="propertyFilter" class="block text-xs font-medium text-gray-700 mb-1">Filter by Property</label>
                        <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" id="propertyFilter" onchange="filterByProperty()">
                            <option value="">All Properties</option>
                            <?php foreach ($properties as $property): ?>
                                <option value="<?php echo $property['id']; ?>" <?php echo $selectedPropertyId == $property['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($property['name'] . ' (' . ucfirst($property['property_type']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <a href="properties.php" class="inline-flex items-center px-2 py-1 border border-primary-300 rounded-md shadow-sm text-xs font-medium text-primary-700 bg-primary-50 hover:bg-primary-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                            <i class="bi bi-building mr-1"></i>
                            Manage Properties
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Search and Filter Section -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-3">
            <div class="px-3 py-2 border-b border-gray-200 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-search mr-1 text-primary-600"></i>
                    Search & Filter
                </h3>
                <button type="button" class="inline-flex items-center px-2 py-1 border border-primary-300 rounded-md text-xs font-medium text-primary-700 bg-primary-50 hover:bg-primary-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors duration-200" onclick="toggleSection('searchFilterBody', this)">
                    <i class="bi bi-chevron-down mr-1"></i>
                    Show
                </button>
            </div>
            <div class="p-3 hidden" id="searchFilterBody">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Search Units</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                <i class="bi bi-search text-gray-400 text-sm"></i>
                            </div>
                            <input type="text" class="block w-full pl-7 pr-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs" id="searchInput" placeholder="Search units...">
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                        <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" id="statusFilter">
                            <option value="">All Status</option>
                            <option value="available">Available</option>
                            <option value="occupied">Occupied</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Sort By</label>
                        <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" id="sortBy">
                            <option value="unit_code">Sort by Unit Code</option>
                            <option value="property_name">Sort by Property</option>
                            <option value="monthly_rent">Sort by Rent</option>
                            <option value="status">Sort by Status</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Actions</label>
                        <button class="w-full inline-flex items-center justify-center px-2 py-1 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="resetFilters()">
                            <i class="bi bi-arrow-clockwise mr-1"></i>
                            Reset
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Units Grid -->
        <div class="px-3">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3" id="unitsGrid">
                <?php if (empty($units)): ?>
                    <div class="col-span-full">
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                            <div class="text-center py-8">
                                <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="bi bi-house text-3xl text-gray-400"></i>
                                </div>
                                <h3 class="text-base font-medium text-gray-900 mb-2">No Units Found</h3>
                                <p class="text-sm text-gray-500 mb-4">Start by adding your first unit to get started.</p>
                                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-toggle="modal" data-bs-target="#addUnitModal">
                                    <i class="bi bi-plus-circle mr-1"></i>
                                    Add Your First Unit
                                </button>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($units as $unit): ?>
                        <div class="unit-card bg-white rounded-xl shadow-sm border border-gray-200 hover:shadow-md transition-shadow duration-200" 
                             data-unit-code="<?php echo strtolower($unit['unit_code']); ?>"
                             data-property-name="<?php echo strtolower($unit['property_name'] ?? ''); ?>"
                             data-status="<?php echo strtolower($unit['status']); ?>"
                             data-rent="<?php echo $unit['monthly_rent']; ?>">
                            
                            <!-- Card Header -->
                            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <!-- Status Indicator -->
                                        <div class="w-2.5 h-2.5 rounded-full mr-2 <?php echo $unit['occupancy_status'] === 'Available' ? 'bg-green-400' : 'bg-yellow-400'; ?>"></div>
                                        <div>
                                            <h3 class="text-base font-semibold text-white">
                                                <?php echo htmlspecialchars($unit['unit_code']); ?>
                                            </h3>
                                            <p class="text-xs text-primary-100"><?php echo htmlspecialchars($unit['property_name'] ?? 'Unknown Property'); ?></p>
                                        </div>
                                    </div>
                                    <div class="flex items-center space-x-1">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php 
                                            $unitType = $unit['unit_type'] ?? 'residential_2br';
                                            switch($unitType) {
                                                case 'transient':
                                                    echo 'bg-purple-100 text-purple-700 border border-purple-200';
                                                    break;
                                                case 'commercial':
                                                    echo 'bg-orange-100 text-orange-700 border border-orange-200';
                                                    break;
                                                case 'studio_type':
                                                    echo 'bg-green-100 text-green-700 border border-green-200';
                                                    break;
                                                case 'residential_2br':
                                                default:
                                                    echo 'bg-blue-100 text-blue-700 border border-blue-200';
                                                    break;
                                            }
                                        ?>">
                                            <i class="bi bi-<?php 
                                                switch($unitType) {
                                                    case 'transient':
                                                        echo 'clock';
                                                        break;
                                                    case 'commercial':
                                                        echo 'briefcase';
                                                        break;
                                                    case 'studio_type':
                                                        echo 'building';
                                                        break;
                                                    case 'residential_2br':
                                                    default:
                                                        echo 'house';
                                                        break;
                                                }
                                            ?> mr-1"></i>
                                            <?php 
                                                switch($unitType) {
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
                                                        echo 'Residential 2BR';
                                                        break;
                                                }
                                            ?>
                                        </span>
                                        <?php if ($unit['occupancy_status'] === 'Occupied'): ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-700 border border-yellow-200" title="Unit is occupied - editing is locked">
                                                <i class="bi bi-lock mr-1"></i>
                                                Locked
                                            </span>
                                        <?php endif; ?>
                                        <div class="dropdown">
                                            <button class="p-2 text-white hover:bg-white hover:bg-opacity-20 rounded-lg transition-colors duration-200" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions">
                                                <i class="bi bi-three-dots-vertical"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-lg" style="min-width: 200px;">
                                                <?php if ($unit['occupancy_status'] === 'Available'): ?>
                                                    <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="editUnit(<?php echo htmlspecialchars(json_encode($unit)); ?>)">
                                                        <i class="bi bi-pencil me-2 text-gray-400"></i>Edit Unit
                                                    </a></li>
                                                <?php else: ?>
                                                    <li><a class="dropdown-item d-flex align-items-center text-muted" href="#" onclick="showOccupiedUnitMessage()">
                                                        <i class="bi bi-lock me-2 text-gray-400"></i>Edit Unit (Locked)
                                                    </a></li>
                                                <?php endif; ?>
                                                <li><a class="dropdown-item d-flex align-items-center" href="unit_view.php?id=<?php echo $unit['id']; ?>">
                                                    <i class="bi bi-eye me-2 text-gray-400"></i>View Details
                                                </a></li>
                                                <?php if ($unit['occupancy_status'] === 'Available'): ?>
                                                    <li><a class="dropdown-item d-flex align-items-center" href="tenant_add.php?unit_id=<?php echo $unit['id']; ?>">
                                                        <i class="bi bi-person-plus me-2 text-gray-400"></i>Assign Tenant
                                                    </a></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><a class="dropdown-item d-flex align-items-center text-danger" href="#" onclick="deleteUnit(<?php echo $unit['id']; ?>, '<?php echo htmlspecialchars($unit['unit_code']); ?>')">
                                                        <i class="bi bi-trash me-2 text-red-400"></i>Delete Unit
                                                    </a></li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Card Body -->
                            <div class="p-4">
                                <!-- Rent and Status Row -->
                                <div class="grid grid-cols-2 gap-3 mb-3">
                                    <div class="text-center p-3 bg-gray-50 rounded-lg">
                                        <?php 
                                        $rate = 0;
                                        $period = '';
                                        if ($unit['unit_type'] === 'transient' || $unit['billing_frequency'] === 'daily') {
                                            $rate = $unit['daily_rate'] ?? 0;
                                            $period = 'Daily Rate';
                                        } else {
                                            $rate = $unit['monthly_rent'] ?? 0;
                                            $period = 'Monthly Rent';
                                        }
                                        ?>
                                        <div class="text-xl font-bold text-primary-600">₱<?php echo number_format($rate, 0); ?></div>
                                        <p class="text-xs text-gray-500 mt-1"><?php echo $period; ?></p>
                                    </div>
                                    <div class="text-center p-3">
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $unit['occupancy_status'] === 'Available' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                                            <i class="bi bi-<?php echo $unit['occupancy_status'] === 'Available' ? 'house-check' : 'house-door'; ?> mr-1"></i>
                                            <?php echo $unit['occupancy_status']; ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <!-- Size Information -->
                                <?php if (!empty($unit['size_sqm']) && $unit['size_sqm'] > 0): ?>
                                <div class="text-center p-2 bg-blue-50 rounded-lg mb-3">
                                    <div class="text-sm font-semibold text-blue-800"><?php echo number_format($unit['size_sqm'], 1); ?> sqm</div>
                                    <p class="text-xs text-blue-600">Unit Area</p>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Meter Information -->
                                <?php if (!empty($unit['electricity_meter_no']) || !empty($unit['water_meter_no'])): ?>
                                <div class="border-t border-gray-200 pt-3 mb-3">
                                    <div class="grid grid-cols-2 gap-2 text-center">
                                        <?php if (!empty($unit['electricity_meter_no'])): ?>
                                        <div class="p-2 bg-yellow-50 rounded-lg">
                                            <div class="text-xs font-semibold text-yellow-800"><?php echo htmlspecialchars($unit['electricity_meter_no']); ?></div>
                                            <p class="text-xs text-yellow-600">Electricity Meter</p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($unit['water_meter_no'])): ?>
                                        <div class="p-2 bg-blue-50 rounded-lg">
                                            <div class="text-xs font-semibold text-blue-800"><?php echo htmlspecialchars($unit['water_meter_no']); ?></div>
                                            <p class="text-xs text-blue-600">Water Meter</p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Occupancy Information -->
                                <?php if ($unit['occupancy_status'] === 'Occupied' && $unit['tenant_name']): ?>
                                    <div class="border-t border-gray-200 pt-3 mb-3">
                                        <div class="grid grid-cols-2 gap-3 text-center">
                                            <div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($unit['tenant_name']); ?></div>
                                                <p class="text-xs text-gray-500">Current Tenant</p>
                                            </div>
                                            <div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($unit['lease_end'])); ?></div>
                                                <p class="text-xs text-gray-500">Lease Ends</p>
                                            </div>
                                        </div>
                                        <?php if ($unit['days_until_expiry'] <= 30): ?>
                                            <div class="mt-2 bg-yellow-50 border border-yellow-200 rounded-md p-2">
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
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Maintenance Status -->
                                <?php if ($unit['pending_maintenance'] > 0 || $unit['maintenance_30d'] > 0): ?>
                                    <div class="border-t border-gray-200 pt-3">
                                        <div class="flex justify-between items-center">
                                            <div class="flex items-center">
                                                <i class="bi bi-tools text-yellow-500 mr-1 text-sm"></i>
                                                <span class="text-xs text-gray-600">Maintenance</span>
                                            </div>
                                            <div class="flex space-x-1">
                                                <?php if ($unit['pending_maintenance'] > 0): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                                        <?php echo $unit['pending_maintenance']; ?> Pending
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($unit['maintenance_30d'] > 0): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                                        <?php echo $unit['maintenance_30d']; ?> This Month
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Card Footer -->
                            <div class="px-4 py-3 border-t border-gray-200 bg-gray-50 rounded-b-xl">
                                <a href="unit_view.php?id=<?php echo $unit['id']; ?>" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                    <i class="bi bi-eye mr-1"></i>
                                    View Details
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


<!-- Add Unit Modal -->
<div class="modal fade" id="addUnitModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-white">Add New Unit</h3>
                        <button type="button" class="text-white hover:bg-white hover:bg-opacity-20 rounded-lg p-1.5 transition-colors duration-200" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg text-sm"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-4">
                    <div class="mb-4">
                        <label for="property_id" class="block text-xs font-medium text-gray-700 mb-1">Property *</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="property_id" name="property_id" required>
                            <option value="">Select Property</option>
                            <?php foreach ($properties as $property): ?>
                                <option value="<?php echo $property['id']; ?>">
                                    <?php echo htmlspecialchars($property['name'] . ' (' . ucfirst($property['property_type']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="unit_code" class="block text-xs font-medium text-gray-700 mb-1">Unit No. *</label>
                        <input type="text" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="unit_code" name="unit_code" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="size_sqm" class="block text-xs font-medium text-gray-700 mb-1">Unit Area (Sqm)</label>
                        <div class="relative">
                            <input type="number" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="size_sqm" name="size_sqm" step="0.01" min="0" placeholder="Enter unit area">
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                <span class="text-gray-500 text-sm">sqm</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="electricity_meter_no" class="block text-xs font-medium text-gray-700 mb-1">Electricity Meter No.</label>
                        <input type="text" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="electricity_meter_no" name="electricity_meter_no" placeholder="Enter electricity meter number">
                    </div>
                    
                    <div class="mb-4">
                        <label for="water_meter_no" class="block text-xs font-medium text-gray-700 mb-1">Water Meter No.</label>
                        <input type="text" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="water_meter_no" name="water_meter_no" placeholder="Enter water meter number">
                    </div>
                    
                    <div class="mb-4">
                        <label for="unit_type" class="block text-xs font-medium text-gray-700 mb-1">Unit Type *</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="unit_type" name="unit_type" onchange="toggleBillingFields()" required>
                            <option value="residential_2br">Residential 2BR</option>
                            <option value="commercial">Commercial</option>
                            <option value="studio_type">Studio Type</option>
                            <option value="transient">Transient (Daily)</option>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="billing_frequency" class="block text-xs font-medium text-gray-700 mb-1">Billing Frequency *</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="billing_frequency" name="billing_frequency" onchange="toggleBillingFields()" required>
                            <option value="monthly">Monthly</option>
                            <option value="daily">Daily</option>
                        </select>
                    </div>
                    
                    <!-- Monthly Rent Field -->
                    <div class="mb-4" id="monthly_rent_field">
                        <label for="monthly_rent" class="block text-xs font-medium text-gray-700 mb-1">Monthly Rent *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <span class="text-gray-500 text-sm">₱</span>
                            </div>
                            <input type="number" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="monthly_rent" name="monthly_rent" step="0.01" min="0" value="0">
                        </div>
                    </div>
                    
                    
                    <!-- Daily Rate Field -->
                    <div class="mb-4 hidden" id="daily_rate_field">
                        <label for="daily_rate" class="block text-xs font-medium text-gray-700 mb-1">Daily Rate *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <span class="text-gray-500 text-sm">₱</span>
                            </div>
                            <input type="number" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="daily_rate" name="daily_rate" step="0.01" min="0" value="1800">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="status" class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="status" name="status">
                            <option value="available">Available</option>
                            <option value="occupied">Occupied</option>
                        </select>
                    </div>
                </div>
                
                <div class="px-4 py-3 bg-gray-50 rounded-b-xl flex justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Add Unit
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Unit Modal -->
<div class="modal fade" id="editUnitModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <form method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-white">Edit Unit</h3>
                        <button type="button" class="text-white hover:bg-white hover:bg-opacity-20 rounded-lg p-1.5 transition-colors duration-200" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg text-sm"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-4">
                    <div class="mb-4">
                        <label for="edit_property_id" class="block text-xs font-medium text-gray-700 mb-1">Property *</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_property_id" name="property_id" required>
                            <option value="">Select Property</option>
                            <?php foreach ($properties as $property): ?>
                                <option value="<?php echo $property['id']; ?>">
                                    <?php echo htmlspecialchars($property['name'] . ' (' . ucfirst($property['property_type']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="edit_unit_code" class="block text-xs font-medium text-gray-700 mb-1">Unit No. *</label>
                        <input type="text" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_unit_code" name="unit_code" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="edit_size_sqm" class="block text-xs font-medium text-gray-700 mb-1">Unit Area (Sqm)</label>
                        <div class="relative">
                            <input type="number" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_size_sqm" name="size_sqm" step="0.01" min="0" placeholder="Enter unit area">
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                <span class="text-gray-500 text-sm">sqm</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="edit_electricity_meter_no" class="block text-xs font-medium text-gray-700 mb-1">Electricity Meter No.</label>
                        <input type="text" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_electricity_meter_no" name="electricity_meter_no" placeholder="Enter electricity meter number">
                    </div>
                    
                    <div class="mb-4">
                        <label for="edit_water_meter_no" class="block text-xs font-medium text-gray-700 mb-1">Water Meter No.</label>
                        <input type="text" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_water_meter_no" name="water_meter_no" placeholder="Enter water meter number">
                    </div>
                    
                    <div class="mb-4">
                        <label for="edit_unit_type" class="block text-xs font-medium text-gray-700 mb-1">Unit Type *</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_unit_type" name="unit_type" onchange="toggleEditBillingFields()" required>
                            <option value="residential_2br">Residential 2BR</option>
                            <option value="commercial">Commercial</option>
                            <option value="studio_type">Studio Type</option>
                            <option value="transient">Transient (Daily)</option>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="edit_billing_frequency" class="block text-xs font-medium text-gray-700 mb-1">Billing Frequency *</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_billing_frequency" name="billing_frequency" onchange="toggleEditBillingFields()" required>
                            <option value="monthly">Monthly</option>
                            <option value="daily">Daily</option>
                        </select>
                    </div>
                    
                    <!-- Monthly Rent Field -->
                    <div class="mb-4" id="edit_monthly_rent_field">
                        <label for="edit_monthly_rent_new" class="block text-xs font-medium text-gray-700 mb-1">Monthly Rent *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <span class="text-gray-500 text-sm">₱</span>
                            </div>
                            <input type="number" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_monthly_rent_new" name="monthly_rent" step="0.01" min="0" value="0">
                        </div>
                    </div>
                    
                    <!-- Daily Rate Field -->
                    <div class="mb-4 hidden" id="edit_daily_rate_field">
                        <label for="edit_daily_rate" class="block text-xs font-medium text-gray-700 mb-1">Daily Rate *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <span class="text-gray-500 text-sm">₱</span>
                            </div>
                            <input type="number" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_daily_rate" name="daily_rate" step="0.01" min="0" value="0">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="edit_status" class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="edit_status" name="status">
                            <option value="available">Available</option>
                            <option value="occupied">Occupied</option>
                        </select>
                    </div>
                </div>
                
                <div class="px-4 py-3 bg-gray-50 rounded-b-xl flex justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="bi bi-check-circle mr-1"></i>
                        Update Unit
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Custom styles for enhanced interactions */
.card-hover {
    transition: all 0.2s ease-in-out;
}

.card-hover:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
}

/* Modal enhancements */
.modal-content {
    border: none;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .unit-card {
        margin-bottom: 1rem;
    }
    
    .grid {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
// Enhanced search and filter functionality for modern design
document.addEventListener('DOMContentLoaded', function() {
    // Initialize event listeners
    const searchInput = document.getElementById('searchInput');
    const statusFilter = document.getElementById('statusFilter');
    const sortBy = document.getElementById('sortBy');
    
    if (searchInput) searchInput.addEventListener('input', filterUnits);
    if (statusFilter) statusFilter.addEventListener('change', filterUnits);
    if (sortBy) sortBy.addEventListener('change', sortUnits);
});

function toggleSection(sectionId, btn) {
    const el = document.getElementById(sectionId);
    if (!el) return;
    const isHidden = el.classList.contains('hidden');
    if (isHidden) {
        el.classList.remove('hidden');
        if (btn) {
            btn.innerHTML = '<i class="bi bi-chevron-up mr-1"></i>Hide';
        }
    } else {
        el.classList.add('hidden');
        if (btn) {
            btn.innerHTML = '<i class="bi bi-chevron-down mr-1"></i>Show';
        }
    }
}

function toggleBillingFields() {
    const unitType = document.getElementById('unit_type').value;
    const billingFrequency = document.getElementById('billing_frequency').value;
    
    // Hide all billing fields first
    document.getElementById('monthly_rent_field').classList.add('hidden');
    document.getElementById('daily_rate_field').classList.add('hidden');
    
    // Remove required attributes
    document.getElementById('monthly_rent').removeAttribute('required');
    document.getElementById('daily_rate').removeAttribute('required');
    
    // Show appropriate field based on unit type and billing frequency
    if (unitType === 'transient' || billingFrequency === 'daily') {
        document.getElementById('daily_rate_field').classList.remove('hidden');
        document.getElementById('daily_rate').setAttribute('required', 'required');
        // Auto-set billing frequency to daily for transient units
        if (unitType === 'transient') {
            document.getElementById('billing_frequency').value = 'daily';
        }
    } else {
        document.getElementById('monthly_rent_field').classList.remove('hidden');
        document.getElementById('monthly_rent').setAttribute('required', 'required');
    }
}

function toggleEditBillingFields() {
    const unitType = document.getElementById('edit_unit_type').value;
    const billingFrequency = document.getElementById('edit_billing_frequency').value;
    
    // Hide all billing fields first
    document.getElementById('edit_monthly_rent_field').classList.add('hidden');
    document.getElementById('edit_daily_rate_field').classList.add('hidden');
    
    // Remove required attributes
    document.getElementById('edit_monthly_rent_new').removeAttribute('required');
    document.getElementById('edit_daily_rate').removeAttribute('required');
    
    // Show appropriate field based on unit type and billing frequency
    if (unitType === 'transient' || billingFrequency === 'daily') {
        document.getElementById('edit_daily_rate_field').classList.remove('hidden');
        document.getElementById('edit_daily_rate').setAttribute('required', 'required');
        // Auto-set billing frequency to daily for transient units
        if (unitType === 'transient') {
            document.getElementById('edit_billing_frequency').value = 'daily';
        }
    } else {
        document.getElementById('edit_monthly_rent_field').classList.remove('hidden');
        document.getElementById('edit_monthly_rent_new').setAttribute('required', 'required');
    }
}

function filterUnits() {
    const searchTerm = document.getElementById('searchInput').value.toLowerCase();
    const statusFilter = document.getElementById('statusFilter').value.toLowerCase();
    const unitCards = document.querySelectorAll('.unit-card');
    
    unitCards.forEach(card => {
        const unitCode = card.dataset.unitCode;
        const propertyName = card.dataset.propertyName;
        const status = card.dataset.status;
        const matchesSearch = unitCode.includes(searchTerm) || propertyName.includes(searchTerm);
        const matchesStatus = !statusFilter || status === statusFilter;
        
        if (matchesSearch && matchesStatus) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
}

function filterByProperty() {
    const propertyId = document.getElementById('propertyFilter').value;
    if (propertyId) {
        window.location.href = `units.php?property_id=${propertyId}`;
    } else {
        window.location.href = 'units.php';
    }
}

function sortUnits() {
    const sortBy = document.getElementById('sortBy').value;
    const unitsGrid = document.getElementById('unitsGrid');
    const unitCards = Array.from(document.querySelectorAll('.unit-card'));
    
    unitCards.sort((a, b) => {
        let aValue, bValue;
        
        switch (sortBy) {
            case 'unit_code':
                aValue = a.dataset.unitCode;
                bValue = b.dataset.unitCode;
                break;
            case 'property_name':
                aValue = a.dataset.propertyName;
                bValue = b.dataset.propertyName;
                break;
            case 'monthly_rent':
                aValue = parseFloat(a.dataset.rent);
                bValue = parseFloat(b.dataset.rent);
                break;
            case 'status':
                aValue = a.dataset.status;
                bValue = b.dataset.status;
                break;
            default:
                return 0;
        }
        
        if (aValue < bValue) return -1;
        if (aValue > bValue) return 1;
        return 0;
    });
    
    // Re-append sorted cards
    unitCards.forEach(card => unitsGrid.appendChild(card));
}

function resetFilters() {
    document.getElementById('searchInput').value = '';
    document.getElementById('statusFilter').value = '';
    document.getElementById('sortBy').value = 'unit_code';
    
    const unitCards = document.querySelectorAll('.unit-card');
    unitCards.forEach(card => {
        card.style.display = 'block';
    });
    
    // Reset sort to original order
    sortUnits();
}

function editUnit(unit) {
    document.getElementById('edit_id').value = unit.id;
    document.getElementById('edit_property_id').value = unit.property_id;
    document.getElementById('edit_unit_code').value = unit.unit_code;
    document.getElementById('edit_size_sqm').value = unit.size_sqm || 0;
    document.getElementById('edit_electricity_meter_no').value = unit.electricity_meter_no || '';
    document.getElementById('edit_water_meter_no').value = unit.water_meter_no || '';
    document.getElementById('edit_monthly_rent_new').value = unit.monthly_rent || 0;
    
    // Set unit type and billing frequency
    const ut = document.getElementById('edit_unit_type');
    const bf = document.getElementById('edit_billing_frequency');
    if (ut) ut.value = unit.unit_type || 'residential_2br';
    if (bf) bf.value = unit.billing_frequency || 'monthly';
    
    // Set rate values
    document.getElementById('edit_daily_rate').value = unit.daily_rate || 0;
    
    // Toggle field visibility based on unit type and billing frequency
    toggleEditBillingFields();
    
    document.getElementById('edit_status').value = unit.status;
    
    new bootstrap.Modal(document.getElementById('editUnitModal'), {
        backdrop: 'static',
        keyboard: false
    }).show();
}

function deleteUnit(id, code) {
    if (confirm(`Are you sure you want to delete the unit "${code}"?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="${id}">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function showOccupiedUnitMessage() {
    alert('Cannot edit occupied unit. Please wait until the lease expires or is terminated before editing this unit.');
}
</script>


<?php include __DIR__ . '/../app/views/footer.php'; ?>
