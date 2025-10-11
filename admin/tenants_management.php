<?php
/**
 * eLease - Tenants Management
 * Admin page for managing tenant information
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenants Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'delete':
                // Validate CSRF token
                if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
                    setFlashMessage('error', 'Invalid security token. Please try again.');
                    header('Location: tenants_management.php');
                    exit;
                }
                
                $id = (int)($_POST['id'] ?? 0);
                try {
                    $db = Database::getInstance();

                    // Fetch tenant details (user linkage and unit assignment)
                    $stmt = $db->prepare("
                        SELECT t.id, t.user_id, t.unit_id,
                               (SELECT COUNT(*) FROM leases WHERE tenant_id = t.id AND status = 'active') AS active_lease_count
                        FROM tenants t
                        WHERE t.id = ?
                    ");
                    $stmt->execute([$id]);
                    $tenantRow = $stmt->fetch();

                    if (!$tenantRow) {
                        setFlashMessage('error', 'Tenant not found.');
                        header('Location: tenants_management.php');
                        exit;
                    }

                    // Block delete when there is an active lease
                    if ((int)$tenantRow['active_lease_count'] > 0) {
                        setFlashMessage('error', 'Cannot delete tenant with active leases. Please end the lease first.');
                        header('Location: tenants_management.php');
                        exit;
                    }

                    // Block delete when tenant is still assigned to a unit (safety, even if no active lease)
                    if (!empty($tenantRow['unit_id'])) {
                        setFlashMessage('error', 'Cannot delete tenant who is still assigned to a unit. Please unassign/end lease first.');
                        header('Location: tenants_management.php');
                        exit;
                    }

                    // Delete the linked user account; ON DELETE CASCADE will remove the tenant row
                    $db->getConnection()->beginTransaction();
                    try {
                        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                        $stmt->execute([(int)$tenantRow['user_id']]);
                        
                        // Verify the tenant was also deleted (due to CASCADE)
                        $stmt = $db->prepare("SELECT COUNT(*) FROM tenants WHERE id = ?");
                        $stmt->execute([$id]);
                        $tenantStillExists = $stmt->fetchColumn();
                        
                        if ($tenantStillExists > 0) {
                            throw new Exception('Tenant record still exists after user deletion');
                        }
                        
                        $db->getConnection()->commit();
                        
                        logAction($_SESSION['user_id'], 'delete', 'tenants', $id, 'Tenant and linked user deleted');
                        setFlashMessage('success', 'Tenant deleted successfully.');
                    } catch (Exception $deleteException) {
                        $db->getConnection()->rollBack();
                        throw $deleteException;
                    }
                    
                    header('Location: tenants_management.php');
                    exit;
                } catch (Exception $e) {
                    if ($db->getConnection()->inTransaction()) {
                        $db->getConnection()->rollBack();
                    }
                    setFlashMessage('error', 'Failed to delete tenant: ' . $e->getMessage());
                }
                break;

            case 'upload_id':
                try {
                    $tenantId = intval($_POST['tenant_id'] ?? 0);
                    if ($tenantId <= 0) {
                        throw new Exception('Invalid tenant ID.');
                    }
                    if (empty($_FILES['id_document']['tmp_name'])) {
                        throw new Exception('Please select an ID document to upload.');
                    }
                    $db = Database::getInstance();
                    $upload = handleFileUpload($_FILES['id_document'], UPLOAD_PATH . 'tenants');
                    if (empty($upload['success'])) {
                        $err = !empty($upload['errors']) ? implode(', ', $upload['errors']) : 'Upload failed';
                        throw new Exception($err);
                    }
                    $stmt = $db->prepare("UPDATE tenants SET id_document_path = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute(['uploads/tenants/' . $upload['filename'], $tenantId]);

                    logAction($_SESSION['user_id'], 'update', 'tenants', $tenantId, 'Uploaded tenant ID document');
                    setFlashMessage('success', 'Tenant ID document uploaded successfully.');
                } catch (Exception $e) {
                    setFlashMessage('error', 'Failed to upload ID: ' . $e->getMessage());
                }
                header('Location: ' . ($_POST['redirect_to'] ?? 'tenants_management.php'));
                exit;

            case 'upload_contract':
                try {
                    $tenantId = intval($_POST['tenant_id'] ?? 0);
                    if ($tenantId <= 0) {
                        throw new Exception('Invalid tenant ID.');
                    }
                    if (empty($_FILES['contract_file']['tmp_name'])) {
                        throw new Exception('Please select a contract file to upload.');
                    }
                    $db = Database::getInstance();

                    // Determine current active unit for tenant via active lease
                    $stmt = $db->prepare("SELECT unit_id FROM leases WHERE tenant_id = ? AND status = 'active' ORDER BY start_date DESC LIMIT 1");
                    $stmt->execute([$tenantId]);
                    $row = $stmt->fetch();
                    if (!$row || empty($row['unit_id'])) {
                        throw new Exception('No active lease found for this tenant. Create a lease first.');
                    }
                    $unitId = (int)$row['unit_id'];

                    // Upload file and store path on units.lease_contract_path
                    $upload = handleFileUpload($_FILES['contract_file'], UPLOAD_PATH . 'contracts');
                    if (empty($upload['success'])) {
                        $err = !empty($upload['errors']) ? implode(', ', $upload['errors']) : 'Upload failed';
                        throw new Exception($err);
                    }
                    $stmt = $db->prepare("UPDATE units SET lease_contract_path = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute(['uploads/contracts/' . $upload['filename'], $unitId]);

                    logAction($_SESSION['user_id'], 'update', 'units', $unitId, 'Uploaded lease contract');
                    setFlashMessage('success', 'Lease contract uploaded and linked to the current unit.');
                } catch (Exception $e) {
                    setFlashMessage('error', 'Failed to upload contract: ' . $e->getMessage());
                }
                header('Location: ' . ($_POST['redirect_to'] ?? 'tenants_management.php'));
                exit;
        }
    }
}

// Get tenants list with search and pagination
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 12; // Reduced for card layout
$offset = ($page - 1) * $limit;

try {
    $db = Database::getInstance();
    
    // Build search and filter query
    $whereClause = '';
    $params = [];
    
    if (!empty($search)) {
        $whereClause .= "WHERE (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
        $searchTerm = "%$search%";
        $params = [$searchTerm, $searchTerm, $searchTerm];
    }
    
    if (!empty($status_filter)) {
        if (!empty($whereClause)) {
            $whereClause .= " AND ";
        } else {
            $whereClause .= "WHERE ";
        }
        
        if ($status_filter === 'active') {
            $whereClause .= "EXISTS (SELECT 1 FROM leases l WHERE l.tenant_id = t.id AND l.status = 'active')";
        } elseif ($status_filter === 'inactive') {
            $whereClause .= "NOT EXISTS (SELECT 1 FROM leases l WHERE l.tenant_id = t.id AND l.status = 'active')";
        }
    }
    
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM tenants t JOIN users u ON t.user_id = u.id $whereClause";
    $stmt = $db->prepare($countSql);
    $stmt->execute($params);
    $totalTenants = $stmt->fetch()['total'];
    
    $totalPages = ceil($totalTenants / $limit);
    
    // Get tenants with simplified query for better performance
    $sql = "
        SELECT t.*, u.name, u.email, u.phone, u.role,
               COUNT(l.id) as lease_count,
               COUNT(CASE WHEN l.status = 'active' THEN 1 END) as active_leases,
               COUNT(CASE WHEN l.status = 'expired' THEN 1 END) as expired_leases,
               EXISTS(SELECT 1 FROM leases l5 WHERE l5.tenant_id = t.id AND l5.status = 'active') AS has_active_lease,
               COUNT(tc.id) as companion_count,
               0 as outstanding_amount,
               0 as pending_maintenance,
               0 as maintenance_30d,
               0 as lease_duration_days,
               0 as days_until_expiry,
               NULL as current_lease_type,
               0 as expiring_soon_leases,
               0 as expiring_transient_leases
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        LEFT JOIN leases l ON t.id = l.tenant_id
        LEFT JOIN tenant_companions tc ON t.id = tc.tenant_id
        $whereClause
        GROUP BY t.id
        ORDER BY t.created_at DESC, u.name
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($params, [$limit, $offset]));
    $tenants = $stmt->fetchAll();
    
    // Calculate statistics
    $activeTenants = 0;
    $inactiveTenants = 0;
    $totalLeases = 0;
    $totalCompanions = 0;
    
    foreach ($tenants as $tenant) {
        if ($tenant['active_leases'] > 0) {
            $activeTenants++;
        } else {
            $inactiveTenants++;
        }
        $totalLeases += $tenant['lease_count'];
        $totalCompanions += $tenant['companion_count'];
    }
    
} catch (Exception $e) {
    $error = 'Failed to load tenants: ' . $e->getMessage();
    $tenants = [];
    $totalTenants = 0;
    $totalPages = 1;
    $activeTenants = $inactiveTenants = $totalLeases = $totalCompanions = 0;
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
                    <i class="bi bi-people mr-1 text-primary-600"></i>
                    Tenants
                </h1>
                <p class="mt-0.5 text-xs text-gray-600">Manage tenant information and leases</p>
            </div>
            <div class="mt-1 sm:mt-0">
                <div class="flex gap-2">
                    <button onclick="openAddTenantModal()" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Add Tenant
                    </button>
                    <button onclick="openCreateLeaseModal()" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                        <i class="bi bi-file-earmark-text mr-1"></i>
                        Create Lease
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-3 py-1">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Statistics Cards -->
    <div class="px-3 pb-3">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
            <!-- Total Tenants -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Tenants</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $totalTenants; ?></p>
                        <p class="text-xs text-gray-500">All registered</p>
                    </div>
                    <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-people text-blue-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Active Tenants -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Active Tenants</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $activeTenants; ?></p>
                        <p class="text-xs text-gray-500">With active leases</p>
                    </div>
                    <div class="w-8 h-8 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-house-check text-green-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Total Leases -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Leases</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $totalLeases; ?></p>
                        <p class="text-xs text-gray-500">All lease agreements</p>
                    </div>
                    <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-file-earmark-text text-yellow-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Household Members -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Household Members</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $totalCompanions; ?></p>
                        <p class="text-xs text-gray-500">Additional occupants</p>
                    </div>
                    <div class="w-8 h-8 bg-indigo-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-people-fill text-indigo-600 text-sm"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Search and Filter Section -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-3">
            <div class="px-3 py-2 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-search mr-1 text-primary-600"></i>
                        Search & Filter
                    </h3>
                    <button type="button" class="flex items-center px-2 py-1 bg-blue-100 hover:bg-blue-200 text-blue-700 rounded-md transition-colors text-xs font-medium" onclick="toggleSearchFilter()">
                        <span id="searchToggleLabel">Show</span>
                        <i class="bi bi-chevron-down text-sm ml-1" id="searchToggleIcon"></i>
                    </button>
                </div>
            </div>
            <div class="p-3" id="searchFilterContent" style="display: none;">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Search Tenants</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                <i class="bi bi-search text-gray-400 text-sm"></i>
                            </div>
                            <input type="text" name="search" class="block w-full pl-7 pr-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-blue-500 focus:border-primary-500 text-xs" 
                                   placeholder="Search by name, email, or phone..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                        <select name="status" class="block w-full px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-blue-500 focus:border-primary-500 text-xs">
                            <option value="">All Status</option>
                            <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active Tenants</option>
                            <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive Tenants</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Actions</label>
                        <button type="submit" class="w-full inline-flex items-center justify-center px-2 py-1 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                            <i class="bi bi-search mr-1"></i>
                            Search
                        </button>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Reset</label>
                        <a href="tenants_management.php" class="w-full inline-flex items-center justify-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                            <i class="bi bi-arrow-clockwise mr-1"></i>
                            Reset
                        </a>
                    </div>
                </form>
                
                <?php if (!empty($search) || !empty($status_filter)): ?>
                    <div class="mt-3 p-3 bg-gray-50 rounded-lg">
                        <p class="text-xs text-gray-600">
                            Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalTenants); ?> 
                            of <?php echo $totalTenants; ?> tenants
                            <?php if (!empty($search)): ?>
                                matching "<?php echo htmlspecialchars($search); ?>"
                            <?php endif; ?>
                            <?php if (!empty($status_filter)): ?>
                                with <?php echo $status_filter; ?> status
                            <?php endif; ?>
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Tenants Grid -->
        <div class="px-3">
            <?php if (empty($tenants)): ?>
                <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                    <div class="text-center py-6">
                        <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-2">
                            <i class="bi bi-people text-2xl text-gray-400"></i>
                        </div>
                        <h3 class="text-sm font-medium text-gray-900 mb-1">
                            <?php echo !empty($search) || !empty($status_filter) ? 'No tenants found matching your criteria.' : 'No Tenants Found'; ?>
                        </h3>
                        <?php if (empty($search) && empty($status_filter)): ?>
                            <p class="text-xs text-gray-500 mb-3">Start building your tenant database by adding your first tenant.</p>
                            <button onclick="openAddTenantModal()" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                <i class="bi bi-plus-circle mr-1"></i>
                                Add First Tenant
                            </button>
                        <?php else: ?>
                            <p class="text-xs text-gray-500 mb-3">Try adjusting your search criteria or filters.</p>
                            <a href="tenants_management.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                <i class="bi bi-arrow-clockwise mr-1"></i>
                                Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3" id="tenantsGrid">
                    <?php foreach ($tenants as $tenant): ?>
                        <div class="tenant-card bg-white rounded-lg shadow-sm border border-gray-200 hover:shadow-md transition-shadow duration-200">
                            
                            <!-- Card Header -->
                            <div class="px-3 py-2 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-lg">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <!-- Status Indicator -->
                                        <div class="w-2.5 h-2.5 rounded-full mr-2 <?php echo $tenant['active_leases'] > 0 ? 'bg-green-400' : 'bg-gray-400'; ?>"></div>
                                        <div>
                                            <h3 class="text-sm font-semibold text-white">
                                                <?php echo htmlspecialchars($tenant['name']); ?>
                                            </h3>
                                            <p class="text-xs text-primary-100"><?php echo htmlspecialchars($tenant['email']); ?></p>
                                        </div>
                                    </div>
                                    <div class="flex items-center space-x-1">
                                        <!-- Payment Status Icon -->
                                        <div>
                                            <?php if ($tenant['outstanding_amount'] > 0): ?>
                                                <i class="bi bi-exclamation-triangle text-yellow-300 text-sm" title="Outstanding Balance: ₱<?php echo number_format($tenant['outstanding_amount'], 0); ?>"></i>
                                            <?php else: ?>
                                                <i class="bi bi-check-circle text-green-300 text-sm" title="No Outstanding Balance"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div class="dropdown">
                                            <button class="p-2 text-white hover:bg-white hover:bg-opacity-20 rounded-lg transition-colors duration-200" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions">
                                                <i class="bi bi-three-dots-vertical"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-lg" style="min-width: 220px;">
                                        <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="openTenantLedgerModal(<?php echo $tenant['id']; ?>); return false;">
                                            <i class="bi bi-receipt me-2 text-gray-400"></i>View Ledger
                                        </a></li>
                                        <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="openTenantModal(<?php echo $tenant['id']; ?>); return false;">
                                            <i class="bi bi-eye me-2 text-gray-400"></i>View Details
                                        </a></li>
                                                <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="openEditTenantModal(<?php echo $tenant['id']; ?>); return false;">
                                                    <i class="bi bi-pencil me-2 text-gray-400"></i>Edit Tenant
                                                </a></li>
                                                <?php if ($tenant['outstanding_amount'] > 0): ?>
                                                    <li><a class="dropdown-item d-flex align-items-center" href="payments.php?tenant_id=<?php echo $tenant['id']; ?>">
                                                        <i class="bi bi-credit-card me-2 text-gray-400"></i>Record Payment
                                                    </a></li>
                                                <?php endif; ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="openCreateLeaseModal(<?php echo $tenant['id']; ?>); return false;">
                                                    <i class="bi bi-file-earmark-plus me-2 text-gray-400"></i>New Lease
                                                </a></li>
                                                <?php if ($tenant['expiring_soon_leases'] > 0): ?>
                                                    <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="openCreateLeaseModal(<?php echo $tenant['id']; ?>); return false;">
                                                        <i class="bi bi-arrow-clockwise me-2 text-gray-400"></i>Renew Lease
                                                    </a></li>
                                                <?php endif; ?>
                                                <?php if ($tenant['active_leases'] == 0): ?>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><a class="dropdown-item d-flex align-items-center text-danger" href="#"
                                                           onclick="deleteTenant(<?php echo $tenant['id']; ?>, '<?php echo htmlspecialchars($tenant['name']); ?>')">
                                                        <i class="bi bi-trash me-2 text-red-400"></i>Delete Tenant
                                                    </a></li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Card Body -->
                            <div class="p-3">
                                <!-- Contact Information -->
                                <div class="mb-2">
                                    <?php if ($tenant['phone']): ?>
                                        <div class="flex items-center mb-1">
                                            <i class="bi bi-telephone text-primary-600 mr-1 text-xs"></i>
                                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($tenant['phone']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="flex items-center">
                                        <i class="bi bi-calendar text-gray-400 mr-1 text-xs"></i>
                                        <span class="text-xs text-gray-500">Added: <?php echo formatDate($tenant['created_at']); ?></span>
                                    </div>
                                </div>
                                
                                <!-- Current Unit & Lease -->
                                <?php if (!empty($tenant['active_unit_code'])): ?>
                                    <div class="border-t border-gray-200 pt-3 mb-3">
                                        <!-- Lease Status Indicator -->
                                        <div class="flex justify-between items-center mb-3">
                                            <div class="flex items-center">
                                                <div class="w-2.5 h-2.5 rounded-full mr-2 <?php 
                                                    $daysUntilExpiry = $tenant['days_until_expiry'] ?? 0;
                                                    $currentLeaseType = $tenant['current_lease_type'] ?? 'regular';
                                                    if ($daysUntilExpiry <= 0) {
                                                        echo 'bg-red-400';
                                                        $statusText = 'Expired';
                                                    } elseif ($daysUntilExpiry <= 30) {
                                                        echo 'bg-yellow-400';
                                                        $statusText = 'Expiring Soon';
                                                    } else {
                                                        echo 'bg-green-400';
                                                        $statusText = 'Active';
                                                    }
                                                ?>"></div>
                                                <div>
                                                    <h4 class="text-xs font-semibold text-gray-900">Current Lease</h4>
                                                    <p class="text-xs text-gray-500"><?php echo $statusText; ?></p>
                                                </div>
                                            </div>
                                            <?php if ($daysUntilExpiry > 0 && $daysUntilExpiry <= 30): ?>
                                                <?php if ($currentLeaseType === 'transient'): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-800">
                                                        <i class="bi bi-house-door mr-1"></i><?php echo $daysUntilExpiry; ?> day stay
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                                        <i class="bi bi-clock mr-1"></i><?php echo $daysUntilExpiry; ?> days left
                                                    </span>
                                                <?php endif; ?>
                                            <?php elseif ($daysUntilExpiry <= 0): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                    <i class="bi bi-exclamation-triangle mr-1"></i>Expired
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="grid grid-cols-2 gap-3 mb-3">
                                            <div class="text-center p-2 bg-gray-50 rounded-lg">
                                                <div class="text-base font-bold text-primary-600"><?php echo htmlspecialchars($tenant['active_unit_code']); ?></div>
                                                <p class="text-xs text-gray-500 mt-1">Current Unit</p>
                                            </div>
                                            <div class="text-center p-2">
                                                <div class="text-base font-bold text-green-600">₱<?php echo number_format($tenant['active_monthly_rent'], 0); ?></div>
                                                <p class="text-xs text-gray-500 mt-1">Monthly Rent</p>
                                            </div>
                                        </div>
                                        
                                        <?php if ($tenant['current_lease_start']): ?>
                                            <div class="text-center mb-2">
                                                <span class="text-xs text-gray-500">
                                                    <i class="bi bi-calendar-range mr-1"></i>
                                                    <?php echo formatDate($tenant['current_lease_start']); ?> - <?php echo formatDate($tenant['current_lease_end']); ?>
                                                </span>
                                            </div>
                                            
                                            <!-- Lease Duration -->
                                            <?php if ($tenant['lease_duration_days'] > 0): ?>
                                                <div class="text-center mb-2">
                                                    <span class="text-xs text-blue-600">
                                                        <i class="bi bi-calendar-check mr-1"></i>
                                                        <?php 
                                                        $months = floor($tenant['lease_duration_days'] / 30);
                                                        echo $months > 0 ? $months . ' month' . ($months > 1 ? 's' : '') . ' as tenant' : 'New tenant';
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        
                                        <!-- Payment Status -->
                                        <?php if ($tenant['outstanding_amount'] > 0): ?>
                                            <div class="bg-yellow-50 border border-yellow-200 rounded-md p-2 mb-2">
                                                <div class="flex">
                                                    <div class="flex-shrink-0">
                                                        <i class="bi bi-exclamation-triangle text-yellow-400 text-sm"></i>
                                                    </div>
                                                    <div class="ml-2">
                                                        <p class="text-xs text-yellow-800">
                                                            Outstanding: ₱<?php echo number_format($tenant['outstanding_amount'], 0); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($tenant['active_contract_path'])): ?>
                                            <?php
                                                $cp = $tenant['active_contract_path'];
                                                if (strpos($cp, 'uploads/') !== false) {
                                                    $contractHref = $cp;
                                                } elseif (defined('UPLOAD_PATH') && strpos($cp, UPLOAD_PATH) === 0) {
                                                    $contractHref = 'uploads/' . ltrim(substr($cp, strlen(UPLOAD_PATH)), "/\\");
                                                } else {
                                                    $contractHref = ltrim($cp, "/\\");
                                                }
                                            ?>
                                            <div class="flex justify-between items-center">
                                                <span class="text-sm text-gray-500">Contract</span>
                                                <a href="/PMS/<?php echo htmlspecialchars($contractHref); ?>"
                                                   target="_blank" class="inline-flex items-center px-3 py-1 border border-gray-300 rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                                                    <i class="bi bi-file-earmark-pdf mr-1"></i>View
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Performance Metrics -->
                                <div class="border-t border-gray-200 pt-3">
                                    <!-- Lease Statistics -->
                                    <div class="mb-3">
                                        <h4 class="text-xs font-medium text-gray-500 mb-2">Lease History</h4>
                                        <div class="grid grid-cols-4 gap-3 text-center">
                                            <div>
                                                <div class="text-base font-bold text-primary-600"><?php echo $tenant['lease_count']; ?></div>
                                                <p class="text-xs text-gray-500">Total</p>
                                            </div>
                                            <div>
                                                <div class="text-base font-bold text-green-600"><?php echo $tenant['active_leases']; ?></div>
                                                <p class="text-xs text-gray-500">Active</p>
                                            </div>
                                            <div>
                                                <div class="text-base font-bold text-yellow-600"><?php echo $tenant['expired_leases']; ?></div>
                                                <p class="text-xs text-gray-500">Expired</p>
                                            </div>
                                            <div>
                                                <div class="text-base font-bold text-indigo-600"><?php echo $tenant['companion_count']; ?></div>
                                                <p class="text-xs text-gray-500">Members</p>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Status Alerts -->
                                    <div class="space-y-1">
                                        <?php if ($tenant['expiring_soon_leases'] > 0): ?>
                                            <div class="bg-yellow-50 border border-yellow-200 rounded-md p-2">
                                                <div class="flex">
                                                    <div class="flex-shrink-0">
                                                        <i class="bi bi-clock text-yellow-400 text-sm"></i>
                                                    </div>
                                                    <div class="ml-2">
                                                        <p class="text-xs text-yellow-800">Lease expiring within 30 days</p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($tenant['expiring_transient_leases'] > 0): ?>
                                            <div class="bg-orange-50 border border-orange-200 rounded-md p-2">
                                                <div class="flex">
                                                    <div class="flex-shrink-0">
                                                        <i class="bi bi-house-door text-orange-400 text-sm"></i>
                                                    </div>
                                                    <div class="ml-2">
                                                        <p class="text-xs text-orange-800">Transient stay ending today</p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($tenant['pending_maintenance'] > 0): ?>
                                            <div class="bg-blue-50 border border-blue-200 rounded-md p-2">
                                                <div class="flex">
                                                    <div class="flex-shrink-0">
                                                        <i class="bi bi-tools text-blue-400 text-sm"></i>
                                                    </div>
                                                    <div class="ml-2">
                                                        <p class="text-xs text-blue-800">
                                                            <?php echo $tenant['pending_maintenance']; ?> maintenance issue<?php echo $tenant['pending_maintenance'] > 1 ? 's' : ''; ?> pending
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Card Footer -->
                            <div class="px-3 py-2 border-t border-gray-200 bg-gray-50 rounded-b-lg">
                                <div class="flex justify-between items-center">
                                    <!-- Status Badge -->
                                    <div>
                                        <?php if ($tenant['active_leases'] > 0): ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="bi bi-check-circle mr-1"></i>Active
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                                <i class="bi bi-pause-circle mr-1"></i>Inactive
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Document Status -->
                                    <div>
                                        <?php if ($tenant['id_document_path']): ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="bi bi-file-earmark-check mr-1"></i>ID Verified
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                                <i class="bi bi-exclamation-triangle mr-1"></i>ID Pending
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 mt-6">
                        <div class="px-6 py-4">
                            <nav aria-label="Tenants pagination">
                                <ul class="flex justify-center space-x-1">
                                    <?php if ($page > 1): ?>
                                        <li>
                                            <a class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50" href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>">
                                                <i class="bi bi-chevron-left mr-1"></i> Previous
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    
                                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                        <li>
                                            <a class="inline-flex items-center px-3 py-2 border text-sm font-medium rounded-md <?php echo $i == $page ? 'bg-primary-600 text-white border-primary-600' : 'text-gray-700 bg-white border-gray-300 hover:bg-gray-50'; ?>" href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>">
                                                <?php echo $i; ?>
                                            </a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <li>
                                            <a class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50" href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>">
                                                Next <i class="bi bi-chevron-right ml-1"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Upload ID Modal -->
<div class="modal fade" id="uploadIdModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_id">
                <input type="hidden" name="tenant_id" id="upload_id_tenant_id">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-white">Upload Tenant ID</h3>
                        <button type="button" class="text-white hover:bg-white hover:bg-opacity-20 rounded-lg p-2 transition-colors duration-200" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-6">
                    <div class="mb-6">
                        <label for="id_document" class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-file-earmark-arrow-up text-gray-500 mr-1"></i>ID Document (image/PDF)
                        </label>
                        <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 border-dashed rounded-lg hover:border-gray-400 transition-colors">
                            <div class="space-y-1 text-center">
                                <i class="bi bi-cloud-upload text-3xl text-gray-400"></i>
                                <div class="flex text-sm text-gray-600">
                                    <label for="id_document" class="relative cursor-pointer bg-white rounded-md font-medium text-blue-600 hover:text-blue-500 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-blue-500">
                                        <span>Choose a file</span>
                                        <input type="file" 
                                               class="sr-only" 
                                               id="id_document" 
                                               name="id_document" 
                                               accept=".jpg,.jpeg,.png,.gif,.pdf" 
                                               required>
                                    </label>
                                    <p class="pl-1">or drag and drop</p>
                                </div>
                                <p class="text-xs text-gray-500">PNG, JPG, GIF, PDF up to 10MB</p>
                            </div>
                        </div>
                        <div id="file-name-display" class="mt-2 text-sm text-gray-600 hidden">
                            <i class="bi bi-file-earmark mr-1"></i>
                            <span id="selected-file-name"></span>
                        </div>
                    </div>
                </div>
                
                <div class="px-6 py-4 bg-gray-50 rounded-b-xl flex justify-end space-x-3">
                    <button type="button" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="bi bi-upload mr-2"></i>
                        Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Upload Contract Modal -->
<div class="modal fade" id="uploadContractModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_contract">
                <input type="hidden" name="tenant_id" id="upload_contract_tenant_id">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-white">Upload Lease Contract</h3>
                        <button type="button" class="text-white hover:bg-white hover:bg-opacity-20 rounded-lg p-2 transition-colors duration-200" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-6">
                    <div class="mb-6">
                        <label for="contract_file" class="block text-sm font-medium text-gray-700 mb-2">Contract File (PDF/Image)</label>
                        <input type="file" class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-blue-500 focus:border-primary-500 sm:text-sm" id="contract_file" name="contract_file" accept=".pdf,.jpg,.jpeg,.png,.gif" required>
                        <p class="mt-2 text-sm text-gray-500">Max size: 10MB. Allowed: PDF, JPG, PNG, GIF</p>
                    </div>
                    <div class="bg-blue-50 border border-blue-200 rounded-md p-4">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="bi bi-info-circle text-blue-400"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-sm text-blue-800">
                                    The contract will be linked to the tenant's current active lease and unit.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="px-6 py-4 bg-gray-50 rounded-b-xl flex justify-end space-x-3">
                    <button type="button" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="bi bi-upload mr-2"></i>
                        Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteTenant(id, name) {
    if (confirm(`Are you sure you want to delete the tenant "${name}"?\n\nThis action cannot be undone and will remove all associated data.`)) {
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

function openUploadIdModal(tenantId, tenantName) {
    document.getElementById('upload_id_tenant_id').value = tenantId;
    const modal = new bootstrap.Modal(document.getElementById('uploadIdModal'));
    modal.show();
}

function openUploadContractModal(tenantId, tenantName) {
    document.getElementById('upload_contract_tenant_id').value = tenantId;
    const modal = new bootstrap.Modal(document.getElementById('uploadContractModal'));
    modal.show();
}
</script>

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

/* Form validation styles */
.is-invalid {
    border-color: #dc3545 !important;
    box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25) !important;
}

