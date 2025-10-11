<?php
/**
 * Notification Counts Helper
 * Provides real-time notification counts for sidebar badges
 */

// Don't include config.php here as it's already included by the calling file

/**
 * Get all notification counts for the current user
 * @return array Array of notification counts
 */
function getNotificationCounts() {
    if (!function_exists('isLoggedIn') || !isLoggedIn()) {
        return [
            'pending_payments' => 0,
            'overdue_invoices' => 0,
            'open_maintenance' => 0,
            'termination_requests' => 0,
            'unread_notifications' => 0
        ];
    }

    try {
        $db = Database::getInstance();
        $userId = $_SESSION['user_id'];
        $isAdmin = function_exists('isAdmin') && isAdmin();
        $isStaff = function_exists('isStaff') && isStaff();
        
        $counts = [
            'pending_payments' => 0,
            'overdue_invoices' => 0,
            'open_maintenance' => 0,
            'termination_requests' => 0,
            'unread_notifications' => 0
        ];

        // Only show counts for admin/staff users
        if ($isAdmin || $isStaff) {
            
            // 1. Pending Payment Submissions
            $stmt = $db->prepare("SELECT COUNT(*) as count FROM payment_submissions WHERE status = 'pending'");
            $stmt->execute();
            $counts['pending_payments'] = (int)($stmt->fetch()['count'] ?? 0);

            // 2. Overdue Invoices (unpaid invoices past due date)
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM invoices 
                WHERE status IN ('unpaid', 'partial') 
                AND due_date < CURDATE()
            ");
            $stmt->execute();
            $counts['overdue_invoices'] = (int)($stmt->fetch()['count'] ?? 0);

            // 3. Open Maintenance Requests
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM maintenance_requests 
                WHERE status IN ('open', 'in_progress')
            ");
            $stmt->execute();
            $counts['open_maintenance'] = (int)($stmt->fetch()['count'] ?? 0);

            // 4. Lease Termination Requests (pending approval)
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM lease_termination_requests 
                WHERE status = 'pending'
            ");
            $stmt->execute();
            $counts['termination_requests'] = (int)($stmt->fetch()['count'] ?? 0);
        }

        // 5. Unread Notifications (for all users)
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        $counts['unread_notifications'] = (int)($stmt->fetch()['count'] ?? 0);

        return $counts;

    } catch (Exception $e) {
        // Return zero counts on error
        return [
            'pending_payments' => 0,
            'overdue_invoices' => 0,
            'open_maintenance' => 0,
            'termination_requests' => 0,
            'unread_notifications' => 0
        ];
    }
}

/**
 * Get notification count for a specific type
 * @param string $type The notification type
 * @return int The count
 */
function getNotificationCount($type) {
    $counts = getNotificationCounts();
    return $counts[$type] ?? 0;
}

/**
 * Render notification badge HTML
 * @param int $count The notification count
 * @param string $type The badge type (warning, danger, info, success)
 * @param string $badgeType The badge identifier for JavaScript updates
 * @return string HTML badge
 */
function renderNotificationBadge($count, $type = 'warning', $badgeType = '') {
    $badgeClasses = [
        'warning' => 'bg-yellow-100 text-yellow-800',
        'danger' => 'bg-red-100 text-red-800',
        'info' => 'bg-blue-100 text-blue-800',
        'success' => 'bg-green-100 text-green-800'
    ];

    $class = $badgeClasses[$type] ?? $badgeClasses['warning'];
    $display = $count > 0 ? 'inline-flex' : 'none';
    $dataAttr = $badgeType ? ' data-badge-type="' . $badgeType . '"' : '';
    
    return '<span class="ml-auto inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ' . $class . '"' . $dataAttr . ' style="display: ' . $display . ';">' . $count . '</span>';
}

/**
 * Get total notification count (sum of all types)
 * @return int Total count
 */
function getTotalNotificationCount() {
    $counts = getNotificationCounts();
    return array_sum($counts);
}
?>
