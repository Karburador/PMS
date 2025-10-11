<?php
/**
 * eLease - Tenant Maintenance
 * Tenant page for submitting and viewing maintenance requests
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Maintenance Requests';

// Define statistics query outside try-catch for reuse
$statsQuery = "
    SELECT 
        COUNT(*) as total_requests,
        COUNT(CASE WHEN mr.status = 'open' THEN 1 END) as open_requests,
        COUNT(CASE WHEN mr.status = 'in_progress' THEN 1 END) as in_progress_requests,
        COUNT(CASE WHEN mr.status = 'resolved' THEN 1 END) as resolved_requests,
        COUNT(CASE WHEN mr.status = 'closed' THEN 1 END) as closed_requests,
        COUNT(CASE WHEN mr.priority = 'high' THEN 1 END) as high_priority_requests,
        COUNT(CASE WHEN mr.priority = 'normal' THEN 1 END) as normal_priority_requests,
        COUNT(CASE WHEN mr.priority = 'low' THEN 1 END) as low_priority_requests,
        COUNT(CASE WHEN mr.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as requests_this_week,
        COUNT(CASE WHEN mr.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as requests_this_month
    FROM maintenance_requests mr
    JOIN tenants t ON mr.tenant_id = t.id
    WHERE t.user_id = ?
";

// Get tenant information
try {
    $userId = $_SESSION['user_id'];
    $db = Database::getInstance();
    
    // Debug: Check if database connection is working
    if (!$db) {
        throw new Exception('Database connection failed');
    }
    
    // Debug: Check if user_id is valid
    if (empty($userId)) {
        throw new Exception('User ID is empty or invalid');
    }

    // Get tenant details
    $tenant = $db->fetch("
        SELECT t.*, u.unit_code, u.id as unit_id, user.name as tenant_name, user.email, user.phone
        FROM tenants t
        LEFT JOIN units u ON t.unit_id = u.id
        JOIN users user ON t.user_id = user.id
        WHERE t.user_id = ?
    ", [$userId]);
    
    if (!$tenant) {
        error_log('Tenant not found for user_id: ' . $userId);
        setFlashMessage('error', 'Tenant information not found for user ID: ' . $userId);
        redirect('login.php');
    }
    
    // Fallback: derive unit assignment from active lease if tenant record lacks unit
    if (empty($tenant['unit_id']) || empty($tenant['unit_code'])) {
        $leaseUnit = $db->fetch("
            SELECT l.unit_id, u.unit_code, u.monthly_rent
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            WHERE l.tenant_id = ? AND l.status = 'active'
            ORDER BY l.created_at DESC
            LIMIT 1
        ", [$tenant['id']]);
        if ($leaseUnit) {
            $tenant['unit_id'] = $tenant['unit_id'] ?: $leaseUnit['unit_id'];
            $tenant['unit_code'] = $tenant['unit_code'] ?? $leaseUnit['unit_code'];
            $tenant['monthly_rent'] = $tenant['monthly_rent'] ?? $leaseUnit['monthly_rent'];
        }
    }
    
    // Debug: Check if maintenance_requests table exists
    $tableCheck = $db->query("SHOW TABLES LIKE 'maintenance_requests'");
    if (!$tableCheck || $tableCheck->rowCount() == 0) {
        throw new Exception('maintenance_requests table does not exist');
    }
    
    // Get maintenance statistics for this tenant
    $stmt = $db->prepare($statsQuery);
    $stmt->execute([$userId]);
    $stats = $stmt->fetch() ?: [
        'total_requests' => 0,
        'open_requests' => 0,
        'in_progress_requests' => 0,
        'resolved_requests' => 0,
        'closed_requests' => 0,
        'high_priority_requests' => 0,
        'normal_priority_requests' => 0,
        'low_priority_requests' => 0,
        'requests_this_week' => 0,
        'requests_this_month' => 0
    ];

} catch (Exception $e) {
    error_log('Error in tenant_maintenance.php: ' . $e->getMessage());
    error_log('Stack trace: ' . $e->getTraceAsString());
    setFlashMessage('error', 'Error loading maintenance data: ' . $e->getMessage());
    $stats = [
        'total_requests' => 0,
        'open_requests' => 0,
        'in_progress_requests' => 0,
        'resolved_requests' => 0,
        'closed_requests' => 0,
        'high_priority_requests' => 0,
        'normal_priority_requests' => 0,
        'low_priority_requests' => 0,
        'requests_this_week' => 0,
        'requests_this_month' => 0
    ];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_request') {
    try {
        $db = Database::getInstance();
        
        // CSRF validation if available
        if (function_exists('verifyCsrfToken')) {
            if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                throw new Exception('Invalid CSRF token.');
            }
        }
        
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $priority = trim($_POST['priority'] ?? 'normal');
        
        if (empty($title) || empty($description) || empty($category)) {
            throw new Exception('Title, description, and category are required.');
        }
        
        if (empty($tenant['id'])) {
            throw new Exception('Tenant information not found.');
        }
        
        $db->beginTransaction();
        
        $stmt = $db->prepare("
            INSERT INTO maintenance_requests (tenant_id, title, description, category, priority, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 'open', NOW(), NOW())
        ");
        $stmt->execute([$tenant['id'], $title, $description, $category, $priority]);
        
        $db->commit();
        
        setFlashMessage('success', 'Maintenance request submitted successfully.');
        redirect('tenant_maintenance.php');
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        setFlashMessage('error', 'Error submitting request: ' . $e->getMessage());
    }
}

// Get filter parameters
$status = $_GET['status'] ?? '';
$priority = $_GET['priority'] ?? '';
$category = $_GET['category'] ?? '';
$search = $_GET['search'] ?? '';

// Build query for maintenance requests
$whereConditions = ["mr.tenant_id = ?"];
$params = [$tenant['id']];

if (!empty($status)) {
    $whereConditions[] = "mr.status = ?";
    $params[] = $status;
}

if (!empty($priority)) {
    $whereConditions[] = "mr.priority = ?";
    $params[] = $priority;
}

if (!empty($category)) {
    $whereConditions[] = "mr.category = ?";
    $params[] = $category;
}

if (!empty($search)) {
    $whereConditions[] = "(mr.title LIKE ? OR mr.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = implode(' AND ', $whereConditions);

try {
    $maintenanceRequests = $db->fetchAll("
        SELECT mr.*, mr.created_at, mr.updated_at
        FROM maintenance_requests mr
        WHERE $whereClause
        ORDER BY mr.created_at DESC
    ", $params);
} catch (Exception $e) {
    error_log('Error fetching maintenance requests: ' . $e->getMessage());
    $maintenanceRequests = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="container mx-auto px-4 py-4">
<!-- Dashboard Header -->
<div class="mb-3">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-lg font-bold text-gray-900 flex items-center">
                <i class="bi bi-tools mr-2 text-blue-600 text-sm"></i>Maintenance Requests
            </h1>
            <p class="mt-1 text-xs text-gray-600 flex items-center">
                <i class="bi bi-house-door mr-1"></i>
                Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
            </p>
        </div>
        <div class="mt-2 sm:mt-0 flex space-x-1">
            <button type="button" class="inline-flex items-center px-2 py-1 border border-transparent text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-bs-toggle="modal" data-bs-target="#quickRequestModal">
                <i class="bi bi-plus-circle mr-1 text-xs"></i>New Request
            </button>
            <button type="button" onclick="refreshPage()" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-clockwise mr-1 text-xs"></i>Refresh
            </button>
        </div>
    </div>
</div>
            
<?php displayFlashMessage(); ?>

<!-- Statistics Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-2 mb-3">
    <!-- Total Requests -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600 uppercase">Total Requests</p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?php echo $stats['total_requests']; ?></p>
            </div>
            <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-list-check text-blue-600 text-sm"></i>
            </div>
        </div>
    </div>

    <!-- Open Requests -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600 uppercase">Open Requests</p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?php echo $stats['open_requests']; ?></p>
            </div>
            <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-clock text-yellow-600 text-sm"></i>
            </div>
        </div>
    </div>

    <!-- High Priority -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600 uppercase">High Priority</p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?php echo $stats['high_priority_requests']; ?></p>
            </div>
            <div class="w-8 h-8 bg-red-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-exclamation-triangle text-red-600 text-sm"></i>
            </div>
        </div>
    </div>

    <!-- This Week -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-xs font-medium text-gray-600 uppercase">This Week</p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?php echo $stats['requests_this_week']; ?></p>
            </div>
            <div class="w-8 h-8 bg-cyan-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-calendar-week text-cyan-600 text-sm"></i>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="mb-3">
    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
        <div class="px-3 py-2 border-b border-gray-200">
            <h6 class="text-xs font-semibold text-gray-900 flex items-center">
                <i class="bi bi-funnel mr-1 text-blue-600 text-xs"></i>Filter Requests
            </h6>
        </div>
        <div class="p-3">
            <form method="GET" class="space-y-2">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
                    <div>
                        <label for="status" class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                        <select class="w-full px-2 py-1.5 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 text-xs" id="status" name="status">
                            <option value="">All Status</option>
                            <option value="open" <?php echo $status === 'open' ? 'selected' : ''; ?>>Open</option>
                            <option value="in_progress" <?php echo $status === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="resolved" <?php echo $status === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                            <option value="closed" <?php echo $status === 'closed' ? 'selected' : ''; ?>>Closed</option>
                        </select>
                    </div>
                    <div>
                        <label for="priority" class="block text-xs font-medium text-gray-700 mb-1">Priority</label>
                        <select class="w-full px-2 py-1.5 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 text-xs" id="priority" name="priority">
                            <option value="">All Priority</option>
                            <option value="high" <?php echo $priority === 'high' ? 'selected' : ''; ?>>High</option>
                            <option value="normal" <?php echo $priority === 'normal' ? 'selected' : ''; ?>>Normal</option>
                            <option value="low" <?php echo $priority === 'low' ? 'selected' : ''; ?>>Low</option>
                        </select>
                    </div>
                    <div>
                        <label for="category" class="block text-xs font-medium text-gray-700 mb-1">Category</label>
                        <select class="w-full px-2 py-1.5 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 text-xs" id="category" name="category">
                            <option value="">All Categories</option>
                            <option value="Plumbing" <?php echo $category === 'Plumbing' ? 'selected' : ''; ?>>Plumbing</option>
                            <option value="Electrical" <?php echo $category === 'Electrical' ? 'selected' : ''; ?>>Electrical</option>
                            <option value="HVAC" <?php echo $category === 'HVAC' ? 'selected' : ''; ?>>HVAC</option>
                            <option value="Appliances" <?php echo $category === 'Appliances' ? 'selected' : ''; ?>>Appliances</option>
                            <option value="Structural" <?php echo $category === 'Structural' ? 'selected' : ''; ?>>Structural</option>
                            <option value="Security" <?php echo $category === 'Security' ? 'selected' : ''; ?>>Security</option>
                            <option value="Other" <?php echo $category === 'Other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    <div>
                        <label for="search" class="block text-xs font-medium text-gray-700 mb-1">Search</label>
                        <input type="text" class="w-full px-2 py-1.5 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 text-xs" id="search" name="search" placeholder="Search requests..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                <div class="flex flex-wrap gap-1">
                    <button type="submit" class="inline-flex items-center px-2 py-1 border border-transparent text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="bi bi-search mr-1 text-xs"></i>Filter
                    </button>
                    <a href="tenant_maintenance.php" class="inline-flex items-center px-2 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="bi bi-x-circle mr-1 text-xs"></i>Clear
                    </a>
                    <button type="button" class="inline-flex items-center px-2 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" onclick="exportToCSV()">
                        <i class="bi bi-download mr-1 text-xs"></i>Export
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
            
<!-- Maintenance Requests List -->
<div class="mb-3">
    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
        <div class="px-3 py-2 border-b border-gray-200 flex justify-between items-center">
            <h5 class="text-xs font-semibold text-gray-900">My Maintenance Requests (<?php echo count($maintenanceRequests); ?>)</h5>
            <div class="flex gap-1">
                <button class="inline-flex items-center px-1.5 py-0.5 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" onclick="exportToCSV()">
                    <i class="bi bi-download mr-1 text-xs"></i>Export
                </button>
            </div>
        </div>
        <div class="p-3">
            <?php if (empty($maintenanceRequests)): ?>
                <div class="text-center py-4">
                    <i class="bi bi-tools text-gray-400 text-2xl"></i>
                    <h5 class="mt-2 text-xs font-medium text-gray-900">No Maintenance Requests</h5>
                    <p class="text-xs text-gray-500">
                        <?php if (!empty($search) || !empty($status) || !empty($priority) || !empty($category)): ?>
                            No requests match your current filters. Try adjusting your search criteria.
                        <?php else: ?>
                            You haven't submitted any maintenance requests yet.
                        <?php endif; ?>
                    </p>
                    <?php if (empty($search) && empty($status) && empty($priority) && empty($category)): ?>
                        <button type="button" class="mt-3 inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-bs-toggle="modal" data-bs-target="#quickRequestModal">
                            <i class="bi bi-plus-circle mr-1 text-xs"></i>Submit Your First Request
                        </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                                <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Issue</th>
                                <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Category</th>
                                <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Priority</th>
                                <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
                                <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($maintenanceRequests as $request): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-2 py-1 whitespace-nowrap text-xs font-medium text-gray-900">#<?php echo $request['id']; ?></td>
                                    <td class="px-2 py-1">
                                        <div>
                                            <strong class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($request['title']); ?></strong>
                                            <p class="text-xs text-gray-500 mt-1"><?php echo htmlspecialchars(substr($request['description'], 0, 100)); ?>...</p>
                                        </div>
                                    </td>
                                    <td class="px-2 py-1 whitespace-nowrap">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800"><?php echo htmlspecialchars($request['category']); ?></span>
                                    </td>
                                    <td class="px-2 py-1 whitespace-nowrap"><?php echo getPriorityBadge($request['priority']); ?></td>
                                    <td class="px-2 py-1 whitespace-nowrap"><?php echo getStatusBadge($request['status']); ?></td>
                                    <td class="px-2 py-1 whitespace-nowrap text-xs text-gray-900"><?php echo formatDate($request['created_at']); ?></td>
                                    <td class="px-2 py-1 whitespace-nowrap">
                                        <button type="button" class="inline-flex items-center px-1.5 py-0.5 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" onclick="viewDetails(<?php echo htmlspecialchars(json_encode($request)); ?>)">
                                            <i class="bi bi-eye mr-1 text-xs"></i> View
                                        </button>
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

<!-- Quick Request Modal -->
<div class="modal fade" id="quickRequestModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title text-sm">
                    <i class="bi bi-tools me-1 text-xs"></i>Submit Maintenance Request
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-2">
                <form method="POST" id="quickRequestForm">
                    <input type="hidden" name="action" value="create_request">
                    <?php echo getCsrfTokenField(); ?>
                    
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <label for="quick_title" class="form-label text-xs">Issue Title *</label>
                            <input type="text" class="form-control form-control-sm" id="quick_title" name="title" 
                                   placeholder="e.g., Kitchen sink is leaking" required>
                        </div>
                        <div class="col-md-6 mb-2">
                            <label for="quick_category" class="form-label text-xs">Category *</label>
                            <select class="form-select form-select-sm" id="quick_category" name="category" required>
                                <option value="">Select Category</option>
                                <option value="Plumbing">Plumbing</option>
                                <option value="Electrical">Electrical</option>
                                <option value="HVAC">HVAC</option>
                                <option value="Appliances">Appliances</option>
                                <option value="Structural">Structural</option>
                                <option value="Security">Security</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <label for="quick_priority" class="form-label text-xs">Priority</label>
                            <select class="form-select form-select-sm" id="quick_priority" name="priority">
                                <option value="normal" selected>Normal</option>
                                <option value="high">High (Urgent)</option>
                                <option value="low">Low</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label text-xs">Unit</label>
                            <input type="text" class="form-control form-control-sm" 
                                   value="<?php echo htmlspecialchars($tenant['unit_code']); ?>" readonly>
                        </div>
                    </div>
                    
                    <div class="mb-2">
                        <label for="quick_description" class="form-label text-xs">Description *</label>
                        <textarea class="form-control form-control-sm" id="quick_description" name="description" rows="3" 
                                  placeholder="Describe the problem, location, and any details that can help..." required></textarea>
                    </div>
                    
                    <div class="mb-2">
                        <label for="quick_photo" class="form-label text-xs">Photo (Optional)</label>
                        <input type="file" class="form-control form-control-sm" id="quick_photo" name="photo" accept="image/*">
                        <div class="form-text text-xs">Upload a photo to help us understand the issue better</div>
                    </div>
                </form>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="submitQuickRequest()">
                    <i class="bi bi-send me-1 text-xs"></i>Submit Request
                </button>
            </div>
        </div>
    </div>
</div>

<!-- View Details Modal -->
<div class="modal fade" id="viewDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title text-sm">Maintenance Request Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-2" id="detailsContent">
                <!-- Content will be loaded here -->
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<style>
/* Enhanced dropdown menu fixes */
.dropdown-menu {
    display: none !important;
    position: absolute !important;
    z-index: 1000 !important;
    min-width: 10rem !important;
    padding: 0.5rem 0 !important;
    margin: 0 !important;
    font-size: 1rem !important;
    color: #212529 !important;
    text-align: left !important;
    list-style: none !important;
    background-color: #fff !important;
    background-clip: padding-box !important;
    border: 1px solid rgba(0,0,0,.15) !important;
    border-radius: 0.375rem !important;
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,.175) !important;
}

