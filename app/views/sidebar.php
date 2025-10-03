<?php
// Helper function to check if current page matches
if (!function_exists('isActivePage')) {
function isActivePage($pageName) {
    $currentPage = basename($_SERVER['PHP_SELF']);
    $currentPath = $_SERVER['PHP_SELF'];
    
    // Check exact match first
    if ($currentPage === $pageName) {
        return true;
    }
    
    // Check if the page name is in the current path
    if (strpos($currentPath, $pageName) !== false) {
        return true;
    }
    
    return false;
    }
}

// Include notification counts helper
require_once __DIR__ . '/../helpers/notification_counts.php';

// Get notification counts
$notificationCounts = getNotificationCounts();
?>

<!-- Modern Sidebar -->
<nav class="fixed inset-y-0 left-0 z-40 w-64 bg-white shadow-xl transform -translate-x-full lg:translate-x-0 transition-transform duration-300 ease-in-out sidebar" id="sidebar">
    <div class="flex flex-col h-full">
        <!-- Sidebar Header -->
        <div class="flex items-center justify-between h-16 px-6 border-b border-gray-200">
            <div class="flex items-center space-x-3">
                <div class="w-8 h-8 bg-gradient-to-r from-primary-600 to-primary-800 rounded-lg flex items-center justify-center relative">
                    <i class="bi bi-building text-white text-lg"></i>
                    <?php 
                    $totalNotifications = getTotalNotificationCount();
                    if ($totalNotifications > 0): 
                    ?>
                    <span class="absolute -top-1 -right-1 inline-flex items-center justify-center px-3 py-1.5 text-sm font-bold leading-none text-white bg-red-500 rounded-full">
                        <?= $totalNotifications > 99 ? '99+' : $totalNotifications ?>
                    </span>
                    <?php endif; ?>
                </div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">PMS</h2>
                    <p class="text-sm text-gray-500">Property Management</p>
                </div>
            </div>
            <button class="lg:hidden mobile-toggle p-3 rounded-md text-gray-600 hover:text-gray-900 hover:bg-gray-100 touch-friendly" id="sidebarClose">
                <i class="bi bi-x-lg text-xl"></i>
            </button>
        </div>

        <!-- Sidebar Content -->
        <div class="flex-1 overflow-y-auto py-6">
        
        <?php if (function_exists('isAdmin') && isAdmin()): ?>
        <!-- Admin/Staff Sidebar -->
        <div class="px-4 space-y-4">
            <!-- Section: Operations -->
            <div class="sidebar-section">
                <div class="sidebar-section-header w-full flex items-center px-3 py-1.5 text-sm font-semibold text-black">
                    <div class="flex items-center">
                        <i class="bi bi-gear-fill mr-2 text-blue-400 flex-shrink-0"></i>
                        <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Operations</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>admin_dashboard.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('admin_dashboard') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Dashboard">
                            <i class="bi bi-speedometer2 mr-2 text-lg flex-shrink-0 <?php echo isActivePage('admin_dashboard') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>properties.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('properties') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-blue-300 hover:to-blue-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Properties" >
                            <i class="bi bi-building mr-2 text-lg flex-shrink-0 <?php echo isActivePage('properties') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Properties</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>units.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('units') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Units" >
                            <i class="bi bi-house mr-2 text-lg flex-shrink-0 <?php echo isActivePage('units') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Units</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenants.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('tenants') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Tenants" >
                            <i class="bi bi-people mr-2 text-lg flex-shrink-0 <?php echo isActivePage('tenants') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Tenants</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>leases.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('leases') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Lease" >
                            <i class="bi bi-file-earmark-text mr-2 text-lg flex-shrink-0 <?php echo isActivePage('leases') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Lease</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>transient_lease_process.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo (isActivePage('transient_lease_process') || isActivePage('transient_management')) ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Transient Lease">
                            <i class="bi bi-calendar-event mr-2 text-lg flex-shrink-0 <?php echo (isActivePage('transient_lease_process') || isActivePage('transient_management')) ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Transient Lease</span>
                        </a>
                    </li>
                    <li>
                        <a href="parking.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('parking') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-violet-300 hover:to-violet-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Parking Management">
                            <i class="bi bi-car-front mr-2 text-lg flex-shrink-0 <?php echo isActivePage('parking') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Parking Management</span>
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Section: Billing -->
            <div class="sidebar-section">
                <div class="sidebar-section-header w-full flex items-center px-3 py-1.5 text-sm font-semibold text-black">
                    <div class="flex items-center">
                        <i class="bi bi-credit-card mr-2 text-green-400 flex-shrink-0"></i>
                        <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Billing</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>invoices.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('invoices') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-cyan-400 hover:to-cyan-500 hover:text-white hover:shadow-md'; ?>" title="Invoices">
                            <i class="bi bi-receipt mr-2 text-lg flex-shrink-0 <?php echo isActivePage('invoices') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Invoices</span>
                            <?php echo renderNotificationBadge($notificationCounts['overdue_invoices'], 'danger', 'overdue_invoices'); ?>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>payments.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('payments') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-indigo-300 hover:to-indigo-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Payments" >
                            <i class="bi bi-credit-card mr-2 text-lg flex-shrink-0 <?php echo isActivePage('payments') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Payments</span>
                            <?php echo renderNotificationBadge($notificationCounts['pending_payments'], 'warning', 'pending_payments'); ?>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>billing_water.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('billing_water') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-cyan-300 hover:to-cyan-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Water Billing">
                            <i class="bi bi-droplet mr-2 text-lg flex-shrink-0 <?php echo isActivePage('billing_water') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Water Billing</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>payment_submissions.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('payment_submissions') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Payment Submissions">
                            <i class="bi bi-clock-history mr-2 text-lg flex-shrink-0 <?php echo isActivePage('payment_submissions') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Payment Submissions</span>
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Section: Reports -->
            <div class="sidebar-section">
                <div class="sidebar-section-header w-full flex items-center px-3 py-1.5 text-sm font-semibold text-black">
                    <div class="flex items-center">
                        <i class="bi bi-clipboard-data mr-2 text-purple-400 flex-shrink-0"></i>
                        <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Reports</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>reports.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo (isActivePage('reports') || strpos($_SERVER['PHP_SELF'], 'report_') !== false) ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-blue-500 hover:to-blue-600 hover:text-white hover:shadow-md'; ?>" title="Reports">
                            <i class="bi bi-clipboard-data mr-2 text-lg flex-shrink-0 <?php echo (isActivePage('reports') || strpos($_SERVER['PHP_SELF'], 'report_') !== false) ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Reports</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>run_cron_manually.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('run_cron_manually') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Cron Jobs">
                            <i class="bi bi-gear mr-2 text-lg flex-shrink-0 <?php echo isActivePage('run_cron_manually') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Cron Jobs</span>
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Section: Support -->
            <div class="sidebar-section">
                <div class="sidebar-section-header w-full flex items-center px-3 py-1.5 text-sm font-semibold text-black">
                    <div class="flex items-center">
                        <i class="bi bi-headset mr-2 text-orange-400 flex-shrink-0"></i>
                        <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Support</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>maintenance.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('maintenance') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-blue-600 hover:to-blue-700 hover:text-white hover:shadow-md'; ?>" title="Maintenance" >
                            <i class="bi bi-tools mr-2 text-lg flex-shrink-0 <?php echo isActivePage('maintenance') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Maintenance</span>
                            <?php echo renderNotificationBadge($notificationCounts['open_maintenance'], 'info', 'open_maintenance'); ?>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>contractors.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('contractors') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Contractors">
                            <i class="bi bi-people mr-2 text-lg flex-shrink-0 <?php echo isActivePage('contractors') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Contractors</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>lease_termination_requests.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('lease_termination_requests') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Termination Requests">
                            <i class="bi bi-x-circle mr-2 text-lg flex-shrink-0 <?php echo isActivePage('lease_termination_requests') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Termination Requests</span>
                            <?php echo renderNotificationBadge($notificationCounts['termination_requests'], 'warning', 'termination_requests'); ?>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>announcements.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('announcements') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Announcements">
                            <i class="bi bi-megaphone mr-2 text-lg flex-shrink-0 <?php echo isActivePage('announcements') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Announcements</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>notifications.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('notifications') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Notifications">
                            <i class="bi bi-bell mr-2 text-lg flex-shrink-0 <?php echo isActivePage('notifications') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Notifications</span>
                            <?php echo renderNotificationBadge($notificationCounts['unread_notifications'], 'danger', 'unread_notifications'); ?>
                        </a>
                    </li>
                </ul>
            </div>

            <?php if (function_exists('isAdmin') && isAdmin()): ?>
            <!-- Section: Administration -->
            <div class="sidebar-section">
                <div class="sidebar-section-header w-full flex items-center px-3 py-1.5 text-sm font-semibold text-black">
                    <div class="flex items-center">
                        <i class="bi bi-shield-check mr-2 text-red-400 flex-shrink-0"></i>
                        <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Administration</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>staffs.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo (isActivePage('staffs') || isActivePage('staff_create')) ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-cyan-400 hover:to-cyan-500 hover:text-white hover:shadow-md'; ?>" title="Staff">
                            <i class="bi bi-person-badge mr-2 text-lg flex-shrink-0 <?php echo (isActivePage('staffs') || isActivePage('staff_create')) ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Staff</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>settings.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('settings') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-blue-100 hover:to-blue-200 hover:text-gray-900 hover:shadow-md'; ?>" title="Settings">
                            <i class="bi bi-sliders mr-2 text-lg flex-shrink-0 <?php echo isActivePage('settings') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Settings</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>logs.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('logs') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>" title="System Logs">
                            <i class="bi bi-journal-text mr-2 text-lg flex-shrink-0 <?php echo isActivePage('logs') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">System Logs</span>
                        </a>
                    </li>
                </ul>
            </div>
            <?php endif; ?>
            
            <!-- Troubleshooting Tools Section -->
            <div class="sidebar-section">
                <div class="sidebar-section-header">
                    <div class="flex items-center">
                        <i class="bi bi-tools text-orange-600 mr-2"></i>
                        <span class="sidebar-text font-medium text-gray-900">Troubleshooting</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>email_test.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('email_test') ? 'bg-orange-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-orange-300 hover:to-orange-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Email Test">
                            <i class="bi bi-envelope-check mr-2 text-lg flex-shrink-0 <?php echo isActivePage('email_test') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Email Test</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_credentials_fix.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('tenant_credentials_fix') ? 'bg-orange-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-orange-300 hover:to-orange-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Tenant Credentials Fix">
                            <i class="bi bi-key mr-2 text-lg flex-shrink-0 <?php echo isActivePage('tenant_credentials_fix') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Credentials Fix</span>
                        </a>
                    </li>
                </ul>
            </div>
            
            <!-- Staff Tools Section -->
            <div class="sidebar-section">
                <div class="sidebar-section-header">
                    <div class="flex items-center">
                        <i class="bi bi-person-badge text-green-600 mr-2"></i>
                        <span class="sidebar-text font-medium text-gray-900">Staff Tools</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>staff_daily_checklist.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('staff_daily_checklist') ? 'bg-green-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-green-300 hover:to-green-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Daily Checklist">
                            <i class="bi bi-check2-square mr-2 text-lg flex-shrink-0 <?php echo isActivePage('staff_daily_checklist') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Daily Checklist</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <?php elseif (function_exists('isStaff') && isStaff()): ?>
        <!-- Staff Sidebar -->
        <div class="px-4 space-y-4">
            <!-- Section: Operations -->
            <div>
                <h3 class="px-3 text-sm font-semibold text-gray-500 uppercase tracking-wider mb-3">Operations</h3>
                <ul class="space-y-0.5">
                    <li>
                        <a href="<?php echo SITE_URL; ?>staff_dashboard.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('staff_dashboard') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-speedometer2 mr-2 text-lg flex-shrink-0 <?php echo isActivePage('staff_dashboard') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Staff Dashboard
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>properties.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('properties') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-building mr-2 text-lg flex-shrink-0 <?php echo isActivePage('properties') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Properties
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>units.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('units') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-house mr-2 text-lg flex-shrink-0 <?php echo isActivePage('units') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Units
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenants.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('tenants') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-people mr-2 text-lg flex-shrink-0 <?php echo isActivePage('tenants') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Tenants
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>leases.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('leases') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-file-earmark-text mr-2 text-lg flex-shrink-0 <?php echo isActivePage('leases') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Leases
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>transient_lease_process.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo (isActivePage('transient_lease_process') || isActivePage('transient_management')) ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-calendar-event mr-2 text-lg flex-shrink-0 <?php echo (isActivePage('transient_lease_process') || isActivePage('transient_management')) ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Transient Lease
                        </a>
            </li>
                    <li>
                        <a href="parking.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('parking') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-car-front mr-2 text-lg flex-shrink-0 <?php echo isActivePage('parking') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Parking Management
                        </a>
            </li>
                </ul>
            </div>

            <!-- Section: Billing -->
            <div>
                <h3 class="px-3 text-sm font-semibold text-gray-500 uppercase tracking-wider mb-3">Billing</h3>
                <ul class="space-y-0.5">
                    <li>
                        <a href="<?php echo SITE_URL; ?>invoices.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('invoices') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-receipt mr-2 text-lg flex-shrink-0 <?php echo isActivePage('invoices') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Invoices
                            <?php echo renderNotificationBadge($notificationCounts['overdue_invoices'], 'danger', 'overdue_invoices'); ?>
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>payments.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('payments') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-credit-card mr-2 text-lg flex-shrink-0 <?php echo isActivePage('payments') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Payments
                            <?php echo renderNotificationBadge($notificationCounts['pending_payments'], 'warning', 'pending_payments'); ?>
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>billing_water.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('billing_water') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-droplet mr-2 text-lg flex-shrink-0 <?php echo isActivePage('billing_water') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Water Billing
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>payment_submissions.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('payment_submissions') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-clock-history mr-2 text-lg flex-shrink-0 <?php echo isActivePage('payment_submissions') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Payment Submissions
                        </a>
            </li>
                </ul>
            </div>

            <!-- Section: Support -->
            <div>
                <h3 class="px-3 text-sm font-semibold text-gray-500 uppercase tracking-wider mb-3">Support</h3>
                <ul class="space-y-0.5">
                    <li>
                        <a href="<?php echo SITE_URL; ?>maintenance.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('maintenance') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-tools mr-2 text-lg flex-shrink-0 <?php echo isActivePage('maintenance') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Maintenance
                            <?php echo renderNotificationBadge($notificationCounts['open_maintenance'], 'info', 'open_maintenance'); ?>
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>contractors.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('contractors') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-people mr-2 text-lg flex-shrink-0 <?php echo isActivePage('contractors') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Contractors
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>lease_termination_requests.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'lease_termination_requests') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-x-circle mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'lease_termination_requests') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Termination Requests
                            <?php echo renderNotificationBadge($notificationCounts['termination_requests'], 'warning', 'termination_requests'); ?>
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>announcements.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('announcements') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-megaphone mr-2 text-lg flex-shrink-0 <?php echo isActivePage('announcements') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Announcements
                        </a>
            </li>
        </ul>
            </div>
            
            <!-- Staff Tools Section -->
            <div class="sidebar-section">
                <div class="sidebar-section-header">
                    <div class="flex items-center">
                        <i class="bi bi-person-badge text-green-600 mr-2"></i>
                        <span class="sidebar-text font-medium text-gray-900">Staff Tools</span>
                    </div>
                </div>
                <ul class="sidebar-section-content space-y-0.5 mt-1">
                    <li>
                        <a href="<?php echo SITE_URL; ?>staff_daily_checklist.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('staff_daily_checklist') ? 'bg-green-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-green-300 hover:to-green-400 hover:text-gray-900 hover:shadow-md'; ?>" title="Daily Checklist">
                            <i class="bi bi-check2-square mr-2 text-lg flex-shrink-0 <?php echo isActivePage('staff_daily_checklist') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            <span class="sidebar-text transition-all duration-300 whitespace-nowrap">Daily Checklist</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <?php elseif (function_exists('isTenant') && isTenant()): ?>
        <!-- Tenant Sidebar -->
        <div class="px-4 space-y-4">
            <div>
                <h3 class="px-3 text-sm font-semibold text-gray-500 uppercase tracking-wider mb-3">Tenant Portal</h3>
                <ul class="space-y-0.5">
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_dashboard.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_dashboard') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-speedometer2 mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_dashboard') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Dashboard
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_invoices.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('tenant_invoices') ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-receipt mr-2 text-lg flex-shrink-0 <?php echo isActivePage('tenant_invoices') ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            My Invoices
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_payments.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_payments') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-upload mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_payments') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Submit Payment Proof
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_ledger.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_ledger') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-journal-text mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_ledger') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Payment History
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_maintenance.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_maintenance') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-tools mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_maintenance') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Maintenance
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_termination_request.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo (strpos($_SERVER['PHP_SELF'], 'tenant_termination') !== false || strpos($_SERVER['PHP_SELF'], 'tenant_termination_request') !== false) ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-x-circle mr-2 text-lg flex-shrink-0 <?php echo (strpos($_SERVER['PHP_SELF'], 'tenant_termination') !== false || strpos($_SERVER['PHP_SELF'], 'tenant_termination_request') !== false) ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Lease Termination
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>notifications.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'notifications') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-bell mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'notifications') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Notifications
                            <?php
                            // Show unread count badge
                            if (function_exists('isLoggedIn') && isLoggedIn()) {
                                try {
                                    $db = Database::getInstance();
                                    $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
                                    $stmt->execute([$_SESSION['user_id']]);
                                    $unreadCount = (int)($stmt->fetch()['cnt'] ?? 0);
                                    if ($unreadCount > 0) {
                                        echo '<span class="ml-2 inline-flex items-center px-3 py-1.5 rounded-full text-sm font-medium bg-red-100 text-red-800">' . $unreadCount . '</span>';
                                    }
                                } catch (Exception $e) {
                                    // Silent fail
                                }
                            }
                            ?>
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_faq.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_faq') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-question-circle mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_faq') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            FAQ
                        </a>
            </li>
                    <li>
                        <a href="<?php echo SITE_URL; ?>tenant_debug.php" class="group flex items-center pl-6 pr-3 py-1.5 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_debug') !== false ? 'bg-blue-600 text-white shadow-lg' : 'text-black hover:bg-gradient-to-r hover:from-sky-300 hover:to-sky-400 hover:text-gray-900 hover:shadow-md'; ?>">
                            <i class="bi bi-bug mr-2 text-lg flex-shrink-0 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_debug') !== false ? 'text-white' : 'text-gray-600 group-hover:text-gray-900'; ?>"></i>
                            Debug Info
                        </a>
            </li>
        </ul>
            </div>
        </div>

        <?php else: ?>
        <!-- Fallback (not logged in) -->
        <div class="px-4">
            <div class="text-center py-8">
                <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="bi bi-box-arrow-in-right text-2xl text-gray-400"></i>
                </div>
                <p class="text-gray-500 mb-4">Please log in to access the system</p>
                <a href="<?php echo SITE_URL; ?>login.php" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-box-arrow-in-right mr-2"></i>
                    Login
                        </a>
            </div>
        </div>
        <?php endif; ?>
        </div>
    </div>
</nav>

<!-- Mobile Sidebar Overlay -->
<?php if (isLoggedIn()): ?>
<div class="fixed inset-0 z-30 bg-gray-600 bg-opacity-75 hidden lg:hidden sidebar-overlay" id="sidebarOverlay"></div>
<?php endif; ?>

<!-- Alpine.js CDN -->
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