.is-valid {
    border-color: #28a745 !important;
    box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.25) !important;
}

.invalid-feedback {
    display: block;
    width: 100%;
    margin-top: 0.25rem;
    font-size: 0.875rem;
    color: #dc3545;
    font-weight: 500;
}

.valid-feedback {
    display: block;
    width: 100%;
    margin-top: 0.25rem;
    font-size: 0.875rem;
    color: #28a745;
    font-weight: 500;
}

/* Enhanced form field styling */
.form-control:focus {
    border-color: #80bdff;
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

.form-select:focus {
    border-color: #80bdff;
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .tenant-card {
        margin-bottom: 1rem;
    }
    
    .grid {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
// Toggle search filter visibility
function toggleSearchFilter() {
    const content = document.getElementById('searchFilterContent');
    const icon = document.getElementById('searchToggleIcon');
    const label = document.getElementById('searchToggleLabel');
    
    if (content.style.display === 'none') {
        content.style.display = 'block';
        icon.className = 'bi bi-chevron-up text-sm ml-1';
        label.textContent = 'Hide';
    } else {
        content.style.display = 'none';
        icon.className = 'bi bi-chevron-down text-sm ml-1';
        label.textContent = 'Show';
    }
}

// Handle file selection display for upload modals
document.addEventListener('DOMContentLoaded', function() {
    // ID Document upload
    const fileInput = document.getElementById('id_document');
    const fileNameDisplay = document.getElementById('file-name-display');
    const selectedFileName = document.getElementById('selected-file-name');
    
    if (fileInput && fileNameDisplay && selectedFileName) {
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                selectedFileName.textContent = file.name;
                fileNameDisplay.classList.remove('hidden');
            } else {
                fileNameDisplay.classList.add('hidden');
            }
        });
    }
    
    // Contract file upload
    const contractFileInput = document.getElementById('contract_file');
    const contractFileNameDisplay = document.getElementById('contract-file-name-display');
    const selectedContractFileName = document.getElementById('selected-contract-file-name');
    
    if (contractFileInput && contractFileNameDisplay && selectedContractFileName) {
        contractFileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                selectedContractFileName.textContent = file.name;
                contractFileNameDisplay.classList.remove('hidden');
            } else {
                contractFileNameDisplay.classList.add('hidden');
            }
        });
    }
});
</script>

<!-- Tenant Details Modal -->
<div class="modal fade" id="tenantDetailsModal" tabindex="-1" aria-labelledby="tenantDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content rounded-xl overflow-hidden">
            <!-- Header -->
            <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white border-0 py-2">
                <h5 class="modal-title text-base font-semibold flex items-center" id="tenantDetailsModalLabel">
                    <i class="bi bi-person mr-1"></i>
                    <span id="modalTenantName">Tenant Details</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body p-3">
                <!-- Loading Spinner -->
                <div id="modalLoadingSpinner" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="mt-2 text-sm text-gray-600">Loading tenant details...</div>
                </div>
                
                <!-- Error Message -->
                <div id="modalError" class="d-none">
                    <div class="alert alert-danger" role="alert">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        <span id="modalErrorMessage">Failed to load tenant details</span>
                    </div>
                </div>
                
                <!-- Content -->
                <div id="modalContent" class="d-none">
                    <!-- Basic Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-person text-gray-500 mr-1"></i>Name:
                                </span>
                                <span class="text-sm font-semibold" id="personalName">-</span>
                                                </div>
                                            </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-tag text-gray-500 mr-1"></i>Alias:
                                </span>
                                <span class="text-sm font-semibold" id="personalAlias">-</span>
                                            </div>
                                        </div>
                                    </div>

                    <!-- Contact Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-envelope text-gray-500 mr-1"></i>Email:
                                </span>
                                <span class="text-sm font-semibold" id="personalEmail">-</span>
                                </div>
                            </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-telephone text-gray-500 mr-1"></i>Phone:
                                </span>
                                <span class="text-sm font-semibold" id="personalPhone">-</span>
                                                </div>
                                            </div>
                                            </div>

                    <!-- Address Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-geo-alt text-gray-500 mr-1"></i>City:
                                </span>
                                <span class="text-sm font-semibold" id="personalCity">-</span>
                                        </div>
                                    </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-geo-alt text-gray-500 mr-1"></i>Province:
                                </span>
                                <span class="text-sm font-semibold" id="personalProvince">-</span>
                                </div>
                            </div>
                                                </div>

                    <!-- Birth Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-calendar text-gray-500 mr-1"></i>Birthday:
                                </span>
                                <span class="text-sm font-semibold" id="personalBirthday">-</span>
                                            </div>
                                            </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-geo-alt text-gray-500 mr-1"></i>Birthplace:
                                </span>
                                <span class="text-sm font-semibold" id="personalBirthplace">-</span>
                                        </div>
                                    </div>
                                </div>

                    <!-- Employment Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-building text-gray-500 mr-1"></i>Company:
                                </span>
                                <span class="text-sm font-semibold" id="employer">-</span>
                            </div>
                                                </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-briefcase text-gray-500 mr-1"></i>Position:
                                </span>
                                <span class="text-sm font-semibold" id="position">-</span>
                                            </div>
                                            </div>
                                        </div>

                    <!-- Salary Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-briefcase text-gray-500 mr-1"></i>Salary:
                                </span>
                                <span class="text-sm font-semibold" id="salary">-</span>
                                    </div>
                                </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-telephone text-gray-500 mr-1"></i>Work Phone:
                                </span>
                                <span class="text-sm font-semibold" id="workPhone">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Allowances -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-plus-circle text-gray-500 mr-1"></i>Allowances:
                                </span>
                                <span class="text-sm font-semibold" id="allowances">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-house text-gray-500 mr-1"></i>Status:
                                </span>
                                <span class="text-sm font-semibold" id="statusText">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Spouse Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-people text-gray-500 mr-1"></i>Spouse Name:
                                </span>
                                <span class="text-sm font-semibold" id="spouseName">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-building text-gray-500 mr-1"></i>Spouse Company:
                                </span>
                                <span class="text-sm font-semibold" id="spouseCompany">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Spouse Employment -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-briefcase text-gray-500 mr-1"></i>Spouse Position:
                                </span>
                                <span class="text-sm font-semibold" id="spousePosition">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-briefcase text-gray-500 mr-1"></i>Spouse Salary:
                                </span>
                                <span class="text-sm font-semibold" id="spouseSalary">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Business Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-shop text-gray-500 mr-1"></i>Business Name:
                                </span>
                                <span class="text-sm font-semibold" id="businessName">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-gear text-gray-500 mr-1"></i>Business Nature:
                                </span>
                                <span class="text-sm font-semibold" id="businessNature">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Business Details -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-person-check text-gray-500 mr-1"></i>Business Ownership:
                                </span>
                                <span class="text-sm font-semibold" id="businessOwnership">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-telephone text-gray-500 mr-1"></i>Business Phone:
                                </span>
                                <span class="text-sm font-semibold" id="businessPhone">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Emergency Contact -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-person text-gray-500 mr-1"></i>Emergency Contact:
                                </span>
                                <span class="text-sm font-semibold" id="emergencyContactName">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-telephone text-gray-500 mr-1"></i>Emergency Phone:
                                </span>
                                <span class="text-sm font-semibold" id="emergencyContactPhone">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Current Lease Information -->
                    <div class="row mb-2" id="currentLeaseInfo" style="display: none;">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-building text-gray-500 mr-1"></i>Current Unit:
                                </span>
                                <span class="text-sm font-semibold" id="currentUnit">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-calendar text-gray-500 mr-1"></i>Lease Start:
                                </span>
                                <span class="text-sm font-semibold" id="leaseStartDate">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Occupants Information -->
                    <div class="row mb-2" id="occupantsInfo" style="display: none;">
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-people text-gray-500 mr-1"></i>Occupants:
                                </span>
                                <span class="text-sm font-semibold" id="occupantsList">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Documents Information -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-file-earmark-text text-gray-500 mr-1"></i>ID Document:
                                </span>
                                <span class="text-sm font-semibold" id="idDocumentStatus">-</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                <span class="text-xs font-medium text-gray-600">
                                    <i class="bi bi-file-earmark-text text-gray-500 mr-1"></i>Contract Document:
                                </span>
                                <span class="text-sm font-semibold" id="contractDocumentStatus">-</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer bg-gray-50 px-3 py-2 flex justify-end space-x-2">
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle mr-1"></i>
                    Close
                </button>
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" onclick="openEditTenantModalFromView()">
                    <i class="bi bi-pencil mr-1"></i>
                    Edit Tenant
                </button>
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors" onclick="openCreateLeaseFromView()">
                    <i class="bi bi-file-earmark-plus mr-1"></i>
                    Create Lease
                </button>
            </div>
        </div>
    </div>
<!-- Hidden input to store current tenant ID -->
<input type="hidden" id="modalTenantId" value="">
<input type="hidden" id="editModalTenantId" value="">
<input type="hidden" id="ledgerTenantId" value="">


                    <div class="p-2">
                        <div class="card border-0 shadow-sm mb-2">
                            <div class="card-header bg-light border-bottom py-2">
                                <h6 class="mb-0 d-flex align-items-center text-sm">
                                    <i class="bi bi-person me-2 text-blue-600"></i>
                                        Basic Information
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Full Name *</label>
                                                <input type="text" class="form-control form-control-sm" id="editName" name="name" required>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Alias</label>
                                                <input type="text" class="form-control form-control-sm" id="editAlias" name="alias">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Email Address *</label>
                                                <input type="email" class="form-control form-control-sm" id="editEmail" name="email" required>
                                    </div>
                                    <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Phone Number *</label>
                                                <input type="tel" class="form-control form-control-sm" id="editPhone" name="phone" required>
                                        </div>
                                    </div>
                                        </div>
                                    </div>
                                        </div>
                                    </div>
                                        </div>

                    <!-- Main Content Grid -->
                    <div class="p-4">
                        <div class="row g-4">
                            <!-- Left Column -->
                            <div class="col-lg-8">
                                <!-- Personal Information -->
                                <div class="card border-0 shadow-sm mb-4">
                                    <div class="card-header bg-white border-bottom border-gray-200 py-3">
                                        <h5 class="mb-0 d-flex align-items-center fw-semibold text-gray-900">
                                            <i class="bi bi-person-circle me-2 text-blue-500"></i>
                                            Personal Information
                                        </h5>
                                    </div>
                                    <div class="card-body p-4">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Full Name</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalName">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Alias</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalAlias">-</span>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Email</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalEmail">-</span>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Phone</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalPhone">-</span>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Address</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalCity">-</span>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Province</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalProvince">-</span>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Birthday</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalBirthday">-</span>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2">
                                                    <span class="text-sm font-medium text-gray-600">Birthplace</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="personalBirthplace">-</span>
                                                </div>
                                            </div>
                                </div>
                            </div>
                        </div>

                        <!-- Employment Information -->
                                <div class="card border-0 shadow-sm mb-4">
                                    <div class="card-header bg-white border-bottom border-gray-200 py-3">
                                        <h5 class="mb-0 d-flex align-items-center fw-semibold text-gray-900">
                                            <i class="bi bi-briefcase me-2 text-green-500"></i>
                                    Employment Information
                                        </h5>
                            </div>
                                    <div class="card-body p-4">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Company</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="employer">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Position</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="position">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Work Phone</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="workPhone">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Salary</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="salary">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-12">
                                                <div class="d-flex justify-content-between align-items-center py-2">
                                                    <span class="text-sm font-medium text-gray-600">Other Allowances</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="allowances">-</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Spouse Information -->
                                <div class="card border-0 shadow-sm mb-4">
                                    <div class="card-header bg-white border-bottom border-gray-200 py-3">
                                        <h5 class="mb-0 d-flex align-items-center fw-semibold text-gray-900">
                                            <i class="bi bi-people me-2 text-purple-500"></i>
                                    Spouse Information
                                        </h5>
                            </div>
                                    <div class="card-body p-4">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Spouse Name</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="spouseName">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Company</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="spouseCompany">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Position</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="spousePosition">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Phone</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="spousePhone">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                    <span class="text-sm font-medium text-gray-600">Salary</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="spouseSalary">-</span>
                                        </div>
                                    </div>
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center py-2">
                                                    <span class="text-sm font-medium text-gray-600">Allowances</span>
                                                    <span class="text-sm font-semibold text-gray-900" id="spouseAllowances">-</span>
                                                </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                            <!-- Right Column -->
                            <div class="col-lg-4">

                        <!-- Business Information -->
                                <div class="card border-0 shadow-sm mb-4">
                                    <div class="card-header bg-white border-bottom border-gray-200 py-3">
                                        <h5 class="mb-0 d-flex align-items-center fw-semibold text-gray-900">
                                            <i class="bi bi-building me-2 text-orange-500"></i>
                                    Business Information
                                        </h5>
                            </div>
                                    <div class="card-body p-4">
                                        <div class="space-y-3">
                                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                <span class="text-sm font-medium text-gray-600">Nature of Business</span>
                                                <span class="text-sm font-semibold text-gray-900" id="businessNature">-</span>
                                        </div>
                                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                <span class="text-sm font-medium text-gray-600">Business Name</span>
                                                <span class="text-sm font-semibold text-gray-900" id="businessName">-</span>
                                    </div>
                                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                <span class="text-sm font-medium text-gray-600">Ownership</span>
                                                <span class="text-sm font-semibold text-gray-900" id="businessOwnership">-</span>
                                        </div>
                                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                <span class="text-sm font-medium text-gray-600">Business Address</span>
                                                <span class="text-sm font-semibold text-gray-900" id="businessAddress">-</span>
                                    </div>
                                            <div class="d-flex justify-content-between align-items-center py-2">
                                                <span class="text-sm font-medium text-gray-600">Business Phone</span>
                                                <span class="text-sm font-semibold text-gray-900" id="businessPhone">-</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Occupants -->
                                <div class="card border-0 shadow-sm mb-4">
                                    <div class="card-header bg-white border-bottom border-gray-200 py-3">
                                        <h5 class="mb-0 d-flex align-items-center fw-semibold text-gray-900">
                                            <i class="bi bi-people-fill me-2 text-indigo-500"></i>
                                    Occupants
                                        </h5>
                            </div>
                                    <div class="card-body p-4">
                                        <div class="text-center py-3">
                                            <i class="bi bi-person-x text-gray-400 fs-1 mb-3"></i>
                                            <p class="text-muted mb-0" id="occupantsInfo">No occupants recorded</p>
                                </div>
                            </div>
                        </div>

                        <!-- Emergency Contact -->
                                <div class="card border-0 shadow-sm">
                                    <div class="card-header bg-white border-bottom border-gray-200 py-3">
                                        <h5 class="mb-0 d-flex align-items-center fw-semibold text-gray-900">
                                            <i class="bi bi-telephone me-2 text-red-500"></i>
                                    Emergency Contact
                                        </h5>
                            </div>
                                    <div class="card-body p-4">
                                        <div class="space-y-3">
                                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-gray-100">
                                                <span class="text-sm font-medium text-gray-600">Contact Name</span>
                                                <span class="text-sm font-semibold text-gray-900" id="emergencyContactName">-</span>
                                        </div>
                                            <div class="d-flex justify-content-between align-items-center py-2">
                                                <span class="text-sm font-medium text-gray-600">Phone Number</span>
                                                <span class="text-sm font-semibold text-gray-900" id="emergencyContactPhone">-</span>
                                    </div>
                                        </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Documents & Identification -->
                        <div class="card border-0 shadow-sm mb-2">
                            <div class="card-header bg-light border-bottom py-2">
                                <h6 class="mb-0 d-flex align-items-center text-sm">
                                    <i class="bi bi-file-earmark-text me-2 text-gray-600"></i>
                                    Documents & Identification
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">ID Document:</span>
                                            <div class="text-xs text-dark ms-1" id="idDocument"></div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Contract Document:</span>
                                            <div class="text-xs text-dark ms-1" id="contractDocument"></div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Lease Contract:</span>
                                            <div class="text-xs text-dark ms-1" id="leaseContract"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Current Lease & Financial Summary -->
                        <div class="row g-2 mb-2">
                            <!-- Current Lease -->
                            <div class="col-lg-6">
                                <div class="card border-0 shadow-sm" id="currentLeaseCard" style="display: none;">
                                    <div class="card-header bg-success bg-opacity-10 border-bottom py-2">
                                        <h6 class="mb-0 d-flex align-items-center text-sm">
                                            <i class="bi bi-house-check me-2 text-green-600"></i>
                                            Current Lease
                                        </h6>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Unit:</span>
                                            <span class="text-xs text-dark ms-1" id="leaseUnit"></span>
                                        </div>
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Rent:</span>
                                            <span class="text-xs text-dark ms-1" id="leaseRent"></span>
                                        </div>
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Start Date:</span>
                                            <span class="text-xs text-dark ms-1" id="leaseStartDate"></span>
                                        </div>
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">End Date:</span>
                                            <span class="text-xs text-dark ms-1" id="leaseEndDate"></span>
                                        </div>
                                        <div class="mb-1" id="advancePaymentRow" style="display: none;">
                                            <span class="text-xs font-medium text-muted">Advance:</span>
                                            <span class="text-xs text-success ms-1" id="advancePayment"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Financial Summary -->
                            <div class="col-lg-6">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-header bg-light border-bottom py-2">
                                        <h6 class="mb-0 d-flex align-items-center text-sm">
                                            <i class="bi bi-graph-up me-2 text-blue-600"></i>
                                            Financial Summary
                                        </h6>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Total Invoiced:</span>
                                            <span class="text-xs text-dark ms-1" id="totalInvoiced"></span>
                                        </div>
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Total Paid:</span>
                                            <span class="text-xs text-success ms-1" id="totalPaid"></span>
                                        </div>
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Balance:</span>
                                            <span class="text-xs ms-1" id="balance"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div id="modalError" class="d-none p-4 text-center">
                    <div class="text-danger mb-3">
                        <i class="bi bi-exclamation-triangle fs-1"></i>
                    </div>
                    <h5 class="text-danger">Error Loading Tenant Details</h5>
                    <p class="text-muted">Unable to load tenant information. Please try again.</p>
                    <button type="button" class="btn btn-primary" onclick="openTenantModal(document.getElementById('modalTenantId').value)">
                        <i class="bi bi-arrow-clockwise me-2"></i>Retry
                    </button>
                </div>
            </div>
            <!-- Simple Footer -->
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle me-1"></i>Close
                </button>
                <button type="button" class="btn btn-outline-primary" onclick="openEditTenantModalFromView()">
                    <i class="bi bi-pencil me-1"></i>Edit
                </button>
                <button type="button" class="btn btn-success" onclick="openCreateLeaseFromView()">
                    <i class="bi bi-file-earmark-plus me-1"></i>Create Lease
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden input to store current tenant ID -->
<input type="hidden" id="modalTenantId" value="">
<input type="hidden" id="editModalTenantId" value="">
<input type="hidden" id="ledgerTenantId" value="">