.dropdown-menu.show {
    display: block !important;
}

.dropdown-menu-end {
    right: 0 !important;
    left: auto !important;
}

.dropdown-item {
    display: block !important;
    width: 100% !important;
    padding: 0.25rem 1rem !important;
    clear: both !important;
    font-weight: 400 !important;
    color: #212529 !important;
    text-align: inherit !important;
    text-decoration: none !important;
    white-space: nowrap !important;
    background-color: transparent !important;
    border: 0 !important;
    cursor: pointer !important;
}

.dropdown-item:hover,
.dropdown-item:focus {
    color: #1e2125 !important;
    background-color: #e9ecef !important;
}

.dropdown-item.active,
.dropdown-item:active {
    color: #fff !important;
    text-decoration: none !important;
    background-color: #0d6efd !important;
}

/* Ensure dropdown buttons are clickable */
[data-bs-toggle="dropdown"] {
    cursor: pointer !important;
    pointer-events: auto !important;
}
</style>

<script>
// Refresh page function
function refreshPage() {
    location.reload();
}

// Submit quick request
function submitQuickRequest() {
    const form = document.getElementById('quickRequestForm');
    const title = document.getElementById('quick_title').value.trim();
    const category = document.getElementById('quick_category').value;
    const description = document.getElementById('quick_description').value.trim();
    
    if (!title || !category || !description) {
        alert('Please fill in all required fields.');
        return;
    }
    
    if (confirm('Are you sure you want to submit this maintenance request?')) {
        form.submit();
    }
}

