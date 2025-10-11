<?php
/**
 * eLease - Announcements Management
 * Admin page for managing system announcements
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Announcements Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $title = trim($_POST['title'] ?? '');
                $body = trim($_POST['body'] ?? '');
                $priority = $_POST['priority'] ?? 'normal';
                $target_audience = $_POST['target_audience'] ?? 'all';

                // CSRF validation (avoid silent failures)
                $postedToken = $_POST[CSRF_TOKEN_NAME] ?? '';
                if (function_exists('validateCsrfToken') && !validateCsrfToken($postedToken)) {
                    setFlashMessage('error', 'Security token expired. Please reload the page and try again.');
                    break;
                }
                
                if (empty($title) || empty($body)) {
                    setFlashMessage('error', 'Title and body are required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("INSERT INTO announcements (title, body, priority, target_audience, created_by) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$title, $body, $priority, $target_audience, $_SESSION['user_id']]);
                        
                        $announcementId = $db->getConnection()->lastInsertId();
                        logAction($_SESSION['user_id'], 'create', 'announcements', $announcementId, "Created announcement: $title");

                        // Broadcast notification to target audience (in-app + email), but never block creation
                        $msg = 'Announcement created successfully.';
                        try {
                            $sent = notifyAudience($target_audience, $title, $body, true);
                            $msg .= ' Notified: ' . (int)($sent['notified'] ?? 0) . ', Emailed: ' . (int)($sent['emailed'] ?? 0) . '.';
                        } catch (Throwable $te) {
                            error_log('notifyAudience failed: ' . $te->getMessage());
                            $msg .= ' Notification broadcast queued/skipped.';
                        }
                        setFlashMessage('success', $msg);

                        header('Location: announcements.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to create announcement: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'edit':
                $id = $_POST['id'] ?? 0;
                $title = trim($_POST['title'] ?? '');
                $body = trim($_POST['body'] ?? '');
                $priority = $_POST['priority'] ?? 'normal';
                $target_audience = $_POST['target_audience'] ?? 'all';
                
                if (empty($title) || empty($body)) {
                    setFlashMessage('error', 'Title and body are required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("UPDATE announcements SET title = ?, body = ?, priority = ?, target_audience = ?, updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$title, $body, $priority, $target_audience, $id]);
                        
                        logAction($_SESSION['user_id'], 'update', 'announcements', $id, "Updated announcement: $title");
                        
                        setFlashMessage('success', 'Announcement updated successfully.');
                        header('Location: announcements.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update announcement: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'delete':
                $id = $_POST['id'] ?? 0;
                try {
                    $db = Database::getInstance();
                    $stmt = $db->prepare("DELETE FROM announcements WHERE id = ?");
                    $stmt->execute([$id]);
                    
                    logAction($_SESSION['user_id'], 'delete', 'announcements', $id, 'Announcement deleted');
                    setFlashMessage('success', 'Announcement deleted successfully.');
                    
                    header('Location: announcements.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Failed to delete announcement: ' . $e->getMessage());
                }
                break;
        }
    }
}

// Get announcements
try {
    $db = Database::getInstance();
    $sql = "
        SELECT a.*, u.name as created_by_name
        FROM announcements a
        LEFT JOIN users u ON a.created_by = u.id
        ORDER BY a.created_at DESC
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $announcements = $stmt->fetchAll();
} catch (Exception $e) {
    $error = 'Failed to load announcements: ' . $e->getMessage();
    $announcements = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-megaphone mr-2 text-primary-600"></i>
                        Announcements Management
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Create and manage system-wide announcements for users</p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <button type="button" class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" data-bs-toggle="modal" data-bs-target="#addAnnouncementModal">
                        <i class="bi bi-plus-circle mr-1"></i>New Announcement
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
            
        <!-- Announcements List -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">
                                <i class="bi bi-megaphone text-primary-600 mr-2"></i>System Announcements
                            </h3>
                        </div>
                    </div>
                </div>
                
                <div class="p-4">
                    <?php if (empty($announcements)): ?>
                        <div class="text-center py-6">
                            <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                <i class="bi bi-megaphone text-lg text-gray-400"></i>
                            </div>
                            <h5 class="text-sm font-medium text-gray-900 mb-1">No Announcements</h5>
                            <p class="text-gray-500 mb-4 text-xs">Start by creating your first announcement to communicate with users.</p>
                            <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" data-bs-toggle="modal" data-bs-target="#addAnnouncementModal">
                                <i class="bi bi-plus-circle mr-1"></i>Create First Announcement
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            <?php foreach ($announcements as $announcement): ?>
                                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                                    <!-- Header with priority and date -->
                                    <div class="flex justify-between items-start mb-3">
                                        <div class="flex items-center">
                                            <?php 
                                            $priorityClass = '';
                                            $priorityIcon = '';
                                            switch ($announcement['priority']) {
                                                case 'high':
                                                    $priorityClass = 'bg-red-100 text-red-800';
                                                    $priorityIcon = 'bi-exclamation-triangle';
                                                    break;
                                                case 'normal':
                                                    $priorityClass = 'bg-primary-100 text-primary-800';
                                                    $priorityIcon = 'bi-info-circle';
                                                    break;
                                                case 'low':
                                                    $priorityClass = 'bg-gray-100 text-gray-800';
                                                    $priorityIcon = 'bi-check-circle';
                                                    break;
                                            }
                                            ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $priorityClass; ?>">
                                                <i class="bi <?php echo $priorityIcon; ?> mr-1"></i>
                                                <?php echo ucfirst($announcement['priority']); ?>
                                            </span>
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            <?php echo formatDate($announcement['created_at']); ?>
                                        </div>
                                    </div>
                                    
                                    <!-- Title and content -->
                                    <div class="mb-3">
                                        <h3 class="text-base font-semibold text-gray-900 mb-1"><?php echo htmlspecialchars($announcement['title']); ?></h3>
                                        <p class="text-xs text-gray-600 line-clamp-3"><?php echo htmlspecialchars(substr($announcement['body'], 0, 150)); ?>...</p>
                                    </div>
                                    
                                    <!-- Target audience -->
                                    <div class="mb-3">
                                        <div class="flex items-center text-xs text-gray-500">
                                            <i class="bi bi-people mr-1 text-sm"></i>
                                            <?php echo ucfirst(str_replace('_', ' ', $announcement['target_audience'])); ?>
                                        </div>
                                    </div>
                                    
                                    <!-- Actions -->
                                    <div class="flex gap-1 pt-3 border-t border-gray-200">
                                        <button type="button" class="flex-1 inline-flex items-center justify-center px-2 py-1.5 border border-blue-300 rounded-lg text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" 
                                                onclick="editAnnouncement(<?php echo htmlspecialchars(json_encode($announcement)); ?>)">
                                            <i class="bi bi-pencil mr-1"></i>Edit
                                        </button>
                                        <button type="button" class="flex-1 inline-flex items-center justify-center px-2 py-1.5 border border-red-300 rounded-lg text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors" 
                                                onclick="deleteAnnouncement(<?php echo $announcement['id']; ?>, '<?php echo htmlspecialchars($announcement['title']); ?>')">
                                            <i class="bi bi-trash mr-1"></i>Delete
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Add Announcement Modal -->
<div class="modal fade" id="addAnnouncementModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl border-0 shadow-xl">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="modal-header bg-gradient-to-r from-primary-600 to-primary-800 text-white rounded-t-xl">
                    <h5 class="modal-title text-base font-semibold">Create New Announcement</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-4">
                        <label for="title" class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="bi bi-type mr-1"></i>Title *
                        </label>
                        <input type="text" class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="title" name="title" required placeholder="Enter announcement title...">
                    </div>
                    <div class="mb-4">
                        <label for="body" class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="bi bi-chat-text mr-1"></i>Message *
                        </label>
                        <textarea class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="body" name="body" rows="4" required placeholder="Enter your announcement message..."></textarea>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="priority" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-flag mr-1"></i>Priority
                            </label>
                            <select class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="priority" name="priority">
                                <option value="low">Low</option>
                                <option value="normal" selected>Normal</option>
                                <option value="high">High</option>
                            </select>
                        </div>
                        <div>
                            <label for="target_audience" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-people mr-1"></i>Target Audience
                            </label>
                            <select class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="target_audience" name="target_audience">
                                <option value="all">All Users</option>
                                <option value="tenants">Tenants Only</option>
                                <option value="admin">Admin Only</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-4 py-3 rounded-b-xl">
                    <div class="flex justify-end space-x-2">
                        <button type="button" class="px-3 py-1.5 border border-gray-300 rounded-lg shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200">Create Announcement</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Announcement Modal -->
<div class="modal fade" id="editAnnouncementModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl border-0 shadow-xl">
            <form method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-800 text-white rounded-t-xl">
                    <h5 class="modal-title text-xl font-semibold">Edit Announcement</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-8">
                    <div class="mb-6">
                        <label for="edit_title" class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-type mr-1"></i>Title *
                        </label>
                        <input type="text" class="w-full px-4 py-3 border border-gray-300 rounded-xl shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="edit_title" name="title" required placeholder="Enter announcement title...">
                    </div>
                    <div class="mb-6">
                        <label for="edit_body" class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-chat-text mr-1"></i>Message *
                        </label>
                        <textarea class="w-full px-4 py-3 border border-gray-300 rounded-xl shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="edit_body" name="body" rows="5" required placeholder="Enter your announcement message..."></textarea>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="edit_priority" class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="bi bi-flag mr-1"></i>Priority
                            </label>
                            <select class="w-full px-4 py-3 border border-gray-300 rounded-xl shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="edit_priority" name="priority">
                                <option value="low">Low</option>
                                <option value="normal">Normal</option>
                                <option value="high">High</option>
                            </select>
                        </div>
                        <div>
                            <label for="edit_target_audience" class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="bi bi-people mr-1"></i>Target Audience
                            </label>
                            <select class="w-full px-4 py-3 border border-gray-300 rounded-xl shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="edit_target_audience" name="target_audience">
                                <option value="all">All Users</option>
                                <option value="tenants">Tenants Only</option>
                                <option value="admin">Admin Only</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-8 py-4 rounded-b-xl">
                    <div class="flex justify-end space-x-3">
                        <button type="button" class="px-6 py-3 border border-gray-300 rounded-lg shadow-sm text-base font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="px-6 py-3 border border-transparent rounded-lg shadow-sm text-base font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200">Update Announcement</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editAnnouncement(announcement) {
    document.getElementById('edit_id').value = announcement.id;
    document.getElementById('edit_title').value = announcement.title;
    document.getElementById('edit_body').value = announcement.body;
    document.getElementById('edit_priority').value = announcement.priority;
    document.getElementById('edit_target_audience').value = announcement.target_audience;
    
    new bootstrap.Modal(document.getElementById('editAnnouncementModal')).show();
}

function deleteAnnouncement(id, title) {
    if (confirm(`Are you sure you want to delete the announcement "${title}"?`)) {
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
</script>

<style>
.card-header {
    color: white;
}
</style>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
