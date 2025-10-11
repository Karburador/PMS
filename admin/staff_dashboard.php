<?php
/**
 * eLease - Staff Dashboard
 * Staff-only dashboard with actionable insights
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require staff access
requireStaff();

$pageTitle = 'Staff Dashboard';

try {
    $db = Database::getInstance();

    // Weekly payments (last 7 days)
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0) as total
        FROM payments
        WHERE paid_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $stmt->execute();
    $weeklyPayments = (float)($stmt->fetch()['total'] ?? 0);

    // Maintenance stats
    $stmt = $db->prepare("
        SELECT
            COUNT(*) as total,
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_cnt,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_cnt,
            SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved_cnt,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed_cnt
        FROM maintenance_requests
    ");
    $stmt->execute();
    $maintenanceStats = $stmt->fetch() ?: [
        'total' => 0, 'open_cnt' => 0, 'in_progress_cnt' => 0, 'resolved_cnt' => 0, 'closed_cnt' => 0
    ];

    // Pending termination requests
    $stmt = $db->prepare("SELECT COUNT(*) AS cnt FROM lease_termination_requests WHERE status = 'pending'");
    $stmt->execute();
    $pendingTerminations = (int)($stmt->fetch()['cnt'] ?? 0);

    // Leases expiring in next 30 days
    $stmt = $db->prepare("
        SELECT COUNT(*) AS cnt
        FROM leases
        WHERE status = 'active'
          AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $leasesExpiring30d = (int)($stmt->fetch()['cnt'] ?? 0);

    // Accounts Receivable (overdue)
    $stmt = $db->prepare("
        SELECT
            SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) > 0 AND balance > 0 THEN balance ELSE 0 END) AS overdue_total,
            SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) > 0 AND balance > 0 THEN 1 ELSE 0 END) AS overdue_count
        FROM (
            SELECT 
                i.id,
                i.due_date,
                GREATEST(i.total_due - COALESCE(SUM(p.amount), 0), 0) AS balance
            FROM invoices i
            LEFT JOIN payments p ON p.invoice_id = i.id
            WHERE i.status IN ('unpaid', 'partial')
            GROUP BY i.id
        ) inv
    ");
    $stmt->execute();
    $ar = $stmt->fetch() ?: ['overdue_total' => 0.0, 'overdue_count' => 0];
    $overdueTotal = (float)($ar['overdue_total'] ?? 0.0);
    $overdueCount = (int)($ar['overdue_count'] ?? 0);

    // Recent maintenance (open / in_progress)
    $stmt = $db->prepare("
        SELECT
            mr.*,
            (SELECT u2.name FROM tenants t2 JOIN users u2 ON t2.user_id = u2.id WHERE t2.id = mr.tenant_id LIMIT 1) AS tenant_name,
            (SELECT u.unit_code FROM units u WHERE u.id = mr.unit_id LIMIT 1) AS unit_code
        FROM maintenance_requests mr
        WHERE mr.status IN ('open','in_progress')
        ORDER BY mr.created_at DESC
        LIMIT 10
    ");
    $stmt->execute();
    $recentMaintenance = $stmt->fetchAll();

    // Pending termination requests list
    $stmt = $db->prepare("
        SELECT id, lease_id, reason, status, created_at
        FROM lease_termination_requests
        WHERE status = 'pending'
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute();
    $pendingTermRequests = $stmt->fetchAll();

    // Today's Tasks and Priority Actions
    try {
        $stmt = $db->prepare("
            SELECT 
                'maintenance' as task_type,
                mr.id,
                mr.title,
                mr.description,
                mr.priority,
                mr.status,
                mr.created_at,
                u.unit_code,
                usr.name as tenant_name,
                p.name as property_name
            FROM maintenance_requests mr
            JOIN units u ON mr.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            LEFT JOIN tenants t ON mr.tenant_id = t.id
            LEFT JOIN users usr ON t.user_id = usr.id
            WHERE mr.status IN ('open', 'in_progress')
            AND DATE(mr.created_at) = CURDATE()
            
            UNION ALL
            
            SELECT 
                'lease_renewal' as task_type,
                l.id,
                CONCAT('Lease renewal for ', usr.name) as title,
                CONCAT('Unit: ', u.unit_code, ' - Expires: ', l.end_date) as description,
                CASE WHEN DATEDIFF(l.end_date, CURDATE()) <= 7 THEN 'high' ELSE 'medium' END as priority,
                'pending' as status,
                l.end_date as created_at,
                u.unit_code,
                usr.name as tenant_name,
                p.name as property_name
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            WHERE l.status = 'active'
            AND l.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            
            ORDER BY 
                CASE priority 
                    WHEN 'high' THEN 1 
                    WHEN 'medium' THEN 2 
                    WHEN 'low' THEN 3 
                END,
                created_at DESC
            LIMIT 15
        ");
        $stmt->execute();
        $todaysTasks = $stmt->fetchAll();
    } catch (Exception $e) {
        $todaysTasks = [];
    }
    
    // Maintenance Dashboard Data
    try {
        $stmt = $db->prepare("
            SELECT 
                mr.*,
                u.unit_code,
                p.name as property_name,
                usr.name as tenant_name,
                CASE 
                    WHEN mr.priority = 'high' THEN 1
                    WHEN mr.priority = 'medium' THEN 2
                    WHEN mr.priority = 'low' THEN 3
                    ELSE 4
                END as priority_order
            FROM maintenance_requests mr
            JOIN units u ON mr.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            LEFT JOIN tenants t ON mr.tenant_id = t.id
            LEFT JOIN users usr ON t.user_id = usr.id
            WHERE mr.status IN ('open', 'in_progress')
            ORDER BY priority_order, mr.created_at DESC
            LIMIT 20
        ");
        $stmt->execute();
        $maintenanceDashboard = $stmt->fetchAll();
    } catch (Exception $e) {
        $maintenanceDashboard = [];
    }
    
    // Overdue invoices list (top 10)
    $stmt = $db->prepare("
        SELECT 
            i.id AS invoice_id,
            i.due_date,
            i.lease_id,
            inv.balance,
            u.name AS tenant_name
        FROM (
            SELECT i.id, i.lease_id, i.due_date,
                   GREATEST(i.total_due - COALESCE(SUM(p.amount), 0), 0) AS balance
            FROM invoices i
            LEFT JOIN payments p ON p.invoice_id = i.id
            WHERE i.status IN ('unpaid','partial')
            GROUP BY i.id
        ) inv
        JOIN invoices i ON i.id = inv.id
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users u ON t.user_id = u.id
        WHERE inv.balance > 0 AND DATEDIFF(CURDATE(), i.due_date) > 0
        ORDER BY i.due_date ASC
        LIMIT 10
    ");
    $stmt->execute();
    $overdueInvoices = $stmt->fetchAll();

    // Additional Critical Alerts Data
    // New tenants added this week
    $stmt = $db->prepare("
        SELECT COUNT(*) AS new_tenants
        FROM tenants
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $stmt->execute();
    $newTenants = (int)($stmt->fetch()['new_tenants'] ?? 0);

    // New maintenance requests this week
    $stmt = $db->prepare("
        SELECT COUNT(*) AS new_maintenance
        FROM maintenance_requests
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $stmt->execute();
    $newMaintenance = (int)($stmt->fetch()['new_maintenance'] ?? 0);

    // Total active leases
    $stmt = $db->prepare("SELECT COUNT(*) AS active_leases FROM leases WHERE status = 'active'");
    $stmt->execute();
    $activeLeases = (int)($stmt->fetch()['active_leases'] ?? 0);

    // Total units count
    $stmt = $db->prepare("SELECT COUNT(*) AS total_units FROM units");
    $stmt->execute();
    $totalUnits = (int)($stmt->fetch()['total_units'] ?? 0);

    // Occupancy rate
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) AS total_units,
            COUNT(CASE WHEN status = 'occupied' THEN 1 END) AS occupied_units
        FROM units
    ");
    $stmt->execute();
    $occupancyData = $stmt->fetch();
    $occupiedUnits = (int)($occupancyData['occupied_units'] ?? 0);
    $occupancyRate = $totalUnits > 0 ? round(($occupiedUnits / $totalUnits) * 100, 1) : 0;

} catch (Exception $e) {
    $weeklyPayments = 0.0;
    $maintenanceStats = ['total' => 0, 'open_cnt' => 0, 'in_progress_cnt' => 0, 'resolved_cnt' => 0, 'closed_cnt' => 0];
    $pendingTerminations = 0;
    $leasesExpiring30d = 0;
    $overdueTotal = 0.0;
    $overdueCount = 0;
    $recentMaintenance = [];
    $pendingTermRequests = [];
    $overdueInvoices = [];
    $newTenants = 0;
    $newMaintenance = 0;
    $activeLeases = 0;
    $totalUnits = 0;
    $occupiedUnits = 0;
    $occupancyRate = 0.0;
}

include __DIR__ . '/../app/views/header.php';
?>
<div class="container mx-auto px-6 py-8">
  <!-- Header Section -->
  <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between mb-6 pb-4 border-b border-gray-200">
    <div class="mb-3 lg:mb-0">
      <h1 class="text-2xl font-bold text-gray-900 mb-1">
        <i class="bi bi-speedometer2 mr-2 text-blue-600"></i>Staff Dashboard
      </h1>
      <p class="text-sm text-gray-600">Operational overview and tasks</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="maintenance.php" class="inline-flex items-center px-3 py-2 bg-white border border-gray-300 rounded-lg text-xs font-medium text-gray-700 hover:bg-gray-50">
        <i class="bi bi-tools mr-1"></i>Maintenance
      </a>
      <a href="lease_termination_requests.php" class="inline-flex items-center px-3 py-2 bg-white border border-gray-300 rounded-lg text-xs font-medium text-gray-700 hover:bg-gray-50">
        <i class="bi bi-x-circle mr-1"></i>Terminations
      </a>
      <a href="invoices.php" class="inline-flex items-center px-3 py-2 bg-white border border-gray-300 rounded-lg text-xs font-medium text-gray-700 hover:bg-gray-50">
        <i class="bi bi-receipt mr-1"></i>Invoices
      </a>
    </div>
  </div>

      <?php displayFlashMessage(); ?>

  <!-- Compact Key Metrics -->
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
      <div class="flex items-center justify-between">
        <div>
          <p class="text-xs text-gray-500 mb-1">Open Maintenance</p>
          <p class="text-xl font-bold text-gray-900"><?php echo (int)($maintenanceStats['open_cnt'] ?? 0); ?></p>
        </div>
        <i class="bi bi-tools text-yellow-500 text-2xl"></i>
      </div>
    </div>
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
      <div class="flex items-center justify-between">
        <div>
          <p class="text-xs text-gray-500 mb-1">In Progress</p>
          <p class="text-xl font-bold text-gray-900"><?php echo (int)($maintenanceStats['in_progress_cnt'] ?? 0); ?></p>
        </div>
        <i class="bi bi-gear-fill text-blue-500 text-2xl"></i>
      </div>
    </div>
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
      <div class="flex items-center justify-between">
        <div>
          <p class="text-xs text-gray-500 mb-1">New Tenants</p>
          <p class="text-xl font-bold text-gray-900"><?php echo (int)($newTenants ?? 0); ?></p>
        </div>
        <i class="bi bi-people-fill text-green-500 text-2xl"></i>
      </div>
    </div>
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
      <div class="flex items-center justify-between">
        <div>
          <p class="text-xs text-gray-500 mb-1">Occupancy</p>
          <p class="text-xl font-bold text-gray-900"><?php echo $occupancyRate; ?>%</p>
        </div>
        <i class="bi bi-house-fill text-purple-500 text-2xl"></i>
      </div>
    </div>
  </div>

  <!-- Priority Tasks -->
  <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-6">
    <div class="px-4 py-3 border-b border-gray-200">
      <h5 class="text-sm font-semibold text-gray-900 flex items-center">
        <i class="bi bi-list-check mr-2 text-blue-600"></i>Priority Tasks
      </h5>
    </div>
    <div class="p-4">
      <?php if (empty($todaysTasks)): ?>
        <div class="text-center py-6">
          <i class="bi bi-check-circle text-green-500 text-3xl mb-2"></i>
          <p class="text-gray-500 text-sm">All caught up! Great work.</p>
        </div>
      <?php else: ?>
        <div class="space-y-3">
          <?php foreach (array_slice($todaysTasks, 0, 5) as $task): 
            $priorityColor = $task['priority'] === 'high' ? 'text-red-600' : ($task['priority'] === 'medium' ? 'text-yellow-600' : 'text-blue-600');
            $taskTypeIcon = $task['task_type'] === 'maintenance' ? 'bi-tools' : 'bi-file-earmark-text';
          ?>
            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
              <div class="flex items-center space-x-3">
                <i class="<?php echo $taskTypeIcon; ?> text-blue-600"></i>
                <div>
                  <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($task['title']); ?></p>
                  <p class="text-xs text-gray-500"><?php echo htmlspecialchars($task['property_name']); ?> - <?php echo htmlspecialchars($task['unit_code']); ?></p>
                </div>
              </div>
              <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $priorityColor; ?> bg-gray-100">
                <?php echo ucfirst($task['priority']); ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Maintenance Queue -->
  <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-6">
    <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
      <h5 class="text-sm font-semibold text-gray-900 flex items-center">
        <i class="bi bi-tools mr-2 text-yellow-500"></i>Maintenance Queue
      </h5>
      <a href="maintenance.php" class="text-xs text-blue-600 hover:text-blue-800">View All</a>
    </div>
    <div class="p-4">
      <?php if (!empty($maintenanceDashboard)): ?>
        <div class="space-y-3">
          <?php foreach (array_slice($maintenanceDashboard, 0, 5) as $request): 
            $priorityColor = $request['priority'] === 'high' ? 'text-red-600' : ($request['priority'] === 'medium' ? 'text-yellow-600' : 'text-blue-600');
            $statusColor = $request['status'] === 'open' ? 'text-gray-600' : ($request['status'] === 'in_progress' ? 'text-blue-600' : 'text-green-600');
          ?>
            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
              <div class="flex items-center space-x-3">
                <i class="bi bi-tools text-blue-600"></i>
                <div>
                  <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($request['title']); ?></p>
                  <p class="text-xs text-gray-500"><?php echo htmlspecialchars($request['property_name']); ?> - <?php echo htmlspecialchars($request['unit_code']); ?></p>
                </div>
              </div>
              <div class="flex items-center space-x-2">
                <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $priorityColor; ?> bg-gray-100">
                  <?php echo ucfirst($request['priority']); ?>
                </span>
                <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $statusColor; ?> bg-gray-100">
                  <?php echo ucfirst(str_replace('_', ' ', $request['status'])); ?>
                </span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="text-center py-6">
          <i class="bi bi-tools text-gray-400 text-3xl mb-2"></i>
          <p class="text-gray-500 text-sm">All maintenance tasks are up to date!</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Alerts & Quick Actions -->
  <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
    <!-- Overdue Invoices -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
      <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
        <h5 class="text-sm font-semibold text-gray-900 flex items-center">
          <i class="bi bi-exclamation-triangle mr-2 text-red-500"></i>Overdue Invoices
        </h5>
        <a href="invoices.php" class="text-xs text-blue-600 hover:text-blue-800">View All</a>
      </div>
      <div class="p-4">
        <?php if (empty($overdueInvoices)): ?>
          <p class="text-gray-500 text-center py-4 text-sm">No overdue invoices</p>
        <?php else: ?>
          <div class="space-y-2">
            <?php foreach (array_slice($overdueInvoices, 0, 3) as $inv): ?>
              <div class="flex items-center justify-between p-2 bg-red-50 rounded">
                <div>
                  <p class="text-sm font-medium text-gray-900">#<?php echo (int)$inv['invoice_id']; ?></p>
                  <p class="text-xs text-gray-500"><?php echo htmlspecialchars($inv['tenant_name'] ?? ''); ?></p>
                </div>
                <span class="text-sm font-semibold text-red-600">₱<?php echo number_format((float)($inv['balance'] ?? 0), 0); ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Critical Alerts -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
      <div class="px-4 py-3 border-b border-gray-200">
        <h5 class="text-sm font-semibold text-gray-900 flex items-center">
          <i class="bi bi-exclamation-circle mr-2 text-yellow-500"></i>Critical Alerts
        </h5>
      </div>
      <div class="p-4">
        <div class="space-y-3">
          <div class="flex items-center justify-between">
            <div class="flex items-center space-x-2">
              <i class="bi bi-calendar-x text-yellow-500"></i>
              <span class="text-sm text-gray-700">Leases Expiring (30d)</span>
            </div>
            <span class="text-lg font-bold text-yellow-600"><?php echo $leasesExpiring30d; ?></span>
          </div>
          <div class="flex items-center justify-between">
            <div class="flex items-center space-x-2">
              <i class="bi bi-x-circle text-red-500"></i>
              <span class="text-sm text-gray-700">Pending Terminations</span>
            </div>
            <span class="text-lg font-bold text-red-600"><?php echo $pendingTerminations; ?></span>
          </div>
          <div class="flex items-center justify-between">
            <div class="flex items-center space-x-2">
              <i class="bi bi-tools text-blue-500"></i>
              <span class="text-sm text-gray-700">Active Maintenance</span>
            </div>
            <span class="text-lg font-bold text-blue-600"><?php echo $maintenanceStats['open_cnt'] + $maintenanceStats['in_progress_cnt']; ?></span>
          </div>
        </div>
      </div>
    </div>
  </div>

</div>


<script>
// SIMPLE DROPDOWN FIX - Clean and reliable
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Simple dropdown fix starting...');
    
    // Debug: Check if elements exist
    const notificationBtn = document.getElementById('notificationsDropdown');
    const userBtn = document.getElementById('userDropdown');
    
    console.log('Notification button found:', !!notificationBtn);
    console.log('User button found:', !!userBtn);
    
    if (notificationBtn) {
        console.log('Notification button styles:', window.getComputedStyle(notificationBtn).display);
        console.log('Notification button visibility:', window.getComputedStyle(notificationBtn).visibility);
    }
    
    if (userBtn) {
        console.log('User button styles:', window.getComputedStyle(userBtn).display);
        console.log('User button visibility:', window.getComputedStyle(userBtn).visibility);
    }
    
    // Check header right section
    const headerRight = document.querySelector('.flex.items-center.space-x-4');
    console.log('Header right section found:', !!headerRight);
    if (headerRight) {
        console.log('Header right section styles:', window.getComputedStyle(headerRight).display);
    }
    
    // Disable Bootstrap dropdowns completely
    document.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(btn => {
        btn.removeAttribute('data-bs-toggle');
        btn.removeAttribute('data-bs-auto-close');
    });
    
    // Simple dropdown manager
    const DropdownManager = {
        openDropdown: null,
        
        open(menu) {
            // Close any open dropdown
            if (this.openDropdown && this.openDropdown !== menu) {
                this.close(this.openDropdown);
            }
            
            // Open the requested dropdown
            menu.style.display = 'block';
            this.openDropdown = menu;
            console.log('Dropdown opened');
        },
        
        close(menu) {
            if (menu) {
                menu.style.display = 'none';
                if (this.openDropdown === menu) {
                    this.openDropdown = null;
                }
                console.log('Dropdown closed');
            }
        },
        
        closeAll() {
            document.querySelectorAll('.dropdown-menu').forEach(menu => {
                menu.style.display = 'none';
            });
            this.openDropdown = null;
            console.log('All dropdowns closed');
        }
    };
    
    // Setup notification dropdown
    const notificationBtn = document.getElementById('notificationsDropdown');
    const notificationMenu = notificationBtn?.nextElementSibling;
    
    if (notificationBtn && notificationMenu) {
        // Force visibility
        notificationBtn.style.display = 'block';
        notificationBtn.style.visibility = 'visible';
        notificationBtn.style.opacity = '1';
        
        notificationBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            if (DropdownManager.openDropdown === notificationMenu) {
                DropdownManager.close(notificationMenu);
            } else {
                DropdownManager.open(notificationMenu);
            }
        });
    } else {
        console.error('Notification dropdown elements not found!');
    }
    
    // Setup user dropdown
    const userBtn = document.getElementById('userDropdown');
    const userMenu = userBtn?.nextElementSibling;
    
    if (userBtn && userMenu) {
        // Force visibility
        userBtn.style.display = 'block';
        userBtn.style.visibility = 'visible';
        userBtn.style.opacity = '1';
        
        userBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            if (DropdownManager.openDropdown === userMenu) {
                DropdownManager.close(userMenu);
            } else {
                DropdownManager.open(userMenu);
            }
        });
    } else {
        console.error('User dropdown elements not found!');
    }
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.relative') && !e.target.closest('.dropdown-menu')) {
            DropdownManager.closeAll();
        }
    });
    
    // Close dropdowns when clicking links
    document.querySelectorAll('.dropdown-menu a').forEach(link => {
        link.addEventListener('click', function() {
            DropdownManager.closeAll();
        });
    });
    
    // Enhanced CSS to ensure visibility
    const style = document.createElement('style');
    style.textContent = `
        /* Ensure header elements are visible */
        .flex.items-center.space-x-4 {
            display: flex !important;
            align-items: center !important;
            gap: 1rem !important;
        }
        
        /* Ensure notification bell is visible */
        #notificationsDropdown {
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
            cursor: pointer !important;
        }
        
        /* Ensure user dropdown is visible */
        #userDropdown {
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
            cursor: pointer !important;
        }
        
        /* Ensure right side of header is visible */
        .flex.items-center.space-x-4 > div {
            display: block !important;
            visibility: visible !important;
        }
        
        /* Dropdown menu styles */
        .dropdown-menu {
            display: none !important;
            position: absolute !important;
            z-index: 1000 !important;
            background: white !important;
            border: 1px solid #ddd !important;
            border-radius: 8px !important;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15) !important;
            min-width: 200px !important;
            top: 100% !important;
            left: 0 !important;
        }
        
        .dropdown-menu-end {
            right: 0 !important;
            left: auto !important;
        }
        
        [data-bs-toggle="dropdown"] {
            cursor: pointer !important;
        }
        
        .dropdown-menu a {
            display: block !important;
            padding: 8px 16px !important;
            color: #333 !important;
            text-decoration: none !important;
            cursor: pointer !important;
        }
        
        .dropdown-menu a:hover {
            background-color: #f5f5f5 !important;
        }
        
        /* Force header right section to be visible */
        header .flex.items-center.space-x-4 {
            display: flex !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
    `;
    document.head.appendChild(style);
    
    console.log('✅ Simple dropdown fix complete!');
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>