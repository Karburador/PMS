<?php
/**
 * PMS(lease) - Delete Companion
 * Script for deleting a household companion from a tenant
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $companionId = intval($_POST['companion_id'] ?? 0);
    $tenantId = intval($_POST['tenant_id'] ?? 0);
    
    // Validation
    if (!$companionId) {
        setFlashMessage('error', 'Invalid companion ID.');
    } else {
        try {
            $db = Database::getInstance();
            
            // Get companion details for logging
            $stmt = $db->prepare("SELECT full_name FROM tenant_companions WHERE id = ?");
            $stmt->execute([$companionId]);
            $companion = $stmt->fetch();
            
            if ($companion) {
                // Delete companion
                $stmt = $db->prepare("DELETE FROM tenant_companions WHERE id = ?");
                $stmt->execute([$companionId]);
                
                logAction($_SESSION['user_id'], 'delete', 'tenant_companions', $companionId, "Deleted companion: {$companion['full_name']} for tenant ID: $tenantId");
                setFlashMessage('success', 'Companion deleted successfully.');
            } else {
                setFlashMessage('error', 'Companion not found.');
            }
            
        } catch (Exception $e) {
            setFlashMessage('error', 'Failed to delete companion: ' . $e->getMessage());
        }
    }
}

// Redirect back to tenant view
$redirectId = $tenantId ?? ($_POST['tenant_id'] ?? 0);
if ($redirectId) {
    header('Location: tenant_view.php?id=' . $redirectId);
} else {
    header('Location: tenants.php');
}
exit;
?>