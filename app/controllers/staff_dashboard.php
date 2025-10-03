<?php
/**
 * eLease - Staff Dashboard
 * Staff-only dashboard with actionable insights
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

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

include __DIR__ . '/../views/header.php';
?>
<div class="container mx-auto px-6 py-8">
  <!-- Header Section -->
  <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between mb-8 pb-6 border-b border-gray-200">
    <div class="mb-4 lg:mb-0">
      <h1 class="text-3xl font-bold text-gray-900 mb-2">
        <i class="bi bi-speedometer2 mr-3 text-blue-600"></i>Staff Dashboard
      </h1>
      <p class="text-gray-600">Operational overview and tasks</p>
    </div>
    <div class="flex flex-wrap gap-3">
      <a href="maintenance.php" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <i class="bi bi-tools mr-2"></i>Maintenance
      </a>
      <a href="lease_termination_requests.php" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <i class="bi bi-x-circle mr-2"></i>Terminations
      </a>
      <a href="invoices.php" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <i class="bi bi-receipt mr-2"></i>Invoices
      </a>
    </div>
  </div>

      <?php displayFlashMessage(); ?>

  <!-- Staff Operational Metrics -->
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6 mb-8">
    <!-- Open Maintenance Card -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
      <div class="flex items-center mb-4">
        <div class="flex-shrink-0">
          <i class="bi bi-tools text-yellow-500 text-4xl"></i>
        </div>
        <div class="ml-4 flex-grow">
          <h6 class="text-sm font-medium text-gray-500 mb-1">Open Maintenance</h6>
          <h4 class="text-2xl font-bold text-gray-900"><?php echo (int)($maintenanceStats['open_cnt'] ?? 0); ?></h4>
        </div>
      </div>
      <p class="text-sm text-gray-500">Requires attention</p>
    </div>

    <!-- In Progress Card -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
      <div class="flex items-center mb-4">
        <div class="flex-shrink-0">
          <i class="bi bi-gear-fill text-blue-500 text-4xl"></i>
        </div>
        <div class="ml-4 flex-grow">
          <h6 class="text-sm font-medium text-gray-500 mb-1">In Progress</h6>
          <h4 class="text-2xl font-bold text-gray-900"><?php echo (int)($maintenanceStats['in_progress_cnt'] ?? 0); ?></h4>
        </div>
      </div>
      <p class="text-sm text-gray-500">Currently working</p>
    </div>

    <!-- New Tenants Card -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
      <div class="flex items-center mb-4">
        <div class="flex-shrink-0">
          <i class="bi bi-people-fill text-blue-600 text-4xl"></i>
        </div>
        <div class="ml-4 flex-grow">
          <h6 class="text-sm font-medium text-gray-500 mb-1">New Tenants</h6>
          <h4 class="text-2xl font-bold text-gray-900"><?php echo (int)($newTenants ?? 0); ?></h4>
        </div>
      </div>
      <p class="text-sm text-gray-500">This month</p>
    </div>
  </div>

  <!-- Today's Tasks and Priority Actions -->
  <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-8">
    <div class="px-6 py-4 border-b border-gray-200">
      <h5 class="text-lg font-semibold text-gray-900">
        <i class="bi bi-list-check mr-2 text-blue-600"></i>Today's Tasks & Priority Actions
      </h5>
    </div>
    <div class="p-6">
      <?php if (empty($todaysTasks)): ?>
        <div class="text-center py-12">
          <i class="bi bi-check-circle text-green-500 text-5xl mb-4"></i>
          <h5 class="text-gray-500 text-lg font-medium mb-2">No tasks for today</h5>
          <p class="text-gray-400">All caught up! Great work.</p>
        </div>
      <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <?php foreach ($todaysTasks as $task): 
            $priorityBorderColor = $task['priority'] === 'high' ? 'border-red-200' : ($task['priority'] === 'medium' ? 'border-yellow-200' : 'border-blue-200');
            $priorityBgColor = $task['priority'] === 'high' ? 'bg-red-50' : ($task['priority'] === 'medium' ? 'bg-yellow-50' : 'bg-blue-50');
            $priorityIcon = $task['priority'] === 'high' ? 'bi-exclamation-triangle-fill text-red-500' : ($task['priority'] === 'medium' ? 'bi-exclamation-circle-fill text-yellow-500' : 'bi-info-circle-fill text-blue-500');
            $taskTypeIcon = $task['task_type'] === 'maintenance' ? 'bi-tools' : 'bi-file-earmark-text';
            $priorityBadgeColor = $task['priority'] === 'high' ? 'bg-red-100 text-red-800' : ($task['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-blue-100 text-blue-800');
          ?>
            <div class="bg-white border-2 <?php echo $priorityBorderColor; ?> rounded-lg p-4 hover:shadow-md transition-shadow">
              <div class="flex items-start">
                <div class="flex-shrink-0 mr-3">
                  <i class="<?php echo $taskTypeIcon; ?> text-blue-600 text-xl"></i>
                </div>
                <div class="flex-grow">
                  <div class="flex justify-between items-start mb-2">
                    <h6 class="font-medium text-gray-900 text-sm"><?php echo htmlspecialchars($task['title']); ?></h6>
                    <i class="<?php echo $priorityIcon; ?> text-sm"></i>
                  </div>
                  <p class="text-gray-600 text-sm mb-3"><?php echo htmlspecialchars($task['description']); ?></p>
                  <div class="flex justify-between items-center">
                    <div class="text-xs text-gray-500">
                      <div class="flex items-center mb-1">
                        <i class="bi bi-building mr-1"></i><?php echo htmlspecialchars($task['property_name']); ?>
                      </div>
                      <div class="flex items-center">
                        <i class="bi bi-house mr-1"></i><?php echo htmlspecialchars($task['unit_code']); ?>
                      </div>
                    </div>
                    <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $priorityBadgeColor; ?>">
                      <?php echo ucfirst($task['priority']); ?>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Maintenance Dashboard -->
  <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-8">
    <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
      <h5 class="text-lg font-semibold text-gray-900">
        <i class="bi bi-tools mr-2 text-yellow-500"></i>Maintenance Dashboard
      </h5>
      <a href="maintenance.php" class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
        View All
      </a>
    </div>
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
          <tr>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Priority</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Request</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Property</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
          </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200">
          <?php if (!empty($maintenanceDashboard)): ?>
            <?php foreach ($maintenanceDashboard as $request): 
              $priorityBadgeColor = $request['priority'] === 'high' ? 'bg-red-100 text-red-800' : ($request['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-blue-100 text-blue-800');
              $statusBadgeColor = $request['status'] === 'open' ? 'bg-gray-100 text-gray-800' : ($request['status'] === 'in_progress' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800');
            ?>
            <tr class="hover:bg-gray-50">
              <td class="px-6 py-4 whitespace-nowrap">
                <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $priorityBadgeColor; ?>">
                  <?php echo ucfirst($request['priority']); ?>
                </span>
              </td>
              <td class="px-6 py-4">
                <div>
                  <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($request['title']); ?></div>
                  <?php if (!empty($request['description'])): ?>
                    <div class="text-sm text-gray-500"><?php echo htmlspecialchars(substr($request['description'], 0, 50)) . (strlen($request['description']) > 50 ? '...' : ''); ?></div>
                  <?php endif; ?>
                </div>
              </td>
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo htmlspecialchars($request['property_name']); ?></td>
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo htmlspecialchars($request['unit_code']); ?></td>
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo htmlspecialchars($request['tenant_name'] ?? 'N/A'); ?></td>
              <td class="px-6 py-4 whitespace-nowrap">
                <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $statusBadgeColor; ?>">
                  <?php echo ucfirst(str_replace('_', ' ', $request['status'])); ?>
                </span>
              </td>
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo formatDate($request['created_at']); ?></td>
              <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                <div class="flex space-x-2">
                  <button onclick="viewMaintenanceRequest(<?php echo $request['id']; ?>)" class="inline-flex items-center px-2 py-1 bg-blue-600 text-white text-xs font-medium rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <i class="bi bi-eye"></i>
                  </button>
                  <button onclick="updateMaintenanceStatus(<?php echo $request['id']; ?>)" class="inline-flex items-center px-2 py-1 bg-green-600 text-white text-xs font-medium rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500">
                    <i class="bi bi-check"></i>
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" class="px-6 py-12 text-center">
                <i class="bi bi-tools text-gray-400 text-4xl mb-4"></i>
                <h6 class="text-gray-500 text-lg font-medium mb-2">No maintenance requests</h6>
                <p class="text-gray-400">All maintenance tasks are up to date!</p>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Overdue Invoices Section -->
  <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-8">
    <div class="px-6 py-4 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-t-xl">
      <div class="flex justify-between items-center">
        <h5 class="text-lg font-semibold">
          <i class="bi bi-exclamation-triangle mr-2"></i>Overdue Invoices
        </h5>
        <a href="invoices.php" class="inline-flex items-center px-3 py-2 bg-white text-purple-700 text-sm font-medium rounded-lg hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-white">
          Go to Invoices
        </a>
      </div>
    </div>
    <div class="p-6">
      <?php if (empty($overdueInvoices)): ?>
        <p class="text-gray-500 text-center py-8">No overdue invoices.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
              <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
              <?php foreach ($overdueInvoices as $inv): ?>
                <tr class="hover:bg-gray-50">
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">#<?php echo (int)$inv['invoice_id']; ?></td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?php echo htmlspecialchars($inv['tenant_name'] ?? ''); ?></td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo formatDate($inv['due_date'] ?? null); ?></td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-red-600">₱<?php echo number_format((float)($inv['balance'] ?? 0), 2); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Critical Alerts KPI Section -->
  <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-8">
    <div class="px-6 py-4 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-t-xl">
      <h5 class="text-lg font-semibold">
        <i class="bi bi-exclamation-triangle mr-2"></i>Critical Alerts & KPIs
      </h5>
    </div>
    <div class="p-6">
      <!-- Critical Alerts Row -->
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
        <div class="text-center">
          <div class="text-3xl font-bold text-red-600 mb-2"><?php echo $newTenants; ?></div>
          <div class="text-sm font-medium text-gray-900 mb-1">New Tenants</div>
          <div class="text-xs text-gray-500 mb-3">This month</div>
          <a href="tenants.php" class="inline-flex items-center px-3 py-2 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500">
            View
          </a>
        </div>
        <div class="text-center">
          <div class="text-3xl font-bold text-yellow-600 mb-2"><?php echo $leasesExpiring30d; ?></div>
          <div class="text-sm font-medium text-gray-900 mb-1">Leases Expiring (30d)</div>
          <div class="text-xs text-gray-500 mb-3">Requires attention</div>
          <a href="leases.php?filter=expiring" class="inline-flex items-center px-3 py-2 bg-yellow-600 text-white text-xs font-medium rounded-lg hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-yellow-500">
            View
          </a>
        </div>
        <div class="text-center">
          <div class="text-3xl font-bold text-blue-600 mb-2"><?php echo $maintenanceStats['open_cnt'] + $maintenanceStats['in_progress_cnt']; ?></div>
          <div class="text-sm font-medium text-gray-900 mb-1">Active Maintenance</div>
          <div class="text-xs text-gray-500 mb-3">Open + In Progress</div>
          <a href="maintenance.php?filter=active" class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            View
          </a>
        </div>
        <div class="text-center">
          <div class="text-3xl font-bold text-gray-600 mb-2"><?php echo $pendingTerminations; ?></div>
          <div class="text-sm font-medium text-gray-900 mb-1">Pending Terminations</div>
          <div class="text-xs text-gray-500 mb-3">Awaiting action</div>
          <a href="lease_termination_requests.php" class="inline-flex items-center px-3 py-2 bg-gray-600 text-white text-xs font-medium rounded-lg hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500">
            View
          </a>
        </div>
      </div>
      
      <!-- Performance Metrics Row -->
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="text-center">
          <div class="text-3xl font-bold text-green-600 mb-2"><?php echo $activeLeases; ?></div>
          <div class="text-sm font-medium text-gray-900 mb-1">Active Leases</div>
          <div class="text-xs text-gray-500 mb-3">Currently running</div>
          <a href="leases.php" class="inline-flex items-center px-3 py-2 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500">
            View
          </a>
        </div>
        <div class="text-center">
          <div class="text-3xl font-bold text-blue-600 mb-2"><?php echo $occupancyRate; ?>%</div>
          <div class="text-sm font-medium text-gray-900 mb-1">Occupancy Rate</div>
          <div class="text-xs text-gray-500 mb-3"><?php echo $occupiedUnits; ?> of <?php echo $totalUnits; ?> units</div>
          <a href="units.php" class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            View
          </a>
        </div>
        <div class="text-center">
          <div class="text-3xl font-bold text-blue-600 mb-2"><?php echo $activeLeases; ?></div>
          <div class="text-sm font-medium text-gray-900 mb-1">Active Leases</div>
          <div class="text-xs text-gray-500 mb-3">Current contracts</div>
          <a href="leases.php" class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            View
          </a>
        </div>
        <div class="text-center">
          <div class="text-3xl font-bold text-yellow-600 mb-2"><?php echo $newMaintenance; ?></div>
          <div class="text-sm font-medium text-gray-900 mb-1">New Maintenance (7d)</div>
          <div class="text-xs text-gray-500 mb-3">This week</div>
          <a href="maintenance.php" class="inline-flex items-center px-3 py-2 bg-yellow-600 text-white text-xs font-medium rounded-lg hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-yellow-500">
            View
          </a>
        </div>
      </div>
    </div>
  </div>

      <!-- Quick Status Alerts -->
      <div class="row mb-4">
        <div class="col-md-6 mb-3">
          <div class="card text-white border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);">
            <div class="card-body">
              <div class="d-flex align-items-center">
                <div class="flex-shrink-0">
                  <i class="bi bi-calendar-x display-4 opacity-75"></i>
                </div>
                <div class="flex-grow-1 ms-3">
                  <h6 class="card-title mb-1 text-white">Leases Expiring</h6>
                  <h4 class="mb-0 fw-bold text-white"><?php echo (int)$leasesExpiring30d; ?></h4>
                  <small class="opacity-75 text-white">Next 30 days</small>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-md-6 mb-3">
          <div class="card text-white border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #e67e22 0%, #d35400 100%);">
            <div class="card-body">
              <div class="d-flex align-items-center">
                <div class="flex-shrink-0">
                  <i class="bi bi-exclamation-triangle display-4 opacity-75"></i>
                </div>
                <div class="flex-grow-1 ms-3">
                  <h6 class="card-title mb-1 text-white">Pending Terminations</h6>
                  <h4 class="mb-0 fw-bold text-white"><?php echo (int)$pendingTerminations; ?></h4>
                  <small class="opacity-75 text-white">Awaiting action</small>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Work Queues -->
      <div class="row mb-4">
        <div class="col-lg-6 mb-4">
          <div class="card border-0 shadow-sm">
            <div class="card-header py-3 text-white border-0" style="background: linear-gradient(135deg, #16a085 0%, #1abc9c 100%);">
              <h6 class="m-0 font-weight-bold text-white">Maintenance Queue</h6>
            </div>
            <div class="card-body">
              <?php if (empty($recentMaintenance)): ?>
                <p class="text-muted text-center mb-0">No open or in-progress maintenance requests.</p>
              <?php else: ?>
                <div class="table-responsive">
                  <table class="table table-sm table-hover align-middle">
                    <thead>
                      <tr>
                        <th>ID</th>
                        <th>Tenant</th>
                        <th>Unit</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Created</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($recentMaintenance as $m): ?>
                        <tr>
                          <td>#<?php echo (int)$m['id']; ?></td>
                          <td><?php echo htmlspecialchars($m['tenant_name'] ?? ''); ?></td>
                          <td><?php echo htmlspecialchars($m['unit_code'] ?? ''); ?></td>
                          <td><?php echo htmlspecialchars($m['title'] ?? ''); ?></td>
                          <td><?php echo getStatusBadge($m['status'] ?? ''); ?></td>
                          <td><small class="text-muted"><?php echo formatDateTime($m['created_at'] ?? null); ?></small></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="col-lg-6 mb-4">
          <div class="card border-0 shadow-sm">
            <div class="card-header py-3 text-white border-0" style="background: linear-gradient(135deg, #8e44ad 0%, #9b59b6 100%);">
              <h6 class="m-0 font-weight-bold text-white">Pending Lease Terminations</h6>
            </div>
            <div class="card-body">
              <?php if (empty($pendingTermRequests)): ?>
                <p class="text-muted text-center mb-0">No pending termination requests.</p>
              <?php else: ?>
                <div class="table-responsive">
                  <table class="table table-sm table-hover align-middle">
                    <thead>
                      <tr>
                        <th>ID</th>
                        <th>Lease</th>
                        <th>Reason</th>
                        <th>Requested</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($pendingTermRequests as $r): ?>
                        <tr>
                          <td>#<?php echo (int)$r['id']; ?></td>
                          <td><?php echo (int)$r['lease_id']; ?></td>
                          <td><?php echo htmlspecialchars(truncate($r['reason'] ?? '', 60)); ?></td>
                          <td><small class="text-muted"><?php echo formatDateTime($r['created_at'] ?? null); ?></small></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>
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

<?php include __DIR__ . '/../views/footer.php'; ?>