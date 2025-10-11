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

// Helper function to check if a section should be expanded based on current page
if (!function_exists('shouldExpandSection')) {
function shouldExpandSection($sectionPages) {
    foreach ($sectionPages as $page) {
        if (isActivePage($page)) {
            return true;
        }
    }
    return false;
}
}

// Get notification counts safely
$notificationCounts = [];
try {
    if (file_exists(__DIR__ . '/../helpers/notification_counts.php')) {
        require_once __DIR__ . '/../helpers/notification_counts.php';
        $notificationCounts = getNotificationCounts();
    }
} catch (Exception $e) {
    $notificationCounts = [
        'pending_payments' => 0,
        'overdue_invoices' => 0,
        'open_maintenance' => 0,
        'termination_requests' => 0,
        'unread_notifications' => 0
    ];
}
?>

<!-- Modern Sidebar -->
<nav class="fixed inset-y-0 left-0 z-40 w-64 bg-white shadow-xl transform -translate-x-full lg:translate-x-0 transition-transform duration-300 ease-in-out sidebar" id="sidebar">
    <div class="flex flex-col h-full">
        <!-- Sidebar Header -->
        <div class="flex items-center justify-between h-16 px-4 border-b border-gray-200 bg-gray-800">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 bg-white rounded-xl flex items-center justify-center shadow-lg">
                    <i class="bi bi-building text-gray-600 text-xl"></i>
                </div>
                <div>
                    <h2 class="text-lg font-bold text-white">PMS</h2>
                    <p class="text-xs text-gray-300">Property Management</p>
                </div>
            </div>
            <button class="lg:hidden mobile-toggle p-2 rounded-lg text-white hover:bg-gray-600 touch-friendly" id="sidebarClose">
                <i class="bi bi-x-lg text-lg"></i>
            </button>
        </div>

        <!-- Search Bar -->
        <div class="px-3 py-4 border-b border-gray-100">
            <div class="relative">
                <i class="bi bi-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                <input type="text" placeholder="Search menu..." class="w-full pl-10 pr-10 py-2 text-sm border border-gray-200 rounded-lg focus:ring-2 focus:ring-gray-400 focus:border-transparent transition-all duration-200" id="sidebarSearch">
                <button type="button" id="clearSearch" class="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 hidden" title="Clear search">
                    <i class="bi bi-x-circle"></i>
                </button>
            </div>
            <div id="searchResults" class="mt-2 text-xs text-gray-500 hidden">
                <span id="searchCount">0</span> results found
            </div>
        </div>

        <!-- Sidebar Content -->
        <div class="flex-1 overflow-y-auto py-4">
        
        <?php if (function_exists('isAdmin') && isAdmin()): ?>
        <!-- Admin Sidebar -->
        <div class="px-2 space-y-2">
            <!-- Quick Access -->
            <div class="mb-6">
                <a href="<?php echo SITE_URL; ?>admin/admin_dashboard.php" class="flex items-center px-6 py-2 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('admin_dashboard') ? 'bg-gray-100 text-gray-800 shadow-sm' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-700'; ?>">
                    <i class="bi bi-speedometer2 mr-3 text-lg"></i>
                    <span>Dashboard</span>
                </a>
            </div>

            <!-- Collapsible Sections -->
            <div class="space-y-1">
                <!-- Lease Management Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['properties', 'units', 'tenants_management', 'tenant_view', 'leases', 'transient_lease_process', 'transient_management', 'parking']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-building mr-3 text-gray-500"></i>
                            <span>Lease Management</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/properties.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('properties') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-building mr-3"></i>
                            <span>Properties</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/units.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('units') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-house mr-3"></i>
                            <span>Units</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/tenants_management.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo (isActivePage('tenants_management') || isActivePage('tenant_view')) ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-people mr-3"></i>
                            <span>Tenants</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/leases.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('leases') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-file-earmark-text mr-3"></i>
                            <span>Leases</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/transient_lease_process.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo (isActivePage('transient_lease_process') || isActivePage('transient_management')) ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-calendar-event mr-3"></i>
                            <span>Transient Lease</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/parking.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('parking') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-car-front mr-3"></i>
                            <span>Parking</span>
                        </a>
                    </div>
                </div>

                <!-- Billing Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['invoices', 'payments', 'billing_water', 'payment_submissions']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-credit-card mr-3 text-gray-500"></i>
                            <span>Billing & Payments</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/invoices.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('invoices') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-receipt mr-3"></i>
                            <span>Invoices</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/payments.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('payments') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-credit-card mr-3"></i>
                            <span>Payments</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/billing_water.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('billing_water') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-droplet mr-3"></i>
                            <span>Water Billing</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/payment_submissions.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('payment_submissions') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-clock-history mr-3"></i>
                            <span>Payment Submissions</span>
                        </a>
                    </div>
                </div>

                <!-- Reports & Analytics Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['reports', 'expense_management', 'run_cron_manually']) || strpos($_SERVER['PHP_SELF'], 'report_') !== false ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-clipboard-data mr-3 text-gray-500"></i>
                            <span>Reports & Analytics</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/reports.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo (isActivePage('reports') || strpos($_SERVER['PHP_SELF'], 'report_') !== false) ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-clipboard-data mr-3"></i>
                            <span>Reports</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/expense_management.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('expense_management') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-receipt mr-3"></i>
                            <span>Expense Management</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/run_cron_manually.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('run_cron_manually') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-gear mr-3"></i>
                            <span>Cron Jobs</span>
                        </a>
                    </div>
                </div>

                <!-- Support & Maintenance Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['maintenance', 'contractors', 'lease_termination_requests', 'announcements']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-tools mr-3 text-gray-500"></i>
                            <span>Support & Maintenance</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/maintenance.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('maintenance') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-tools mr-3"></i>
                            <span>Maintenance</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/contractors.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('contractors') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-people mr-3"></i>
                            <span>Contractors</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/lease_termination_requests.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('lease_termination_requests') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-x-circle mr-3"></i>
                            <span>Termination Requests</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/announcements.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('announcements') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-megaphone mr-3"></i>
                            <span>Announcements</span>
                        </a>
                    </div>
                </div>

                <!-- Administration Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['staffs', 'staff_create', 'settings', 'logs']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-shield-check mr-3 text-gray-500"></i>
                            <span>Administration</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/staffs.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo (isActivePage('staffs') || isActivePage('staff_create')) ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-person-badge mr-3"></i>
                            <span>Staff Management</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/settings.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('settings') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-sliders mr-3"></i>
                            <span>Settings</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/logs.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('logs') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-journal-text mr-3"></i>
                            <span>System Logs</span>
                        </a>
                    </div>
                </div>
                
                <!-- Staff Tools Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['staff_daily_checklist']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-person-badge mr-3 text-gray-500"></i>
                            <span>Staff Tools</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/staff_daily_checklist.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('staff_daily_checklist') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-check2-square mr-3"></i>
                            <span>Daily Checklist</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?php elseif (function_exists('isStaff') && isStaff()): ?>
        <!-- Staff Sidebar -->
        <div class="px-2 space-y-2">
            <!-- Quick Access -->
            <div class="mb-6">
                <a href="<?php echo SITE_URL; ?>admin/staff_dashboard.php" class="flex items-center px-6 py-2 text-sm font-medium rounded-lg transition-all duration-200 <?php echo isActivePage('staff_dashboard') ? 'bg-gray-100 text-gray-800 shadow-sm' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-700'; ?>">
                    <i class="bi bi-speedometer2 mr-3 text-lg"></i>
                    <span>Staff Dashboard</span>
                </a>
            </div>

            <!-- Collapsible Sections -->
            <div class="space-y-1">
                <!-- Lease Management Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['properties', 'units', 'tenants_management', 'tenant_view', 'leases', 'transient_lease_process', 'transient_management', 'parking']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-building mr-3 text-gray-500"></i>
                            <span>Lease Management</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/properties.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('properties') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-building mr-3"></i>
                            <span>Properties</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/units.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('units') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-house mr-3"></i>
                            <span>Units</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/tenants_management.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo (isActivePage('tenants_management') || isActivePage('tenant_view')) ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-people mr-3"></i>
                            <span>Tenants</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/leases.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('leases') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-file-earmark-text mr-3"></i>
                            <span>Leases</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/transient_lease_process.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo (isActivePage('transient_lease_process') || isActivePage('transient_management')) ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-calendar-event mr-3"></i>
                            <span>Transient Lease</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/parking.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('parking') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-car-front mr-3"></i>
                            <span>Parking</span>
                        </a>
                    </div>
                </div>

                <!-- Billing Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['invoices', 'payments', 'billing_water', 'payment_submissions']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-credit-card mr-3 text-gray-500"></i>
                            <span>Billing & Payments</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/invoices.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('invoices') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-receipt mr-3"></i>
                            <span>Invoices</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/payments.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('payments') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-credit-card mr-3"></i>
                            <span>Payments</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/billing_water.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('billing_water') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-droplet mr-3"></i>
                            <span>Water Billing</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/payment_submissions.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('payment_submissions') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-clock-history mr-3"></i>
                            <span>Payment Submissions</span>
                        </a>
                    </div>
                </div>

                <!-- Support & Maintenance Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['maintenance', 'contractors', 'lease_termination_requests', 'announcements']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-tools mr-3 text-gray-500"></i>
                            <span>Support & Maintenance</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/maintenance.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('maintenance') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-tools mr-3"></i>
                            <span>Maintenance</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/contractors.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('contractors') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-people mr-3"></i>
                            <span>Contractors</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/lease_termination_requests.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'lease_termination_requests') !== false ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-x-circle mr-3"></i>
                            <span>Termination Requests</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>admin/announcements.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('announcements') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-megaphone mr-3"></i>
                            <span>Announcements</span>
                        </a>
                    </div>
                </div>
                
                <!-- Staff Tools Section -->
                <div class="sidebar-section" x-data="{ open: <?php echo shouldExpandSection(['staff_daily_checklist']) ? 'true' : 'false'; ?> }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-person-badge mr-3 text-gray-500"></i>
                            <span>Staff Tools</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>admin/staff_daily_checklist.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('staff_daily_checklist') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-check2-square mr-3"></i>
                            <span>Daily Checklist</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?php elseif (function_exists('isTenant') && isTenant()): ?>
        <!-- Tenant Sidebar -->
        <div class="px-2 space-y-2">
            <!-- Quick Access -->
            <div class="mb-6">
                <a href="<?php echo SITE_URL; ?>tenant/tenant_dashboard.php" class="flex items-center px-6 py-2 text-sm font-medium rounded-lg transition-all duration-200 <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_dashboard') !== false ? 'bg-gray-100 text-gray-800 shadow-sm' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-700'; ?>">
                    <i class="bi bi-speedometer2 mr-3 text-lg"></i>
                    <span>Dashboard</span>
                </a>
            </div>

            <!-- Collapsible Sections -->
            <div class="space-y-1">
                <!-- My Account Section -->
                <div class="sidebar-section" x-data="{ open: true }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-person-circle mr-3 text-gray-500"></i>
                            <span>My Account</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>tenant/tenant_invoices.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo isActivePage('tenant_invoices') ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-receipt mr-3"></i>
                            <span>My Invoices</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>tenant/tenant_payments.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_payments') !== false ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-upload mr-3"></i>
                            <span>Submit Payment Proof</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>tenant/tenant_ledger.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_ledger') !== false ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-journal-text mr-3"></i>
                            <span>Payment History</span>
                        </a>
                    </div>
                </div>

                <!-- Support Section -->
                <div class="sidebar-section" x-data="{ open: false }">
                    <button @click="open = !open" class="w-full flex items-center justify-between px-3 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                        <div class="flex items-center">
                            <i class="bi bi-headset mr-3 text-gray-500"></i>
                            <span>Support & Services</span>
                        </div>
                        <i class="bi bi-chevron-down transition-transform" :class="{ 'rotate-180': open }"></i>
                    </button>
                    <div x-show="open" x-transition class="mt-1 space-y-1">
                        <a href="<?php echo SITE_URL; ?>tenant/tenant_maintenance.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_maintenance') !== false ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-tools mr-3"></i>
                            <span>Maintenance Request</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>tenant/tenant_termination_request.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo (strpos($_SERVER['PHP_SELF'], 'tenant_termination') !== false || strpos($_SERVER['PHP_SELF'], 'tenant_termination_request') !== false) ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-x-circle mr-3"></i>
                            <span>Lease Termination</span>
                        </a>
                        <a href="<?php echo SITE_URL; ?>tenant/tenant_faq.php" class="flex items-center px-6 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-700 rounded-lg transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'tenant_faq') !== false ? 'bg-gray-100 text-gray-800 font-medium' : ''; ?>">
                            <i class="bi bi-question-circle mr-3"></i>
                            <span>FAQ</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- Fallback (not logged in) -->
        <div class="px-3">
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
<?php if (function_exists('isLoggedIn') && isLoggedIn()): ?>
<div class="fixed inset-0 z-30 bg-gray-600 bg-opacity-75 hidden lg:hidden sidebar-overlay" id="sidebarOverlay"></div>
<?php endif; ?>