<!-- Edit Tenant Modal -->
<div class="modal fade" id="editTenantModal" tabindex="-1" aria-labelledby="editTenantModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-gradient-to-r from-green-600 to-green-700 text-white">
                <h5 class="modal-title d-flex align-items-center" id="editTenantModalLabel">
                    <i class="bi bi-pencil me-2"></i>
                    Edit Tenant
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div id="editModalLoadingSpinner" class="d-flex justify-content-center align-items-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <span class="ms-3">Loading tenant data...</span>
                </div>
                <div id="editModalContent" class="d-none">
                    <form id="editTenantForm" enctype="multipart/form-data">
                        <input type="hidden" id="editTenantId" name="tenant_id" value="">
                        
                        <!-- Basic Information -->
                        <div class="p-2">
                            <div class="card border-0 shadow-sm mb-2">
                                <div class="card-header bg-light border-bottom py-2">
                                    <h6 class="mb-0 d-flex align-items-center text-sm">
                                        <i class="bi bi-person me-2 text-blue-600"></i>
                                        Basic Information
                                    </h6>
                                </div>
                                <div class="card-body p-2">
                                    <div class="row g-2">
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Full Name *</label>
                                                <input type="text" class="form-control form-control-sm" id="editName" name="name" required>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Alias</label>
                                                <input type="text" class="form-control form-control-sm" id="editAlias" name="alias">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Email Address *</label>
                                                <input type="email" class="form-control form-control-sm" id="editEmail" name="email" required>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Phone Number *</label>
                                                <input type="tel" class="form-control form-control-sm" id="editPhone" name="phone" required>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">City</label>
                                                <input type="text" class="form-control form-control-sm" id="editAddressCity" name="address_city">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Province</label>
                                                <input type="text" class="form-control form-control-sm" id="editAddressProvince" name="address_province">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Birthday</label>
                                                <input type="date" class="form-control form-control-sm" id="editBirthday" name="birthday">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Birthplace</label>
                                                <input type="text" class="form-control form-control-sm" id="editBirthplace" name="birthplace">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Emergency Contact -->
                            <div class="card border-0 shadow-sm mb-2">
                                <div class="card-header bg-light border-bottom py-2">
                                    <h6 class="mb-0 d-flex align-items-center text-sm">
                                        <i class="bi bi-telephone me-2 text-orange-600"></i>
                                        Emergency Contact
                                    </h6>
                                </div>
                                <div class="card-body p-2">
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Emergency Contact Name</label>
                                                <input type="text" class="form-control form-control-sm" id="editEmergencyContactName" name="emergency_contact_name">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Emergency Contact Phone</label>
                                                <input type="tel" class="form-control form-control-sm" id="editEmergencyContactPhone" name="emergency_contact_phone">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Employment Information -->
                            <div class="card border-0 shadow-sm mb-2">
                                <div class="card-header bg-light border-bottom py-2">
                                    <h6 class="mb-0 d-flex align-items-center text-sm">
                                        <i class="bi bi-briefcase me-2 text-green-600"></i>
                                        Employment Information
                                    </h6>
                                </div>
                                <div class="card-body p-2">
                                    <div class="row g-2">
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Company Name</label>
                                                <input type="text" class="form-control form-control-sm" id="editCompanyName" name="company_name">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Position</label>
                                                <input type="text" class="form-control form-control-sm" id="editPosition" name="position">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Company Phone</label>
                                                <input type="tel" class="form-control form-control-sm" id="editCompanyPhone" name="company_phone">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Salary</label>
                                                <input type="number" class="form-control form-control-sm" id="editSalary" name="salary" step="0.01">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Other Allowances</label>
                                                <input type="number" class="form-control form-control-sm" id="editOtherAllowances" name="other_allowances" step="0.01">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Spouse Information -->
                            <div class="card border-0 shadow-sm mb-2">
                                <div class="card-header bg-light border-bottom py-2">
                                    <h6 class="mb-0 d-flex align-items-center text-sm">
                                        <i class="bi bi-heart me-2 text-pink-600"></i>
                                        Spouse Information
                                    </h6>
                                </div>
                                <div class="card-body p-2">
                                    <div class="row g-2">
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Spouse Name</label>
                                                <input type="text" class="form-control form-control-sm" id="editSpouseName" name="spouse_name">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Spouse Company</label>
                                                <input type="text" class="form-control form-control-sm" id="editSpouseCompany" name="spouse_company">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Spouse Position</label>
                                                <input type="text" class="form-control form-control-sm" id="editSpousePosition" name="spouse_position">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Spouse Phone</label>
                                                <input type="tel" class="form-control form-control-sm" id="editSpousePhone" name="spouse_phone">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Spouse Salary</label>
                                                <input type="number" class="form-control form-control-sm" id="editSpouseSalary" name="spouse_salary" step="0.01">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Spouse Allowances</label>
                                                <input type="number" class="form-control form-control-sm" id="editSpouseAllowances" name="spouse_allowances" step="0.01">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Business Information -->
                            <div class="card border-0 shadow-sm mb-2">
                                <div class="card-header bg-light border-bottom py-2">
                                    <h6 class="mb-0 d-flex align-items-center text-sm">
                                        <i class="bi bi-building me-2 text-indigo-600"></i>
                                        Business Information
                                    </h6>
                                </div>
                                <div class="card-body p-2">
                                    <div class="row g-2">
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Business Nature</label>
                                                <input type="text" class="form-control form-control-sm" id="editBusinessNature" name="business_nature">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Business Name</label>
                                                <input type="text" class="form-control form-control-sm" id="editBusinessName" name="business_name">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Business Phone</label>
                                                <input type="tel" class="form-control form-control-sm" id="editBusinessPhone" name="business_phone">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Business Ownership</label>
                                                <select class="form-control form-control-sm" id="editBusinessOwnership" name="business_ownership">
                                                    <option value="">Select...</option>
                                                    <option value="owned">Owned</option>
                                                    <option value="shared">Shared</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-12">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Business Address</label>
                                                <textarea class="form-control form-control-sm" id="editBusinessAddress" name="business_address" rows="2"></textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Occupants -->
                            <div class="card border-0 shadow-sm mb-2">
                                <div class="card-header bg-light border-bottom py-2">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <h6 class="mb-0 d-flex align-items-center text-sm">
                                            <i class="bi bi-people me-2 text-orange-600"></i>
                                            Occupants
                                        </h6>
                                        <button type="button" id="add-occupant-edit" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-plus-circle me-1"></i>Add
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body p-2">
                                    <div id="occupants-container-edit" class="space-y-2">
                                        <!-- Occupants will be populated here -->
                                    </div>
                                </div>
                            </div>

                            <!-- Document Upload -->
                            <div class="card border-0 shadow-sm mb-2">
                                <div class="card-header bg-light border-bottom py-2">
                                    <h6 class="mb-0 d-flex align-items-center text-sm">
                                        <i class="bi bi-file-earmark-arrow-up me-2 text-indigo-600"></i>
                                        Document Upload
                                    </h6>
                                </div>
                                <div class="card-body p-2">
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">ID Document</label>
                                                <input type="file" class="form-control form-control-sm" id="editIdDocument" name="id_document" accept=".pdf,.jpg,.jpeg,.png">
                                                <div class="form-text text-xs">Current: <span id="currentIdDocument" class="text-muted">None</span></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-2">
                                                <label class="form-label text-xs font-medium text-muted">Contract Document</label>
                                                <input type="file" class="form-control form-control-sm" id="editContractDocument" name="contract_document" accept=".pdf,.jpg,.jpeg,.png">
                                                <div class="form-text text-xs">Current: <span id="currentContractDocument" class="text-muted">None</span></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div id="editModalError" class="d-none p-4 text-center">
                    <div class="text-danger mb-3">
                        <i class="bi bi-exclamation-triangle fs-1"></i>
                    </div>
                    <h5 class="text-danger">Error Loading Tenant Data</h5>
                    <p class="text-muted">Unable to load tenant information. Please try again.</p>
                    <button type="button" class="btn btn-primary" onclick="openEditTenantModal(document.getElementById('editModalTenantId').value)">
                        <i class="bi bi-arrow-clockwise me-2"></i>Retry
                    </button>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-2"></i>Cancel
                </button>
                <button type="button" class="btn btn-primary" onclick="saveTenantChanges()">
                    <i class="bi bi-check-lg me-2"></i>Save Changes
                </button>
            </div>
        </div>
    </div>
</div>

<!-- View Ledger Modal -->
<div class="modal fade" id="tenantLedgerModal" tabindex="-1" aria-labelledby="tenantLedgerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-gradient-to-r from-green-600 to-green-700 text-white">
                <h5 class="modal-title d-flex align-items-center" id="tenantLedgerModalLabel">
                    <i class="bi bi-receipt me-2"></i>
                    <span id="ledgerTenantName">Tenant Ledger</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div id="ledgerLoadingSpinner" class="d-flex justify-content-center align-items-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <span class="ms-3">Loading ledger data...</span>
                </div>
                <div id="ledgerContent" class="d-none">
                    <!-- Financial Summary Cards -->
                    <div class="p-2">
                        <div class="row g-2 mb-2">
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-2">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-blue-100 rounded-lg d-flex align-items-center justify-content-center">
                                                    <i class="bi bi-receipt text-sm text-blue-600"></i>
                                                </div>
                                            </div>
                                            <div class="ms-2">
                                                <p class="text-xs font-medium text-muted mb-0">Total Invoiced</p>
                                                <p class="text-sm font-semibold text-dark mb-0" id="ledgerTotalInvoiced"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-2">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-green-100 rounded-lg d-flex align-items-center justify-content-center">
                                                    <i class="bi bi-credit-card text-sm text-green-600"></i>
                                                </div>
                                            </div>
                                            <div class="ms-2">
                                                <p class="text-xs font-medium text-muted mb-0">Total Paid</p>
                                                <p class="text-sm font-semibold text-success mb-0" id="ledgerTotalPaid"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-2">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-red-100 rounded-lg d-flex align-items-center justify-content-center">
                                                    <i class="bi bi-exclamation-triangle text-sm text-red-600"></i>
                                                </div>
                                            </div>
                                            <div class="ms-2">
                                                <p class="text-xs font-medium text-muted mb-0">Outstanding</p>
                                                <p class="text-sm font-semibold mb-0" id="ledgerOutstanding"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-2">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-purple-100 rounded-lg d-flex align-items-center justify-content-center">
                                                    <i class="bi bi-calendar text-sm text-purple-600"></i>
                                                </div>
                                            </div>
                                            <div class="ms-2">
                                                <p class="text-xs font-medium text-muted mb-0">Last Payment</p>
                                                <p class="text-sm font-semibold text-dark mb-0" id="ledgerLastPayment"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Transaction History -->
                    <div class="p-2">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-light border-bottom py-2">
                                <h6 class="mb-0 d-flex align-items-center text-sm">
                                    <i class="bi bi-list-ul me-2 text-blue-600"></i>
                                    Transaction History
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th class="text-xs font-medium text-muted">Date</th>
                                                <th class="text-xs font-medium text-muted">Type</th>
                                                <th class="text-xs font-medium text-muted">Description</th>
                                                <th class="text-xs font-medium text-muted text-end">Amount</th>
                                                <th class="text-xs font-medium text-muted text-end">Balance</th>
                                            </tr>
                                        </thead>
                                        <tbody id="ledgerTransactions">
                                            <!-- Transactions will be populated here -->
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                <div id="ledgerError" class="d-none p-4 text-center">
                    <div class="text-danger mb-3">
                        <i class="bi bi-exclamation-triangle fs-1"></i>
                    </div>
                    <h5 class="text-danger">Error Loading Ledger</h5>
                    <p class="text-muted">Unable to load ledger information. Please try again.</p>
                    <button type="button" class="btn btn-primary" onclick="openTenantLedgerModal(document.getElementById('ledgerTenantId').value)">
                        <i class="bi bi-arrow-clockwise me-2"></i>Retry
                    </button>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-2"></i>Close
                </button>
                <a href="#" class="btn btn-primary" id="viewFullLedgerBtn">
                    <i class="bi bi-journal-text me-2"></i>View Full Ledger
                </a>
                <a href="#" class="btn btn-success" id="recordPaymentBtn">
                    <i class="bi bi-credit-card me-2"></i>Record Payment
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Hidden input to store current edit tenant ID -->
<input type="hidden" id="editModalTenantId" value="">

<script>
// Function to open tenant details modal
function openTenantModal(tenantId) {
    console.log('Opening tenant modal for ID:', tenantId);
    
    // Validate tenant ID
    if (!tenantId || tenantId === 'undefined' || tenantId === 'null') {
        console.error('Invalid tenant ID:', tenantId);
        alert('Invalid tenant ID. Please try again.');
        return;
    }
    
    // Check if modal element exists
    const modalElement = document.getElementById('tenantDetailsModal');
    if (!modalElement) {
        console.error('Modal element not found!');
        alert('Modal element not found. Please refresh the page.');
        return;
    }
    
    // Check if Bootstrap is available
    if (typeof bootstrap === 'undefined') {
        console.error('Bootstrap not loaded!');
        alert('Bootstrap not loaded. Please refresh the page.');
        return;
    }
    
    // Check if required elements exist
    const modalTenantId = document.getElementById('modalTenantId');
    const modalLoadingSpinner = document.getElementById('modalLoadingSpinner');
    const modalContent = document.getElementById('modalContent');
    const modalError = document.getElementById('modalError');
    
    if (!modalTenantId || !modalLoadingSpinner || !modalContent || !modalError) {
        console.error('Required modal elements not found!');
        console.log('Missing elements:', {
            modalTenantId: !!modalTenantId,
            modalLoadingSpinner: !!modalLoadingSpinner,
            modalContent: !!modalContent,
            modalError: !!modalError
        });
        alert('Required modal elements not found. Please refresh the page.');
        return;
    }
    
    modalTenantId.value = tenantId;
    
    // Show loading spinner and hide content
    modalLoadingSpinner.classList.remove('d-none');
    modalContent.classList.add('d-none');
    modalError.classList.add('d-none');
    
    console.log('Modal elements found, showing modal...');
    
    // Show modal with backdrop disabled
    const modal = new bootstrap.Modal(modalElement, {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    console.log('Modal shown, fetching tenant details...');
    
    // Fetch tenant details
    fetch(`../api/get_tenant_details.php?id=${tenantId}`, {
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('API response status:', response.status, response.statusText);
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('API response data:', data);
            if (data.success) {
                console.log('Successfully received tenant data, populating modal...');
                populateModal(data.data);
            } else {
                console.error('API error:', data.error);
                showModalError(data.error || 'Failed to load tenant details');
            }
        })
        .catch(error => {
            console.error('Fetch error:', error);
            showModalError('Network error occurred while loading tenant details: ' + error.message);
        });
}

// Test function to verify tenant details loading
function testTenantDetailsLoading(tenantId = 1) {
    console.log('Testing tenant details loading for ID:', tenantId);
    
    // Check if elements exist
    const elements = [
        'leaseTenantName',
        'leaseTenantEmail', 
        'leaseTenantPhone',
        'leaseEmergencyContact',
        'leaseEmergencyPhone'
    ];
    
    console.log('Checking DOM elements...');
    elements.forEach(id => {
        const element = document.getElementById(id);
        console.log(`${id}:`, element ? 'EXISTS' : 'MISSING');
    });
    
    // Test API call
    console.log('Testing API call...');
    fetch(`../api/get_tenant_details.php?id=${tenantId}`, {
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('API Response Status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('API Response Data:', data);
        })
        .catch(error => {
            console.error('API Error:', error);
        });
}

// Make test function available globally
window.testTenantDetailsLoading = testTenantDetailsLoading;

// Function to populate modal with tenant data
function populateModal(data) {
    console.log('Populating modal with data:', data);
    
    try {
    const tenant = data.tenant;
    const applicationDetails = data.applicationDetails || {};
    const currentLease = data.currentLease;
    const financialSummary = data.financialSummary;
        const occupants = data.occupants || [];
        
        console.log('Data components:', { tenant, applicationDetails, currentLease, financialSummary, occupants });
        
        // Update modal title
        const modalTenantName = document.getElementById('modalTenantName');
        if (modalTenantName) {
            modalTenantName.textContent = tenant.name;
    } else {
            console.error('modalTenantName element not found');
        }
        
        // Update all tenant information
        const tenantElements = {
            // Basic Information
            'personalName': tenant.name,
            'personalAlias': applicationDetails.alias || 'Not provided',
            
            // Contact Information
            'personalEmail': tenant.email,
            'personalPhone': tenant.phone,
            
            // Address Information
            'personalCity': applicationDetails.address_city || 'Not provided',
            'personalProvince': applicationDetails.address_province || 'Not provided',
            
            // Birth Information
            'personalBirthday': applicationDetails.birthday ? formatDate(applicationDetails.birthday) : 'Not provided',
            'personalBirthplace': applicationDetails.birthplace || 'Not provided',
            
            // Employment Information
            'employer': applicationDetails.company_name || 'Not provided',
            'position': applicationDetails.position || 'Not provided',
            'workPhone': applicationDetails.company_phone || 'Not provided',
            
            // Salary Information
            'salary': applicationDetails.salary ? formatCurrency(applicationDetails.salary) : 'Not provided',
            'allowances': applicationDetails.other_allowances ? formatCurrency(applicationDetails.other_allowances) : 'Not provided',
            
            // Spouse Information
            'spouseName': applicationDetails.spouse_name || 'Not provided',
            'spouseCompany': applicationDetails.spouse_company || 'Not provided',
            'spousePosition': applicationDetails.spouse_position || 'Not provided',
            'spouseSalary': applicationDetails.spouse_salary ? formatCurrency(applicationDetails.spouse_salary) : 'Not provided',
            
            // Business Information
            'businessName': applicationDetails.business_name || 'Not provided',
            'businessNature': applicationDetails.business_nature || 'Not provided',
            'businessOwnership': applicationDetails.business_ownership || 'Not provided',
            'businessPhone': applicationDetails.business_phone || 'Not provided',
            
            // Emergency Contact
            'emergencyContactName': tenant.emergency_contact_name || 'Not provided',
            'emergencyContactPhone': tenant.emergency_contact_phone || 'Not provided',
            
            // Status
            'statusText': currentLease ? 'Leasing' : 'Available'
        };
        
        // Update all elements
        Object.entries(tenantElements).forEach(([id, value]) => {
            const element = document.getElementById(id);
            if (element) {
                element.textContent = value;
    } else {
                console.error(`Element ${id} not found`);
            }
        });
        
        // Update current lease information
        const currentLeaseInfo = document.getElementById('currentLeaseInfo');
        if (currentLeaseInfo) {
            if (currentLease) {
                currentLeaseInfo.style.display = 'block';
                const currentUnit = document.getElementById('currentUnit');
                const leaseStartDate = document.getElementById('leaseStartDate');
                
                if (currentUnit) currentUnit.textContent = currentLease.unit_code;
                if (leaseStartDate) leaseStartDate.textContent = formatDate(currentLease.start_date);
    } else {
                currentLeaseInfo.style.display = 'none';
            }
        }
        
        // Update occupants information
        const occupantsInfo = document.getElementById('occupantsInfo');
        const occupantsList = document.getElementById('occupantsList');
        if (occupantsInfo && occupantsList) {
            if (occupants && occupants.length > 0) {
                occupantsInfo.style.display = 'block';
                const occupantsText = occupants.map(occ => `${occ.name} (${occ.age}y, ${occ.relationship})`).join(', ');
                occupantsList.textContent = occupantsText;
    } else {
                occupantsInfo.style.display = 'none';
            }
        }
        
        // Update document status
        const idDocumentStatus = document.getElementById('idDocumentStatus');
        const contractDocumentStatus = document.getElementById('contractDocumentStatus');
        
        if (idDocumentStatus) {
            idDocumentStatus.textContent = tenant.id_document_path ? 'Uploaded' : 'Not uploaded';
            idDocumentStatus.className = tenant.id_document_path ? 'text-sm font-semibold text-success' : 'text-sm font-semibold text-warning';
        }
        
        if (contractDocumentStatus) {
            contractDocumentStatus.textContent = tenant.contract_document_path ? 'Uploaded' : 'Not uploaded';
            contractDocumentStatus.className = tenant.contract_document_path ? 'text-sm font-semibold text-success' : 'text-sm font-semibold text-warning';
        }
        
        // Show the content and hide loading
    document.getElementById('modalLoadingSpinner').classList.add('d-none');
    document.getElementById('modalContent').classList.remove('d-none');
        
        console.log('Modal populated successfully');
        
    } catch (error) {
        console.error('Error populating modal:', error);
        showModalError('Error displaying tenant information: ' + error.message);
    }
}

// Function to show modal error
function showModalError(message) {
    document.getElementById('modalLoadingSpinner').classList.add('d-none');
    document.getElementById('modalContent').classList.add('d-none');
    document.getElementById('modalError').classList.remove('d-none');
}

// Helper function to format currency
function formatCurrency(amount) {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP'
    }).format(amount);
}

// Helper function to format date
function formatDate(dateString) {
    if (!dateString) return 'Not provided';
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}

// Function to open edit tenant modal from view modal
function openEditTenantModalFromView() {
    const tenantId = document.getElementById('modalTenantId').value;
    if (tenantId) {
        // Get the data from the view details modal instead of making a new API call
        const tenantData = getTenantDataFromViewModal();
        if (tenantData) {
            openEditTenantModalWithData(tenantId, tenantData);
        } else {
            // Fallback to original method if data not available
            openEditTenantModal(tenantId);
        }
    } else {
        console.error('No tenant ID available for editing');
        alert('Error: No tenant ID available for editing');
    }
}

// Function to extract tenant data from the view details modal
function getTenantDataFromViewModal() {
    try {
        const tenantId = document.getElementById('modalTenantId').value;
        
        // Helper function to clean formatted values
        const cleanValue = (value, type = 'text') => {
            if (!value || value === 'Not provided') return '';
            
            if (type === 'currency') {
                // Remove currency formatting (₱, commas, spaces)
                return value.replace(/[₱,\s]/g, '');
            } else if (type === 'date') {
                // Convert formatted date back to YYYY-MM-DD format
                if (value.includes(',')) {
                    const date = new Date(value);
                    if (!isNaN(date.getTime())) {
                        return date.toISOString().split('T')[0];
                    }
                }
                return value;
            }
            return value;
        };
        
        // Extract data from the view modal elements
        const tenantData = {
            tenant: {
                id: tenantId,
                name: cleanValue(document.getElementById('personalName')?.textContent),
                email: cleanValue(document.getElementById('personalEmail')?.textContent),
                phone: cleanValue(document.getElementById('personalPhone')?.textContent),
                emergency_contact_name: cleanValue(document.getElementById('emergencyContactName')?.textContent),
                emergency_contact_phone: cleanValue(document.getElementById('emergencyContactPhone')?.textContent),
                id_document_path: document.getElementById('idDocumentStatus')?.textContent === 'Uploaded' ? 'uploaded' : null,
                contract_document_path: document.getElementById('contractDocumentStatus')?.textContent === 'Uploaded' ? 'uploaded' : null
            },
            applicationDetails: {
                alias: cleanValue(document.getElementById('personalAlias')?.textContent),
                address_city: cleanValue(document.getElementById('personalCity')?.textContent),
                address_province: cleanValue(document.getElementById('personalProvince')?.textContent),
                birthday: cleanValue(document.getElementById('personalBirthday')?.textContent, 'date'),
                birthplace: cleanValue(document.getElementById('personalBirthplace')?.textContent),
                company_name: cleanValue(document.getElementById('employer')?.textContent),
                position: cleanValue(document.getElementById('position')?.textContent),
                company_phone: cleanValue(document.getElementById('workPhone')?.textContent),
                salary: cleanValue(document.getElementById('salary')?.textContent, 'currency'),
                other_allowances: cleanValue(document.getElementById('allowances')?.textContent, 'currency'),
                spouse_name: cleanValue(document.getElementById('spouseName')?.textContent),
                spouse_company: cleanValue(document.getElementById('spouseCompany')?.textContent),
                spouse_position: cleanValue(document.getElementById('spousePosition')?.textContent),
                spouse_phone: '', // Not displayed in view modal
                spouse_salary: cleanValue(document.getElementById('spouseSalary')?.textContent, 'currency'),
                spouse_allowances: '', // Not displayed in view modal
                business_name: cleanValue(document.getElementById('businessName')?.textContent),
                business_nature: cleanValue(document.getElementById('businessNature')?.textContent),
                business_ownership: cleanValue(document.getElementById('businessOwnership')?.textContent),
                business_phone: cleanValue(document.getElementById('businessPhone')?.textContent),
                business_address: '' // Not displayed in view modal
            },
            occupants: [] // Will be populated from API if needed
        };
        
        return tenantData;
    } catch (error) {
        console.error('Error extracting tenant data from view modal:', error);
        return null;
    }
}

// Function to open edit tenant modal with pre-loaded data
function openEditTenantModalWithData(tenantId, tenantData) {
    document.getElementById('editModalTenantId').value = tenantId;
    
    // Reset occupant index
    resetOccupantIndex();
    
    // Hide loading spinner and show content immediately since we have data
    document.getElementById('editModalLoadingSpinner').classList.add('d-none');
    document.getElementById('editModalContent').classList.remove('d-none');
    document.getElementById('editModalError').classList.add('d-none');
    
    // Show modal with backdrop disabled
    const modal = new bootstrap.Modal(document.getElementById('editTenantModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    // Populate the modal with the data
    populateEditModal(tenantData);
    
    // Still fetch occupants separately since they're not in the view modal
    fetch(`../api/get_tenant_edit_data.php?id=${tenantId}`, {
        credentials: 'same-origin'
    })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.data.occupants) {
                // Update only the occupants section
                const occupantsContainer = document.getElementById('occupants-container-edit');
                if (data.data.occupants && data.data.occupants.length > 0) {
                    occupantsContainer.innerHTML = data.data.occupants.map((occupant, index) => `
                        <div class="occupant-row row g-2 p-2 bg-light rounded border">
                            <div class="col-md-3">
                                <label class="form-label text-xs font-medium text-muted">Name</label>
                                <input type="text" name="occupants[${index}][name]" value="${occupant.name || ''}" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label text-xs font-medium text-muted">Age</label>
                                <input type="number" name="occupants[${index}][age]" value="${occupant.age || ''}" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label text-xs font-medium text-muted">Relationship</label>
                                <input type="text" name="occupants[${index}][relationship]" value="${occupant.relationship || ''}" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label text-xs font-medium text-muted">Contact No.</label>
                                <input type="tel" name="occupants[${index}][contact_no]" value="${occupant.contact_no || ''}" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <button type="button" class="btn btn-sm btn-outline-danger remove-occupant-edit">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </div>
                    `).join('');
                } else {
                    occupantsContainer.innerHTML = '<div class="text-center text-muted py-2">No occupants recorded</div>';
                }
            }
        })
        .catch(error => {
            console.error('Error fetching occupants:', error);
            // Don't show error since main data is already loaded
        });
}

