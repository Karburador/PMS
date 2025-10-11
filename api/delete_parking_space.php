<?php
/**
 * Delete Parking Space Controller
 * Handles deletion of parking spaces
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getInstance();
        $pdo = $db->getConnection();
        
        $spaceId = (int)($_POST['space_id'] ?? 0);
        $spaceCode = $_POST['space_code'] ?? '';
        
        if ($spaceId <= 0 || empty($spaceCode)) {
            setFlashMessage('error', 'Invalid parking space selected.');
            redirect('parking.php');
        }
        
        // Check if the space has any active assignments
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM parking_assignments WHERE parking_space_id = ? AND status = 'active'");
        $stmt->execute([$spaceId]);
        $activeAssignments = $stmt->fetch()['count'];
        
        if ($activeAssignments > 0) {
            setFlashMessage('error', "Cannot delete parking space {$spaceCode} because it has active assignments. Please cancel all assignments first.");
            redirect('parking.php');
        }
        
        // Check if the space is currently occupied
        $stmt = $pdo->prepare("SELECT status FROM parking_spaces WHERE id = ?");
        $stmt->execute([$spaceId]);
        $space = $stmt->fetch();
        
        if (!$space) {
            setFlashMessage('error', 'Parking space not found.');
            redirect('parking.php');
        }
        
        if ($space['status'] === 'occupied') {
            setFlashMessage('error', "Cannot delete parking space {$spaceCode} because it is currently occupied.");
            redirect('parking.php');
        }
        
        // Delete the parking space
        $stmt = $pdo->prepare("DELETE FROM parking_spaces WHERE id = ?");
        $stmt->execute([$spaceId]);
        
        if ($stmt->rowCount() > 0) {
            setFlashMessage('success', "Successfully deleted parking space {$spaceCode}.");
            
            // Log the action
            logAction($_SESSION['user_id'], 'delete', 'parking_spaces', $spaceId, "Deleted parking space: {$spaceCode}");
        } else {
            setFlashMessage('error', 'Failed to delete parking space.');
        }
        
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to delete parking space: ' . $e->getMessage());
    }
    
    redirect('parking.php');
} else {
    redirect('parking.php');
}
?>
