<?php
/**
 * eLease - Tenants Management
 * Admin page for managing tenant information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenants Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'delete':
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
                        header('Location: tenants.php');
                        exit;
                    }

                    // Block delete when there is an active lease
                    if ((int)$tenantRow['active_lease_count'] > 0) {
                        setFlashMessage('error', 'Cannot delete tenant with active leases. Please end the lease first.');
                        header('Location: tenants.php');
                        exit;
                    }

                    // Block delete when tenant is still assigned to a unit (safety, even if no active lease)
                    if (!empty($tenantRow['unit_id'])) {
                        setFlashMessage('error', 'Cannot delete tenant who is still assigned to a unit. Please unassign/end lease first.');
                        header('Location: tenants.php');
                        exit;
                    }

                    // Delete the linked user account; ON DELETE CASCADE will remove the tenant row
                    $db->getConnection()->beginTransaction();
                    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                    $stmt->execute([(int)$tenantRow['user_id']]);
                    $db->getConnection()->commit();

                    logAction($_SESSION['user_id'], 'delete', 'tenants', $id, 'Tenant and linked user deleted');
                    setFlashMessage('success', 'Tenant deleted successfully.');
                    
                    header('Location: tenants.php');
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
                header('Location: ' . ($_POST['redirect_to'] ?? 'tenants.php'));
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
                header('Location: ' . ($_POST['redirect_to'] ?? 'tenants.php'));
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

include __DIR__ . '/../views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-people mr-2 text-primary-600"></i>
                    Tenants Management
                </h1>
                <p class="mt-1 text-xs text-gray-600">Manage tenant information, leases, and occupancy status. To create a lease, select a tenant from the list below.</p>
            </div>
            <div class="mt-2 sm:mt-0">
                <a href="tenant_create.php" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-lg text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-plus-circle mr-1"></i>
                    Add New Tenant
                </a>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-4 py-2">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Statistics Cards -->
    <div class="px-4 pb-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            <!-- Total Tenants -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Tenants</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $totalTenants; ?></p>
                        <p class="text-xs text-gray-500 mt-1">All registered tenants</p>
                    </div>
                    <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-people text-blue-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Active Tenants -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Active Tenants</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $activeTenants; ?></p>
                        <p class="text-xs text-gray-500 mt-1">With active leases</p>
                    </div>
                    <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-house-check text-green-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Total Leases -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Leases</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $totalLeases; ?></p>
                        <p class="text-xs text-gray-500 mt-1">All lease agreements</p>
                    </div>
                    <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-file-earmark-text text-yellow-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Household Members -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Household Members</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $totalCompanions; ?></p>
                        <p class="text-xs text-gray-500 mt-1">Additional occupants</p>
                    </div>
                    <div class="w-10 h-10 bg-indigo-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-people-fill text-indigo-600 text-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Instructions Card -->
        <div class="bg-blue-50 border border-blue-200 rounded-xl mb-4">
            <div class="p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-info-circle text-blue-500 text-lg"></i>
                    </div>
                    <div class="ml-3">
                        <h3 class="text-base font-medium text-blue-900">How to Create a Lease</h3>
                        <p class="mt-1 text-xs text-blue-700">
                            To create a new lease agreement, click the three-dots menu (⋮) on any tenant card below and select "Create Lease". 
                            This will take you to the lease creation form for that specific tenant.
                        </p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Search and Filter Section -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-4">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-search mr-2 text-primary-600"></i>
                    Search & Filter
                </h3>
            </div>
            <div class="p-4">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Search Tenants</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                <i class="bi bi-search text-gray-400 text-sm"></i>
                            </div>
                            <input type="text" name="search" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-blue-500 focus:border-primary-500 text-sm" 
                                   placeholder="Search by name, email, or phone..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                        <select name="status" class="block w-full px-3 py-1.5 border border-gray-300 rounded-lg focus:outline-none focus:ring-blue-500 focus:border-primary-500 text-sm">
                            <option value="">All Status</option>
                            <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active Tenants</option>
                            <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive Tenants</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Actions</label>
                        <button type="submit" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                            <i class="bi bi-search mr-1"></i>
                            Search
                        </button>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Reset</label>
                        <a href="tenants.php" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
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
        <div class="px-4">
            <?php if (empty($tenants)): ?>
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="text-center py-8">
                        <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                            <i class="bi bi-people text-3xl text-gray-400"></i>
                        </div>
                        <h3 class="text-base font-medium text-gray-900 mb-2">
                            <?php echo !empty($search) || !empty($status_filter) ? 'No tenants found matching your criteria.' : 'No Tenants Found'; ?>
                        </h3>
                        <?php if (empty($search) && empty($status_filter)): ?>
                            <p class="text-sm text-gray-500 mb-4">Start building your tenant database by adding your first tenant.</p>
                            <a href="tenant_create.php" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-lg text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                <i class="bi bi-plus-circle mr-1"></i>
                                Add First Tenant
                            </a>
                        <?php else: ?>
                            <p class="text-sm text-gray-500 mb-4">Try adjusting your search criteria or filters.</p>
                            <a href="tenants.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                <i class="bi bi-arrow-clockwise mr-1"></i>
                                Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" id="tenantsGrid">
                    <?php foreach ($tenants as $tenant): ?>
                        <div class="tenant-card bg-white rounded-xl shadow-sm border border-gray-200 hover:shadow-md transition-shadow duration-200">
                            
                            <!-- Card Header -->
                            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <!-- Status Indicator -->
                                        <div class="w-2.5 h-2.5 rounded-full mr-2 <?php echo $tenant['active_leases'] > 0 ? 'bg-green-400' : 'bg-gray-400'; ?>"></div>
                                        <div>
                                            <h3 class="text-base font-semibold text-white">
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
                                                <li><a class="dropdown-item d-flex align-items-center" href="tenant_view.php?id=<?php echo $tenant['id']; ?>">
                                                    <i class="bi bi-eye me-2 text-gray-400"></i>View Details
                                                </a></li>
                                                <li><a class="dropdown-item d-flex align-items-center" href="tenant_create.php?edit=<?php echo $tenant['id']; ?>">
                                                    <i class="bi bi-pencil me-2 text-gray-400"></i>Edit Tenant
                                                </a></li>
                                                <li><a class="dropdown-item d-flex align-items-center" href="tenant_ledger_admin.php?tenant_id=<?php echo $tenant['id']; ?>">
                                                    <i class="bi bi-journal-text me-2 text-gray-400"></i>View Ledger
                                                </a></li>
                                                <?php if ($tenant['outstanding_amount'] > 0): ?>
                                                    <li><a class="dropdown-item d-flex align-items-center" href="payments.php?tenant_id=<?php echo $tenant['id']; ?>">
                                                        <i class="bi bi-credit-card me-2 text-gray-400"></i>Record Payment
                                                    </a></li>
                                                <?php endif; ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><a class="dropdown-item d-flex align-items-center" href="lease_create.php?tenant_id=<?php echo $tenant['id']; ?>">
                                                    <i class="bi bi-file-earmark-plus me-2 text-gray-400"></i>New Lease
                                                </a></li>
                                                <?php if ($tenant['expiring_soon_leases'] > 0): ?>
                                                    <li><a class="dropdown-item d-flex align-items-center" href="lease_create.php?tenant_id=<?php echo $tenant['id']; ?>&renew=true">
                                                        <i class="bi bi-arrow-clockwise me-2 text-gray-400"></i>Renew Lease
                                                    </a></li>
                                                <?php endif; ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <a class="dropdown-item d-flex align-items-center" href="#"
                                                       onclick="openUploadIdModal(<?php echo (int)$tenant['id']; ?>, <?php echo htmlspecialchars(json_encode($tenant['name']), ENT_QUOTES); ?>)">
                                                        <i class="bi bi-file-earmark-arrow-up me-2 text-gray-400"></i>Upload ID
                                                    </a>
                                                </li>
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
                            <div class="p-4">
                                <!-- Contact Information -->
                                <div class="mb-3">
                                    <?php if ($tenant['phone']): ?>
                                        <div class="flex items-center mb-1">
                                            <i class="bi bi-telephone text-primary-600 mr-1 text-sm"></i>
                                            <span class="text-sm text-gray-900"><?php echo htmlspecialchars($tenant['phone']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="flex items-center">
                                        <i class="bi bi-calendar text-gray-400 mr-1 text-sm"></i>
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
                            <div class="px-4 py-3 border-t border-gray-200 bg-gray-50 rounded-b-xl">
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
            <?php echo getCsrfTokenField(); ?>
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

<?php include __DIR__ . '/../views/footer.php'; ?>