// Function to open edit tenant modal
function openEditTenantModal(tenantId) {
    console.log('Opening edit tenant modal for ID:', tenantId);
    
    // Set tenant ID
    document.getElementById('editTenantId').value = tenantId;
    
    // Show loading state
    showEditModalLoading();
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('editTenantModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    // Fetch tenant data
    fetchTenantData(tenantId);
}

// Function to show loading state
function showEditModalLoading() {
    document.getElementById('editModalLoadingSpinner').classList.remove('d-none');
    document.getElementById('editModalContent').classList.add('d-none');
    document.getElementById('editModalError').classList.add('d-none');
}

// Function to show error state
function showEditModalError(message) {
    document.getElementById('editModalLoadingSpinner').classList.add('d-none');
    document.getElementById('editModalContent').classList.add('d-none');
    document.getElementById('editModalError').classList.remove('d-none');
    
    // Update the error message in the existing error modal
    const errorModal = document.getElementById('editModalError');
    if (errorModal) {
        const errorText = errorModal.querySelector('p.text-muted');
        if (errorText) {
            errorText.textContent = message;
        }
    }
}

// Function to show content
function showEditModalContent() {
    console.log('Showing edit modal content...');
    
    const loadingSpinner = document.getElementById('editModalLoadingSpinner');
    const content = document.getElementById('editModalContent');
    const error = document.getElementById('editModalError');
    
    console.log('Loading spinner:', loadingSpinner);
    console.log('Content:', content);
    console.log('Error:', error);
    
    if (loadingSpinner) {
        loadingSpinner.classList.add('d-none');
        console.log('Loading spinner hidden');
    }
    
    if (content) {
        content.classList.remove('d-none');
        console.log('Content shown');
    }
    
    if (error) {
        error.classList.add('d-none');
        console.log('Error hidden');
    }
    
    console.log('Modal content visibility updated');
}

// Function to fetch tenant data
function fetchTenantData(tenantId) {
    console.log('Fetching tenant data for ID:', tenantId);
    
    fetch(`../api/get_tenant_edit_data.php?id=${tenantId}`, {
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('API response status:', response.status);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('API response data:', data);
            if (data.success && data.data) {
                populateEditModal(data.data);
                showEditModalContent();
            } else {
                console.error('API returned error:', data.error);
                showEditModalError(data.error || 'Failed to load tenant data');
            }
        })
        .catch(error => {
            console.error('Error fetching tenant data:', error);
            showEditModalError('Network error occurred while loading tenant data');
        });
}

// Function to retry loading tenant data
function retryEditTenant() {
    const tenantId = document.getElementById('editTenantId').value;
    if (tenantId) {
        showEditModalLoading();
        fetchTenantData(tenantId);
    }
}

// Function to show error in edit modal
function showEditModalError(message) {
    console.log('Showing edit modal error:', message);
    document.getElementById('editModalLoadingSpinner').classList.add('d-none');
    document.getElementById('editModalContent').classList.add('d-none');
    document.getElementById('editModalError').classList.remove('d-none');
    
    // Update the error message in the existing error modal
    const errorModal = document.getElementById('editModalError');
    if (errorModal) {
        const errorText = errorModal.querySelector('p.text-muted');
        if (errorText) {
            errorText.textContent = message;
        }
    }
}

// Function to populate edit modal with tenant data
function populateEditModal(data) {
    console.log('Populating edit modal with data:', data);
    
    const tenant = data.tenant;
    const applicationDetails = data.applicationDetails || {};
    
    console.log('Tenant data:', tenant);
    console.log('Application details:', applicationDetails);
    
    try {
        // Populate basic information - handle both tenant and user data
        setFieldValue('editName', tenant.name || tenant.tenant_name);
        setFieldValue('editAlias', applicationDetails.alias);
        setFieldValue('editEmail', tenant.email);
        setFieldValue('editPhone', tenant.phone);
        setFieldValue('editBirthday', applicationDetails.birthday);
        setFieldValue('editBirthplace', applicationDetails.birthplace);
        
        // Populate address information
        setFieldValue('editAddressCity', applicationDetails.address_city);
        setFieldValue('editAddressProvince', applicationDetails.address_province);
        
        // Populate employment information
        setFieldValue('editCompanyName', applicationDetails.company_name);
        setFieldValue('editPosition', applicationDetails.position);
        setFieldValue('editCompanyPhone', applicationDetails.company_phone);
        setFieldValue('editSalary', applicationDetails.salary);
        setFieldValue('editOtherAllowances', applicationDetails.other_allowances);
        
        // Populate spouse information
        setFieldValue('editSpouseName', applicationDetails.spouse_name);
        setFieldValue('editSpouseCompany', applicationDetails.spouse_company);
        setFieldValue('editSpousePosition', applicationDetails.spouse_position);
        setFieldValue('editSpousePhone', applicationDetails.spouse_phone);
        setFieldValue('editSpouseSalary', applicationDetails.spouse_salary);
        setFieldValue('editSpouseAllowances', applicationDetails.spouse_allowances);
        
        // Populate business information
        setFieldValue('editBusinessNature', applicationDetails.business_nature);
        setFieldValue('editBusinessName', applicationDetails.business_name);
        setFieldValue('editBusinessPhone', applicationDetails.business_phone);
        setFieldValue('editBusinessOwnership', applicationDetails.business_ownership);
        setFieldValue('editBusinessAddress', applicationDetails.business_address);
        
        // Populate emergency contact
        setFieldValue('editEmergencyContactName', tenant.emergency_contact_name);
        setFieldValue('editEmergencyContactPhone', tenant.emergency_contact_phone);
        
        // Show current documents
        setDocumentStatus('currentIdDocument', tenant.id_document_path);
        setDocumentStatus('currentContractDocument', tenant.contract_document_path);
        
        console.log('Edit modal populated successfully');
        
    } catch (error) {
        console.error('Error populating edit modal:', error);
        showEditModalError('Error loading tenant data');
    }
}

// Helper function to set field values
function setFieldValue(fieldId, value) {
    const field = document.getElementById(fieldId);
    console.log(`Setting field ${fieldId}:`, field, 'value:', value);
    if (field) {
        field.value = value || '';
        console.log(`Field ${fieldId} set to:`, field.value);
    } else {
        console.error(`Field ${fieldId} not found!`);
    }
}

// Helper function to set document status
function setDocumentStatus(elementId, documentPath) {
    const element = document.getElementById(elementId);
    if (element) {
        element.textContent = documentPath ? 'Uploaded' : 'None';
        element.className = documentPath ? 'text-success' : 'text-muted';
    }
}

// Occupants functionality for edit modal
let occupantIndex = 0;

// Add occupant functionality
document.addEventListener('click', function(e) {
    if (e.target && e.target.id === 'add-occupant-edit') {
        const container = document.getElementById('occupants-container-edit');
        
        // If container shows "No occupants recorded", clear it
        if (container.innerHTML.includes('No occupants recorded')) {
            container.innerHTML = '';
        }
        
        const newRow = document.createElement('div');
        newRow.className = 'occupant-row row g-2 p-2 bg-light rounded border';
        newRow.innerHTML = `
            <div class="col-md-3">
                <label class="form-label text-xs font-medium text-muted">Name</label>
                <input type="text" name="occupants[${occupantIndex}][name]" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label text-xs font-medium text-muted">Age</label>
                <input type="number" name="occupants[${occupantIndex}][age]" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label text-xs font-medium text-muted">Relationship</label>
                <input type="text" name="occupants[${occupantIndex}][relationship]" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label text-xs font-medium text-muted">Contact No.</label>
                <input type="tel" name="occupants[${occupantIndex}][contact_no]" class="form-control form-control-sm">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" class="btn btn-sm btn-outline-danger remove-occupant-edit">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        `;
        
        container.appendChild(newRow);
        occupantIndex++;
    }
    
    // Remove occupant functionality
    if (e.target && e.target.classList.contains('remove-occupant-edit')) {
        e.target.closest('.occupant-row').remove();
    }
});

// Reset occupant index when modal opens
function resetOccupantIndex() {
    occupantIndex = 0;
}

// Function to open tenant ledger modal
function openTenantLedgerModal(tenantId) {
    document.getElementById('ledgerTenantId').value = tenantId;
    
    // Show loading spinner and hide content/error
    document.getElementById('ledgerLoadingSpinner').classList.remove('d-none');
    document.getElementById('ledgerContent').classList.add('d-none');
    document.getElementById('ledgerError').classList.add('d-none');
    
    // Show modal with backdrop disabled
    const modalElement = document.getElementById('tenantLedgerModal');
    const modal = new bootstrap.Modal(modalElement, {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    // Fetch ledger data
    fetch(`../api/get_tenant_ledger.php?id=${tenantId}`, {
        credentials: 'same-origin'
    })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                populateLedgerModal(data.data);
            } else {
                showLedgerError(data.error || 'Failed to load ledger data');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showLedgerError('Network error occurred while loading ledger data');
        });
}

// Function to populate ledger modal with data
function populateLedgerModal(data) {
    const tenant = data.tenant;
    const financialSummary = data.financialSummary;
    const lastPayment = data.lastPayment;
    const transactions = data.transactions;
    
    // Update modal title
    document.getElementById('ledgerTenantName').textContent = `${tenant.name} - Ledger`;
    
    // Update financial summary cards
    document.getElementById('ledgerTotalInvoiced').textContent = formatCurrency(financialSummary.total_invoiced);
    document.getElementById('ledgerTotalPaid').textContent = formatCurrency(financialSummary.total_paid);
    
    const outstandingElement = document.getElementById('ledgerOutstanding');
    const outstanding = financialSummary.outstanding_balance;
    outstandingElement.textContent = formatCurrency(outstanding);
    outstandingElement.className = outstanding > 0 ? 'text-sm font-semibold text-danger mb-0' : 'text-sm font-semibold text-success mb-0';
    
    document.getElementById('ledgerLastPayment').textContent = lastPayment.last_payment_date ? formatDate(lastPayment.last_payment_date) : 'No payments';
    
    // Populate transaction history
    const transactionsBody = document.getElementById('ledgerTransactions');
    if (transactions.length > 0) {
        // Reverse transactions to show most recent first, but keep running balance calculation
        const reversedTransactions = [...transactions].reverse();
        transactionsBody.innerHTML = reversedTransactions.map(transaction => `
            <tr>
                <td class="text-xs">${formatDate(transaction.transaction_date)}</td>
                <td class="text-xs">
                    <span class="badge ${transaction.transaction_type === 'Invoice' ? 'bg-primary' : 'bg-success'}">
                        ${transaction.transaction_type}
                    </span>
                </td>
                <td class="text-xs">${transaction.description}</td>
                <td class="text-xs text-end ${transaction.entry_type === 'debit' ? 'text-danger' : 'text-success'}">
                    ${transaction.entry_type === 'debit' ? '+' : '-'}${formatCurrency(transaction.amount)}
                </td>
                <td class="text-xs text-end">${formatCurrency(transaction.balance)}</td>
            </tr>
        `).join('');
    } else {
        transactionsBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No transactions found</td></tr>';
    }
    
    
    // Update action buttons
    document.getElementById('viewFullLedgerBtn').href = `tenant_ledger_admin.php?tenant_id=${tenant.id}`;
    document.getElementById('recordPaymentBtn').href = `payments.php?tenant_id=${tenant.id}`;
    
    // Hide loading spinner and show content
    document.getElementById('ledgerLoadingSpinner').classList.add('d-none');
    document.getElementById('ledgerContent').classList.remove('d-none');
}

// Function to show ledger error
function showLedgerError(message) {
    document.getElementById('ledgerLoadingSpinner').classList.add('d-none');
    document.getElementById('ledgerContent').classList.add('d-none');
    document.getElementById('ledgerError').classList.remove('d-none');
}

// Function to save tenant changes
function saveTenantChanges() {
    console.log('Saving tenant changes...');
    
    const form = document.getElementById('editTenantForm');
    const formData = new FormData(form);
    
    // Add action type
    formData.append('action', 'update');
    
    // Validate form
    if (!validateEditForm()) {
        return;
    }
    
    // Show loading state
    const saveBtn = document.querySelector('#editTenantModal .btn-primary');
    const originalText = saveBtn.innerHTML;
    saveBtn.innerHTML = '<i class="bi bi-hourglass-split me-2"></i>Saving...';
    saveBtn.disabled = true;
    
    // Submit form data
    fetch('../api/update_tenant.php', {
        method: 'POST',
        credentials: 'same-origin',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('editTenantModal'));
            modal.hide();
            
            // Show success message
            showSuccessMessage('Tenant updated successfully!');
            
            // Reload page to show updated data
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            // Show error message
            showErrorMessage('Failed to update tenant: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showErrorMessage('Network error occurred while updating tenant: ' + error.message);
    })
    .finally(() => {
        // Restore button state
        saveBtn.innerHTML = originalText;
        saveBtn.disabled = false;
    });
}

// Function to validate edit form
function validateEditForm() {
    const requiredFields = [
        'editName',
        'editEmail', 
        'editPhone',
        'editAddressCity',
        'editAddressProvince',
        'editEmergencyContactName',
        'editEmergencyContactPhone'
    ];
    
    let isValid = true;
    
    // Clear previous validation errors
    clearValidationErrors();
    
    // Validate required fields
    requiredFields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field && !field.value.trim()) {
            showFieldError(fieldId, 'This field is required');
            isValid = false;
        }
    });
    
    // Validate email format
    const emailField = document.getElementById('editEmail');
    if (emailField && emailField.value && !isValidEmail(emailField.value)) {
        showFieldError('editEmail', 'Please enter a valid email address');
        isValid = false;
    }
    
    // Validate phone format
    const phoneField = document.getElementById('editPhone');
    if (phoneField && phoneField.value && !isValidPhone(phoneField.value)) {
        showFieldError('editPhone', 'Please enter a valid phone number');
        isValid = false;
    }
    
    return isValid;
}

// Helper function to validate email
function isValidEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

// Helper function to validate phone
function isValidPhone(phone) {
    const phoneRegex = /^[\+]?[0-9\s\-\(\)]{10,}$/;
    return phoneRegex.test(phone);
}

// Helper function to show field error
function showFieldError(fieldId, message) {
    const field = document.getElementById(fieldId);
    if (field) {
        field.classList.add('is-invalid');
        const feedback = field.parentNode.querySelector('.invalid-feedback');
        if (feedback) {
            feedback.textContent = message;
        }
    }
}

// Helper function to clear validation errors
function clearValidationErrors() {
    const invalidFields = document.querySelectorAll('.is-invalid');
    invalidFields.forEach(field => {
        field.classList.remove('is-invalid');
    });
}

// Function to show success message
function showSuccessMessage(message) {
    // Create temporary success alert
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-success alert-dismissible fade show position-fixed';
    alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
    alertDiv.innerHTML = `
        <i class="bi bi-check-circle me-2"></i>${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(alertDiv);
    
    // Auto-remove after 5 seconds
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.parentNode.removeChild(alertDiv);
        }
    }, 5000);
}

// Function to show validation errors
function showValidationErrors(errors) {
    if (!errors || errors.length === 0) {
        return;
    }
    
    // Create error message with bullet points
    const errorMessage = errors.map(error => `• ${error}`).join('\n');
    
    // Create temporary error alert
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-danger alert-dismissible fade show position-fixed';
    alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 400px; max-width: 500px;';
    alertDiv.innerHTML = `
        <div class="d-flex align-items-start">
            <i class="bi bi-exclamation-triangle me-2 mt-1"></i>
            <div>
                <strong>Please fix the following errors:</strong>
                <div class="mt-2" style="white-space: pre-line;">${errorMessage}</div>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(alertDiv);
    
    // Auto-dismiss after 10 seconds
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.parentNode.removeChild(alertDiv);
        }
    }, 10000);
}

