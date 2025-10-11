<?php
/**
 * eLease - Maintenance Management (Optimized)
 * Simple and efficient maintenance request management
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Maintenance Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_status':
                $id = $_POST['id'] ?? 0;
                $status = $_POST['status'] ?? '';
                $admin_notes = trim($_POST['admin_notes'] ?? '');
                
                if (empty($status)) {
                    setFlashMessage('error', 'Status is required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("UPDATE maintenance_requests SET status = ?, admin_notes = ?, updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$status, $admin_notes, $id]);
                        
                        // Create notification for tenant
                        $stmt = $db->prepare("
                            SELECT t.user_id, mr.title
                            FROM maintenance_requests mr
                            JOIN tenants t ON mr.tenant_id = t.id
                            WHERE mr.id = ?
                        ");
                        $stmt->execute([$id]);
                        $request = $stmt->fetch();
                        
                        if ($request && function_exists('notifyUser')) {
                            notifyUser(
                                $request['user_id'],
                                "Maintenance Request Updated",
                                "Your maintenance request '{$request['title']}' status has been updated to: " . ucfirst($status),
                                true
                            );
                        }
                        
                        logAction($_SESSION['user_id'], 'update', 'maintenance_requests', $id, "Updated status to: $status");
                        setFlashMessage('success', 'Maintenance request updated successfully.');
                        
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update maintenance request: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'bulk_update_status':
                $ids = explode(',', $_POST['ids'] ?? '');
                $newStatus = trim($_POST['new_status'] ?? '');
                
                if (!empty($ids) && in_array($newStatus, ['open', 'in_progress', 'resolved', 'closed'])) {
                    try {
                        $db = Database::getInstance();
                        $placeholders = str_repeat('?,', count($ids) - 1) . '?';
                        $stmt = $db->prepare("
                            UPDATE maintenance_requests 
                            SET status = ?, updated_at = NOW() 
                            WHERE id IN ($placeholders)
                        ");
                        $params = array_merge([$newStatus], array_map('intval', $ids));
                        $stmt->execute($params);
                        
                        logAction($_SESSION['user_id'], 'bulk_update', 'maintenance_requests', implode(',', $ids), "Bulk updated to: $newStatus");
                        setFlashMessage('success', "Successfully updated " . count($ids) . " request(s) to $newStatus.");
                        
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update maintenance requests: ' . $e->getMessage());
                    }
                } else {
                    setFlashMessage('error', 'Invalid bulk update data.');
                }
                break;
        }
    }
    
    header('Location: maintenance.php');
    exit;
}

// Get maintenance requests and statistics
try {
    $db = Database::getInstance();
    
    // Get basic statistics - simplified approach
    $total = $db->fetch("SELECT COUNT(*) as count FROM maintenance_requests")['count'] ?? 0;
    $open = $db->fetch("SELECT COUNT(*) as count FROM maintenance_requests WHERE status = 'open'")['count'] ?? 0;
    $in_progress = $db->fetch("SELECT COUNT(*) as count FROM maintenance_requests WHERE status = 'in_progress'")['count'] ?? 0;
    $high_priority = $db->fetch("SELECT COUNT(*) as count FROM maintenance_requests WHERE priority = 'high'")['count'] ?? 0;
    $resolved = $db->fetch("SELECT COUNT(*) as count FROM maintenance_requests WHERE status = 'resolved'")['count'] ?? 0;
    
    $stats = [
        'total' => $total,
        'open' => $open,
        'in_progress' => $in_progress,
        'high_priority' => $high_priority,
        'resolved' => $resolved
    ];
    
    // Get filters
    $status = $_GET['status'] ?? '';
    $priority = $_GET['priority'] ?? '';
    $search = $_GET['search'] ?? '';
    
    // Build query
    $whereConditions = [];
    $params = [];
    
    if (!empty($status)) {
        $whereConditions[] = "mr.status = ?";
        $params[] = $status;
    }
    if (!empty($priority)) {
        $whereConditions[] = "mr.priority = ?";
        $params[] = $priority;
    }
    if (!empty($search)) {
        $whereConditions[] = "(mr.title LIKE ? OR mr.description LIKE ?)";
        $searchTerm = "%$search%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    $whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    // Get maintenance requests
    $sql = "
        SELECT mr.*, 
               u2.name as tenant_name,
               u.unit_code
        FROM maintenance_requests mr
        LEFT JOIN tenants t ON mr.tenant_id = t.id
        LEFT JOIN users u2 ON t.user_id = u2.id
        LEFT JOIN units u ON mr.unit_id = u.id
        $whereClause
        ORDER BY 
            CASE WHEN mr.priority = 'high' THEN 1 ELSE 2 END,
            CASE WHEN mr.status = 'open' THEN 1 ELSE 2 END,
            mr.created_at DESC
    ";
    
    $maintenanceRequests = $db->fetchAll($sql, $params);
    
} catch (Exception $e) {
    $error = 'Failed to load maintenance requests: ' . $e->getMessage();
    $maintenanceRequests = [];
    $stats = ['total' => 0, 'open' => 0, 'in_progress' => 0, 'high_priority' => 0, 'resolved' => 0];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-tools mr-2 text-blue-600"></i>
                        Maintenance Management
                    </h1>
                    <p class="text-sm text-gray-600">Manage and track maintenance requests</p>
                </div>
                <button type="button" class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition-colors" onclick="bulkUpdateStatus()">
                    <i class="bi bi-check2-all mr-2"></i>Bulk Update
                </button>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
            <?php if (isset($error)): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-3 mb-4">
                    <div class="flex">
                        <i class="bi bi-exclamation-triangle text-red-400 mr-2"></i>
                        <p class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Quick Stats -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                <div class="bg-white rounded-lg shadow-sm border p-3 text-center">
                    <div class="text-2xl font-bold text-gray-900"><?php echo $stats['total']; ?></div>
                    <div class="text-xs text-gray-600">Total</div>
                </div>
                <div class="bg-white rounded-lg shadow-sm border p-3 text-center">
                    <div class="text-2xl font-bold text-yellow-600"><?php echo $stats['open']; ?></div>
                    <div class="text-xs text-gray-600">Open</div>
                </div>
                <div class="bg-white rounded-lg shadow-sm border p-3 text-center">
                    <div class="text-2xl font-bold text-blue-600"><?php echo $stats['in_progress']; ?></div>
                    <div class="text-xs text-gray-600">In Progress</div>
                </div>
                <div class="bg-white rounded-lg shadow-sm border p-3 text-center">
                    <div class="text-2xl font-bold text-red-600"><?php echo $stats['high_priority']; ?></div>
                    <div class="text-xs text-gray-600">High Priority</div>
                </div>
                <div class="bg-white rounded-lg shadow-sm border p-3 text-center">
                    <div class="text-2xl font-bold text-green-600"><?php echo $stats['resolved']; ?></div>
                    <div class="text-xs text-gray-600">Resolved</div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-lg shadow-sm border p-4">
                <form method="GET" class="flex flex-wrap gap-3">
                    <div class="flex-1 min-w-48">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Search requests..." 
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <select name="status" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">All Status</option>
                        <option value="open" <?php echo $status === 'open' ? 'selected' : ''; ?>>Open</option>
                        <option value="in_progress" <?php echo $status === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                        <option value="resolved" <?php echo $status === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                        <option value="closed" <?php echo $status === 'closed' ? 'selected' : ''; ?>>Closed</option>
                    </select>
                    <select name="priority" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">All Priority</option>
                        <option value="high" <?php echo $priority === 'high' ? 'selected' : ''; ?>>High</option>
                        <option value="normal" <?php echo $priority === 'normal' ? 'selected' : ''; ?>>Normal</option>
                        <option value="low" <?php echo $priority === 'low' ? 'selected' : ''; ?>>Low</option>
                    </select>
                    <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition-colors">
                        <i class="bi bi-search mr-1"></i>Filter
                    </button>
                    <a href="maintenance.php" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-medium rounded-lg transition-colors">
                        <i class="bi bi-x-circle mr-1"></i>Clear
                    </a>
                </form>
            </div>
        </div>
            
        <!-- Maintenance Requests -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-lg shadow-sm border overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Maintenance Requests (<?php echo count($maintenanceRequests); ?>)
                    </h3>
                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll()" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                </div>
                
                <?php if (empty($maintenanceRequests)): ?>
                    <div class="text-center py-8">
                        <i class="bi bi-tools text-4xl text-gray-400 mb-3"></i>
                        <h5 class="text-lg font-medium text-gray-900 mb-2">No Maintenance Requests</h5>
                        <p class="text-gray-500">
                            <?php if (!empty($search) || !empty($status) || !empty($priority)): ?>
                                No requests match your current filters.
                            <?php else: ?>
                                No maintenance requests have been submitted yet.
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Select</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">ID</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Tenant/Unit</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Issue</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Priority</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($maintenanceRequests as $request): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2">
                                            <input type="checkbox" class="request-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500" value="<?php echo $request['id']; ?>">
                                        </td>
                                        <td class="px-3 py-2 text-sm font-medium text-gray-900">#<?php echo $request['id']; ?></td>
                                        <td class="px-3 py-2 text-sm text-gray-900">
                                            <div><?php echo htmlspecialchars($request['tenant_name'] ?? 'N/A'); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($request['unit_code'] ?? 'N/A'); ?></div>
                                        </td>
                                        <td class="px-3 py-2">
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($request['title']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars(substr($request['description'], 0, 80)); ?>...</div>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php 
                                            $priorityColors = [
                                                'high' => 'bg-red-100 text-red-800',
                                                'normal' => 'bg-yellow-100 text-yellow-800',
                                                'low' => 'bg-green-100 text-green-800'
                                            ];
                                            $color = $priorityColors[$request['priority']] ?? 'bg-gray-100 text-gray-800';
                                            ?>
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?php echo $color; ?>">
                                                <?php echo ucfirst($request['priority']); ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php 
                                            $statusColors = [
                                                'open' => 'bg-yellow-100 text-yellow-800',
                                                'in_progress' => 'bg-blue-100 text-blue-800',
                                                'resolved' => 'bg-green-100 text-green-800',
                                                'closed' => 'bg-gray-100 text-gray-800'
                                            ];
                                            $color = $statusColors[$request['status']] ?? 'bg-gray-100 text-gray-800';
                                            ?>
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?php echo $color; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $request['status'])); ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 text-xs text-gray-500"><?php echo date('M j, Y', strtotime($request['created_at'])); ?></td>
                                        <td class="px-3 py-2">
                                            <div class="flex gap-1">
                                                <button type="button" class="inline-flex items-center px-2 py-1 text-xs font-medium text-blue-700 bg-blue-100 border border-blue-300 rounded hover:bg-blue-200 transition-colors" 
                                                        onclick="updateStatus(<?php echo htmlspecialchars(json_encode($request)); ?>)">
                                                    <i class="bi bi-pencil mr-1"></i>Edit
                                                </button>
                                                <button type="button" class="inline-flex items-center px-2 py-1 text-xs font-medium text-gray-700 bg-gray-100 border border-gray-300 rounded hover:bg-gray-200 transition-colors" 
                                                        onclick="viewDetails(<?php echo htmlspecialchars(json_encode($request)); ?>)">
                                                    <i class="bi bi-eye mr-1"></i>View
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="updateStatusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="id" id="update_id">
                
                <div class="modal-header">
                    <h5 class="modal-title">Update Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="open">Open</option>
                            <option value="in_progress">In Progress</option>
                            <option value="resolved">Resolved</option>
                            <option value="closed">Closed</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="admin_notes" class="form-label">Notes</label>
                        <textarea class="form-control" id="admin_notes" name="admin_notes" rows="3" 
                                  placeholder="Add notes or updates..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Details Modal -->
<div class="modal fade" id="viewDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Request Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detailsContent">
                <!-- Content will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function updateStatus(request) {
    document.getElementById('update_id').value = request.id;
    document.getElementById('status').value = request.status;
    document.getElementById('admin_notes').value = request.admin_notes || '';
    
    new bootstrap.Modal(document.getElementById('updateStatusModal')).show();
}

function viewDetails(request) {
    const content = `
        <div class="row">
            <div class="col-md-6">
                <h6>Request Information</h6>
                <p><strong>ID:</strong> #${request.id}</p>
                <p><strong>Title:</strong> ${request.title}</p>
                <p><strong>Description:</strong> ${request.description}</p>
                <p><strong>Category:</strong> ${request.category || 'N/A'}</p>
                <p><strong>Priority:</strong> ${request.priority}</p>
                <p><strong>Status:</strong> ${request.status}</p>
                <p><strong>Created:</strong> ${new Date(request.created_at).toLocaleDateString()}</p>
            </div>
            <div class="col-md-6">
                <h6>Tenant & Unit</h6>
                <p><strong>Tenant:</strong> ${request.tenant_name || 'N/A'}</p>
                <p><strong>Unit:</strong> ${request.unit_code || 'N/A'}</p>
                <p><strong>Contact:</strong> ${request.contact_info || 'N/A'}</p>
            </div>
        </div>
        ${request.admin_notes ? `<hr><h6>Admin Notes</h6><p>${request.admin_notes}</p>` : ''}
    `;
    
    document.getElementById('detailsContent').innerHTML = content;
    new bootstrap.Modal(document.getElementById('viewDetailsModal')).show();
}

function bulkUpdateStatus() {
    const selected = document.querySelectorAll('.request-checkbox:checked');
    if (selected.length === 0) {
        alert('Please select at least one request to update.');
        return;
    }
    
    const newStatus = prompt('Enter new status (open, in_progress, resolved, closed):');
    if (!newStatus || !['open', 'in_progress', 'resolved', 'closed'].includes(newStatus)) {
        alert('Please enter a valid status.');
        return;
    }
    
    if (confirm(`Update ${selected.length} request(s) to "${newStatus}"?`)) {
        const ids = Array.from(selected).map(cb => cb.value);
        
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="bulk_update_status">
            <input type="hidden" name="ids" value="${ids.join(',')}">
            <input type="hidden" name="new_status" value="${newStatus}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function toggleSelectAll() {
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.request-checkbox');
    
    checkboxes.forEach(checkbox => {
        checkbox.checked = selectAll.checked;
    });
}

// Auto-submit form on filter change
document.addEventListener('DOMContentLoaded', function() {
    const filterSelects = document.querySelectorAll('select[name="status"], select[name="priority"]');
    filterSelects.forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>