<!-- Sidebar Search Functionality -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('sidebarSearch');
    const clearButton = document.getElementById('clearSearch');
    const searchResults = document.getElementById('searchResults');
    const searchCount = document.getElementById('searchCount');
    
    if (!searchInput) {
        console.error('Sidebar search input not found');
        return;
    }
    
    // Wait for Alpine.js to be ready
    function waitForAlpine() {
        return new Promise((resolve) => {
            if (window.Alpine) {
                resolve();
            } else {
                setTimeout(() => waitForAlpine().then(resolve), 100);
            }
        });
    }
    
    function performSearch(searchTerm) {
        const sidebarLinks = document.querySelectorAll('.sidebar a[href]');
        const matchedSections = new Set();
        let matchCount = 0;
        
        if (searchTerm === '') {
            // Show all links and sections
            sidebarLinks.forEach(link => {
                link.style.display = 'flex';
            });
            document.querySelectorAll('.sidebar-section').forEach(section => {
                section.style.display = 'block';
            });
            
            // Hide search results
            if (searchResults) searchResults.classList.add('hidden');
            if (clearButton) clearButton.classList.add('hidden');
            return;
        }
        
        sidebarLinks.forEach(link => {
            const linkText = link.textContent.toLowerCase();
            const parentSection = link.closest('.sidebar-section');
            
            if (linkText.includes(searchTerm)) {
                link.style.display = 'flex';
                matchCount++;
                if (parentSection) {
                    matchedSections.add(parentSection);
                    parentSection.style.display = 'block';
                    
                    // Auto-expand sections with matching results
                    waitForAlpine().then(() => {
                        const toggleButton = parentSection.querySelector('button[\\@click]');
                        if (toggleButton && window.Alpine) {
                            try {
                                const alpineData = Alpine.$data(toggleButton);
                                if (alpineData && typeof alpineData.open !== 'undefined') {
                                    alpineData.open = true;
                                }
                            } catch (e) {
                                console.log('Could not expand section:', e);
                            }
                        }
                    });
                }
            } else {
                link.style.display = 'none';
            }
        });
        
        // Hide sections with no visible links
        document.querySelectorAll('.sidebar-section').forEach(section => {
            if (!matchedSections.has(section)) {
                const visibleLinks = section.querySelectorAll('a[href]:not([style*="display: none"])');
                if (visibleLinks.length === 0) {
                    section.style.display = 'none';
                }
            }
        });
        
        // Update search results display
        if (searchResults && searchCount) {
            searchCount.textContent = matchCount;
            if (matchCount > 0) {
                searchResults.classList.remove('hidden');
            } else {
                searchResults.classList.add('hidden');
            }
        }
        
        // Show/hide clear button
        if (clearButton) {
            if (searchTerm.length > 0) {
                clearButton.classList.remove('hidden');
            } else {
                clearButton.classList.add('hidden');
            }
        }
    }
    
    searchInput.addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase().trim();
        performSearch(searchTerm);
    });
    
    // Clear search functionality
    if (clearButton) {
        clearButton.addEventListener('click', function() {
            searchInput.value = '';
            performSearch('');
            searchInput.focus();
        });
    }
    
    // Clear search on escape
    searchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            this.value = '';
            performSearch('');
        }
    });
    
    // Add search placeholder animation
    searchInput.addEventListener('focus', function() {
        this.placeholder = 'Type to search...';
    });
    
    searchInput.addEventListener('blur', function() {
        if (this.value === '') {
            this.placeholder = 'Search menu...';
        }
    });
});
</script>