// Function to show error message
function showErrorMessage(message) {
    // Create temporary error alert
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-danger alert-dismissible fade show position-fixed';
    alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
    alertDiv.innerHTML = `
        <i class="bi bi-exclamation-triangle me-2"></i>${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(alertDiv);
    
    // Auto-remove after 5 seconds
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.parentNode.removeChild(alertDiv);
        }
    }, 5000);
}

// Add Tenant Modal Functions
function openAddTenantModal() {
    // Show confirmation modal first
    const confirmationModal = new bootstrap.Modal(document.getElementById('addTenantConfirmationModal'), {
        backdrop: 'static',
        keyboard: false
    });
    confirmationModal.show();
}

function proceedWithAddTenant() {
    // Close confirmation modal
    const confirmationModal = bootstrap.Modal.getInstance(document.getElementById('addTenantConfirmationModal'));
    if (confirmationModal) {
        confirmationModal.hide();
    }
    
    // Open the actual add tenant modal
    const modal = new bootstrap.Modal(document.getElementById('addTenantModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    // Reset form
    document.getElementById('addTenantForm').reset();
    document.getElementById('occupants-container-add').innerHTML = '<div class="text-center text-muted py-2">No occupants added yet</div>';
    resetOccupantIndex();
}

function proceedWithTenantCreation(formData) {
    // Add real-time validation to form fields
    const form = document.getElementById('addTenantForm');
    
    // Get all required fields from HTML
    const requiredFields = form.querySelectorAll('[required]');
    
    requiredFields.forEach(field => {
        const fieldName = field.name;
        
        // Add validation on blur and input events
        field.addEventListener('blur', () => {
            validateRequiredField(field);
        });
        
        field.addEventListener('input', () => {
            // Clear error styling as user types
            if (field.value.trim()) {
                field.classList.remove('is-invalid');
                field.classList.add('is-valid');
                clearFieldErrorMessage(field);
            } else {
                field.classList.remove('is-valid');
            }
        });
        
        // Add specific validation based on field type
        if (fieldName === 'email') {
            field.addEventListener('blur', () => validateEmailField(field));
        } else if (['phone', 'emergency_contact_phone', 'business_phone', 'spouse_phone'].includes(fieldName)) {
            field.addEventListener('blur', () => validatePhoneField(fieldName, field));
        } else if (['name', 'emergency_contact_name', 'spouse_name'].includes(fieldName)) {
            field.addEventListener('blur', () => validateNameField(fieldName, field));
        }
    });
    
    // Add validation to optional fields that have specific validation rules
    const optionalFields = {
        'salary': validateSalaryField,
        'spouse_salary': validateSalaryField,
        'other_allowances': validateSalaryField,
        'spouse_allowances': validateSalaryField,
        'birthday': validateBirthdayField,
        'business_phone': validatePhoneField,
        'spouse_phone': validatePhoneField,
        'spouse_name': validateNameField
    };
    
    Object.entries(optionalFields).forEach(([fieldName, validator]) => {
        const field = form.querySelector(`[name="${fieldName}"]`);
        if (field) {
            field.addEventListener('blur', () => validator(fieldName, field));
            field.addEventListener('input', () => clearFieldErrorMessage(field));
        }
    });
}

function validateRequiredField(field) {
    const value = field.value.trim();
    const fieldName = field.name;
    const fieldLabel = getFieldLabel(field);
    
    if (!value) {
        showFieldErrorMessage(field, `${fieldLabel} is required`);
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    // Clear any existing error
    clearFieldErrorMessage(field);
    field.classList.remove('is-invalid');
    field.classList.add('is-valid');
    return true;
}

function getFieldLabel(field) {
    // Try to get label from previous sibling
    const labelElement = field.previousElementSibling;
    if (labelElement && labelElement.tagName === 'LABEL') {
        return labelElement.textContent.replace('*', '').trim();
    }
    
    // Try to get label from parent's previous sibling
    const parentLabel = field.parentElement.previousElementSibling;
    if (parentLabel && parentLabel.tagName === 'LABEL') {
        return parentLabel.textContent.replace('*', '').trim();
    }
    
    // Fallback to field name formatting
    return field.name.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
}

function showFieldErrorMessage(field, message) {
    // Remove existing error styling
    field.classList.remove('is-valid');
    field.classList.add('is-invalid');
    
    // Remove existing error message
    clearFieldErrorMessage(field);
    
    // Add error message
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    field.parentNode.appendChild(errorDiv);
}

function clearFieldErrorMessage(field) {
    // Remove error message
    const existingError = field.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
}

function validateTenantField(fieldName, field) {
    const value = field.value.trim();
    const label = fieldName.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
    
    if (!value) {
        showTenantFieldError(field, `${label} is required`);
        return false;
    }
    
    clearTenantFieldError(fieldName, field);
    return true;
}

function validateEmailField(field) {
    const value = field.value.trim();
    const fieldLabel = getFieldLabel(field);
    
    if (!value) {
        showFieldErrorMessage(field, `${fieldLabel} is required`);
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(value)) {
        showFieldErrorMessage(field, 'Please enter a valid email address');
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    clearFieldErrorMessage(field);
    field.classList.remove('is-invalid');
    field.classList.add('is-valid');
    return true;
}

function validatePhoneField(fieldName, field) {
    const value = field.value.trim();
    const fieldLabel = getFieldLabel(field);
    
    if (!value) {
        if (['phone', 'emergency_contact_phone'].includes(fieldName)) {
            showFieldErrorMessage(field, `${fieldLabel} is required`);
            field.classList.add('is-invalid');
            field.classList.remove('is-valid');
            return false;
        }
        return true; // Optional fields
    }
    
    const phoneRegex = /^[\+]?[0-9\s\-\(\)]{7,15}$/;
    if (!phoneRegex.test(value.replace(/\s/g, ''))) {
        showFieldErrorMessage(field, `Please enter a valid ${fieldLabel.toLowerCase()}`);
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    clearFieldErrorMessage(field);
    field.classList.remove('is-invalid');
    field.classList.add('is-valid');
    return true;
}

function validateSalaryField(fieldName, field) {
    const value = field.value.trim();
    const fieldLabel = getFieldLabel(field);
    
    if (!value) {
        return true; // Optional fields
    }
    
    const salaryValue = parseFloat(value);
    if (isNaN(salaryValue) || salaryValue < 0) {
        showFieldErrorMessage(field, `${fieldLabel} must be a valid positive number`);
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    if (salaryValue > 1000000) {
        showFieldErrorMessage(field, `${fieldLabel} seems unusually high. Please verify the amount`);
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    clearFieldErrorMessage(field);
    field.classList.remove('is-invalid');
    field.classList.add('is-valid');
    return true;
}

function validateBirthdayField(field) {
    const value = field.value.trim();
    
    if (!value) {
        return true; // Optional field
    }
    
    const birthdayDate = new Date(value);
    const today = new Date();
    const minAge = new Date();
    minAge.setFullYear(today.getFullYear() - 100);
    
    if (birthdayDate > today) {
        showFieldErrorMessage(field, 'Birthday cannot be in the future');
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    if (birthdayDate < minAge) {
        showFieldErrorMessage(field, 'Birthday seems too far in the past. Please verify the date');
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    clearFieldErrorMessage(field);
    field.classList.remove('is-invalid');
    field.classList.add('is-valid');
    return true;
}

function validateNameField(fieldName, field) {
    const value = field.value.trim();
    const fieldLabel = getFieldLabel(field);
    
    if (!value) {
        if (['name', 'emergency_contact_name'].includes(fieldName)) {
            showFieldErrorMessage(field, `${fieldLabel} is required`);
            field.classList.add('is-invalid');
            field.classList.remove('is-valid');
            return false;
        }
        return true; // Optional fields
    }
    
    const nameRegex = /^[a-zA-Z\s\.\-']+$/;
    if (!nameRegex.test(value)) {
        showFieldErrorMessage(field, `${fieldLabel} can only contain letters, spaces, periods, hyphens, and apostrophes`);
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    if (value.length < 2) {
        showFieldErrorMessage(field, `${fieldLabel} must be at least 2 characters long`);
        field.classList.add('is-invalid');
        field.classList.remove('is-valid');
        return false;
    }
    
    clearFieldErrorMessage(field);
    field.classList.remove('is-invalid');
    field.classList.add('is-valid');
    return true;
}

function showTenantFieldError(field, message) {
    // Remove existing error styling
    field.classList.remove('is-valid');
    field.classList.add('is-invalid');
    
    // Remove existing error message
    const existingError = field.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
    
    // Add error message
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    field.parentNode.appendChild(errorDiv);
}

function clearTenantFieldError(fieldName, field) {
    // Remove error styling
    field.classList.remove('is-invalid');
    
    // Remove error message
    const existingError = field.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
    
    // Add valid styling if field has content
    if (field.value.trim()) {
        field.classList.add('is-valid');
    } else {
        field.classList.remove('is-valid');
    }
}

function saveNewTenant() {
    console.log('Starting tenant creation process...');
    
    // Get form data
    const form = document.getElementById('addTenantForm');
    const formData = new FormData(form);
    
    // Get key information for confirmation
    const tenantName = formData.get('name');
    const email = formData.get('email');
    const phone = formData.get('phone');
    const emergencyContactName = formData.get('emergency_contact_name');
    const emergencyContactPhone = formData.get('emergency_contact_phone');
    
    // Count occupants
    const occupantCount = document.querySelectorAll('#occupants-container-add .occupant-row').length;
    
    // Show confirmation dialog
    const confirmationMessage = `Please confirm the tenant details:\n\n` +
        `• Name: ${tenantName}\n` +
        `• Email: ${email}\n` +
        `• Phone: ${phone}\n` +
        `• Emergency Contact: ${emergencyContactName}\n` +
        `• Emergency Phone: ${emergencyContactPhone}\n` +
        `• Occupants: ${occupantCount}\n\n` +
        `This will create a new tenant account and send a welcome email.`;
    
    if (!confirm(confirmationMessage)) {
        console.log('User cancelled tenant creation');
        return;
    }
    
    console.log('User confirmed, proceeding with tenant creation...');
    proceedWithTenantCreation(formData);
}

function validateTenantForm(formData) {
    const errors = [];
    
    // Required fields validation - check both FormData and HTML required attributes
    const form = document.getElementById('addTenantForm');
    const requiredFields = form.querySelectorAll('[required]');
    
    requiredFields.forEach(field => {
        const fieldName = field.name;
        const fieldLabel = field.previousElementSibling?.textContent?.replace('*', '').trim() || fieldName.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
        const value = formData.get(fieldName);
        
        if (!value || value.trim() === '') {
            errors.push(`${fieldLabel} is required`);
            // Also mark the field as invalid visually
            field.classList.add('is-invalid');
            field.classList.remove('is-valid');
        } else {
            field.classList.remove('is-invalid');
            field.classList.add('is-valid');
        }
    });
    
    // Email validation
    const email = formData.get('email');
    if (email && email.trim() !== '') {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(email)) {
            errors.push('Please enter a valid email address');
        }
    }
    
    // Phone validation
    const phone = formData.get('phone');
    if (phone && phone.trim() !== '') {
        const phoneRegex = /^[\+]?[0-9\s\-\(\)]{7,15}$/;
        if (!phoneRegex.test(phone.replace(/\s/g, ''))) {
            errors.push('Please enter a valid phone number');
        }
    }
    
    // Emergency contact phone validation
    const emergencyPhone = formData.get('emergency_contact_phone');
    if (emergencyPhone && emergencyPhone.trim() !== '') {
        const phoneRegex = /^[\+]?[0-9\s\-\(\)]{7,15}$/;
        if (!phoneRegex.test(emergencyPhone.replace(/\s/g, ''))) {
            errors.push('Please enter a valid emergency contact phone number');
        }
    }
    
    // Business phone validation
    const businessPhone = formData.get('business_phone');
    if (businessPhone && businessPhone.trim() !== '') {
        const phoneRegex = /^[\+]?[0-9\s\-\(\)]{7,15}$/;
        if (!phoneRegex.test(businessPhone.replace(/\s/g, ''))) {
            errors.push('Please enter a valid business phone number');
        }
    }
    
    // Spouse phone validation
    const spousePhone = formData.get('spouse_phone');
    if (spousePhone && spousePhone.trim() !== '') {
        const phoneRegex = /^[\+]?[0-9\s\-\(\)]{7,15}$/;
        if (!phoneRegex.test(spousePhone.replace(/\s/g, ''))) {
            errors.push('Please enter a valid spouse phone number');
        }
    }
    
    // Salary validation
    const salary = formData.get('salary');
    if (salary && salary.trim() !== '') {
        const salaryValue = parseFloat(salary);
        if (isNaN(salaryValue) || salaryValue < 0) {
            errors.push('Salary must be a valid positive number');
        }
        if (salaryValue > 1000000) {
            errors.push('Salary seems unusually high. Please verify the amount');
        }
    }
    
    // Spouse salary validation
    const spouseSalary = formData.get('spouse_salary');
    if (spouseSalary && spouseSalary.trim() !== '') {
        const spouseSalaryValue = parseFloat(spouseSalary);
        if (isNaN(spouseSalaryValue) || spouseSalaryValue < 0) {
            errors.push('Spouse salary must be a valid positive number');
        }
        if (spouseSalaryValue > 1000000) {
            errors.push('Spouse salary seems unusually high. Please verify the amount');
        }
    }
    
    // Allowances validation
    const allowances = formData.get('other_allowances');
    if (allowances && allowances.trim() !== '') {
        const allowancesValue = parseFloat(allowances);
        if (isNaN(allowancesValue) || allowancesValue < 0) {
            errors.push('Other allowances must be a valid positive number');
        }
    }
    
    // Spouse allowances validation
    const spouseAllowances = formData.get('spouse_allowances');
    if (spouseAllowances && spouseAllowances.trim() !== '') {
        const spouseAllowancesValue = parseFloat(spouseAllowances);
        if (isNaN(spouseAllowancesValue) || spouseAllowancesValue < 0) {
            errors.push('Spouse allowances must be a valid positive number');
        }
    }
    
    // Birthday validation
    const birthday = formData.get('birthday');
    if (birthday && birthday.trim() !== '') {
        const birthdayDate = new Date(birthday);
        const today = new Date();
        const minAge = new Date();
        minAge.setFullYear(today.getFullYear() - 100);
        
        if (birthdayDate > today) {
            errors.push('Birthday cannot be in the future');
        }
        if (birthdayDate < minAge) {
            errors.push('Birthday seems too far in the past. Please verify the date');
        }
    }
    
    // Name validation (no special characters)
    const name = formData.get('name');
    if (name && name.trim() !== '') {
        const nameRegex = /^[a-zA-Z\s\.\-']+$/;
        if (!nameRegex.test(name.trim())) {
            errors.push('Name can only contain letters, spaces, periods, hyphens, and apostrophes');
        }
        if (name.trim().length < 2) {
            errors.push('Name must be at least 2 characters long');
        }
    }
    
    // Emergency contact name validation
    const emergencyName = formData.get('emergency_contact_name');
    if (emergencyName && emergencyName.trim() !== '') {
        const nameRegex = /^[a-zA-Z\s\.\-']+$/;
        if (!nameRegex.test(emergencyName.trim())) {
            errors.push('Emergency contact name can only contain letters, spaces, periods, hyphens, and apostrophes');
        }
        if (emergencyName.trim().length < 2) {
            errors.push('Emergency contact name must be at least 2 characters long');
        }
    }
    
    // Spouse name validation
    const spouseName = formData.get('spouse_name');
    if (spouseName && spouseName.trim() !== '') {
        const nameRegex = /^[a-zA-Z\s\.\-']+$/;
        if (!nameRegex.test(spouseName.trim())) {
            errors.push('Spouse name can only contain letters, spaces, periods, hyphens, and apostrophes');
        }
        if (spouseName.trim().length < 2) {
            errors.push('Spouse name must be at least 2 characters long');
        }
    }
    
    return errors;
}

function showTenantValidationErrors(errors) {
    if (!errors || errors.length === 0) {
        return;
    }
    
    // Create error message with bullet points
    const errorMessage = errors.map(error => `• ${error}`).join('\n');
    
    // Create temporary error alert
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-danger alert-dismissible fade show position-fixed';
    alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 400px; max-width: 500px;';
    alertDiv.innerHTML = `
        <div class="d-flex align-items-start">
            <i class="bi bi-exclamation-triangle me-2 mt-1"></i>
            <div>
                <strong>Please fix the following errors:</strong>
                <div class="mt-2" style="white-space: pre-line;">${errorMessage}</div>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(alertDiv);
    
    // Auto-dismiss after 15 seconds
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.parentNode.removeChild(alertDiv);
        }
    }, 15000);
}

function proceedWithTenantCreation(formData) {
    console.log('Processing tenant creation...');
    
    // Show loading overlay
    showTenantCreationLoading();
    
    // Disable form and buttons
    const submitBtn = document.querySelector('#addTenantModal button[onclick="saveNewTenant()"]');
    const cancelBtn = document.querySelector('#addTenantModal .btn-secondary');
    
    if (submitBtn) submitBtn.disabled = true;
    if (cancelBtn) cancelBtn.disabled = true;
    
    // Set a timeout to prevent infinite loading
    const timeoutId = setTimeout(() => {
        console.error('Tenant creation timeout');
        hideTenantCreationLoading();
        showErrorMessage('Request timed out. Please try again.');
        if (submitBtn) submitBtn.disabled = false;
        if (cancelBtn) cancelBtn.disabled = false;
    }, 30000); // 30 second timeout
    
    // Send AJAX request
    fetch('../api/add_tenant.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin',
        body: formData
    })
    .then(response => {
        console.log('Response received:', response.status);
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Data received:', data);
        clearTimeout(timeoutId);
        hideTenantCreationLoading();
        
        if (data.success) {
            console.log('Tenant created successfully');
            
            // Close the modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('addTenantModal'));
            if (modal) modal.hide();
            
            // Show success confirmation
            showTenantSuccessConfirmation(data.tenant_id, data.tenant_name, data.email_sent, data.email_error);
            
        } else {
            console.error('Tenant creation failed:', data.error);
            showErrorMessage(data.error || 'Failed to create tenant. Please try again.');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        clearTimeout(timeoutId);
        hideTenantCreationLoading();
        showErrorMessage('Network error occurred while adding tenant: ' + error.message);
    })
    .finally(() => {
        // Re-enable buttons
        if (submitBtn) submitBtn.disabled = false;
        if (cancelBtn) cancelBtn.disabled = false;
    });
}

function extractTenantIdFromResponse(responseText) {
    // Try to extract tenant ID from the response
    const match = responseText.match(/tenant_id[=:](\d+)/i);
    return match ? match[1] : null;
}

function showTenantCreationLoading() {
    // Create loading overlay
    const loadingHtml = `
        <div id="tenantCreationLoadingOverlay" class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center" style="z-index: 9999; background: rgba(0, 0, 0, 0.6); backdrop-filter: blur(4px);">
            <div class="bg-white rounded-xl p-8 text-center shadow-2xl border-0" style="min-width: 350px; animation: fadeInScale 0.3s ease-out;">
                <div class="mb-4">
                    <div class="spinner-border text-primary" role="status" style="width: 3.5rem; height: 3.5rem; border-width: 4px;">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
                <h4 class="text-gray-900 mb-2 font-semibold">Creating Tenant Profile</h4>
                <p class="text-gray-600 mb-4 text-sm">Please wait while we process your request and send welcome email...</p>
                <div class="mt-4">
                    <div class="bg-gray-200 rounded-full h-2 overflow-hidden">
                        <div class="bg-gradient-to-r from-blue-500 to-blue-600 h-full rounded-full animate-pulse" style="width: 100%; animation: shimmer 2s infinite;"></div>
                    </div>
                </div>
                <div class="mt-3 text-xs text-gray-500">
                    <i class="bi bi-shield-check mr-1"></i>
                    Secure processing in progress
                </div>
            </div>
        </div>
        <style>
            @keyframes fadeInScale {
                from { opacity: 0; transform: scale(0.9); }
                to { opacity: 1; transform: scale(1); }
            }
            @keyframes shimmer {
                0% { transform: translateX(-100%); }
                100% { transform: translateX(100%); }
            }
        </style>
    `;
    
    // Remove existing loading overlay if any
    const existingOverlay = document.getElementById('tenantCreationLoadingOverlay');
    if (existingOverlay) {
        existingOverlay.remove();
    }
    
    // Add loading overlay to body
    document.body.insertAdjacentHTML('beforeend', loadingHtml);
}

function hideTenantCreationLoading() {
    const loadingOverlay = document.getElementById('tenantCreationLoadingOverlay');
    if (loadingOverlay) {
        loadingOverlay.remove();
    }
}

function showTenantConfirmation(tenantId, tenantName) {
    // Create confirmation modal
    const confirmationModal = document.createElement('div');
    confirmationModal.id = 'tenantConfirmationModal';
    confirmationModal.className = 'fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50';
    confirmationModal.innerHTML = `
        <div class="relative top-20 mx-auto p-6 border w-[420px] shadow-xl rounded-lg bg-white">
            <div class="mt-3 text-center">
                <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-emerald-50 mb-6">
                    <i class="bi bi-check-circle text-emerald-600 text-3xl"></i>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 mb-3">Tenant Successfully Added</h3>
                <div class="mt-2 px-6 py-4">
                    <p class="text-sm text-gray-600 mb-2">
                        <span class="font-medium text-gray-900">${tenantName}</span> has been successfully registered in the system.
                    </p>
                    <p class="text-sm text-gray-500 mb-6">
                        Please select your next action:
                    </p>
                    <div class="flex flex-col gap-3">
                        <button onclick="viewNewTenant(${tenantId})" class="inline-flex items-center justify-center px-4 py-2.5 border border-transparent text-sm font-medium rounded-lg text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                            <i class="bi bi-person mr-2"></i>
                            View Tenant Profile
                        </button>
                        <button onclick="createLeaseForTenant(${tenantId})" class="inline-flex items-center justify-center px-4 py-2.5 border border-transparent text-sm font-medium rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500 transition-colors">
                            <i class="bi bi-file-earmark-text mr-2"></i>
                            Create Lease
                        </button>
                        <button onclick="closeTenantConfirmation(true)" class="inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 text-sm font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors">
                            <i class="bi bi-x-lg mr-2"></i>
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    document.body.appendChild(confirmationModal);
}

function viewNewTenant(tenantId) {
    closeTenantConfirmation(true); // Reload page when viewing tenant
    // Open tenant details in modal if available, otherwise redirect to page
    if (typeof openTenantModal === 'function') {
        openTenantModal(tenantId);
    } else {
        window.location.href = `../tenant/tenant_view.php?id=${tenantId}`;
    }
}

function createLeaseForTenant(tenantId) {
    closeTenantConfirmation(false); // Don't reload when creating lease
    setTimeout(() => {
        openCreateLeaseModal(tenantId);
    }, 100); // Small delay to ensure confirmation modal is closed
}

function closeTenantConfirmation(reloadPage = true) {
    const modal = document.getElementById('tenantConfirmationModal');
    if (modal) {
        modal.remove();
    }
    // Only refresh the page if not creating a lease
    if (reloadPage) {
        setTimeout(() => {
            window.location.reload();
        }, 500);
    }
}

// Occupant management for Add Tenant modal - Optimized
let occupantIndexAdd = 0;

// Pre-create occupant row template for better performance
const createOccupantRowTemplate = (index) => {
    return `
        <div class="occupant-row row g-2 p-2 bg-light rounded border mb-2">
            <div class="col-md-3">
                <label class="form-label text-xs font-medium text-muted">Name</label>
                <input type="text" name="occupants[${index}][name]" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label text-xs font-medium text-muted">Age</label>
                <input type="number" name="occupants[${index}][age]" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label text-xs font-medium text-muted">Relationship</label>
                <input type="text" name="occupants[${index}][relationship]" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label text-xs font-medium text-muted">Contact No.</label>
                <input type="tel" name="occupants[${index}][contact_no]" class="form-control form-control-sm">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" class="btn btn-sm btn-outline-danger remove-occupant-add" onclick="removeOccupantAdd(this)">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        </div>
    `;
};

// Optimized add occupant function
function addOccupantAdd() {
    const container = document.getElementById('occupants-container-add');
    
    // Clear "no occupants" message if present
    if (container.innerHTML.includes('No occupants added yet')) {
        container.innerHTML = '';
    }
    
    // Create and append new occupant row
    const newRow = createOccupantRowTemplate(occupantIndexAdd);
    container.insertAdjacentHTML('beforeend', newRow);
    
    // Increment index for next occupant
    occupantIndexAdd++;
}

// Optimized remove occupant function
function removeOccupantAdd(button) {
    const row = button.closest('.occupant-row');
    if (row) {
        row.remove();
    }
}

// Reset occupant index when modal opens
function resetOccupantIndex() {
    occupantIndexAdd = 0;
}

function showTenantSuccessConfirmation(tenantId, tenantName, emailSent, emailError) {
    console.log('Showing success confirmation for tenant:', tenantId, tenantName);
    
    // Compact email status
    let emailStatus = '';
    if (emailSent) {
        emailStatus = `
            <div class="flex items-center p-2 mb-3 bg-green-50 border border-green-200 rounded-md">
                <i class="bi bi-check-circle-fill text-green-500 mr-2"></i>
                <span class="text-sm text-green-800">Welcome email sent successfully</span>
            </div>
        `;
    } else if (emailError) {
        emailStatus = `
            <div class="flex items-center p-2 mb-3 bg-yellow-50 border border-yellow-200 rounded-md">
                <i class="bi bi-exclamation-triangle-fill text-yellow-500 mr-2"></i>
                <span class="text-sm text-yellow-800">Email failed: ${emailError}</span>
            </div>
        `;
    }
    
    const confirmationHtml = `
        <div class="modal fade" id="tenantSuccessModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-xl">
                    <!-- Compact Header -->
                    <div class="modal-header bg-gradient-to-r from-green-500 to-green-600 text-white border-0 rounded-t-xl py-3">
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-white bg-opacity-20 rounded-full flex items-center justify-center mr-3">
                                <i class="bi bi-check-lg text-white text-sm"></i>
                            </div>
                            <div>
                                <h5 class="modal-title text-base font-semibold mb-0">Tenant Created Successfully</h5>
                                <p class="text-green-100 text-xs mb-0">New tenant added to system</p>
                            </div>
                        </div>
                        <button type="button" class="btn-close btn-close-white" onclick="closeTenantSuccessModal()"></button>
                    </div>
                    
                    <!-- Compact Body -->
                    <div class="modal-body p-4">
                        ${emailStatus}
                        
                        <!-- Compact Tenant Info -->
                        <div class="bg-gray-50 rounded-lg p-3 mb-4">
                            <div class="flex items-center">
                                <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="bi bi-person-fill text-blue-600 text-lg"></i>
                                </div>
                                <div class="flex-grow">
                                    <h6 class="text-base font-semibold text-gray-900 mb-0">${tenantName}</h6>
                                    <p class="text-xs text-gray-600 mb-0">New tenant profile created</p>
                                </div>
                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                    <i class="bi bi-check-circle mr-1 text-xs"></i>
                                    Active
                                </span>
                            </div>
                        </div>
                        
                        <!-- Compact Next Steps -->
                        <div class="text-center mb-3">
                            <h6 class="text-sm font-semibold text-gray-900 mb-1">What would you like to do next?</h6>
                            <p class="text-xs text-gray-600 mb-0">Choose an action to continue</p>
                        </div>
                    </div>
                    
                    <!-- Compact Footer -->
                    <div class="modal-footer bg-gray-50 border-0 rounded-b-xl p-4">
                        <div class="flex gap-2 w-full">
                            <button type="button" class="flex-1 inline-flex items-center justify-center px-3 py-2 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors" onclick="closeTenantSuccessModal()">
                                <i class="bi bi-x-lg mr-1 text-xs"></i>
                                Close
                            </button>
                            <button type="button" class="flex-1 inline-flex items-center justify-center px-3 py-2 border border-transparent rounded-lg text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" onclick="viewTenantProfile(${tenantId})">
                                <i class="bi bi-eye mr-1 text-xs"></i>
                                View Profile
                            </button>
                            <button type="button" class="flex-1 inline-flex items-center justify-center px-3 py-2 border border-transparent rounded-lg text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors" onclick="createLeaseForTenant(${tenantId})">
                                <i class="bi bi-file-earmark-plus mr-1 text-xs"></i>
                                Create Lease
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.getElementById('tenantSuccessModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add modal to body
    document.body.insertAdjacentHTML('beforeend', confirmationHtml);
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('tenantSuccessModal'));
    modal.show();
}

