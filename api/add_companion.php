<?php
/**
 * PMS(lease) - Add Companion
 * Script for adding a household companion to a tenant
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenantId = intval($_POST['tenant_id'] ?? 0);
    $fullName = trim($_POST['full_name'] ?? '');
    $relationship = trim($_POST['relationship'] ?? '');
    $governmentIdNo = trim($_POST['government_id_no'] ?? '');
    
    // Validation
    $errors = [];
    
    if (!$tenantId) $errors[] = 'Invalid tenant ID.';
    if (empty($fullName)) $errors[] = 'Full name is required.';
    if (empty($relationship)) $errors[] = 'Relationship is required.';
    
    if (empty($errors)) {
        try {
            $db = Database::getInstance();
            
            // Add companion
            $stmt = $db->prepare("
                INSERT INTO tenant_companions (tenant_id, full_name, relationship, government_id_no, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$tenantId, $fullName, $relationship, $governmentIdNo]);
            
            logAction($_SESSION['user_id'], 'create', 'tenant_companions', $db->getConnection()->lastInsertId(), "Added companion: $fullName for tenant ID: $tenantId");
            setFlashMessage('success', 'Companion added successfully.');
            
        } catch (Exception $e) {
            setFlashMessage('error', 'Failed to add companion: ' . $e->getMessage());
        }
    } else {
        setFlashMessage('error', implode('<br>', $errors));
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