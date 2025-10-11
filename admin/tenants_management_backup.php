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
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white">
                <h5 class="modal-title d-flex align-items-center" id="tenantDetailsModalLabel">
                    <i class="bi bi-person me-2"></i>
                    <span id="modalTenantName">Tenant Details</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div id="modalLoadingSpinner" class="d-flex justify-content-center align-items-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <span class="ms-3">Loading tenant details...</span>
                </div>
                <div id="modalContent" class="d-none">
                    <!-- Statistics Cards -->
                    <div class="p-3">
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-blue-100 rounded-lg d-flex align-items-center justify-content-center">
                                                    <i class="bi bi-person text-sm text-blue-600"></i>
                                                </div>
                                            </div>
                                            <div class="ms-3">
                                                <p class="text-xs font-medium text-muted mb-0">Tenant Name</p>
                                                <p class="text-sm font-semibold text-dark mb-0" id="modalTenantNameCard"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-green-100 rounded-lg d-flex align-items-center justify-content-center" id="statusIconContainer">
                                                    <i class="bi bi-house-check text-sm text-green-600" id="statusIcon"></i>
                                                </div>
                                            </div>
                                            <div class="ms-3">
                                                <p class="text-xs font-medium text-muted mb-0">Status</p>
                                                <p class="text-sm font-semibold mb-0" id="statusText"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-purple-100 rounded-lg d-flex align-items-center justify-content-center">
                                                    <i class="bi bi-building text-sm text-purple-600"></i>
                                                </div>
                                            </div>
                                            <div class="ms-3">
                                                <p class="text-xs font-medium text-muted mb-0">Current Unit</p>
                                                <p class="text-sm font-semibold text-dark mb-0" id="currentUnit"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <div class="w-8 h-8 bg-green-100 rounded-lg d-flex align-items-center justify-content-center">
                                                    <i class="bi bi-wallet2 text-sm text-green-600"></i>
                                                </div>
                                            </div>
                                            <div class="ms-3">
                                                <p class="text-xs font-medium text-muted mb-0">Monthly Rent</p>
                                                <p class="text-sm font-semibold text-dark mb-0" id="monthlyRent"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Main Content -->
                    <div class="p-2">
                        <!-- Personal Information -->
                        <div class="card border-0 shadow-sm mb-2">
                            <div class="card-header bg-light border-bottom py-2">
                                <h6 class="mb-0 d-flex align-items-center text-sm">
                                    <i class="bi bi-person me-2 text-blue-600"></i>
                                    Personal Information
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Full Name:</span>
                                            <span class="text-xs text-dark font-medium ms-1" id="personalName"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Alias:</span>
                                            <span class="text-xs text-dark ms-1" id="personalAlias"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Email:</span>
                                            <span class="text-xs text-dark ms-1" id="personalEmail"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Phone:</span>
                                            <span class="text-xs text-dark ms-1" id="personalPhone"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">City:</span>
                                            <span class="text-xs text-dark ms-1" id="personalCity"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Province:</span>
                                            <span class="text-xs text-dark ms-1" id="personalProvince"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Birthday:</span>
                                            <span class="text-xs text-dark ms-1" id="personalBirthday"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Birthplace:</span>
                                            <span class="text-xs text-dark ms-1" id="personalBirthplace"></span>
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
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Company:</span>
                                            <span class="text-xs text-dark ms-1" id="employer"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Position:</span>
                                            <span class="text-xs text-dark ms-1" id="position"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Work Phone:</span>
                                            <span class="text-xs text-dark ms-1" id="workPhone"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Salary:</span>
                                            <span class="text-xs text-dark ms-1" id="salary"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Other Allowances:</span>
                                            <span class="text-xs text-dark ms-1" id="allowances"></span>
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
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Spouse Name:</span>
                                            <span class="text-xs text-dark ms-1" id="spouseName"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Company:</span>
                                            <span class="text-xs text-dark ms-1" id="spouseCompany"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Position:</span>
                                            <span class="text-xs text-dark ms-1" id="spousePosition"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Phone:</span>
                                            <span class="text-xs text-dark ms-1" id="spousePhone"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Salary:</span>
                                            <span class="text-xs text-dark ms-1" id="spouseSalary"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Allowances:</span>
                                            <span class="text-xs text-dark ms-1" id="spouseAllowances"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Business Information -->
                        <div class="card border-0 shadow-sm mb-2">
                            <div class="card-header bg-light border-bottom py-2">
                                <h6 class="mb-0 d-flex align-items-center text-sm">
                                    <i class="bi bi-shop me-2 text-purple-600"></i>
                                    Business Information
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Nature of Business:</span>
                                            <span class="text-xs text-dark ms-1" id="businessNature"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Business Name:</span>
                                            <span class="text-xs text-dark ms-1" id="businessName"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Ownership:</span>
                                            <span class="text-xs text-dark ms-1" id="businessOwnership"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Business Phone:</span>
                                            <span class="text-xs text-dark ms-1" id="businessPhone"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Business Address:</span>
                                            <span class="text-xs text-dark ms-1" id="businessAddress"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Occupants -->
                        <div class="card border-0 shadow-sm mb-2">
                            <div class="card-header bg-light border-bottom py-2">
                                <h6 class="mb-0 d-flex align-items-center text-sm">
                                    <i class="bi bi-people me-2 text-orange-600"></i>
                                    Occupants
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div id="occupantsList">
                                    <!-- Occupants will be populated here -->
                                </div>
                            </div>
                        </div>

                        <!-- Emergency Contact -->
                        <div class="card border-0 shadow-sm mb-2">
                            <div class="card-header bg-light border-bottom py-2">
                                <h6 class="mb-0 d-flex align-items-center text-sm">
                                    <i class="bi bi-telephone me-2 text-red-600"></i>
                                    Emergency Contact
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Contact Name:</span>
                                            <span class="text-xs text-dark ms-1" id="emergencyContactName"></span>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-muted">Contact Phone:</span>
                                            <span class="text-xs text-dark ms-1" id="emergencyContactPhone"></span>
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
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-2"></i>Close
                </button>
                <a href="#" class="btn btn-primary" id="editTenantBtn">
                    <i class="bi bi-pencil me-2"></i>Edit Tenant
                </a>
                <button type="button" class="btn btn-success" id="createLeaseBtn" onclick="openCreateLeaseModalFromViewModal()">
                    <i class="bi bi-file-earmark-text me-2"></i>Create Lease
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
    document.getElementById('modalTenantId').value = tenantId;
    
    // Show loading spinner and hide content
    document.getElementById('modalLoadingSpinner').classList.remove('d-none');
    document.getElementById('modalContent').classList.add('d-none');
    document.getElementById('modalError').classList.add('d-none');
    
    // Show modal with backdrop disabled
    const modal = new bootstrap.Modal(document.getElementById('tenantDetailsModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    // Fetch tenant details
    fetch(`../api/get_tenant_details.php?id=${tenantId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                populateModal(data.data);
            } else {
                showModalError(data.error || 'Failed to load tenant details');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showModalError('Network error occurred while loading tenant details');
        });
}

// Function to populate modal with tenant data
function populateModal(data) {
    const tenant = data.tenant;
    const applicationDetails = data.applicationDetails || {};
    const currentLease = data.currentLease;
    const financialSummary = data.financialSummary;
    
    // Update modal title and tenant name
    document.getElementById('modalTenantName').textContent = tenant.name;
    document.getElementById('modalTenantNameCard').textContent = tenant.name;
    
    // Update status
    const statusIconContainer = document.getElementById('statusIconContainer');
    const statusIcon = document.getElementById('statusIcon');
    const statusText = document.getElementById('statusText');
    
    if (currentLease) {
        statusIconContainer.className = 'w-8 h-8 bg-green-100 rounded-lg d-flex align-items-center justify-content-center';
        statusIcon.className = 'bi bi-house-check text-sm text-green-600';
        statusText.textContent = 'Leasing';
        statusText.className = 'text-sm font-semibold text-green-600 mb-0';
    } else {
        statusIconContainer.className = 'w-8 h-8 bg-gray-100 rounded-lg d-flex align-items-center justify-content-center';
        statusIcon.className = 'bi bi-house-x text-sm text-gray-600';
        statusText.textContent = 'Available';
        statusText.className = 'text-sm font-semibold text-gray-600 mb-0';
    }
    
    // Update current unit and monthly rent
    document.getElementById('currentUnit').textContent = currentLease ? currentLease.unit_code : 'N/A';
    document.getElementById('monthlyRent').textContent = currentLease ? formatCurrency(currentLease.monthly_rent) : 'N/A';
    
    // Update personal information
    document.getElementById('personalName').textContent = tenant.name;
    document.getElementById('personalEmail').textContent = tenant.email;
    document.getElementById('personalPhone').textContent = tenant.phone;
    document.getElementById('personalAlias').textContent = applicationDetails.alias || 'Not provided';
    document.getElementById('personalCity').textContent = applicationDetails.address_city || 'Not provided';
    document.getElementById('personalProvince').textContent = applicationDetails.address_province || 'Not provided';
    document.getElementById('personalBirthday').textContent = applicationDetails.birthday ? formatDate(applicationDetails.birthday) : 'Not provided';
    document.getElementById('personalBirthplace').textContent = applicationDetails.birthplace || 'Not provided';
    
    // Update current lease information
    const currentLeaseCard = document.getElementById('currentLeaseCard');
    if (currentLease) {
        currentLeaseCard.style.display = 'block';
        document.getElementById('leaseUnit').textContent = currentLease.unit_code;
        document.getElementById('leaseRent').textContent = formatCurrency(currentLease.monthly_rent);
        document.getElementById('leaseStartDate').textContent = formatDate(currentLease.start_date);
        document.getElementById('leaseEndDate').textContent = formatDate(currentLease.end_date);
        
        // Show advance payment if available
        if (data.advancePayment > 0) {
            document.getElementById('advancePaymentRow').style.display = 'block';
            document.getElementById('advancePayment').textContent = formatCurrency(data.advancePayment);
        } else {
            document.getElementById('advancePaymentRow').style.display = 'none';
        }
    } else {
        currentLeaseCard.style.display = 'none';
    }
    
    // Update financial summary
    document.getElementById('totalInvoiced').textContent = formatCurrency(financialSummary.total_invoiced);
    document.getElementById('totalPaid').textContent = formatCurrency(financialSummary.total_paid);
    
    const balanceElement = document.getElementById('balance');
    const balance = financialSummary.balance;
    balanceElement.textContent = formatCurrency(balance);
    balanceElement.className = balance > 0 ? 'text-xs text-danger ms-2' : 'text-xs text-success ms-2';
    
    // Update employment information
    document.getElementById('employer').textContent = applicationDetails.company_name || 'Not provided';
    document.getElementById('position').textContent = applicationDetails.position || 'Not provided';
    document.getElementById('workPhone').textContent = applicationDetails.company_phone || 'Not provided';
    document.getElementById('salary').textContent = applicationDetails.salary && applicationDetails.salary > 0 ? formatCurrency(applicationDetails.salary) : 'Not provided';
    document.getElementById('allowances').textContent = applicationDetails.other_allowances && applicationDetails.other_allowances > 0 ? formatCurrency(applicationDetails.other_allowances) : 'Not provided';
    
    // Update spouse information
    document.getElementById('spouseName').textContent = applicationDetails.spouse_name || 'Not provided';
    document.getElementById('spouseCompany').textContent = applicationDetails.spouse_company || 'Not provided';
    document.getElementById('spousePosition').textContent = applicationDetails.spouse_position || 'Not provided';
    document.getElementById('spousePhone').textContent = applicationDetails.spouse_phone || 'Not provided';
    document.getElementById('spouseSalary').textContent = applicationDetails.spouse_salary && applicationDetails.spouse_salary > 0 ? formatCurrency(applicationDetails.spouse_salary) : 'Not provided';
    document.getElementById('spouseAllowances').textContent = applicationDetails.spouse_allowances && applicationDetails.spouse_allowances > 0 ? formatCurrency(applicationDetails.spouse_allowances) : 'Not provided';
    
    // Update business information
    document.getElementById('businessNature').textContent = applicationDetails.business_nature || 'Not provided';
    document.getElementById('businessName').textContent = applicationDetails.business_name || 'Not provided';
    document.getElementById('businessOwnership').textContent = applicationDetails.business_ownership ? applicationDetails.business_ownership.charAt(0).toUpperCase() + applicationDetails.business_ownership.slice(1) : 'Not provided';
    document.getElementById('businessPhone').textContent = applicationDetails.business_phone || 'Not provided';
    document.getElementById('businessAddress').textContent = applicationDetails.business_address || 'Not provided';
    
    // Update occupants
    const occupantsList = document.getElementById('occupantsList');
    if (data.occupants && data.occupants.length > 0) {
        occupantsList.innerHTML = data.occupants.map(occupant => `
            <div class="row g-1 mb-1 p-1 bg-light rounded">
                <div class="col-md-3">
                    <span class="text-xs font-medium text-muted">Name:</span>
                    <span class="text-xs text-dark ms-1">${occupant.name}</span>
                </div>
                <div class="col-md-2">
                    <span class="text-xs font-medium text-muted">Age:</span>
                    <span class="text-xs text-dark ms-1">${occupant.age}</span>
                </div>
                <div class="col-md-3">
                    <span class="text-xs font-medium text-muted">Relationship:</span>
                    <span class="text-xs text-dark ms-1">${occupant.relationship}</span>
                </div>
                <div class="col-md-4">
                    <span class="text-xs font-medium text-muted">Contact:</span>
                    <span class="text-xs text-dark ms-1">${occupant.contact_no}</span>
                </div>
            </div>
        `).join('');
    } else {
        occupantsList.innerHTML = '<div class="text-center text-muted py-2">No occupants recorded</div>';
    }
    
    // Update emergency contact
    document.getElementById('emergencyContactName').textContent = tenant.emergency_contact_name || 'Not provided';
    document.getElementById('emergencyContactPhone').textContent = tenant.emergency_contact_phone || 'Not provided';
    
    // Update ID document
    const idDocumentElement = document.getElementById('idDocument');
    if (data.idDocWeb) {
        idDocumentElement.innerHTML = `<a href="/PMS/${data.idDocWeb}" target="_blank" class="text-primary text-decoration-none"><i class="bi bi-file-earmark-text me-1"></i>View ID Document</a>`;
    } else {
        idDocumentElement.textContent = 'Not uploaded';
    }
    
    // Update contract document
    const contractDocumentElement = document.getElementById('contractDocument');
    if (data.contractDocWeb) {
        contractDocumentElement.innerHTML = `<a href="/PMS/${data.contractDocWeb}" target="_blank" class="text-primary text-decoration-none"><i class="bi bi-file-earmark-text me-1"></i>View Contract</a>`;
    } else {
        contractDocumentElement.textContent = 'Not uploaded';
    }
    
    // Update lease contract
    const leaseContractElement = document.getElementById('leaseContract');
    if (data.leaseContractWeb) {
        leaseContractElement.innerHTML = `<a href="/PMS/${data.leaseContractWeb}" target="_blank" class="text-primary text-decoration-none"><i class="bi bi-file-earmark-text me-1"></i>View Lease Contract</a>`;
    } else {
        leaseContractElement.textContent = 'Not available';
    }
    
    
    // Update action buttons
    document.getElementById('editTenantBtn').href = `tenant_add.php?edit=${tenant.id}`;
    // Create Lease button now uses modal, no href needed
    
    // Hide loading spinner and show content
    document.getElementById('modalLoadingSpinner').classList.add('d-none');
    document.getElementById('modalContent').classList.remove('d-none');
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

// Function to open edit tenant modal
function openEditTenantModal(tenantId) {
    document.getElementById('editModalTenantId').value = tenantId;
    
    // Reset occupant index
    resetOccupantIndex();
    
    // Show loading spinner and hide content
    document.getElementById('editModalLoadingSpinner').classList.remove('d-none');
    document.getElementById('editModalContent').classList.add('d-none');
    document.getElementById('editModalError').classList.add('d-none');
    
    // Show modal with backdrop disabled
    const modal = new bootstrap.Modal(document.getElementById('editTenantModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    // Fetch tenant data for editing
    fetch(`../api/get_tenant_edit_data.php?id=${tenantId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                populateEditModal(data.data);
            } else {
                showEditModalError(data.error || 'Failed to load tenant data');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showEditModalError('Network error occurred while loading tenant data');
        });
}

// Function to populate edit modal with tenant data
function populateEditModal(data) {
    const tenant = data.tenant;
    const applicationDetails = data.applicationDetails || {};
    
    // Set tenant ID
    document.getElementById('editTenantId').value = tenant.id;
    
    // Populate basic information
    document.getElementById('editName').value = tenant.name || '';
    document.getElementById('editEmail').value = tenant.email || '';
    document.getElementById('editPhone').value = tenant.phone || '';
    
    // Populate personal details
    document.getElementById('editAlias').value = applicationDetails.alias || '';
    document.getElementById('editBirthday').value = applicationDetails.birthday || '';
    document.getElementById('editBirthplace').value = applicationDetails.birthplace || '';
    document.getElementById('editAddressCity').value = applicationDetails.address_city || '';
    document.getElementById('editAddressProvince').value = applicationDetails.address_province || '';
    
    // Populate emergency contact
    document.getElementById('editEmergencyContactName').value = tenant.emergency_contact_name || '';
    document.getElementById('editEmergencyContactPhone').value = tenant.emergency_contact_phone || '';
    
    // Populate employment information
    document.getElementById('editCompanyName').value = applicationDetails.company_name || '';
    document.getElementById('editPosition').value = applicationDetails.position || '';
    document.getElementById('editCompanyPhone').value = applicationDetails.company_phone || '';
    document.getElementById('editSalary').value = applicationDetails.salary || '';
    document.getElementById('editOtherAllowances').value = applicationDetails.other_allowances || '';
    
    // Populate spouse information
    document.getElementById('editSpouseName').value = applicationDetails.spouse_name || '';
    document.getElementById('editSpouseCompany').value = applicationDetails.spouse_company || '';
    document.getElementById('editSpousePosition').value = applicationDetails.spouse_position || '';
    document.getElementById('editSpousePhone').value = applicationDetails.spouse_phone || '';
    document.getElementById('editSpouseSalary').value = applicationDetails.spouse_salary || '';
    document.getElementById('editSpouseAllowances').value = applicationDetails.spouse_allowances || '';
    
    // Populate business information
    document.getElementById('editBusinessNature').value = applicationDetails.business_nature || '';
    document.getElementById('editBusinessName').value = applicationDetails.business_name || '';
    document.getElementById('editBusinessPhone').value = applicationDetails.business_phone || '';
    document.getElementById('editBusinessOwnership').value = applicationDetails.business_ownership || '';
    document.getElementById('editBusinessAddress').value = applicationDetails.business_address || '';
    
    // Show current documents
    document.getElementById('currentIdDocument').textContent = tenant.id_document_path ? 'Uploaded' : 'None';
    document.getElementById('currentContractDocument').textContent = tenant.contract_document_path ? 'Uploaded' : 'None';
    
    // Populate occupants
    const occupantsContainer = document.getElementById('occupants-container-edit');
    if (data.occupants && data.occupants.length > 0) {
        occupantsContainer.innerHTML = data.occupants.map((occupant, index) => `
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
    
    // Hide loading spinner and show content
    document.getElementById('editModalLoadingSpinner').classList.add('d-none');
    document.getElementById('editModalContent').classList.remove('d-none');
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
    fetch(`../api/get_tenant_ledger.php?id=${tenantId}`)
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
        transactionsBody.innerHTML = transactions.map(transaction => `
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
    document.getElementById('viewFullLedgerBtn').href = `../tenant/tenant_ledger_admin.php?tenant_id=${tenant.id}`;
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
    const form = document.getElementById('editTenantForm');
    const formData = new FormData(form);
    
    // Add action type
    formData.append('action', 'update');
    
    // Show loading state
    const saveBtn = document.querySelector('#editTenantModal .btn-primary');
    const originalText = saveBtn.innerHTML;
    saveBtn.innerHTML = '<i class="bi bi-hourglass-split me-2"></i>Saving...';
    saveBtn.disabled = true;
    
    // Submit form data
    fetch('tenant_add.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(data => {
        // Check if response contains success message
        if (data.includes('success') || data.includes('updated')) {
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
            showErrorMessage('Failed to update tenant. Please try again.');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showErrorMessage('Network error occurred while saving changes.');
    })
    .finally(() => {
        // Restore button state
        saveBtn.innerHTML = originalText;
        saveBtn.disabled = false;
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

function saveNewTenant() {
    // Get form data for confirmation
    const form = document.getElementById('addTenantForm');
    const formData = new FormData(form);
    
    // Get key information for confirmation
    const tenantName = formData.get('name') || 'Not specified';
    const email = formData.get('email') || 'Not specified';
    const phone = formData.get('phone') || 'Not specified';
    const emergencyContactName = formData.get('emergency_contact_name') || 'Not specified';
    const emergencyContactPhone = formData.get('emergency_contact_phone') || 'Not specified';
    
    // Count occupants
    const occupantCount = document.querySelectorAll('.occupant-row').length;
    
    // Create confirmation message
    const confirmationMessage = `Are you sure you want to add this tenant?\n\n` +
        `Tenant Information:\n` +
        `• Name: ${tenantName}\n` +
        `• Email: ${email}\n` +
        `• Phone: ${phone}\n` +
        `• Emergency Contact: ${emergencyContactName}\n` +
        `• Emergency Phone: ${emergencyContactPhone}\n` +
        `• Occupants: ${occupantCount}\n\n` +
        `This action will create a new tenant account and send a welcome email.`;
    
    // Show confirmation dialog
    if (!confirm(confirmationMessage)) {
        return; // User cancelled
    }
    
    // Proceed with tenant creation
    proceedWithTenantCreation(formData);
}

function proceedWithTenantCreation(formData) {
    // Disable form and buttons
    const submitBtn = document.querySelector('#addTenantModal button[onclick="saveNewTenant()"]');
    const cancelBtn = document.querySelector('#addTenantModal .btn-secondary');
    submitBtn.disabled = true;
    cancelBtn.disabled = true;
    
    // Set a timeout to prevent infinite loading
    const timeoutId = setTimeout(() => {
        console.error('Tenant creation timeout');
        showErrorMessage('Request timed out. Please try again.');
        submitBtn.disabled = false;
        cancelBtn.disabled = false;
    }, 30000); // 30 second timeout
    
    fetch('tenant_add.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        clearTimeout(timeoutId); // Clear the timeout
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('addTenantModal')).hide();
            // Use the tenant ID and name from the response
            const tenantId = data.tenant_id || 'new';
            const tenantName = data.tenant_name || 'Tenant';
            showTenantConfirmation(tenantId, tenantName);
        } else {
            showErrorMessage(data.error || 'Failed to add tenant. Please try again.');
        }
    })
    .catch(error => {
        clearTimeout(timeoutId); // Clear the timeout
        console.error('Error:', error);
        showErrorMessage('Network error occurred while adding tenant.');
    })
    .finally(() => {
        // Re-enable buttons
        submitBtn.disabled = false;
        cancelBtn.disabled = false;
    });
}

function extractTenantIdFromResponse(responseText) {
    // Try to extract tenant ID from the response
    const match = responseText.match(/tenant_id[=:](\d+)/i);
    return match ? match[1] : null;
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
    
    // Reset form
    document.getElementById('createLeaseForm').reset();
    
    const tenantSelectionRow = document.getElementById('tenantSelectionRow');
    const tenantDetailsRow = document.getElementById('tenantDetailsRow');
    
    console.log('Modal elements found:', {
        tenantSelectionRow: !!tenantSelectionRow,
        tenantDetailsRow: !!tenantDetailsRow,
        leaseTenantSelect: !!document.getElementById('leaseTenantSelect'),
        leaseUnitId: !!document.getElementById('leaseUnitId')
    });
    
    if (tenantId) {
        document.getElementById('leaseTenantId').value = tenantId;
        // Load tenant information only (no dropdown needed)
        loadTenantDetailsOnly(tenantId);
        // Hide tenant selection, show details only
        tenantSelectionRow.style.display = 'none';
        tenantDetailsRow.style.display = 'block';
    } else {
        document.getElementById('leaseTenantId').value = '';
        // Load tenant selection dropdown
        loadTenantsForLease();
        // Show tenant selection, hide details
        tenantSelectionRow.style.display = 'block';
        tenantDetailsRow.style.display = 'none';
    }
    
    // Load available units
    loadAvailableUnits();
    
    // Set default values
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('leaseStartDate').value = today;
    document.getElementById('leaseCusaAmount').value = '1000';
    
    // Set default duration to 1 year
    document.getElementById('leaseDuration').value = '1year';
    
    // Calculate initial end date
    toggleEndDate();
    
    // Add event listener to start date for auto-calculation
    document.getElementById('leaseStartDate').addEventListener('change', toggleEndDate);
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('createLeaseModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
}

function onTenantSelected() {
    const tenantSelect = document.getElementById('leaseTenantSelect');
    const tenantId = tenantSelect.value;
    const tenantSelectionRow = document.getElementById('tenantSelectionRow');
    const tenantDetailsRow = document.getElementById('tenantDetailsRow');
    
    if (tenantId) {
        document.getElementById('leaseTenantId').value = tenantId;
        // Load tenant details but keep both sections visible
        loadTenantDetailsOnly(tenantId);
        tenantDetailsRow.style.display = 'block';
    } else {
        document.getElementById('leaseTenantId').value = '';
        tenantDetailsRow.style.display = 'none';
    }
}

function loadTenantsForLease() {
    console.log('Loading tenants for lease...');
    
    // Use absolute path to ensure correct API access
    const apiUrl = window.location.origin + window.location.pathname.replace('admin/tenants_management.php', '') + 'api/get_all_tenants.php';
    console.log('Tenants API URL:', apiUrl);
    
    fetch(apiUrl, {
        method: 'GET',
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('Tenants API response status:', response.status);
            console.log('Tenants API response headers:', response.headers);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Tenants API data:', data);
            const tenantSelect = document.getElementById('leaseTenantSelect');
            console.log('Tenant select element found:', !!tenantSelect);
            
            if (tenantSelect) {
                tenantSelect.innerHTML = '<option value="">Select Tenant</option>';
                
                if (data.success && data.tenants) {
                    data.tenants.forEach(tenant => {
                        const option = document.createElement('option');
                        option.value = tenant.id;
                        option.textContent = `${tenant.name} (${tenant.email})`;
                        tenantSelect.appendChild(option);
                    });
                    console.log('Loaded', data.tenants.length, 'tenants into dropdown');
                } else {
                    console.error('Failed to load tenants:', data.error);
                    tenantSelect.innerHTML = '<option value="">No tenants available</option>';
                }
            } else {
                console.error('Tenant select element not found');
            }
        })
        .catch(error => {
            console.error('Error loading tenants:', error);
            const tenantSelect = document.getElementById('leaseTenantSelect');
            if (tenantSelect) {
                tenantSelect.innerHTML = '<option value="">Error loading tenants</option>';
            }
        });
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


function loadAvailableUnits() {
    console.log('Loading available units...');
    
    // Use absolute path to ensure correct API access
    const apiUrl = window.location.origin + window.location.pathname.replace('admin/tenants_management.php', '') + 'api/get_available_units.php';
    console.log('Units API URL:', apiUrl);
    
    fetch(apiUrl, {
        method: 'GET',
        credentials: 'same-origin'
    })
        .then(response => {
            console.log('Units API response status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('Units API data:', data);
            const unitSelect = document.getElementById('leaseUnitId');
            if (unitSelect) {
                unitSelect.innerHTML = '<option value="">Select Unit</option>';
                
                if (data.success && data.units) {
                    data.units.forEach(unit => {
                        const option = document.createElement('option');
                        option.value = unit.id;
                        option.textContent = `${unit.unit_code} - ₱${parseFloat(unit.monthly_rent).toLocaleString()}`;
                        unitSelect.appendChild(option);
                    });
                    console.log('Loaded', data.units.length, 'units');
                } else {
                    console.error('Failed to load units:', data.error);
                }
            } else {
                console.error('Unit select element not found');
            }
        })
        .catch(error => {
            console.error('Error loading units:', error);
        });
}

function toggleEndDate() {
    const duration = document.getElementById('leaseDuration').value;
    const endDateInput = document.getElementById('leaseEndDate');
    
    // Auto-calculate end date based on duration
    const startDate = document.getElementById('leaseStartDate').value;
    if (startDate) {
        const start = new Date(startDate);
        let end = new Date(start);
        
        switch (duration) {
            case '6months':
                end.setMonth(end.getMonth() + 6);
                break;
            case '1year':
                end.setFullYear(end.getFullYear() + 1);
                break;
        }
        
        endDateInput.value = end.toISOString().split('T')[0];
    }
}

function toggleParkingFields() {
    const includeParking = document.getElementById('leaseIncludeParking').checked;
    const parkingTypeContainer = document.getElementById('parkingTypeContainer');
    const parkingSpaceContainer = document.getElementById('parkingSpaceContainer');
    
    if (includeParking) {
        parkingTypeContainer.style.display = 'block';
        parkingSpaceContainer.style.display = 'none'; // Hide until type is selected
        document.getElementById('leaseParkingType').value = '';
        document.getElementById('leaseParkingSpace').innerHTML = '<option value="">Select Parking Space</option>';
    } else {
        parkingTypeContainer.style.display = 'none';
        parkingSpaceContainer.style.display = 'none';
        document.getElementById('leaseParkingType').value = '';
        document.getElementById('leaseParkingSpace').innerHTML = '<option value="">Select Parking Space</option>';
    }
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

function loadParkingSpaces() {
    const parkingType = document.getElementById('leaseParkingType').value;
    const parkingSpaceSelect = document.getElementById('leaseParkingSpace');
    
    console.log('Loading parking spaces for type:', parkingType);
    
    if (!parkingType) {
        parkingSpaceSelect.innerHTML = '<option value="">Select Parking Space</option>';
        return;
    }
    
    // Use absolute path to ensure correct API access
    const apiUrl = window.location.origin + window.location.pathname.replace('admin/tenants_management.php', '') + 'api/get_available_parking_slots.php?type=' + parkingType;
    console.log('Parking spaces API URL:', apiUrl);
    
    fetch(apiUrl, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
        .then(response => {
            console.log('Parking spaces API response status:', response.status);
            console.log('Parking spaces API response headers:', response.headers);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.text();
        })
        .then(text => {
            console.log('Parking spaces API raw response:', text);
            try {
                const data = JSON.parse(text);
                console.log('Parking spaces API parsed data:', data);
                
                parkingSpaceSelect.innerHTML = '<option value="">Select Parking Space</option>';
                
                if (data.success && data.slots) {
                    data.slots.forEach(slot => {
                        const option = document.createElement('option');
                        option.value = slot.id;
                        option.textContent = slot.code;
                        parkingSpaceSelect.appendChild(option);
                    });
                    console.log('Loaded', data.slots.length, 'parking spaces');
                    
                    // Show parking spaces container when spaces are loaded
                    const parkingSpaceContainer = document.getElementById('parkingSpaceContainer');
                    if (parkingSpaceContainer) {
                        parkingSpaceContainer.style.display = 'block';
                    }
                } else {
                    console.error('Failed to load parking spaces:', data.message || data.error);
                    parkingSpaceSelect.innerHTML = '<option value="">No parking spaces available</option>';
                    
                    // Show parking spaces container even if no spaces available
                    const parkingSpaceContainer = document.getElementById('parkingSpaceContainer');
                    if (parkingSpaceContainer) {
                        parkingSpaceContainer.style.display = 'block';
                    }
                }
            } catch (e) {
                console.error('Failed to parse parking spaces response:', e);
                parkingSpaceSelect.innerHTML = '<option value="">Error loading parking spaces</option>';
            }
        })
        .catch(error => {
            console.error('Error loading parking spaces:', error);
            parkingSpaceSelect.innerHTML = '<option value="">Error loading parking spaces</option>';
        });
}

function saveNewLease() {
    // Get form data for confirmation
    const form = document.getElementById('createLeaseForm');
    const formData = new FormData(form);
    
    // Get key information for confirmation
    const tenantName = document.getElementById('leaseTenantName').value || 'Selected Tenant';
    const unitCode = document.getElementById('leaseUnitId').options[document.getElementById('leaseUnitId').selectedIndex]?.text || 'Selected Unit';
    const rentAmount = document.getElementById('leaseRentAmount').value || '0';
    const startDate = document.getElementById('leaseStartDate').value || 'Not set';
    const endDate = document.getElementById('leaseEndDate').value || 'Not set';
    const includeParking = document.getElementById('leaseIncludeParking').checked;
    const parkingType = includeParking ? document.getElementById('leaseParkingType').options[document.getElementById('leaseParkingType').selectedIndex]?.text || 'Not selected' : 'None';
    
    // Create confirmation message
    const confirmationMessage = `Are you sure you want to create this lease?\n\n` +
        `Tenant: ${tenantName}\n` +
        `Unit: ${unitCode}\n` +
        `Rent: ₱${rentAmount}\n` +
        `Start Date: ${startDate}\n` +
        `End Date: ${endDate}\n` +
        `Parking: ${parkingType}\n\n` +
        `This action cannot be undone.`;
    
    // Show confirmation dialog
    if (!confirm(confirmationMessage)) {
        return; // User cancelled
    }
    
    // Proceed with lease creation
    proceedWithLeaseCreation(formData);
}

function proceedWithLeaseCreation(formData) {
    // Add default payment anniversary day (1st of the month)
    formData.append('payment_anniversary_day', '1');
    
    // Show loading overlay
    const loadingOverlay = document.getElementById('createLeaseLoadingOverlay');
    if (loadingOverlay) {
        loadingOverlay.classList.remove('d-none');
    }
    
    // Disable buttons
    const submitBtn = event.target;
    const cancelBtn = document.querySelector('#createLeaseModal .btn-secondary');
    submitBtn.disabled = true;
    cancelBtn.disabled = true;
    
    fetch('lease_create.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(data => {
        console.log('Lease creation response:', data);
        
        // Check if response contains success indicators
        if (data.includes('Lease created successfully') || data.includes('success')) {
            showLeaseConfirmation();
        } else {
            showLeaseModalError('Failed to create lease. Please try again.');
        }
    })
    .catch(error => {
        console.error('Error creating lease:', error);
        showLeaseModalError('Error creating lease. Please try again.');
    })
    .finally(() => {
        // Hide loading overlay
        if (loadingOverlay) {
            loadingOverlay.classList.add('d-none');
        }
        // Re-enable buttons
        submitBtn.disabled = false;
        cancelBtn.disabled = false;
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
                            <button type="button" class="btn btn-outline-primary" onclick="createAnotherLease()">
                                <i class="bi bi-plus-circle me-2"></i>Create Another Lease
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

function createAnotherLease() {
    closeLeaseConfirmation();
    // Reset form and show create lease modal again
    setTimeout(() => {
        openCreateLeaseModal(document.getElementById('leaseTenantId').value);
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

// Update unit rent when unit is selected
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('leaseUnitId').addEventListener('change', function() {
        const selectedOption = this.options[this.selectedIndex];
        if (selectedOption.value) {
            // Extract rent amount from option text (format: "Unit Code - ₱Amount")
            const rentText = selectedOption.textContent;
            const rentMatch = rentText.match(/₱([\d,]+)/);
            if (rentMatch) {
                const rentAmount = rentMatch[1].replace(/,/g, '');
                document.getElementById('leaseRentAmount').value = rentAmount;
                
                // Auto-calculate advance payment (1 month rent)
                document.getElementById('leaseAdvanceAmount').value = rentAmount;
                
                // Auto-calculate security deposit (2 months rent)
                document.getElementById('leaseDepositAmount').value = (rentAmount * 2).toString();
            }
        }
    });
    
    // Auto-calculate end date when start date changes
    document.getElementById('leaseStartDate').addEventListener('change', function() {
        toggleEndDate();
    });
    
    // Auto-calculate advance and deposit when rent amount changes manually
    document.getElementById('leaseRentAmount').addEventListener('input', function() {
        const rentAmount = parseFloat(this.value) || 0;
        document.getElementById('leaseAdvanceAmount').value = rentAmount;
        document.getElementById('leaseDepositAmount').value = (rentAmount * 2).toString();
    });
});
</script>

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
                                <i class="bi bi-tag text-gray-500 mr-1"></i>Alias
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="alias" name="alias" placeholder="Enter alias">
                        </div>
                    </div>

                    <!-- Address Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="address_city" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-geo-alt text-gray-500 mr-1"></i>Address (City)
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="address_city" name="address_city" placeholder="Enter city">
                        </div>
                        <div>
                            <label for="address_province" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-geo-alt text-gray-500 mr-1"></i>(Province)
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="address_province" name="address_province" placeholder="Enter province">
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
                                <i class="bi bi-calendar text-gray-500 mr-1"></i>Birthday
                            </label>
                            <input type="date" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="birthday" name="birthday">
                        </div>
                        <div>
                            <label for="birthplace" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-geo-alt text-gray-500 mr-1"></i>Birthplace
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="birthplace" name="birthplace" placeholder="Enter birthplace">
                        </div>
                    </div>

                    <!-- Employment Information -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="company_name" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building text-gray-500 mr-1"></i>Company (If employed)
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="company_name" name="company_name" placeholder="Enter company name">
                        </div>
                        <div>
                            <label for="position" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-briefcase text-gray-500 mr-1"></i>Position
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="position" name="position" placeholder="Enter position">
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
                                <i class="bi bi-person-heart text-gray-500 mr-1"></i>Spouse's Name
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_name" name="spouse_name" placeholder="Enter spouse name">
                        </div>
                        <div>
                            <label for="spouse_company" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building text-gray-500 mr-1"></i>Company (if employed)
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_company" name="spouse_company" placeholder="Enter spouse company">
                        </div>
                    </div>

                    <!-- Spouse Employment Details -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="spouse_position" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-briefcase text-gray-500 mr-1"></i>Position
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_position" name="spouse_position" placeholder="Enter spouse position">
                        </div>
                        <div>
                            <label for="spouse_phone" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-telephone text-gray-500 mr-1"></i>Tel. No/s
                            </label>
                            <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="spouse_phone" name="spouse_phone" placeholder="Enter spouse phone">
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
                                    <i class="bi bi-telephone text-gray-500 mr-1"></i>Tel. No/s
                                </label>
                                <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="business_phone" name="business_phone" placeholder="Enter business phone">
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
                                <i class="bi bi-file-earmark-text text-gray-500 mr-1"></i>ID (Upload)
                            </label>
                            <input type="file" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="id_document" name="id_document" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                        <div>
                            <label for="contract_document" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-file-earmark-check text-gray-500 mr-1"></i>Contract of Lease (Upload)
                            </label>
                            <input type="file" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="contract_document" name="contract_document" accept=".pdf,.jpg,.jpeg,.png">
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

<?php include __DIR__ . '/../app/views/footer.php'; ?>