function closeTenantSuccessModal(refreshPage = true) {
    const modal = bootstrap.Modal.getInstance(document.getElementById('tenantSuccessModal'));
    if (modal) modal.hide();
    
    // Remove modal from DOM after hiding and optionally refresh page
    setTimeout(() => {
        const modalElement = document.getElementById('tenantSuccessModal');
        if (modalElement) modalElement.remove();
        
        // Only refresh the page if requested
        if (refreshPage) {
            window.location.reload();
        }
    }, 300);
}

function viewTenantProfile(tenantId) {
    console.log('Opening tenant profile for ID:', tenantId);
    
    // Close the tenant success modal without refreshing the page
    const modal = bootstrap.Modal.getInstance(document.getElementById('tenantSuccessModal'));
    if (modal) modal.hide();
    
    // Remove modal from DOM after hiding
    setTimeout(() => {
        const modalElement = document.getElementById('tenantSuccessModal');
        if (modalElement) modalElement.remove();
        
        // Redirect to tenant view page
        window.location.href = `tenant_view.php?id=${tenantId}`;
    }, 300);
}

function createLeaseForTenant(tenantId) {
    console.log('Creating lease for tenant ID:', tenantId);
    console.log('Tenant ID type:', typeof tenantId);
    console.log('Tenant ID value:', tenantId);
    
    // Close the tenant success modal without refreshing the page
    const modal = bootstrap.Modal.getInstance(document.getElementById('tenantSuccessModal'));
    if (modal) modal.hide();
    
    // Remove modal from DOM after hiding
    setTimeout(() => {
        const modalElement = document.getElementById('tenantSuccessModal');
        if (modalElement) modalElement.remove();
        
        console.log('About to open Create Lease modal with tenant ID:', tenantId);
        
        // Add a small delay to ensure database transaction is committed
        setTimeout(() => {
            // Open the Create Lease modal
            if (typeof openCreateLeaseModal === 'function') {
                console.log('openCreateLeaseModal function exists, calling it...');
                openCreateLeaseModal(tenantId);
            } else {
                console.error('openCreateLeaseModal function not found!');
                window.location.href = `lease_create.php?tenant_id=${tenantId}`;
            }
        }, 500); // 500ms delay to ensure data is available
        
    }, 300);
}

// ===== LEASE MODAL SUPPORTING FUNCTIONS =====