// View details function
function viewDetails(request) {
    const content = `
        <div class="row">
            <div class="col-md-6">
                <h6>Request Information</h6>
                <p><strong>ID:</strong> #${request.id}</p>
                <p><strong>Title:</strong> ${request.title}</p>
                <p><strong>Description:</strong> ${request.description}</p>
                <p><strong>Category:</strong> ${request.category}</p>
                <p><strong>Priority:</strong> ${request.priority}</p>
                <p><strong>Status:</strong> ${request.status}</p>
                <p><strong>Created:</strong> ${new Date(request.created_at).toLocaleDateString()}</p>
                <p><strong>Updated:</strong> ${new Date(request.updated_at).toLocaleDateString()}</p>
            </div>
            <div class="col-md-6">
                <h6>Unit Information</h6>
                <p><strong>Unit:</strong> <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?></p>
                <p><strong>Tenant:</strong> <?php echo htmlspecialchars($tenant['tenant_name']); ?></p>
                <p><strong>Contact:</strong> <?php echo htmlspecialchars($tenant['email']); ?></p>
            </div>
        </div>
        ${request.admin_notes ? `<hr><h6>Admin Notes</h6><p class="alert alert-info">${request.admin_notes}</p>` : ''}
    `;
    
    document.getElementById('detailsContent').innerHTML = content;
    new bootstrap.Modal(document.getElementById('viewDetailsModal')).show();
}

