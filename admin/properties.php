<?php
/**
 * eLease - Properties Management
 * Admin page for managing rental properties
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Properties Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $name = trim($_POST['name'] ?? '');
                $propertyType = $_POST['property_type'] ?? 'residential';
                $address = trim($_POST['address'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $notes = trim($_POST['notes'] ?? '');
                
                if (empty($name) || empty($address)) {
                    setFlashMessage('error', 'Property name and address are required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        
                        // Check if property name already exists
                        $stmt = $db->prepare("SELECT COUNT(*) as count FROM properties WHERE name = ?");
                        $stmt->execute([$name]);
                        if ($stmt->fetch()['count'] > 0) {
                            setFlashMessage('error', 'Property name already exists.');
                        } else {
                            $stmt = $db->prepare("INSERT INTO properties (name, property_type, address, description, notes) VALUES (?, ?, ?, ?, ?)");
                            $stmt->execute([$name, $propertyType, $address, $description, $notes]);
                            
                            $propertyId = $db->getConnection()->lastInsertId();
                            logAction($_SESSION['user_id'], 'create', 'properties', $propertyId, "Created property: $name");
                            
                            setFlashMessage('success', 'Property added successfully.');
                            header('Location: properties.php');
                            exit;
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to add property: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'edit':
                $id = $_POST['id'] ?? 0;
                $name = trim($_POST['name'] ?? '');
                $propertyType = $_POST['property_type'] ?? 'residential';
                $address = trim($_POST['address'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $notes = trim($_POST['notes'] ?? '');
                
                if (empty($name) || empty($address)) {
                    setFlashMessage('error', 'Property name and address are required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        
                        // Check if property name already exists (excluding current property)
                        $stmt = $db->prepare("SELECT COUNT(*) as count FROM properties WHERE name = ? AND id != ?");
                        $stmt->execute([$name, $id]);
                        if ($stmt->fetch()['count'] > 0) {
                            setFlashMessage('error', 'Property name already exists.');
                        } else {
                            $stmt = $db->prepare("UPDATE properties SET name = ?, property_type = ?, address = ?, description = ?, notes = ? WHERE id = ?");
                            $stmt->execute([$name, $propertyType, $address, $description, $notes, $id]);
                            
                            logAction($_SESSION['user_id'], 'update', 'properties', $id, "Updated property: $name");
                            
                            setFlashMessage('success', 'Property updated successfully.');
                            header('Location: properties.php');
                            exit;
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update property: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'delete':
                $id = $_POST['id'] ?? 0;
                try {
                    $db = Database::getInstance();
                    
                    // Check if property has units
                    $stmt = $db->prepare("SELECT COUNT(*) as count FROM units WHERE property_id = ?");
                    $stmt->execute([$id]);
                    $unitCount = $stmt->fetch()['count'];
                    
                    if ($unitCount > 0) {
                        setFlashMessage('error', 'Cannot delete property with existing units. Please delete all units first.');
                    } else {
                        $stmt = $db->prepare("DELETE FROM properties WHERE id = ?");
                        $stmt->execute([$id]);
                        
                        logAction($_SESSION['user_id'], 'delete', 'properties', $id, 'Property deleted');
                        setFlashMessage('success', 'Property deleted successfully.');
                    }
                    
                    header('Location: properties.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Failed to delete property: ' . $e->getMessage());
                }
                break;
        }
    }
}

// Pagination settings
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 12; // Show 12 properties per page
$offset = ($page - 1) * $limit;

// Get properties list and statistics
try {
    $db = Database::getInstance();
    
    // First, get basic statistics (lightweight query)
    $statsSql = "
        SELECT 
            COUNT(DISTINCT p.id) as total_properties,
            COUNT(u.id) as total_units,
            COUNT(CASE WHEN u.status = 'available' THEN 1 END) as available_units,
            COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) as occupied_units,
            COALESCE(SUM(u.monthly_rent), 0) as total_rent,
            COALESCE(SUM(CASE WHEN u.status = 'occupied' THEN u.monthly_rent ELSE 0 END), 0) as actual_rent
        FROM properties p
        LEFT JOIN units u ON p.id = u.property_id
    ";
    
    $stmt = $db->prepare($statsSql);
    $stmt->execute();
    $stats = $stmt->fetch();
    
    $totalProperties = (int)$stats['total_properties'];
    $totalUnits = (int)$stats['total_units'];
    $totalAvailableUnits = (int)$stats['available_units'];
    $totalOccupiedUnits = (int)$stats['occupied_units'];
    $totalRent = (float)$stats['total_rent'];
    $actualRent = (float)$stats['actual_rent'];
    $avgOccupancyRate = $totalUnits > 0 ? round(($totalOccupiedUnits / $totalUnits) * 100, 1) : 0;
    
    // Get paginated properties with simplified query
    $propertiesSql = "
        SELECT p.*,
               COUNT(u.id) as unit_count,
               COUNT(CASE WHEN u.status = 'available' THEN 1 END) as available_units,
               COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) as occupied_units,
               COALESCE(SUM(u.monthly_rent), 0) as total_rent,
               COALESCE(SUM(CASE WHEN u.status = 'occupied' THEN u.monthly_rent ELSE 0 END), 0) as actual_rent,
               CASE 
                   WHEN COUNT(u.id) > 0 THEN ROUND(COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) * 100.0 / COUNT(u.id), 1)
                   ELSE 0 
               END as occupancy_rate,
               CASE 
                   WHEN COUNT(u.id) = 0 THEN 'No Units'
                   WHEN COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) = COUNT(u.id) THEN 'Fully Occupied'
                   WHEN COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) >= COUNT(u.id) * 0.8 THEN 'High Occupancy'
                   WHEN COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) >= COUNT(u.id) * 0.5 THEN 'Medium Occupancy'
                   ELSE 'Low Occupancy'
               END as occupancy_status
        FROM properties p
        LEFT JOIN units u ON p.id = u.property_id
        GROUP BY p.id
        ORDER BY p.name
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $db->prepare($propertiesSql);
    $stmt->execute([$limit, $offset]);
    $properties = $stmt->fetchAll();
    
    // Get total count for pagination
    $countSql = "SELECT COUNT(*) as total FROM properties";
    $stmt = $db->prepare($countSql);
    $stmt->execute();
    $totalCount = (int)$stmt->fetch()['total'];
    $totalPages = ceil($totalCount / $limit);
    
    // Get maintenance requests count separately (lazy loading)
    $maintenanceSql = "
        SELECT p.id, COUNT(mr.id) as maintenance_count
        FROM properties p
        LEFT JOIN units u ON p.id = u.property_id
        LEFT JOIN maintenance_requests mr ON u.id = mr.unit_id 
            AND mr.status IN ('open', 'in_progress')
            AND DATE(mr.created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        WHERE p.id IN (" . implode(',', array_column($properties, 'id')) . ")
        GROUP BY p.id
    ";
    
    $stmt = $db->prepare($maintenanceSql);
    $stmt->execute();
    $maintenanceData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // Add maintenance data to properties
    foreach ($properties as &$property) {
        $property['maintenance_requests_30d'] = $maintenanceData[$property['id']] ?? 0;
    }
    
} catch (Exception $e) {
    $error = 'Failed to load data: ' . $e->getMessage();
    $properties = [];
    $totalProperties = $totalUnits = $totalAvailableUnits = $totalOccupiedUnits = $totalRent = 0;
    $totalPages = 0;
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
                    <i class="bi bi-building mr-1 text-primary-600"></i>
                    Properties Management
                </h1>
                <p class="mt-0.5 text-xs text-gray-600">Manage your rental properties and monitor performance</p>
            </div>
            <div class="mt-1 sm:mt-0">
                <button type="button" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-toggle="modal" data-bs-target="#addPropertyModal">
                    <i class="bi bi-plus-circle mr-1"></i>
                    Add Property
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
    
    <!-- Search and Filter Section -->
    <div class="px-3 pb-3">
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
                        <label class="block text-xs font-medium text-gray-700 mb-1">Search Properties</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                <i class="bi bi-search text-gray-400 text-sm"></i>
                            </div>
                            <input type="text" class="block w-full pl-7 pr-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs" id="searchInput" placeholder="Search properties...">
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Property Type</label>
                        <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" id="typeFilter">
                            <option value="">All Types</option>
                            <option value="residential">Residential</option>
                            <option value="commercial">Commercial</option>
                            <option value="mix-use">Mix-use</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Sort By</label>
                        <select class="block w-full px-2 py-1 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-xs" id="sortBy">
                            <option value="name">Sort by Name</option>
                            <option value="property_type">Sort by Type</option>
                            <option value="unit_count">Sort by Unit Count</option>
                            <option value="occupancy_rate">Sort by Occupancy Rate</option>
                            <option value="actual_rent">Sort by Revenue</option>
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
        
        <!-- Properties Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3" id="propertiesGrid">
            <?php if (empty($properties)): ?>
                <div class="col-span-full">
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                        <div class="text-center py-8">
                            <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                <i class="bi bi-building text-3xl text-gray-400"></i>
                            </div>
                            <h3 class="text-base font-medium text-gray-900 mb-2">No Properties Found</h3>
                            <p class="text-sm text-gray-500 mb-4">Start by adding your first property to get started.</p>
                            <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-toggle="modal" data-bs-target="#addPropertyModal">
                                <i class="bi bi-plus-circle mr-1"></i>
                                Add Your First Property
                            </button>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($properties as $property): ?>
                    <div class="property-card bg-white rounded-xl shadow-sm border border-gray-200 hover:shadow-md transition-shadow duration-200" 
                         data-name="<?php echo strtolower($property['name']); ?>"
                         data-type="<?php echo strtolower($property['property_type']); ?>"
                         data-units="<?php echo $property['unit_count']; ?>"
                         data-rent="<?php echo $property['total_rent']; ?>"
                         data-actual-rent="<?php echo $property['actual_rent']; ?>"
                         data-occupancy-rate="<?php echo $property['occupancy_rate']; ?>"
                         data-occupancy-status="<?php echo $property['occupancy_status']; ?>"
                         data-maintenance-issues="<?php echo $property['maintenance_requests_30d']; ?>"
                         data-revenue-efficiency="<?php echo $property['total_rent'] > 0 ? round(($property['actual_rent'] / $property['total_rent']) * 100, 1) : 0; ?>">
                        
                        <!-- Card Header -->
                        <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <!-- Status Indicator -->
                                    <div class="w-2.5 h-2.5 rounded-full mr-2 <?php echo $property['occupancy_status'] === 'Fully Occupied' ? 'bg-green-400' : ($property['occupancy_status'] === 'High Occupancy' ? 'bg-blue-400' : ($property['occupancy_status'] === 'Medium Occupancy' ? 'bg-yellow-400' : 'bg-red-400')); ?>"></div>
                                    <div>
                                        <h3 class="text-base font-semibold text-white">
                                            <?php echo htmlspecialchars($property['name']); ?>
                                        </h3>
                                        <p class="text-xs text-primary-100"><?php echo htmlspecialchars($property['address']); ?></p>
                                    </div>
                                </div>
                                <div class="flex items-center space-x-1">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php 
                                        switch($property['property_type']) {
                                            case 'commercial':
                                                echo 'bg-orange-100 text-orange-700 border border-orange-200';
                                                break;
                                            case 'mix-use':
                                                echo 'bg-purple-100 text-purple-700 border border-purple-200';
                                                break;
                                            case 'residential':
                                            default:
                                                echo 'bg-blue-100 text-blue-700 border border-blue-200';
                                                break;
                                        }
                                    ?>">
                                        <i class="bi bi-<?php echo $property['property_type'] === 'commercial' ? 'briefcase' : ($property['property_type'] === 'mix-use' ? 'building' : 'house'); ?> mr-1"></i>
                                        <?php echo ucfirst($property['property_type']); ?>
                                    </span>
                                    <div class="dropdown">
                                        <button class="p-2 text-white hover:bg-white hover:bg-opacity-20 rounded-lg transition-colors duration-200" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions">
                                            <i class="bi bi-three-dots-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-lg" style="min-width: 200px;">
                                            <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="editProperty(<?php echo htmlspecialchars(json_encode($property)); ?>)">
                                                <i class="bi bi-pencil me-2 text-gray-400"></i>Edit Property
                                            </a></li>
                                            <li><a class="dropdown-item d-flex align-items-center" href="units.php?property_id=<?php echo $property['id']; ?>">
                                                <i class="bi bi-houses me-2 text-gray-400"></i>View Units
                                            </a></li>
                                            <?php if ($property['unit_count'] == 0): ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><a class="dropdown-item d-flex align-items-center text-danger" href="#" onclick="deleteProperty(<?php echo $property['id']; ?>, '<?php echo htmlspecialchars($property['name']); ?>')">
                                                    <i class="bi bi-trash me-2 text-red-400"></i>Delete Property
                                                </a></li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                    </div>
                                </div>
                        </div>
                        
                        <!-- Card Body -->
                        <div class="p-4">
                            <!-- Property Type and Status -->
                            <div class="flex items-center justify-between mb-3">
                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $property['occupancy_status'] === 'Fully Occupied' ? 'bg-green-100 text-green-800' : ($property['occupancy_status'] === 'High Occupancy' ? 'bg-blue-100 text-blue-800' : ($property['occupancy_status'] === 'Medium Occupancy' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800')); ?>">
                                    <i class="bi bi-<?php echo $property['occupancy_status'] === 'Fully Occupied' ? 'house-check' : ($property['occupancy_status'] === 'High Occupancy' ? 'arrow-up-circle' : ($property['occupancy_status'] === 'Medium Occupancy' ? 'dash-circle' : 'exclamation-circle')); ?> mr-1"></i>
                                    <?php echo $property['occupancy_status']; ?>
                                </span>
                                <span class="text-sm text-gray-600">
                                    <?php echo $property['unit_count']; ?> units
                                </span>
                            </div>
                            
                            <!-- Maintenance Status -->
                            <?php if ($property['maintenance_requests_30d'] > 0): ?>
                                <div class="border-t border-gray-200 pt-3">
                                    <div class="flex justify-between items-center">
                                        <div class="flex items-center">
                                            <i class="bi bi-tools text-yellow-500 mr-1 text-sm"></i>
                                            <span class="text-xs text-gray-600">Maintenance</span>
                                        </div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                            <?php echo $property['maintenance_requests_30d']; ?> Issues
                                        </span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Card Footer -->
                        <div class="px-4 py-3 border-t border-gray-200 bg-gray-50 rounded-b-xl">
                            <a href="units.php?property_id=<?php echo $property['id']; ?>" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                <i class="bi bi-houses mr-1"></i>
                                Manage Units
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="px-3 py-3">
            <div class="flex items-center justify-between">
                <div class="text-xs text-gray-600">
                    Showing <?php echo (($page - 1) * $limit) + 1; ?>-<?php echo min($page * $limit, $totalCount); ?> of <?php echo $totalCount; ?>
                </div>
                <div class="flex items-center space-x-1">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>" class="inline-flex items-center px-2 py-1 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">
                            <i class="bi bi-chevron-left mr-1"></i>Prev
                        </a>
                    <?php endif; ?>
                    
                    <div class="flex items-center space-x-1">
                        <?php
                        $startPage = max(1, $page - 1);
                        $endPage = min($totalPages, $page + 1);
                        
                        for ($i = $startPage; $i <= $endPage; $i++):
                        ?>
                            <a href="?page=<?php echo $i; ?>" class="inline-flex items-center justify-center w-6 h-6 text-xs font-semibold <?php echo $i == $page ? 'text-white bg-primary-600 border-primary-600' : 'text-gray-700 bg-white border-gray-300 hover:bg-gray-50'; ?> border rounded">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page + 1; ?>" class="inline-flex items-center px-2 py-1 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">
                            Next<i class="bi bi-chevron-right ml-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add Property Modal -->
<div class="modal fade" id="addPropertyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-white">Add New Property</h3>
                        <button type="button" class="text-white hover:bg-white hover:bg-opacity-20 rounded-lg p-1.5 transition-colors duration-200" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg text-sm"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-4">
                    <div class="mb-4">
                        <label for="name" class="block text-xs font-medium text-gray-700 mb-1">Property Name *</label>
                        <input type="text" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="name" name="name" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="property_type" class="block text-xs font-medium text-gray-700 mb-1">Property Type *</label>
                        <select class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="property_type" name="property_type" required>
                            <option value="residential">Residential</option>
                            <option value="commercial">Commercial</option>
                            <option value="mix-use">Mix-use</option>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="address" class="block text-xs font-medium text-gray-700 mb-1">Address *</label>
                        <textarea class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="address" name="address" rows="2" required></textarea>
                    </div>
                    
                    <div class="mb-4">
                        <label for="description" class="block text-xs font-medium text-gray-700 mb-1">Description</label>
                        <textarea class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" id="description" name="description" rows="2"></textarea>
                    </div>
                </div>
                
                <div class="px-4 py-3 bg-gray-50 rounded-b-xl flex justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Add Property
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Property Modal -->
<div class="modal fade" id="editPropertyModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <form method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <?php echo getCsrfTokenField(); ?>
                
                <!-- Simple Header -->
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil-square me-2"></i>Edit Property
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                
                <!-- Body -->
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <!-- Property Name -->
                        <div class="col-12">
                            <label for="edit_name" class="form-label">Property Name *</label>
                            <input type="text" class="form-control" id="edit_name" name="name" required>
                        </div>
                        
                        <!-- Property Type -->
                        <div class="col-12">
                            <label for="edit_property_type" class="form-label">Property Type *</label>
                            <select class="form-select" id="edit_property_type" name="property_type" required>
                                <option value="residential">Residential</option>
                                <option value="commercial">Commercial</option>
                                <option value="mix-use">Mix-use</option>
                            </select>
                        </div>
                        
                        <!-- Address -->
                        <div class="col-12">
                            <label for="edit_address" class="form-label">Address *</label>
                            <textarea class="form-control" id="edit_address" name="address" rows="2" required></textarea>
                        </div>
                        
                        <!-- Description -->
                        <div class="col-12">
                            <label for="edit_description" class="form-label">Description</label>
                            <textarea class="form-control" id="edit_description" name="description" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                
                <!-- Footer -->
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-1"></i>Update Property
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
    .property-card {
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
    const typeFilter = document.getElementById('typeFilter');
    const sortBy = document.getElementById('sortBy');
    
    if (searchInput) searchInput.addEventListener('input', filterProperties);
    if (typeFilter) typeFilter.addEventListener('change', filterProperties);
    if (sortBy) sortBy.addEventListener('change', sortProperties);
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

function filterProperties() {
    const searchTerm = document.getElementById('searchInput').value.toLowerCase();
    const typeFilter = document.getElementById('typeFilter').value.toLowerCase();
    const propertyCards = document.querySelectorAll('.property-card');
    
    propertyCards.forEach(card => {
        const name = card.dataset.name;
        const type = card.dataset.type;
        
        const matchesSearch = name.includes(searchTerm);
        const matchesType = !typeFilter || type === typeFilter;
        
        if (matchesSearch && matchesType) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
}

function sortProperties() {
    const sortBy = document.getElementById('sortBy').value;
    const propertiesGrid = document.getElementById('propertiesGrid');
    const propertyCards = Array.from(document.querySelectorAll('.property-card'));
    
    propertyCards.sort((a, b) => {
        let aValue, bValue;
        
        switch (sortBy) {
            case 'name':
                aValue = a.dataset.name;
                bValue = b.dataset.name;
                break;
            case 'property_type':
                aValue = a.dataset.type;
                bValue = b.dataset.type;
                break;
            case 'unit_count':
                aValue = parseInt(a.dataset.units);
                bValue = parseInt(b.dataset.units);
                break;
            case 'occupancy_rate':
                aValue = parseFloat(a.dataset.occupancyRate);
                bValue = parseFloat(b.dataset.occupancyRate);
                break;
            case 'actual_rent':
                aValue = parseFloat(a.dataset.actualRent);
                bValue = parseFloat(b.dataset.actualRent);
                break;
            default:
                return 0;
        }
        
        // For numeric values, sort descending; for text, sort ascending
        if (sortBy === 'occupancy_rate' || sortBy === 'actual_rent' || sortBy === 'unit_count') {
            return bValue - aValue;
        } else {
            if (aValue < bValue) return -1;
            if (aValue > bValue) return 1;
            return 0;
        }
    });
    
    // Re-append sorted cards
    propertyCards.forEach(card => propertiesGrid.appendChild(card));
}

function resetFilters() {
    document.getElementById('searchInput').value = '';
    document.getElementById('typeFilter').value = '';
    document.getElementById('sortBy').value = 'name';
    
    const propertyCards = document.querySelectorAll('.property-card');
    propertyCards.forEach(card => {
        card.style.display = 'block';
    });
    
    // Reset sort to original order
    sortProperties();
}

function editProperty(property) {
    document.getElementById('edit_id').value = property.id;
    document.getElementById('edit_name').value = property.name;
    document.getElementById('edit_property_type').value = property.property_type;
    document.getElementById('edit_address').value = property.address;
    document.getElementById('edit_description').value = property.description || '';
    
    new bootstrap.Modal(document.getElementById('editPropertyModal')).show();
}

function deleteProperty(id, name) {
    if (confirm(`Are you sure you want to delete the property "${name}"?`)) {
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

</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
