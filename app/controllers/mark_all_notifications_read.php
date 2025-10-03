<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
header('Content-Type: application/json');

try {
    requireAuth();
    $userId = $_SESSION['user_id'] ?? 0;

    if (!$userId) {
        echo json_encode(['success' => false, 'error' => 'Not authenticated']);
        exit;
    }

    $db = Database::getInstance();
    $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$userId]);

    // Get new unread count (should be 0)
    $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    $unreadCount = (int)($stmt->fetch()['cnt'] ?? 0);

    echo json_encode(['success' => true, 'unread_count' => $unreadCount]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}