// Export to CSV function
function exportToCSV() {
    const table = document.querySelector('.table');
    const rows = table.querySelectorAll('tr');
    let csv = [];
    
    for (let i = 0; i < rows.length; i++) {
        const row = [], cols = rows[i].querySelectorAll('td, th');
        for (let j = 0; j < cols.length - 1; j++) { // Exclude actions column
            let cellText = cols[j].innerText.replace(/"/g, '""');
            row.push('"' + cellText + '"');
        }
        csv.push(row.join(','));
    }
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    link.setAttribute('href', url);
    link.setAttribute('download', 'my_maintenance_requests_' + new Date().toISOString().split('T')[0] + '.csv');
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Auto-submit form on filter change
document.addEventListener('DOMContentLoaded', function() {
    const filterSelects = document.querySelectorAll('#status, #priority, #category');
    filterSelects.forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });
});

// Simple dropdown fix - just make it work!
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Simple dropdown fix starting...');
    
    // Simple function to toggle dropdown
    function toggleDropdown(button, menu) {
        const isVisible = menu.style.display === 'block';
        
        // Close all other dropdowns
        document.querySelectorAll('.dropdown-menu').forEach(m => {
            m.style.display = 'none';
        });
        
        // Toggle current dropdown
        menu.style.display = isVisible ? 'none' : 'block';
        console.log(`Dropdown ${isVisible ? 'closed' : 'opened'}`);
    }
    
    // Setup notification dropdown
    const notificationBtn = document.getElementById('notificationsDropdown');
    const notificationMenu = notificationBtn?.nextElementSibling;
    
    if (notificationBtn && notificationMenu) {
        console.log('✅ Setting up notification dropdown');
        notificationBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(notificationBtn, notificationMenu);
        });
    }
    
    // Setup user dropdown
    const userBtn = document.getElementById('userDropdown');
    const userMenu = userBtn?.nextElementSibling;
    
    if (userBtn && userMenu) {
        console.log('✅ Setting up user dropdown');
        userBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(userBtn, userMenu);
        });
    }
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.relative')) {
            document.querySelectorAll('.dropdown-menu').forEach(menu => {
                menu.style.display = 'none';
            });
        }
    });
    
    // Add simple CSS
    const style = document.createElement('style');
    style.textContent = `
        .dropdown-menu {
            display: none !important;
            position: absolute !important;
            z-index: 1000 !important;
            background: white !important;
            border: 1px solid #ddd !important;
            border-radius: 8px !important;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15) !important;
            min-width: 200px !important;
        }
        
        .dropdown-menu-end {
            right: 0 !important;
            left: auto !important;
        }
        
        [data-bs-toggle="dropdown"] {
            cursor: pointer !important;
        }
        
        .dropdown-menu a {
            display: block !important;
            padding: 8px 16px !important;
            color: #333 !important;
            text-decoration: none !important;
        }
        
        .dropdown-menu a:hover {
            background-color: #f5f5f5 !important;
        }
    `;
    document.head.appendChild(style);
    
    console.log('🎉 Simple dropdown fix complete!');
});
</script>

</div> <!-- Close container -->

<?php include __DIR__ . '/../app/views/footer.php'; ?>