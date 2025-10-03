<?php
/**
 * eLease - Notifications
 * Unified notifications page for Admin and Tenant
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require authentication
requireAuth();

$pageTitle = 'Notifications';

// Setup filters
$filter = $_GET['filter'] ?? 'all';
$filter = in_array($filter, ['all', 'unread', 'read']) ? $filter : 'all';

try {
    $userId = $_SESSION['user_id'];
    $db = Database::getInstance();

    // Counts for tabs
    $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ?");
    $stmt->execute([$userId]);
    $totalCount = (int)($stmt->fetch()['cnt'] ?? 0);

    $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    $unreadCountLocal = (int)($stmt->fetch()['cnt'] ?? 0);

    $readCount = max(0, $totalCount - $unreadCountLocal);

    // Build filter query
    $where = "WHERE user_id = ?";
    $params = [$userId];

    if ($filter === 'unread') {
        $where .= " AND is_read = 0";
    } elseif ($filter === 'read') {
        $where .= " AND is_read = 1";
    }

    // Fetch notifications (do NOT auto-mark as read)
    $notifications = $db->fetchAll("
        SELECT id, title, body, is_read, created_at
        FROM notifications
        $where
        ORDER BY created_at DESC
        LIMIT 100
    ", $params);

} catch (Exception $e) {
    error_log('Notifications error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading notifications.');
    $notifications = [];
    $totalCount = 0;
    $unreadCountLocal = 0;
    $readCount = 0;
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-bell mr-1 text-primary-600"></i>
                        Notifications
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">
                        <?php echo (int)$totalCount; ?> total • <?php echo (int)$unreadCountLocal; ?> unread
                    </p>
                </div>
                <div class="mt-2 lg:mt-0 flex flex-col sm:flex-row gap-2">
                    <?php if ($unreadCountLocal > 0): ?>
                        <button id="markAllBtn" type="button" class="inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded-lg shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" title="Mark all notifications as read">
                            <i class="bi bi-check-all mr-1"></i>Mark All as Read
                        </button>
                    <?php endif; ?>
                    <a href="<?php echo SITE_URL; ?>notifications.php" class="inline-flex items-center justify-center px-3 py-1.5 border border-primary-300 rounded-lg shadow-sm text-xs font-medium text-primary-700 bg-primary-50 hover:bg-primary-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" title="Refresh list">
                        <i class="bi bi-arrow-clockwise mr-1"></i>Refresh
                    </a>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 bg-white">
                    <div class="flex items-center mb-2 lg:mb-0">
                        <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-funnel text-primary-600 text-sm"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Filter Notifications</h3>
                            <p class="text-gray-600 text-xs">View notifications by status</p>
                        </div>
                    </div>
                </div>
                
                <div class="p-4">
                    <div class="flex flex-wrap gap-2">
                        <a href="<?php echo SITE_URL; ?>notifications.php?filter=all" 
                           class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors <?php echo $filter === 'all' ? 'bg-primary-100 text-primary-800 border border-primary-300' : 'bg-gray-100 text-gray-700 border border-gray-300 hover:bg-gray-200'; ?>">
                            <i class="bi bi-list mr-1"></i>All
                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-white text-gray-800"><?php echo (int)$totalCount; ?></span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>notifications.php?filter=unread" 
                           class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors <?php echo $filter === 'unread' ? 'bg-red-100 text-red-800 border border-red-300' : 'bg-gray-100 text-gray-700 border border-gray-300 hover:bg-gray-200'; ?>">
                            <i class="bi bi-bell-fill mr-1"></i>Unread
                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-white text-gray-800" id="tabUnreadCount"><?php echo (int)$unreadCountLocal; ?></span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>notifications.php?filter=read" 
                           class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors <?php echo $filter === 'read' ? 'bg-green-100 text-green-800 border border-green-300' : 'bg-gray-100 text-gray-700 border border-gray-300 hover:bg-gray-200'; ?>">
                            <i class="bi bi-bell-slash mr-1"></i>Read
                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-white text-gray-800" id="tabReadCount"><?php echo (int)$readCount; ?></span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notifications List -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">
                                <i class="bi bi-bell text-primary-600 mr-2"></i>Recent Notifications
                            </h3>
                        </div>
                        <?php if (!empty($notifications)): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800"><?php echo count($notifications); ?> shown</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="p-0">
                    <?php if (!empty($notifications)): ?>
                        <div id="notificationList">
                            <?php foreach ($notifications as $n): ?>
                                <?php
                                    $id = (int)$n['id'];
                                    $isRead = (int)$n['is_read'] === 1;
                                ?>
                                <div class="border-b border-gray-200 p-4 hover:bg-gray-50 transition-colors duration-200 <?php echo $isRead ? '' : 'bg-blue-50 border-l-4 border-l-blue-500'; ?>"
                                     data-id="<?php echo $id; ?>"
                                     data-is-read="<?php echo $isRead ? '1' : '0'; ?>">
                                    <div class="flex items-start justify-between">
                                        <div class="flex-1">
                                            <div class="flex items-center gap-2 mb-1">
                                                <h4 class="text-base font-semibold text-gray-900"><?php echo htmlspecialchars($n['title'] ?? ''); ?></h4>
                                                <?php if (!$isRead): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">New</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-gray-600 mb-2 text-xs">
                                                <?php echo nl2br(htmlspecialchars($n['body'] ?? '')); ?>
                                            </div>
                                            <div class="flex items-center text-xs text-gray-500">
                                                <i class="bi bi-calendar mr-1"></i>
                                                <?php echo formatDateTime($n['created_at'] ?? null); ?>
                                                <span class="mx-1">•</span>
                                                <?php echo formatTimeAgo($n['created_at'] ?? null); ?>
                                            </div>
                                        </div>
                                        <div class="ml-3">
                                            <?php if ($isRead): ?>
                                                <button type="button" class="inline-flex items-center px-2 py-1.5 border border-blue-300 rounded-lg text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors toggle-read-btn" data-action="unread" title="Mark as unread">
                                                    <i class="bi bi-envelope-open mr-1"></i>Mark Unread
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="inline-flex items-center px-2 py-1.5 border border-green-300 rounded-lg text-xs font-medium text-green-700 bg-green-50 hover:bg-green-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors toggle-read-btn" data-action="read" title="Mark as read">
                                                    <i class="bi bi-check2 mr-1"></i>Mark Read
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-6">
                            <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                <i class="bi bi-bell text-lg text-gray-400"></i>
                            </div>
                            <h5 class="text-sm font-medium text-gray-900 mb-1">No Notifications</h5>
                            <p class="text-gray-500 text-xs">You don't have any notifications<?php echo $filter !== 'all' ? " in the \"$filter\" filter" : ''; ?>.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<?php
// Page-specific scripts
ob_start();
?>
<script>
(function() {
    function updateHeaderUnreadBadge(count) {
        const badge = document.getElementById('unreadCount');
        if (badge) {
            badge.textContent = count;
            if (count > 0) {
                badge.style.display = '';
            } else {
                badge.style.display = 'none';
            }
        }
        const tabUnread = document.getElementById('tabUnreadCount');
        if (tabUnread) tabUnread.textContent = count;
        const tabRead = document.getElementById('tabReadCount');
        if (tabRead) {
            // Try to infer total from the "All" pill's next sibling or keep unchanged
            const allPill = document.querySelector('.nav-pills .nav-link[href*="filter=all"] .badge') ||
                            document.querySelector('.nav-pills .nav-link:not([href*="filter="]) .badge');
            const total = allPill ? parseInt(allPill.textContent.trim() || '0', 10) : NaN;
            if (!isNaN(total)) tabRead.textContent = Math.max(0, total - count);
        }
    }

    function setItemReadState(item, isRead) {
        item.dataset.isRead = isRead ? '1' : '0';
        item.classList.remove('border-primary', 'bg-light', 'border-secondary');
        if (isRead) {
            item.classList.add('border-secondary');
        } else {
            item.classList.add('border-primary', 'bg-light');
        }
        const newBadge = item.querySelector('.badge.bg-danger');
        if (!isRead) {
            if (!newBadge) {
                const badge = document.createElement('span');
                badge.className = 'badge bg-danger';
                badge.textContent = 'New';
                const titleRow = item.querySelector('.fw-semibold')?.parentElement;
                if (titleRow) titleRow.appendChild(badge);
            }
        } else {
            if (newBadge) newBadge.remove();
        }
        const btn = item.querySelector('.toggle-read-btn');
        if (btn) {
            if (isRead) {
                btn.dataset.action = 'unread';
                btn.className = 'btn btn-outline-primary toggle-read-btn';
                btn.title = 'Mark as unread';
                btn.innerHTML = '<i class="bi bi-envelope-open"></i>';
            } else {
                btn.dataset.action = 'read';
                btn.className = 'btn btn-outline-success toggle-read-btn';
                btn.title = 'Mark as read';
                btn.innerHTML = '<i class="bi bi-check2"></i>';
            }
        }
    }

    // Toggle single notification read/unread
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.toggle-read-btn');
        if (!btn) return;

        const item = btn.closest('[data-id][data-is-read]');
        if (!item) return;

        const id = parseInt(item.dataset.id, 10);
        const action = btn.dataset.action; // 'read' or 'unread'

        btn.disabled = true;

        fetch('mark_notification_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ notification_id: id, action })
        })
        .then(r => r.json())
        .then(data => {
            if (data && data.success) {
                setItemReadState(item, !!data.is_read);
                if (typeof data.unread_count === 'number') {
                    updateHeaderUnreadBadge(data.unread_count);
                }
            } else {
                alert(data?.error || 'Failed to update notification.');
            }
        })
        .catch(() => alert('Failed to update notification.'))
        .finally(() => { btn.disabled = false; });
    });

    // Mark all as read
    const markAllBtn = document.getElementById('markAllBtn');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', function() {
            const originalHTML = markAllBtn.innerHTML;
            markAllBtn.disabled = true;
            markAllBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing...';
            fetch('mark_all_notifications_read.php', { method: 'POST' })
                .then(r => r.json())
                .then(data => {
                    if (data && data.success) {
                        // Update all items in current view
                        document.querySelectorAll('#notificationList [data-id][data-is-read]').forEach(item => {
                            setItemReadState(item, true);
                        });
                        updateHeaderUnreadBadge(0);
                        markAllBtn.remove(); // remove button since all are read now
                    } else {
                        alert(data?.error || 'Failed to mark all as read.');
                        markAllBtn.disabled = false;
                        markAllBtn.innerHTML = originalHTML;
                    }
                })
                .catch(() => {
                    alert('Failed to mark all as read.');
                    markAllBtn.disabled = false;
                    markAllBtn.innerHTML = originalHTML;
                });
        });
    }
})();
</script>
<?php
$pageScripts = ob_get_clean();
?>

<?php include __DIR__ . '/../views/footer.php'; ?>