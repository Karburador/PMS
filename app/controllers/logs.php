<?php
/**
 * PMS - System Logs (Simplified)
 * Admin page for viewing system activity logs
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'System Logs';

// Get filter parameters
$action = $_GET['action'] ?? '';
$user_id = $_GET['user_id'] ?? '';
$search = $_GET['search'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 50;
$offset = ($page - 1) * $per_page;

// Build query with filters
$where_conditions = [];
$params = [];

if (!empty($action)) {
    $where_conditions[] = "sl.action = ?";
    $params[] = $action;
}

if (!empty($user_id)) {
    $where_conditions[] = "sl.user_id = ?";
    $params[] = $user_id;
}

if (!empty($search)) {
    $where_conditions[] = "sl.details LIKE ?";
    $params[] = "%$search%";
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count for pagination
try {
    $db = Database::getInstance();
    $count_sql = "SELECT COUNT(*) as total FROM system_logs sl $where_clause";
    $count_stmt = $db->prepare($count_sql);
    $count_stmt->execute($params);
    $total_logs = $count_stmt->fetch()['total'];
    $total_pages = ceil($total_logs / $per_page);
} catch (Exception $e) {
    $total_logs = 0;
    $total_pages = 0;
}

// Get logs with pagination
try {
    $db = Database::getInstance();
    $sql = "
        SELECT sl.*, u.name as user_name, u.email as user_email
        FROM system_logs sl
        LEFT JOIN users u ON sl.user_id = u.id
        $where_clause
        ORDER BY sl.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $params[] = $per_page;
    $params[] = $offset;
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();
} catch (Exception $e) {
    $error = 'Failed to load system logs: ' . $e->getMessage();
    $logs = [];
}

// Get available actions and users for filters
try {
    $db = Database::getInstance();
    $actions_stmt = $db->prepare("SELECT DISTINCT action FROM system_logs ORDER BY action");
    $actions_stmt->execute();
    $available_actions = $actions_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $users_stmt = $db->prepare("SELECT DISTINCT u.id, u.name FROM system_logs sl JOIN users u ON sl.user_id = u.id ORDER BY u.name");
    $users_stmt->execute();
    $available_users = $users_stmt->fetchAll();
} catch (Exception $e) {
    $available_actions = [];
    $available_users = [];
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-journal-text mr-2 text-blue-600"></i>
                        System Logs
                    </h1>
                    <p class="text-sm text-gray-600">Monitor system activity and track user actions</p>
                </div>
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

        <!-- Simple Stats -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-lg shadow-sm border p-4">
                <div class="text-center">
                    <div class="text-3xl font-bold text-gray-900"><?php echo number_format($total_logs); ?></div>
                    <div class="text-sm text-gray-600">Total System Logs</div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-lg shadow-sm border p-4">
                <form method="GET" class="flex flex-wrap gap-3">
                    <div class="flex-1 min-w-48">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Search in details..." 
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <select name="action" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">All Actions</option>
                        <?php foreach ($available_actions as $act): ?>
                            <option value="<?php echo $act; ?>" <?php echo $action === $act ? 'selected' : ''; ?>>
                                <?php echo ucfirst($act); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="user_id" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">All Users</option>
                        <?php foreach ($available_users as $user): ?>
                            <option value="<?php echo $user['id']; ?>" <?php echo $user_id == $user['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition-colors">
                        <i class="bi bi-search mr-1"></i>Filter
                    </button>
                    <a href="logs.php" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-medium rounded-lg transition-colors">
                        <i class="bi bi-x-circle mr-1"></i>Clear
                    </a>
                </form>
            </div>
        </div>
            
        <!-- System Activity Logs Table -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-lg shadow-sm border overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-900">
                        System Activity Logs
                    </h3>
                    <span class="text-sm text-gray-500">
                        Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $per_page, $total_logs); ?> of <?php echo $total_logs; ?>
                    </span>
                </div>
                
                <?php if (empty($logs)): ?>
                    <div class="text-center py-8">
                        <i class="bi bi-journal-text text-4xl text-gray-400 mb-3"></i>
                        <h5 class="text-lg font-medium text-gray-900 mb-2">No Logs Found</h5>
                        <p class="text-gray-500">No system activity logs match your current filters.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date/Time</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">User</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Action</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Entity</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Details</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">IP Address</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($logs as $log): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 text-sm text-gray-900">
                                            <?php echo date('M j, Y H:i', strtotime($log['created_at'])); ?>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php if ($log['user_name']): ?>
                                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($log['user_name']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($log['user_email']); ?></div>
                                            <?php else: ?>
                                                <div class="text-sm text-gray-500">System</div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php 
                                            $actionColors = [
                                                'create' => 'bg-green-100 text-green-800',
                                                'update' => 'bg-blue-100 text-blue-800',
                                                'delete' => 'bg-red-100 text-red-800',
                                                'login' => 'bg-purple-100 text-purple-800',
                                                'logout' => 'bg-gray-100 text-gray-800',
                                                'error' => 'bg-red-100 text-red-800'
                                            ];
                                            $color = $actionColors[$log['action']] ?? 'bg-gray-100 text-gray-800';
                                            ?>
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?php echo $color; ?>">
                                                <?php echo ucfirst($log['action']); ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2">
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($log['entity']); ?></div>
                                            <?php if ($log['entity_id']): ?>
                                                <div class="text-xs text-gray-500">ID: <?php echo $log['entity_id']; ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2">
                                            <div class="text-sm text-gray-900 max-w-xs truncate" title="<?php echo htmlspecialchars($log['details']); ?>">
                                                <?php echo htmlspecialchars(substr($log['details'], 0, 100)); ?>
                                                <?php if (strlen($log['details']) > 100): ?>...<?php endif; ?>
                                            </div>
                                            <button class="mt-1 text-xs text-blue-600 hover:text-blue-800" onclick="viewLogDetails(<?php echo htmlspecialchars(json_encode($log)); ?>)">
                                                View Full Details
                                            </button>
                                        </td>
                                        <td class="px-3 py-2 text-sm text-gray-500">
                                            <?php echo htmlspecialchars($log['ip_address'] ?? 'N/A'); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Simple Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="px-4 py-3 border-t border-gray-200 flex items-center justify-between">
                            <div class="text-sm text-gray-700">
                                Page <?php echo $page; ?> of <?php echo $total_pages; ?>
                            </div>
                            <div class="flex space-x-2">
                                <?php if ($page > 1): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" 
                                       class="px-3 py-1 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 rounded transition-colors">
                                        Previous
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" 
                                       class="px-3 py-1 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 rounded transition-colors">
                                        Next
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<!-- Simple Log Details Modal -->
<div class="modal fade" id="logDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Log Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="logDetailsContent">
                <!-- Content will be populated by JavaScript -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Simple log details modal
function viewLogDetails(log) {
    const content = `
        <div class="row">
            <div class="col-md-6">
                <h6>Basic Information</h6>
                <table class="table table-sm">
                    <tr><td><strong>ID:</strong></td><td>${log.id}</td></tr>
                    <tr><td><strong>Action:</strong></td><td>${log.action}</td></tr>
                    <tr><td><strong>Entity:</strong></td><td>${log.entity}</td></tr>
                    <tr><td><strong>Entity ID:</strong></td><td>${log.entity_id || 'N/A'}</td></tr>
                    <tr><td><strong>User:</strong></td><td>${log.user_name || 'System'}</td></tr>
                    <tr><td><strong>IP Address:</strong></td><td>${log.ip_address || 'N/A'}</td></tr>
                    <tr><td><strong>Date:</strong></td><td>${new Date(log.created_at).toLocaleString()}</td></tr>
                </table>
            </div>
            <div class="col-md-6">
                <h6>Full Details</h6>
                <div class="bg-light p-3 rounded">
                    <pre style="white-space: pre-wrap; word-wrap: break-word; margin: 0; max-height: 300px; overflow-y: auto;">${log.details}</pre>
                </div>
            </div>
        </div>
    `;
    
    document.getElementById('logDetailsContent').innerHTML = content;
    new bootstrap.Modal(document.getElementById('logDetailsModal')).show();
}

// Auto-submit form when filters change
document.addEventListener('DOMContentLoaded', function() {
    const filterSelects = document.querySelectorAll('select[name="action"], select[name="user_id"]');
    filterSelects.forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>