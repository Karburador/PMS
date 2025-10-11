<?php
/**
 * PMS(lease) - Main Entry Point
 * Redirects authenticated users to appropriate dashboard or shows landing page
 */

require_once '../config/config.php';
require_once '../app/helpers/functions.php';

// Check if user is logged in
if (isLoggedIn()) {
    if (isAdmin()) {
        redirect(SITE_URL . 'admin/admin_dashboard.php');
    } elseif (isStaff()) {
        redirect(SITE_URL . 'admin/staff_dashboard.php');
    } else {
        redirect(SITE_URL . 'tenant/tenant_dashboard.php');
    }
} else {
    // Show landing page for non-authenticated users
    redirect(SITE_URL . 'index.php');
}
?>
