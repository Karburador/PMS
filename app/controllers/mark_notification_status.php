<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
header('Content-Type: application/json');

try {
    requireAuth();
    $userId = $_SESSION['user_id'] ?? 0;

    $input = json_decode(file_get_contents('php://input'), true);
    $notificationId = (int)($input['notification_id'] ?? 0);
    $isRead = $input['is_read'] ?? null;
    $action = $input['action'] ?? null;

    if ($notificationId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid notification_id']);
        exit;
    }

    if ($isRead === null && $action === null) {
        echo json_encode(['success' => false, 'error' => 'Missing is_read or action']);
        exit;
    }

    // Normalize is_read value
    if ($isRead === null) {
        // Accept action values: read / unread / toggle
        if ($action === 'read') {
            $isRead = 1;
        } elseif ($action === 'unread') {
            $isRead = 0;
        } elseif ($action === 'toggle') {
            // Fetch current status to toggle
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT is_read FROM notifications WHERE id = ? AND user_id = ?");
            $stmt->execute([$notificationId, $userId]);
            $row = $stmt->fetch();
            if (!$row) {
                echo json_encode(['success' => false, 'error' => 'Notification not found']);
                exit;
            }
            $isRead = (int)!((int)$row['is_read']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
            exit;
        }
    } else {
        $isRead = (int)!!$isRead;
    }

    $db = Database::getInstance();
    $stmt = $db->prepare("UPDATE notifications SET is_read = ? WHERE id = ? AND user_id = ?");
    $stmt->execute([$isRead, $notificationId, $userId]);

    $updated = $stmt->rowCount() > 0;

    // Get new unread count
    $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    $unreadCount = (int)($stmt->fetch()['cnt'] ?? 0);

    echo json_encode([
        'success' => $updated,
        'notification_id' => $notificationId,
        'is_read' => $isRead,
        'unread_count' => $unreadCount
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}