function loadTenantDetailsForLease(tenantId, retryCount = 0) {
    console.log('Loading tenant details for lease:', tenantId, retryCount > 0 ? `(Retry ${retryCount})` : '');
    
    // Check if required elements exist
    const requiredElements = [
        'leaseTenantName',
        'leaseTenantEmail'
    ];
    
    const missingElements = [];
    requiredElements.forEach(id => {
        const element = document.getElementById(id);
        if (!element) {
            missingElements.push(id);
        }
    });
    
    if (missingElements.length > 0) {
        console.error('Missing DOM elements:', missingElements);
        showErrorMessage('Required form elements not found. Please refresh the page.');
        return;
    }
    
    console.log('All required elements found, making API call...');
    
    fetch(`../api/get_tenant_details.php?id=${tenantId}`, {
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('API response status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('Tenant details API response:', data);
            if (data.success && data.data && data.data.tenant) {
                const tenant = data.data.tenant;
                const applicationDetails = data.data.applicationDetails || {};
                
                console.log('Populating tenant fields...');
                
                // Populate tenant basic information
                document.getElementById('leaseTenantName').value = tenant.name || '';
                document.getElementById('leaseTenantEmail').value = tenant.email || '';
                
                console.log('Tenant details populated:', {
                    name: tenant.name,
                    email: tenant.email
                });
                
                // Verify the values were actually set
                console.log('Verification - Field values after population:');
                console.log('Name:', document.getElementById('leaseTenantName').value);
                console.log('Email:', document.getElementById('leaseTenantEmail').value);
                
            } else {
                console.error('Failed to load tenant details:', data.error);
                
                // Retry logic for newly created tenants
                if (retryCount < 2 && data.error === 'Forbidden') {
                    console.log(`Retrying tenant details load in 1 second... (Attempt ${retryCount + 1})`);
                    setTimeout(() => {
                        loadTenantDetailsForLease(tenantId, retryCount + 1);
                    }, 1000);
                } else {
                    showErrorMessage('Failed to load tenant details: ' + (data.error || 'Unknown error'));
                }
            }
        })
        .catch(error => {
            console.error('Error loading tenant details:', error);
            
            // Retry logic for network errors
            if (retryCount < 2) {
                console.log(`Retrying tenant details load in 1 second... (Attempt ${retryCount + 1})`);
                setTimeout(() => {
                    loadTenantDetailsForLease(tenantId, retryCount + 1);
                }, 1000);
            } else {
                showErrorMessage('Error loading tenant details');
            }
        });
}

function loadAvailableUnits() {
    console.log('Loading available units...');
    
    fetch('../api/get_available_units.php', {
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('Units API response status:', response.status);
            return response.json();
        })
        .then(data => {
            const unitSelect = document.getElementById('leaseUnitId');
            unitSelect.innerHTML = '<option value="">Select Unit</option>';
            
            if (data.success && data.units.length > 0) {
                data.units.forEach(unit => {
                    const option = document.createElement('option');
                    option.value = unit.id;
                    option.textContent = `${unit.unit_code} - ${unit.property_name} (₱${parseFloat(unit.monthly_rent).toLocaleString()}/month)`;
                    option.setAttribute('data-rent', unit.monthly_rent);
                    option.setAttribute('data-unit-type', unit.unit_type);
                    option.setAttribute('data-property-name', unit.property_name);
                    option.setAttribute('data-property-address', unit.property_address);
                    unitSelect.appendChild(option);
                });
                
                // Add event listener to unit selection with comprehensive auto-calculation
                unitSelect.addEventListener('change', function() {
                    const selectedOption = this.options[this.selectedIndex];
                    if (selectedOption.value) {
                        const rent = selectedOption.getAttribute('data-rent');
                        const unitCode = selectedOption.getAttribute('data-unit-type') || selectedOption.textContent.split(' - ')[0];
                        const propertyName = selectedOption.getAttribute('data-property-name');
                        const propertyAddress = selectedOption.getAttribute('data-property-address');
                        
                        // Update monthly rent field
                        document.getElementById('leaseRentAmount').value = rent;
                        
                        // Update advance payment (1 month rent)
                        document.getElementById('leaseAdvanceAmount').value = rent;
                        
                        // Update security deposit (2 months rent)
                        document.getElementById('leaseDepositAmount').value = (rent * 2).toFixed(2);
                        
                        // Update monthly rent display in summary
                        const monthlyRentDisplay = document.getElementById('monthlyRentDisplay');
                        if (monthlyRentDisplay) {
                            monthlyRentDisplay.textContent = `₱${parseFloat(rent).toLocaleString()}`;
                        }
                        
                        // Recalculate all deposits including parking if selected
                        calculateDeposits();
                        
                        // Log comprehensive unit information
                        console.log(`Unit selected:`, {
                            unitCode: unitCode,
                            propertyName: propertyName,
                            propertyAddress: propertyAddress,
                            monthlyRent: `₱${parseFloat(rent).toLocaleString()}`,
                            advancePayment: `₱${parseFloat(rent).toLocaleString()}`,
                            securityDeposit: `₱${(rent * 2).toLocaleString()}`
                        });
                    }
                });
            } else {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = 'No available units';
                option.disabled = true;
                unitSelect.appendChild(option);
            }
        })
        .catch(error => {
            console.error('Error loading units:', error);
            showErrorMessage('Error loading available units');
        });
}

function calculateDeposits() {
    const rentAmount = parseFloat(document.getElementById('leaseRentAmount').value) || 0;
    const advanceAmount = rentAmount; // 1 month rent
    const depositAmount = rentAmount * 2; // 2 months rent
    const cusaAmount = parseFloat(document.getElementById('leaseCusaAmount').value) || 0;
    
    // Include parking rent if parking is included
    const includeParking = document.getElementById('includeParking').checked;
    const parkingRentAmount = includeParking ? (parseFloat(document.getElementById('parkingMonthlyRent').value) || 0) : 0;
    
    const totalDeposit = advanceAmount + depositAmount + cusaAmount + parkingRentAmount;
    
    document.getElementById('leaseAdvanceAmount').value = advanceAmount.toFixed(2);
    document.getElementById('leaseDepositAmount').value = depositAmount.toFixed(2);
    
    // Update displays
    const monthlyRentDisplay = document.getElementById('monthlyRentDisplay');
    const totalDepositDisplay = document.getElementById('totalDeposit');
    
    if (monthlyRentDisplay) {
        monthlyRentDisplay.textContent = `₱${rentAmount.toLocaleString()}`;
    }
    
    if (totalDepositDisplay) {
        totalDepositDisplay.textContent = `₱${totalDeposit.toLocaleString()}`;
    }
    
    console.log('Deposits calculated:', { rentAmount, advanceAmount, depositAmount, cusaAmount, parkingRentAmount, totalDeposit });
}

function calculateParkingRent() {
    const parkingType = document.getElementById('parkingType').value;
    const parkingRentInput = document.getElementById('parkingMonthlyRent');
    
    // Default parking rates based on parking.php system settings
    const parkingRates = {
        'car': 2500,        // ₱2,500/month for car
        'motorcycle': 800   // ₱800/month for motorcycle
    };
    
    if (parkingType && parkingRates[parkingType]) {
        parkingRentInput.value = parkingRates[parkingType];
        console.log(`Parking rent calculated: ₱${parkingRates[parkingType]} for ${parkingType}`);
    } else {
        parkingRentInput.value = '';
        console.log('No parking type selected or invalid type');
    }
    
    // Recalculate total deposits to include parking
    calculateDeposits();
}

function toggleParkingFields() {
    const checkbox = document.getElementById('includeParking');
    const fields = document.getElementById('parkingFields');
    
    if (checkbox.checked) {
        fields.style.display = 'grid';
        console.log('Parking fields shown');
    } else {
        fields.style.display = 'none';
        // Clear parking selections
        document.getElementById('parkingType').value = '';
        document.getElementById('parkingSpace').innerHTML = '<option value="">Select parking space...</option>';
        document.getElementById('parkingMonthlyRent').value = '';
        console.log('Parking fields hidden and cleared');
    }
    
    // Recalculate deposits when parking is toggled
    calculateDeposits();
}

function loadParkingSpaces() {
    const parkingType = document.getElementById('parkingType').value;
    const parkingSpaceSelect = document.getElementById('parkingSpace');
    
    console.log('Loading parking spaces for type:', parkingType);
    
    if (!parkingType) {
        parkingSpaceSelect.innerHTML = '<option value="">Select parking space...</option>';
        return;
    }
    
    // Clear existing options
    parkingSpaceSelect.innerHTML = '<option value="">Loading...</option>';
    
    fetch(`../api/get_available_parking_slots.php?type=${parkingType}`, {
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('Parking API response status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('Parking API response:', data);
            
            // Clear loading option
            parkingSpaceSelect.innerHTML = '<option value="">Select parking space...</option>';
            
            if (data.success && data.slots && data.slots.length > 0) {
                data.slots.forEach(slot => {
                    const option = document.createElement('option');
                    option.value = slot.id;
                    option.textContent = `${slot.code} - ${slot.type}`;
                    parkingSpaceSelect.appendChild(option);
                });
                console.log(`Loaded ${data.slots.length} parking spaces for ${parkingType}`);
            } else {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = `No available ${parkingType} parking spaces`;
                option.disabled = true;
                parkingSpaceSelect.appendChild(option);
                console.log(`No available ${parkingType} parking spaces`);
            }
        })
        .catch(error => {
            console.error('Error loading parking spaces:', error);
            parkingSpaceSelect.innerHTML = '<option value="">Error loading parking spaces</option>';
        });
}

function saveNewLease() {
    console.log('Saving new lease...');
    
    // First, validate all fields with real-time validation
    if (!validateAllFields()) {
        showErrorMessage('Please fix all validation errors before proceeding.');
        return;
    }
    
    const form = document.getElementById('createLeaseForm');
    const formData = new FormData(form);
    
    // Enhanced validation
    const validationErrors = validateLeaseForm(formData);
    if (validationErrors.length > 0) {
        showValidationErrors(validationErrors);
        return;
    }
    
    // Show professional confirmation dialog
    showLeaseConfirmationDialog(formData);
}

function validateLeaseForm(formData) {
    const errors = [];
    
    // Required fields validation
    const requiredFields = [
        { field: 'tenant_id', label: 'Tenant' },
        { field: 'unit_id', label: 'Unit' },
        { field: 'monthly_rent', label: 'Monthly Rent' },
        { field: 'start_date', label: 'Start Date' },
        { field: 'duration', label: 'Duration' }
    ];
    
    requiredFields.forEach(({ field, label }) => {
        const value = formData.get(field);
        if (!value || value.trim() === '') {
            errors.push(`${label} is required`);
        }
    });
    
    // Specific field validations
    const monthlyRent = parseFloat(formData.get('monthly_rent'));
    if (monthlyRent <= 0) {
        errors.push('Monthly rent must be greater than 0');
    }
    
    if (monthlyRent > 100000) {
        errors.push('Monthly rent seems unusually high. Please verify the amount');
    }
    
    const startDate = formData.get('start_date');
    if (startDate) {
        const startDateObj = new Date(startDate);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        
        if (startDateObj < today) {
            errors.push('Start date cannot be in the past');
        }
        
        // Check if start date is too far in the future (more than 1 year)
        const oneYearFromNow = new Date();
        oneYearFromNow.setFullYear(oneYearFromNow.getFullYear() + 1);
        if (startDateObj > oneYearFromNow) {
            errors.push('Start date cannot be more than 1 year in the future');
        }
    }
    
    // Water reading validation
    const waterReading = formData.get('water_initial_reading');
    if (waterReading && (isNaN(waterReading) || parseFloat(waterReading) < 0)) {
        errors.push('Water initial reading must be a valid positive number');
    }
    
    if (waterReading && parseFloat(waterReading) > 999999) {
        errors.push('Water reading seems unusually high. Please verify the reading');
    }
    
    // Parking validation
    const includeParking = document.getElementById('includeParking').checked;
    if (includeParking) {
        const parkingType = formData.get('parking_type');
        const parkingSpace = formData.get('parking_space_id');
        
        if (!parkingType || parkingType === '') {
            errors.push('Parking type is required when parking is included');
        }
        if (!parkingSpace || parkingSpace === '') {
            errors.push('Parking space is required when parking is included');
        }
        
        // Validate parking rent
        const parkingRent = parseFloat(document.getElementById('parkingMonthlyRent').value) || 0;
        if (parkingRent <= 0) {
            errors.push('Parking monthly rent must be greater than 0');
        }
    }
    
    // Validate payment amounts
    const advanceAmount = parseFloat(document.getElementById('leaseAdvanceAmount').value) || 0;
    const depositAmount = parseFloat(document.getElementById('leaseDepositAmount').value) || 0;
    const cusaAmount = parseFloat(document.getElementById('leaseCusaAmount').value) || 0;
    
    if (advanceAmount !== monthlyRent) {
        errors.push('Advance payment should equal 1 month rent');
    }
    
    if (depositAmount !== (monthlyRent * 2)) {
        errors.push('Security deposit should equal 2 months rent');
    }
    
    if (cusaAmount < 0) {
        errors.push('CUSA amount cannot be negative');
    }
    
    return errors;
}

// Real-time validation functions
function initializeFormValidation() {
    console.log('Initializing form validation...');
    
    // Add validation to all form fields
    const form = document.getElementById('createLeaseForm');
    if (!form) return;
    
    // Required fields with real-time validation
    const requiredFields = [
        { id: 'leaseTenantId', name: 'tenant_id', label: 'Tenant' },
        { id: 'leaseUnitId', name: 'unit_id', label: 'Unit' },
        { id: 'leaseRentAmount', name: 'monthly_rent', label: 'Monthly Rent' },
        { id: 'leaseStartDate', name: 'start_date', label: 'Start Date' },
        { id: 'leaseDuration', name: 'duration', label: 'Duration' }
    ];
    
    requiredFields.forEach(field => {
        const element = document.getElementById(field.id);
        if (element) {
            element.addEventListener('blur', () => validateField(field.id, field.name, field.label));
            element.addEventListener('input', () => clearFieldError(field.id));
        }
    });
    
    // Special validation for water reading
    const waterReading = document.getElementById('waterInitialReading');
    if (waterReading) {
        waterReading.addEventListener('blur', () => validateWaterReading());
        waterReading.addEventListener('input', () => clearFieldError('waterInitialReading'));
    }
    
    // Parking validation
    const includeParking = document.getElementById('includeParking');
    if (includeParking) {
        includeParking.addEventListener('change', () => validateParkingFields());
    }
    
    const parkingType = document.getElementById('parkingType');
    if (parkingType) {
        parkingType.addEventListener('change', () => validateParkingFields());
    }
    
    const parkingSpace = document.getElementById('parkingSpace');
    if (parkingSpace) {
        parkingSpace.addEventListener('change', () => validateParkingFields());
    }
    
    // Date validation
    const startDate = document.getElementById('leaseStartDate');
    if (startDate) {
        startDate.addEventListener('change', () => validateStartDate());
    }
    
    // Monthly rent validation
    const monthlyRent = document.getElementById('leaseRentAmount');
    if (monthlyRent) {
        monthlyRent.addEventListener('blur', () => validateMonthlyRent());
        monthlyRent.addEventListener('input', () => clearFieldError('leaseRentAmount'));
    }
}

function validateField(fieldId, fieldName, fieldLabel) {
    const element = document.getElementById(fieldId);
    if (!element) return true;
    
    const value = element.value.trim();
    let isValid = true;
    let errorMessage = '';
    
    // Check if required field is empty
    if (!value) {
        isValid = false;
        errorMessage = `${fieldLabel} is required`;
    }
    
    // Specific field validations
    if (value && fieldName === 'monthly_rent') {
        const numValue = parseFloat(value);
        if (isNaN(numValue) || numValue <= 0) {
            isValid = false;
            errorMessage = 'Monthly rent must be a positive number';
        } else if (numValue > 100000) {
            isValid = false;
            errorMessage = 'Monthly rent seems unusually high. Please verify';
        }
    }
    
    if (value && fieldName === 'start_date') {
        const dateValue = new Date(value);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        
        if (dateValue < today) {
            isValid = false;
            errorMessage = 'Start date cannot be in the past';
        } else if (dateValue > new Date(today.getFullYear() + 1, today.getMonth(), today.getDate())) {
            isValid = false;
            errorMessage = 'Start date cannot be more than 1 year in the future';
        }
    }
    
    // Show/hide error
    if (!isValid) {
        showFieldError(fieldId, errorMessage);
        } else {
        clearFieldError(fieldId);
    }
    
    return isValid;
}

function validateWaterReading() {
    const element = document.getElementById('waterInitialReading');
    if (!element) return true;
    
    const value = element.value.trim();
    let isValid = true;
    let errorMessage = '';
    
    if (value) {
        const numValue = parseFloat(value);
        if (isNaN(numValue) || numValue < 0) {
            isValid = false;
            errorMessage = 'Water reading must be a positive number';
        } else if (numValue > 999999) {
            isValid = false;
            errorMessage = 'Water reading seems unusually high. Please verify';
        }
    }
    
    if (!isValid) {
        showFieldError('waterInitialReading', errorMessage);
    } else {
        clearFieldError('waterInitialReading');
    }
    
    return isValid;
}

function validateParkingFields() {
    const includeParking = document.getElementById('includeParking').checked;
    
    if (!includeParking) {
        clearFieldError('parkingType');
        clearFieldError('parkingSpace');
        return true;
    }
    
    let isValid = true;
    
    // Validate parking type
    const parkingType = document.getElementById('parkingType');
    if (!parkingType.value || parkingType.value === '') {
        showFieldError('parkingType', 'Parking type is required when parking is included');
        isValid = false;
    } else {
        clearFieldError('parkingType');
    }
    
    // Validate parking space
    const parkingSpace = document.getElementById('parkingSpace');
    if (!parkingSpace.value || parkingSpace.value === '') {
        showFieldError('parkingSpace', 'Parking space is required when parking is included');
        isValid = false;
    } else {
        clearFieldError('parkingSpace');
    }
    
    return isValid;
}

function validateStartDate() {
    const element = document.getElementById('leaseStartDate');
    if (!element) return true;
    
    const value = element.value.trim();
    if (!value) return true;
    
    const dateValue = new Date(value);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    
    let isValid = true;
    let errorMessage = '';
    
    if (dateValue < today) {
        isValid = false;
        errorMessage = 'Start date cannot be in the past';
    } else if (dateValue > new Date(today.getFullYear() + 1, today.getMonth(), today.getDate())) {
        isValid = false;
        errorMessage = 'Start date cannot be more than 1 year in the future';
    }
    
    if (!isValid) {
        showFieldError('leaseStartDate', errorMessage);
    } else {
        clearFieldError('leaseStartDate');
    }
    
    return isValid;
}

function validateMonthlyRent() {
    const element = document.getElementById('leaseRentAmount');
    if (!element) return true;
    
    const value = element.value.trim();
    if (!value) return true;
    
    const numValue = parseFloat(value);
    let isValid = true;
    let errorMessage = '';
    
    if (isNaN(numValue) || numValue <= 0) {
        isValid = false;
        errorMessage = 'Monthly rent must be a positive number';
    } else if (numValue > 100000) {
        isValid = false;
        errorMessage = 'Monthly rent seems unusually high. Please verify';
    }
    
    if (!isValid) {
        showFieldError('leaseRentAmount', errorMessage);
    } else {
        clearFieldError('leaseRentAmount');
    }
    
    return isValid;
}

function showFieldError(fieldId, message) {
    const element = document.getElementById(fieldId);
    if (!element) return;
    
    // Add error styling
    element.classList.add('is-invalid');
    element.classList.remove('is-valid');
    
    // Remove existing error message
    const existingError = element.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
    
    // Add error message
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    element.parentNode.appendChild(errorDiv);
}

function clearFieldError(fieldId) {
    const element = document.getElementById(fieldId);
    if (!element) return;
    
    // Remove error styling
    element.classList.remove('is-invalid');
    
    // Remove error message
    const existingError = element.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
}

function validateAllFields() {
    const fields = [
        { id: 'leaseTenantId', name: 'tenant_id', label: 'Tenant' },
        { id: 'leaseUnitId', name: 'unit_id', label: 'Unit' },
        { id: 'leaseRentAmount', name: 'monthly_rent', label: 'Monthly Rent' },
        { id: 'leaseStartDate', name: 'start_date', label: 'Start Date' },
        { id: 'leaseDuration', name: 'duration', label: 'Duration' }
    ];
    
    let allValid = true;
    
    fields.forEach(field => {
        if (!validateField(field.id, field.name, field.label)) {
            allValid = false;
        }
    });
    
    // Validate additional fields
    if (!validateWaterReading()) allValid = false;
    if (!validateParkingFields()) allValid = false;
    
    return allValid;
}

function showLeaseConfirmationDialog(formData) {
    // Gather all the data for confirmation
    const tenantName = document.getElementById('leaseTenantName').value;
    const unitCode = document.getElementById('leaseUnitId').options[document.getElementById('leaseUnitId').selectedIndex].text;
    const monthlyRent = parseFloat(formData.get('monthly_rent'));
    const duration = formData.get('duration');
    const startDate = formData.get('start_date');
    const waterReading = formData.get('water_initial_reading') || '0';
    
    // Payment details
    const advanceAmount = parseFloat(document.getElementById('leaseAdvanceAmount').value) || 0;
    const depositAmount = parseFloat(document.getElementById('leaseDepositAmount').value) || 0;
    const cusaAmount = parseFloat(document.getElementById('leaseCusaAmount').value) || 0;
    
    // Parking details
    const includeParking = document.getElementById('includeParking').checked;
    let parkingDetails = 'None';
    let parkingAmount = 0;
    
    if (includeParking) {
        const parkingType = document.getElementById('parkingType').options[document.getElementById('parkingType').selectedIndex]?.text || 'Not selected';
        const parkingSpace = document.getElementById('parkingSpace').options[document.getElementById('parkingSpace').selectedIndex]?.text || 'Not selected';
        parkingAmount = parseFloat(document.getElementById('parkingMonthlyRent').value) || 0;
        parkingDetails = `${parkingType} - ${parkingSpace}`;
    }
    
    const totalMoveIn = advanceAmount + depositAmount + cusaAmount + parkingAmount;
    
    // Create professional confirmation dialog
    const confirmationHtml = `
        <div class="modal fade" id="leaseConfirmationModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white py-2">
                        <h5 class="modal-title d-flex align-items-center">
                            <i class="bi bi-check-circle-fill me-2"></i>
                            Confirm Lease Creation
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-2">
                        <div class="row g-2">
                            <!-- Left Column - Lease Details -->
                            <div class="col-md-6">
                                <div class="card border">
                                    <div class="card-header border-bottom py-1">
                                        <h6 class="mb-0 d-flex align-items-center text-sm">
                                            <i class="bi bi-house me-1 text-dark"></i>
                                            Lease Details
                                        </h6>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">Tenant:</span>
                                            <span class="fw-semibold text-sm text-dark">${tenantName}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">Unit:</span>
                                            <span class="fw-semibold text-sm text-dark">${unitCode}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">Monthly Rent:</span>
                                            <span class="fw-semibold text-sm text-dark">₱${monthlyRent.toLocaleString()}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">Duration:</span>
                                            <span class="fw-semibold text-sm text-dark">${duration === '6months' ? '6 Months' : '1 Year'}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1">
                                            <span class="text-dark text-xs">Start Date:</span>
                                            <span class="fw-semibold text-sm text-dark">${startDate}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Right Column - Payment Breakdown -->
                            <div class="col-md-6">
                                <div class="card border">
                                    <div class="card-header border-bottom py-1">
                                        <h6 class="mb-0 d-flex align-items-center text-sm">
                                            <i class="bi bi-calculator me-1 text-dark"></i>
                                            Payment Breakdown
                                        </h6>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">Advance Payment:</span>
                                            <span class="fw-semibold text-sm text-dark">₱${advanceAmount.toLocaleString()}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">Security Deposit:</span>
                                            <span class="fw-semibold text-sm text-dark">₱${depositAmount.toLocaleString()}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">CUSA Amount:</span>
                                            <span class="fw-semibold text-sm text-dark">₱${cusaAmount.toLocaleString()}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                                            <span class="text-dark text-xs">Parking:</span>
                                            <span class="fw-semibold text-sm text-dark">₱${parkingAmount.toLocaleString()}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center py-1 pt-2 border-top border-2">
                                            <span class="fw-bold text-dark text-sm">TOTAL MOVE IN:</span>
                                            <span class="fw-bold text-dark">₱${totalMoveIn.toLocaleString()}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Additional Details - Compact -->
                        <div class="row mt-2">
                            <div class="col-md-6">
                                <div class="card border">
                                    <div class="card-header border-bottom py-1">
                                        <h6 class="mb-0 d-flex align-items-center text-sm">
                                            <i class="bi bi-droplet me-1 text-dark"></i>
                                            Water Reading
                                        </h6>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="text-dark text-xs">Initial Reading:</span>
                                            <span class="fw-semibold text-sm text-dark">${waterReading} m³</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card border">
                                    <div class="card-header border-bottom py-1">
                                        <h6 class="mb-0 d-flex align-items-center text-sm">
                                            <i class="bi bi-car-front me-1 text-dark"></i>
                                            Parking Details
                                        </h6>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="text-dark text-xs">Parking:</span>
                                            <span class="fw-semibold text-sm text-dark">${parkingDetails}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Warning Message - Compact -->
                        <div class="alert alert-warning border-0 mt-2 py-2" role="alert">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>
                                <div>
                                    <h6 class="alert-heading mb-1 text-sm">Important Notice</h6>
                                    <p class="mb-0 text-xs">This action will create a new lease agreement. Please review all details carefully before proceeding.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light border-top py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                            <i class="bi bi-x-circle me-1"></i>Cancel
                        </button>
                        <button type="button" class="btn btn-success btn-sm" onclick="proceedWithLeaseCreation()">
                            <i class="bi bi-check-circle me-1"></i>Confirm & Create Lease
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing confirmation modal if any
    const existingModal = document.getElementById('leaseConfirmationModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add the confirmation modal to the page
    document.body.insertAdjacentHTML('beforeend', confirmationHtml);
    
    // Show the modal
    const confirmationModal = new bootstrap.Modal(document.getElementById('leaseConfirmationModal'));
    confirmationModal.show();
    
    // Store form data for later use
    window.pendingLeaseData = formData;
}

function showLeaseSuccessConfirmation(leaseId, tenantName, unitCode) {
    console.log('Showing lease success confirmation');
    
    const confirmationHtml = `
        <div class="modal fade" id="leaseSuccessModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header bg-gradient-to-r from-green-500 to-green-600 text-white border-0 rounded-t-lg">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 w-10 h-10 bg-white bg-opacity-20 rounded-full flex items-center justify-center mr-3">
                                <i class="bi bi-check-lg text-white text-xl"></i>
                            </div>
                            <div>
                                <h5 class="modal-title text-lg font-semibold mb-0">Lease Created Successfully</h5>
                                <p class="text-green-100 text-sm mb-0">New lease agreement has been created</p>
                            </div>
                        </div>
                        <button type="button" class="btn-close btn-close-white" onclick="closeLeaseSuccessModal()"></button>
                    </div>
                    <div class="modal-body p-6">
                        <div class="bg-gray-50 rounded-lg p-4 mb-6">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 w-12 h-12 bg-green-100 rounded-full flex items-center justify-center mr-4">
                                    <i class="bi bi-file-earmark-text text-green-600 text-xl"></i>
                                </div>
                                <div class="flex-grow">
                                    <h6 class="text-lg font-semibold text-gray-900 mb-1">Lease Agreement</h6>
                                    <p class="text-sm text-gray-600 mb-0">${tenantName} - ${unitCode}</p>
                                </div>
                                <div class="flex-shrink-0">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                        <i class="bi bi-check-circle mr-1"></i>
                                        Active
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="text-center">
                            <h6 class="text-lg font-semibold text-gray-900 mb-2">What would you like to do next?</h6>
                            <p class="text-gray-600 text-sm mb-0">Choose an action to continue with the lease management.</p>
                        </div>
                    </div>
                    <div class="modal-footer bg-gray-50 border-0 rounded-b-lg p-6">
                        <div class="flex flex-col sm:flex-row gap-3 w-full">
                            <button type="button" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors" onclick="closeLeaseSuccessModal()">
                                <i class="bi bi-x-lg mr-2"></i>
                                Close
                            </button>
                            <button type="button" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 border border-transparent rounded-lg text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors" onclick="goToPayment()">
                                <i class="bi bi-credit-card mr-2"></i>
                                Go to Payment
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    const existingModal = document.getElementById('leaseSuccessModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    document.body.insertAdjacentHTML('beforeend', confirmationHtml);
    const modal = new bootstrap.Modal(document.getElementById('leaseSuccessModal'));
    modal.show();
}

function closeLeaseSuccessModal() {
    const modal = bootstrap.Modal.getInstance(document.getElementById('leaseSuccessModal'));
    if (modal) modal.hide();
    
    // Remove modal from DOM after hiding
    setTimeout(() => {
        const modalElement = document.getElementById('leaseSuccessModal');
        if (modalElement) modalElement.remove();
    }, 300);
}

function goToPayment() {
    closeLeaseSuccessModal();
    // Redirect to payments page
    setTimeout(() => {
        window.location.href = 'payments.php';
    }, 300);
}

// ===== CREATE LEASE MODAL FUNCTIONS =====

function openCreateLeaseModalFromViewModal() {
    // Get tenant ID from the hidden input in the view modal
    const tenantIdInput = document.getElementById('modalTenantId');
    const tenantId = tenantIdInput ? tenantIdInput.value : null;
    
    // Close the view modal first
    const viewModal = bootstrap.Modal.getInstance(document.getElementById('tenantDetailsModal'));
    if (viewModal) {
        viewModal.hide();
    }
    
    // Open create lease modal with tenant ID
    setTimeout(() => {
        openCreateLeaseModal(tenantId);
    }, 300);
}

function openCreateLeaseModal(tenantId = null) {
    console.log('Opening Create Lease Modal for tenant:', tenantId);
    console.log('Tenant ID type:', typeof tenantId);
    console.log('Tenant ID value:', tenantId);
    
    // Reset form
    const form = document.getElementById('createLeaseForm');
    if (form) form.reset();
    
    if (tenantId) {
        console.log('Setting tenant ID in hidden field...');
        document.getElementById('leaseTenantId').value = tenantId;
        console.log('Hidden field value set to:', document.getElementById('leaseTenantId').value);
        
        // Load tenant information
        console.log('Calling loadTenantDetailsForLease...');
        loadTenantDetailsForLease(tenantId);
    } else {
        console.log('No tenant ID provided, clearing fields...');
        document.getElementById('leaseTenantId').value = '';
        // Clear tenant information
        document.getElementById('leaseTenantName').value = '';
        document.getElementById('leaseTenantEmail').value = '';
    }
    
    // Load available units
    console.log('Loading available units...');
    loadAvailableUnits();
    
    // Load tenants for selection
    console.log('Loading tenants for selection...');
    loadTenantsForLease(tenantId); // Pass tenantId to auto-select
    
    // Set default values
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('leaseStartDate').value = today;
    document.getElementById('leaseCusaAmount').value = '1000';
    
    // Set default duration to 1 year
    document.getElementById('leaseDuration').value = '1year';
    
    // Calculate initial deposits after a short delay to ensure DOM is updated
    setTimeout(() => {
        console.log('Calculating initial deposits...');
        calculateDeposits();
        
        // Initialize form validation
        console.log('Initializing form validation...');
        initializeFormValidation();
    }, 100);
    
    // Add event listener to duration for auto-calculation
    const durationSelect = document.getElementById('leaseDuration');
    if (durationSelect) {
        durationSelect.addEventListener('change', function() {
            // Update duration display
            const durationDisplay = document.getElementById('durationDisplay');
            if (durationDisplay) {
                durationDisplay.textContent = this.value === '6months' ? '6 Months' : '1 Year';
            }
            calculateDeposits();
        });
    }
    
    // Add event listener to start date for auto-calculation
    const startDateInput = document.getElementById('leaseStartDate');
    if (startDateInput) {
        startDateInput.addEventListener('change', calculateDeposits);
    }
    
    // Add event listener to rent amount for auto-calculation
    const rentInput = document.getElementById('leaseRentAmount');
    if (rentInput) {
        rentInput.addEventListener('input', function() {
            calculateDeposits();
            // Also update the monthly rent display in the summary
            const monthlyRentDisplay = document.getElementById('monthlyRentDisplay');
            if (monthlyRentDisplay) {
                monthlyRentDisplay.textContent = `₱${parseFloat(this.value || 0).toLocaleString()}`;
            }
        });
    }
    
    console.log('Showing Create Lease modal...');
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('createLeaseModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    console.log('Create Lease modal shown');
    
    // Force deposit calculation after modal is fully shown
    setTimeout(() => {
        console.log('Forcing deposit calculation after modal shown...');
        calculateDeposits();
    }, 500);
}

function onTenantSelected() {
    const tenantSelect = document.getElementById('leaseTenantSelect');
    const tenantId = tenantSelect.value;
    
    console.log('Tenant selected:', tenantId);
    
    if (tenantId) {
        // Set the hidden field
        document.getElementById('leaseTenantId').value = tenantId;
        
        // Load tenant information
        loadTenantDetailsForLease(tenantId);
    } else {
        // Clear tenant information
        document.getElementById('leaseTenantId').value = '';
        document.getElementById('leaseTenantName').value = '';
        document.getElementById('leaseTenantEmail').value = '';
    }
}

function loadTenantsForLease(autoSelectTenantId = null, retryCount = 0) {
    console.log('Loading tenants for lease creation...', autoSelectTenantId ? `Auto-select tenant ID: ${autoSelectTenantId}` : '', retryCount > 0 ? `(Retry ${retryCount})` : '');
    
    fetch('../api/get_tenants_list.php', {
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('Tenants API response status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('Tenants API data:', data);
            const tenantSelect = document.getElementById('leaseTenantSelect');
            
            if (data.success) {
                // Clear existing options except the first one
                tenantSelect.innerHTML = '<option value="">Select a tenant...</option>';
                
                if (data.tenants && data.tenants.length > 0) {
                    // Add tenant options
                    data.tenants.forEach(tenant => {
                        const option = document.createElement('option');
                        option.value = tenant.id;
                        option.textContent = `${tenant.name} (${tenant.email})`;
                        tenantSelect.appendChild(option);
                    });
                    
                    console.log(`Loaded ${data.tenants.length} tenants`);
                    
                    // Auto-select tenant if provided
                    if (autoSelectTenantId) {
                        console.log('Auto-selecting tenant ID:', autoSelectTenantId);
                        tenantSelect.value = autoSelectTenantId;
                        
                        // Add visual indicator that tenant was auto-selected
                        tenantSelect.style.backgroundColor = '#f0f9ff';
                        tenantSelect.style.borderColor = '#3b82f6';
                        
                        // Trigger the onchange event to populate tenant information
                        onTenantSelected();
                        
                        // Remove visual indicator after a few seconds
                        setTimeout(() => {
                            tenantSelect.style.backgroundColor = '';
                            tenantSelect.style.borderColor = '';
                        }, 2000);
                    }
                    
                    // Hide the no tenants notice
                    const noTenantsNotice = document.getElementById('noTenantsNotice');
                    if (noTenantsNotice) {
                        noTenantsNotice.style.display = 'none';
                    }
                } else {
                    // No tenants available
                    console.log('No tenants found in database');
                    tenantSelect.innerHTML = '<option value="">No tenants available - Add a tenant first</option>';
                    
                    // Show the no tenants notice
                    const noTenantsNotice = document.getElementById('noTenantsNotice');
                    if (noTenantsNotice) {
                        noTenantsNotice.style.display = 'block';
                    }
                }
            } else {
                console.error('Failed to load tenants:', data.error);
                
                // Retry logic for newly created tenants
                if (retryCount < 2 && data.error === 'Forbidden') {
                    console.log(`Retrying tenants list load in 1 second... (Attempt ${retryCount + 1})`);
                    setTimeout(() => {
                        loadTenantsForLease(autoSelectTenantId, retryCount + 1);
                    }, 1000);
                } else {
                    tenantSelect.innerHTML = '<option value="">Error loading tenants</option>';
                    showErrorMessage('Failed to load tenants list: ' + (data.error || 'Unknown error'));
                }
            }
        })
        .catch(error => {
            console.error('Error loading tenants:', error);
            
            // Retry logic for network errors
            if (retryCount < 2) {
                console.log(`Retrying tenants list load in 1 second... (Attempt ${retryCount + 1})`);
                setTimeout(() => {
                    loadTenantsForLease(autoSelectTenantId, retryCount + 1);
                }, 1000);
            } else {
                const tenantSelect = document.getElementById('leaseTenantSelect');
                tenantSelect.innerHTML = '<option value="">Error loading tenants</option>';
                showErrorMessage('Error loading tenants list');
            }
        });
}

function openAddTenantModal() {
    console.log('Opening Add Tenant modal from Create Lease modal');
    
    // Close the Create Lease modal
    const createLeaseModal = bootstrap.Modal.getInstance(document.getElementById('createLeaseModal'));
    if (createLeaseModal) {
        createLeaseModal.hide();
    }
    
    // Open the Add Tenant modal after a short delay
    setTimeout(() => {
        const addTenantModal = new bootstrap.Modal(document.getElementById('addTenantModal'), {
            backdrop: 'static',
            keyboard: false
        });
        addTenantModal.show();
    }, 300);
}

function loadTenantDetailsOnly(tenantId) {
    console.log('Loading tenant details only for tenant ID:', tenantId);
    
    // Load tenant details
    const detailsApiUrl = window.location.origin + window.location.pathname.replace('admin/tenants_management.php', '') + 'api/get_tenant_details.php?id=' + tenantId;
    console.log('Tenant details API URL:', detailsApiUrl);
    
    fetch(detailsApiUrl, {
        method: 'GET',
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('Tenant details API response status:', response.status);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Tenant details API data:', data);
            if (data.success) {
                document.getElementById('leaseTenantName').value = data.data.tenant.name || '';
                document.getElementById('leaseTenantEmail').value = data.data.tenant.email || '';
                console.log('Tenant details loaded successfully');
            } else {
                console.error('Failed to load tenant:', data.error);
                showLeaseModalError('Failed to load tenant information: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(error => {
            console.error('Error loading tenant:', error);
            showLeaseModalError('Error loading tenant information: ' + error.message);
        });
}


function testParkingAPI() {
    console.log('=== TESTING PARKING API ===');
    
    // Test both car and motorcycle
    const types = ['car', 'motorcycle'];
    
    types.forEach(type => {
        const apiUrl = window.location.origin + window.location.pathname.replace('admin/tenants_management.php', '') + 'api/get_available_parking_slots.php?type=' + type;
        console.log(`Testing ${type} parking API:`, apiUrl);
        
        fetch(apiUrl, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => {
            console.log(`${type} API response status:`, response.status);
            return response.text();
        })
        .then(text => {
            console.log(`${type} API raw response:`, text);
            try {
                const data = JSON.parse(text);
                console.log(`${type} API parsed data:`, data);
                if (data.success) {
                    console.log(`✓ ${type} API working - found ${data.slots.length} spaces`);
                } else {
                    console.log(`✗ ${type} API failed:`, data.message);
                }
            } catch (e) {
                console.log(`✗ ${type} API parse error:`, e);
            }
        })
        .catch(error => {
            console.log(`✗ ${type} API error:`, error);
        });
    });
}

function proceedWithLeaseCreation() {
    console.log('Processing lease creation...');
    
    // Get the stored form data
    const formData = window.pendingLeaseData;
    if (!formData) {
        console.error('No form data available');
        showErrorMessage('Error: No form data available. Please try again.');
        return;
    }
    
    console.log('Form data available, proceeding with lease creation...');
    
    // Add default payment anniversary day (1st of the month)
    formData.append('payment_anniversary_day', '1');
    
    // Close the confirmation modal
    const confirmationModal = bootstrap.Modal.getInstance(document.getElementById('leaseConfirmationModal'));
    if (confirmationModal) {
        confirmationModal.hide();
    }
    
    // Show loading overlay
    const loadingOverlay = document.getElementById('createLeaseLoadingOverlay');
    if (loadingOverlay) {
        loadingOverlay.classList.remove('d-none');
    }
    
    // Disable buttons in the main create lease modal
    const submitBtn = document.querySelector('#createLeaseModal button[onclick="saveNewLease()"]');
    const cancelBtn = document.querySelector('#createLeaseModal .btn-secondary');
    if (submitBtn) submitBtn.disabled = true;
    if (cancelBtn) cancelBtn.disabled = true;
    
    // Show loading state
    if (submitBtn) {
        submitBtn.innerHTML = '<i class="bi bi-hourglass-split me-2"></i>Creating Lease...';
    }
    
    console.log('Sending request to create_lease.php...');
    
    fetch('../api/create_lease.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin',
        body: formData
    })
    .then(response => {
        console.log('Response received:', response.status, response.statusText);
        console.log('Response headers:', response.headers);
        
        // Check if response is JSON
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            console.error('Response is not JSON, content-type:', contentType);
            return response.text().then(text => {
                console.error('Response text:', text);
                throw new Error(`Server returned non-JSON response: ${text.substring(0, 200)}...`);
            });
        }
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Data received:', data);
        if (data.success) {
            console.log('Lease created successfully');
            const modal = bootstrap.Modal.getInstance(document.getElementById('createLeaseModal'));
            if (modal) modal.hide();
            showLeaseSuccessConfirmation(data.lease_id, data.tenant_name, data.unit_code);
        } else {
            console.error('Lease creation failed:', data.error);
            showErrorMessage(data.error || 'Failed to create lease. Please try again.');
        }
    })
    .catch(error => {
        console.error('Error creating lease:', error);
        
        // Hide loading overlay
        const loadingOverlay = document.getElementById('createLeaseLoadingOverlay');
        if (loadingOverlay) {
            loadingOverlay.classList.add('d-none');
        }
        
        // Re-enable buttons
        const submitBtn = document.querySelector('#createLeaseModal button[onclick="saveNewLease()"]');
        const cancelBtn = document.querySelector('#createLeaseModal .btn-secondary');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="bi bi-file-earmark-plus me-2"></i>Create Lease';
        }
        if (cancelBtn) cancelBtn.disabled = false;
        
        // Show error message
        showErrorMessage('Failed to create lease: ' + error.message);
        
        // Clean up stored data
        window.pendingLeaseData = null;
    })
    .finally(() => {
        // Hide loading overlay
        if (loadingOverlay) {
            loadingOverlay.classList.add('d-none');
        }
        
        // Re-enable buttons
        if (submitBtn) {
        submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="bi bi-file-earmark-plus me-2"></i>Create Lease';
        }
        if (cancelBtn) cancelBtn.disabled = false;
        
        // Clean up stored data
        window.pendingLeaseData = null;
    });
}

function showLeaseConfirmation() {
    // Close the create lease modal
    const modal = bootstrap.Modal.getInstance(document.getElementById('createLeaseModal'));
    if (modal) {
        modal.hide();
    }
    
    // Show confirmation dialog
    const confirmationHtml = `
        <div class="modal fade" id="leaseConfirmationModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title d-flex align-items-center">
                            <i class="bi bi-check-circle me-2"></i>
                            Lease Created Successfully!
                        </h5>
                        <button type="button" class="btn-close btn-close-white" onclick="closeLeaseConfirmation()"></button>
                    </div>
                    <div class="modal-body text-center">
                        <div class="mb-3">
                            <i class="bi bi-file-earmark-text text-success" style="font-size: 3rem;"></i>
                        </div>
                        <h6 class="mb-3">The lease has been created successfully!</h6>
                        <p class="text-muted mb-4">What would you like to do next?</p>
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-primary" onclick="viewLeases()">
                                <i class="bi bi-list-ul me-2"></i>View All Leases
                            </button>
                            <button type="button" class="btn btn-outline-primary" onclick="goToPayment()">
                                <i class="bi bi-credit-card me-2"></i>Go to Payment
                            </button>
                            <button type="button" class="btn btn-outline-secondary" onclick="closeLeaseConfirmation()">
                                <i class="bi bi-x-lg me-2"></i>Close
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', confirmationHtml);
    const confirmationModal = new bootstrap.Modal(document.getElementById('leaseConfirmationModal'));
    confirmationModal.show();
}

function viewLeases() {
    closeLeaseConfirmation();
    window.location.href = 'leases.php';
}

function goToPayment() {
    closeLeaseConfirmation();
    // Redirect to payments page
    setTimeout(() => {
        window.location.href = 'payments.php';
    }, 300);
}

function closeLeaseConfirmation() {
    const modal = document.getElementById('leaseConfirmationModal');
    if (modal) {
        modal.remove();
    }
    // Reload page to refresh data
    window.location.reload();
}

function showLeaseModalError(message) {
    alert('Error: ' + message);
}

// Additional DOM ready event listeners
document.addEventListener('DOMContentLoaded', function() {
    const leaseStartDate = document.getElementById('leaseStartDate');
    const leaseRentAmount = document.getElementById('leaseRentAmount');
    
    // Auto-calculate deposits when start date changes
    if (leaseStartDate) {
        leaseStartDate.addEventListener('change', function() {
            calculateDeposits();
        });
    }
    
    // Auto-calculate advance and deposit when rent amount changes manually
    if (leaseRentAmount) {
        leaseRentAmount.addEventListener('input', function() {
            const rentAmount = parseFloat(this.value) || 0;
            const advanceAmountField = document.getElementById('leaseAdvanceAmount');
            const depositAmountField = document.getElementById('leaseDepositAmount');
            
            if (advanceAmountField) advanceAmountField.value = rentAmount;
            if (depositAmountField) depositAmountField.value = (rentAmount * 2).toString();
        });
    }
});
</script>

<!-- Add Tenant Confirmation Modal -->
<div class="modal fade" id="addTenantConfirmationModal" tabindex="-1" aria-labelledby="addTenantConfirmationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-md">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white border-0 py-2">
                <h5 class="modal-title text-base font-semibold flex items-center" id="addTenantConfirmationModalLabel">
                    <i class="bi bi-person-plus mr-1"></i>
                    Add New Tenant
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="text-center">
                    <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-3">
                        <i class="bi bi-person-plus text-2xl text-blue-600"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-2">Add New Tenant</h4>
                    <p class="text-sm text-gray-600 mb-4">
                        You are about to add a new tenant to the system. This will create a new tenant record that can be used for lease management and billing.
                    </p>
                    
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-4">
                        <h6 class="text-sm font-semibold text-blue-800 mb-2 flex items-center">
                            <i class="bi bi-info-circle mr-1"></i>
                            What you'll need to provide:
                        </h6>
                        <ul class="text-xs text-blue-700 space-y-1 text-left">
                            <li>• Personal information (name, email, phone)</li>
                            <li>• Address and contact details</li>
                            <li>• Employment information</li>
                            <li>• Emergency contact information</li>
                            <li>• ID document upload</li>
                            <li>• Occupant information (if applicable)</li>
                        </ul>
                    </div>
                    
                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3">
                        <div class="flex items-start">
                            <i class="bi bi-exclamation-triangle text-yellow-600 mr-2 mt-0.5"></i>
                            <div class="text-left">
                                <p class="text-xs text-yellow-800 font-medium">Important:</p>
                                <p class="text-xs text-yellow-700 mt-1">
                                    Make sure you have all required information ready before proceeding. 
                                    You can save the tenant information and complete it later if needed.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-gray-50 px-3 py-2 flex justify-end space-x-2">
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle mr-1"></i>
                    Cancel
                </button>
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" onclick="proceedWithAddTenant()">
                    <i class="bi bi-check-circle mr-1"></i>
                    Continue
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add Tenant Modal -->
<div class="modal fade" id="addTenantModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-xl">
        <div class="modal-content rounded-xl overflow-hidden">
            <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white border-0 py-2">
                <h5 class="modal-title text-base font-semibold flex items-center">
                    <i class="bi bi-person-plus mr-1"></i>
                    Add New Tenant
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="addTenantForm" enctype="multipart/form-data">
                <div class="modal-body p-3">
                    <!-- Personal Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="name" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-person text-gray-500 mr-1"></i>Name *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="name" name="name" required placeholder="Enter full name">
                        </div>
                        <div>
                            <label for="alias" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-tag text-gray-500 mr-1"></i>Alias *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="alias" name="alias" required placeholder="Enter alias">
                        </div>
                    </div>

                    <!-- Address Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="address_city" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-geo-alt text-gray-500 mr-1"></i>Address (City) *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="address_city" name="address_city" required placeholder="Enter city">
                        </div>
                        <div>
                            <label for="address_province" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-geo-alt text-gray-500 mr-1"></i>(Province) *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="address_province" name="address_province" required placeholder="Enter province">
                        </div>
                    </div>

                    <!-- Contact Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="email" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-envelope text-gray-500 mr-1"></i>(E-Mail) *
                            </label>
                            <input type="email" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="email" name="email" required placeholder="Enter email address">
                        </div>
                        <div>
                            <label for="phone" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-telephone text-gray-500 mr-1"></i>Tel. No/s *
                            </label>
                            <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="phone" name="phone" required placeholder="Enter phone number">
                        </div>
                    </div>

                    <!-- Birth Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="birthday" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar text-gray-500 mr-1"></i>Birthday *
                            </label>
                            <input type="date" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="birthday" name="birthday" required>
                        </div>
                        <div>
                            <label for="birthplace" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-geo-alt text-gray-500 mr-1"></i>Birthplace *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="birthplace" name="birthplace" required placeholder="Enter birthplace">
                        </div>
                    </div>

                    <!-- Employment Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="company_name" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building text-gray-500 mr-1"></i>Company (If employed) *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="company_name" name="company_name" required placeholder="Enter company name">
                        </div>
                        <div>
                            <label for="position" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-briefcase text-gray-500 mr-1"></i>Position *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="position" name="position" required placeholder="Enter position">
                        </div>
                    </div>

                    <!-- Salary Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="salary" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-briefcase text-gray-500 mr-1"></i>Salary
                            </label>
                            <input type="number" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="salary" name="salary" placeholder="Enter salary">
                        </div>
                        <div>
                            <label for="other_allowances" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-plus-circle text-gray-500 mr-1"></i>Other Allowances
                            </label>
                            <input type="number" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="other_allowances" name="other_allowances" placeholder="Enter other allowances">
                        </div>
                    </div>

                    <!-- Spouse Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="spouse_name" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-person-heart text-gray-500 mr-1"></i>Spouse's Name *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_name" name="spouse_name" required placeholder="Enter spouse name">
                        </div>
                        <div>
                            <label for="spouse_company" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building text-gray-500 mr-1"></i>Company (if employed) *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_company" name="spouse_company" required placeholder="Enter spouse company">
                        </div>
                    </div>

                    <!-- Spouse Employment Details -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="spouse_position" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-briefcase text-gray-500 mr-1"></i>Position *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_position" name="spouse_position" required placeholder="Enter spouse position">
                        </div>
                        <div>
                            <label for="spouse_phone" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-telephone text-gray-500 mr-1"></i>Tel. No/s *
                            </label>
                            <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_phone" name="spouse_phone" required placeholder="Enter spouse phone">
                        </div>
                    </div>

                    <!-- Spouse Salary Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="spouse_salary" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-briefcase text-gray-500 mr-1"></i>Salary
                            </label>
                            <input type="number" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_salary" name="spouse_salary" placeholder="Enter spouse salary">
                        </div>
                        <div>
                            <label for="spouse_allowances" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-plus-circle text-gray-500 mr-1"></i>Other Allowances
                            </label>
                            <input type="number" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_allowances" name="spouse_allowances" placeholder="Enter spouse allowances">
                        </div>
                    </div>

                    <!-- Other Business Section -->
                    <div class="mb-3">
                        <h6 class="text-sm font-semibold text-gray-800 mb-3 border-b border-gray-300 pb-1">
                            <i class="bi bi-shop text-gray-500 mr-1"></i>Other Business
                        </h6>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                            <div>
                                <label for="business_nature" class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-briefcase text-gray-500 mr-1"></i>Nature of Business
                                </label>
                                <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="business_nature" name="business_nature" placeholder="Enter nature of business">
                            </div>
                            <div>
                                <label for="business_name" class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-shop text-gray-500 mr-1"></i>Business Name
                                </label>
                                <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="business_name" name="business_name" placeholder="Enter business name">
                            </div>
                        </div>

                        <!-- Business Ownership -->
                        <div class="mb-3">
                            <label class="block text-xs font-medium text-gray-700 mb-2">Ownership</label>
                            <div class="flex gap-4">
                                <div class="flex items-center">
                                    <input type="radio" name="business_ownership" value="owned" id="business_owned" class="mr-2">
                                    <label for="business_owned" class="text-sm text-gray-700">Owned</label>
                                </div>
                                <div class="flex items-center">
                                    <input type="radio" name="business_ownership" value="shared" id="business_shared" class="mr-2">
                                    <label for="business_shared" class="text-sm text-gray-700">Shared</label>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label for="business_address" class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-geo-alt text-gray-500 mr-1"></i>Business Address
                                </label>
                                <textarea id="business_address" name="business_address" rows="2" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="Enter business address"></textarea>
                            </div>
                            <div>
                                <label for="business_phone" class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-telephone text-gray-500 mr-1"></i>Tel. No/s *
                                </label>
                                <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="business_phone" name="business_phone" required placeholder="Enter business phone">
                            </div>
                        </div>
                    </div>

                    <!-- Occupants -->
                    <div class="mb-3">
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-medium text-gray-700">
                                <i class="bi bi-people text-gray-500 mr-1"></i>Occupants
                            </label>
                            <button type="button" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500" onclick="addOccupantAdd()">
                                <i class="bi bi-plus mr-1"></i>
                                Add Occupant
                            </button>
                        </div>
                        <div id="occupants-container-add" class="space-y-2">
                            <div class="text-center text-muted py-2 text-xs">No occupants added yet</div>
                        </div>
                    </div>

                    <!-- Emergency Contact -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="emergency_contact_name" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-person-exclamation text-gray-500 mr-1"></i>Emergency Contact Name *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="emergency_contact_name" name="emergency_contact_name" required placeholder="Enter emergency contact name">
                        </div>
                        <div>
                            <label for="emergency_contact_phone" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-telephone text-gray-500 mr-1"></i>Emergency Contact Phone *
                            </label>
                            <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="emergency_contact_phone" name="emergency_contact_phone" required placeholder="Enter emergency contact phone">
                        </div>
                    </div>

                    <!-- Documents & Identification -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="id_document" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-file-earmark-text text-gray-500 mr-1"></i>ID (Upload) *
                            </label>
                            <input type="file" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="id_document" name="id_document" accept=".pdf,.jpg,.jpeg,.png" required>
                        </div>
                        <div>
                            <label for="contract_document" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-file-earmark-check text-gray-500 mr-1"></i>Contract of Lease (Upload) *
                            </label>
                            <input type="file" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="contract_document" name="contract_document" accept=".pdf,.jpg,.jpeg,.png" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-3 py-2 flex justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle mr-1"></i>
                        Cancel
                    </button>
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" onclick="saveNewTenant()">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Add Tenant
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Create Lease Modal -->
<div class="modal fade" id="createLeaseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl overflow-hidden">
            <div class="modal-header bg-gradient-to-r from-green-600 to-green-700 text-white border-0 py-2">
                <h5 class="modal-title text-base font-semibold flex items-center">
                    <i class="bi bi-file-earmark-plus mr-1"></i>
                    Create New Lease
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="createLeaseForm">
                <div class="modal-body p-2">
                    <input type="hidden" name="action" value="create_lease">
                    <input type="hidden" id="leaseTenantId" name="tenant_id">
                    
                    <!-- Tenant Selection - Compact -->
                    <div class="mb-2 p-2 bg-blue-50 rounded-lg border border-blue-200">
                        <h6 class="text-xs font-semibold text-blue-700 mb-1 flex items-center">
                            <i class="bi bi-person-plus mr-1"></i>Select Tenant
                        </h6>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div>
                                <label for="leaseTenantSelect" class="block text-xs font-medium text-blue-600 mb-1">
                                    <i class="bi bi-person-check text-blue-500 mr-1"></i>Choose Tenant *
                                </label>
                                <select class="block w-full px-2 py-1 border border-blue-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="leaseTenantSelect" name="tenant_select" onchange="onTenantSelected()" required>
                                    <option value="">Select a tenant...</option>
                                </select>
                            </div>
                            <div class="flex items-end">
                                <button type="button" class="inline-flex items-center px-2 py-1 border border-blue-300 rounded-md text-xs font-medium text-blue-700 bg-white hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" onclick="loadTenantsForLease()">
                                    <i class="bi bi-arrow-clockwise mr-1"></i>
                                    Refresh
                                </button>
                            </div>
                        </div>
                        <!-- No Tenants Notice -->
                        <div id="noTenantsNotice" class="mt-2 p-1 bg-yellow-50 border border-yellow-200 rounded-md" style="display: none;">
                            <div class="flex items-center">
                                <i class="bi bi-exclamation-triangle text-yellow-600 mr-1"></i>
                                <span class="text-xs text-yellow-800">
                                    No tenants found. <a href="#" onclick="openAddTenantModal()" class="text-yellow-700 underline hover:text-yellow-900">Add a tenant first</a>.
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Tenant Information - Compact -->
                    <div class="mb-2 p-2 bg-gray-50 rounded-lg border">
                        <h6 class="text-xs font-semibold text-gray-700 mb-1 flex items-center">
                            <i class="bi bi-person-circle mr-1"></i>Tenant Information
                        </h6>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Tenant Name</label>
                                <input type="text" id="leaseTenantName" class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs bg-gray-100 text-gray-600" readonly>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Email</label>
                                <input type="email" id="leaseTenantEmail" class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs bg-gray-100 text-gray-600" readonly>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Unit & Rent - Compact -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-2">
                        <div>
                            <label for="leaseUnitId" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building text-gray-500 mr-1"></i>Unit *
                            </label>
                            <select class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="leaseUnitId" name="unit_id" required>
                                <option value="">Select Unit</option>
                            </select>
                        </div>
                        <div>
                            <label for="leaseRentAmount" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-house text-gray-500 mr-1"></i>Monthly Rent *
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-xs">₱</span>
                                </div>
                                <input type="number" class="block w-full pl-5 pr-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="leaseRentAmount" name="monthly_rent" step="0.01" min="0" required>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Dates & Duration - Compact -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-2">
                        <div>
                            <label for="leaseStartDate" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar-check text-gray-500 mr-1"></i>Start Date *
                            </label>
                            <input type="date" class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="leaseStartDate" name="start_date" required>
                        </div>
                        <div>
                            <label for="leaseDuration" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar-range text-gray-500 mr-1"></i>Duration *
                            </label>
                            <select class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="leaseDuration" name="duration" required>
                                <option value="6months">6 Months</option>
                                <option value="1year" selected>1 Year</option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Payment Information - Compact -->
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-2">
                        <div>
                            <label for="leaseAdvanceAmount" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-arrow-up-circle text-gray-500 mr-1"></i>Advance
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-xs">₱</span>
                                </div>
                                <input type="number" class="block w-full pl-5 pr-2 py-1 border border-gray-300 rounded-md text-xs bg-gray-50 text-gray-600" id="leaseAdvanceAmount" name="advance_payment" step="0.01" readonly>
                            </div>
                            <small class="text-xs text-gray-500">1 month</small>
                        </div>
                        <div>
                            <label for="leaseDepositAmount" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-shield-check text-gray-500 mr-1"></i>Security
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-xs">₱</span>
                                </div>
                                <input type="number" class="block w-full pl-5 pr-2 py-1 border border-gray-300 rounded-md text-xs bg-gray-50 text-gray-600" id="leaseDepositAmount" name="security_deposit" step="0.01" readonly>
                            </div>
                            <small class="text-xs text-gray-500">2 months</small>
                        </div>
                            <div>
                                <label for="leaseCusaAmount" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building text-gray-500 mr-1"></i>CUSA
                            </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-xs">₱</span>
                                    </div>
                                <input type="number" class="block w-full pl-5 pr-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="leaseCusaAmount" name="cusa_amount" step="0.01" min="0" value="1000">
                                </div>
                            <small class="text-xs text-gray-500">Fixed</small>
                            </div>
                            <div>
                                <label for="leaseWaterInitialReading" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-droplet text-gray-500 mr-1"></i>Water Reading
                            </label>
                                <div class="relative">
                                <input type="number" class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="leaseWaterInitialReading" name="water_initial_reading" step="0.01" min="0" placeholder="0.00">
                                    <div class="absolute inset-y-0 right-0 pr-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-xs">m³</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    
                    <!-- Parking Information - Compact -->
                    <div class="mb-2">
                        <div class="flex items-center mb-1">
                            <input type="checkbox" id="includeParking" name="include_parking" class="mr-1" onchange="toggleParkingFields()">
                            <label for="includeParking" class="text-xs font-medium text-gray-700">
                                <i class="bi bi-car-front mr-1"></i>Include Parking
                            </label>
                        </div>
                        <div id="parkingFields" class="grid grid-cols-1 md:grid-cols-3 gap-2" style="display: none;">
                            <div>
                                <label for="parkingType" class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-car-front text-gray-500 mr-1"></i>Type
                                </label>
                                <select class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="parkingType" name="parking_type" onchange="loadParkingSpaces(); calculateParkingRent();">
                                    <option value="">Select type...</option>
                                    <option value="car">Car</option>
                                    <option value="motorcycle">Motorcycle</option>
                                </select>
                            </div>
                            <div>
                                <label for="parkingSpace" class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-p-square text-gray-500 mr-1"></i>Space
                                </label>
                                <select class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500" id="parkingSpace" name="parking_space_id">
                                    <option value="">Select space...</option>
                                </select>
                            </div>
                            <div>
                                <label for="parkingMonthlyRent" class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-car-front text-gray-500 mr-1"></i>Monthly Rent
                                </label>
                                <input type="number" class="block w-full px-2 py-1 border border-gray-300 rounded-md text-xs bg-gray-50 text-gray-700" id="parkingMonthlyRent" name="parking_monthly_rent" readonly>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Lease Summary - Compact -->
                    <div class="p-2 bg-gradient-to-br from-blue-50 via-indigo-50 to-purple-50 border border-blue-200 rounded-lg">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-4">
                                <div class="text-center">
                                    <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Duration</div>
                                    <div class="text-sm font-bold text-blue-600" id="durationDisplay">1 Year</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Monthly Rent</div>
                                    <div class="text-sm font-bold text-indigo-600" id="monthlyRentDisplay">₱0.00</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total MOVE IN</div>
                                <div class="text-lg font-black text-purple-700" id="totalDeposit">₱0.00</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-2 py-1 flex justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle mr-1"></i>
                        Cancel
                    </button>
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-semibold text-white bg-gradient-to-r from-green-600 to-green-700 hover:from-green-700 hover:to-green-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-all duration-200 shadow-lg hover:shadow-xl transform hover:-translate-y-0.5" onclick="saveNewLease()">
                        <i class="bi bi-file-earmark-plus mr-1"></i>
                        Create Lease
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
                                                                                