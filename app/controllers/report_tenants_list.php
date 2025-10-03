<?php
/**
 * Tenant List Report
 * Comprehensive directory of all tenants with contact information and lease details
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'List of All Tenants';

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$property_id = $_GET['property_id'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

try {
    $db = Database::getInstance();
    
    // Build search query
    $whereClause = '';
    $params = [];
    
    if (!empty($search)) {
        $whereClause = "WHERE (usr.name LIKE ? OR usr.email LIKE ? OR usr.phone LIKE ?)";
        $searchTerm = "%$search%";
        $params = [$searchTerm, $searchTerm, $searchTerm];
    }
    
    if (!empty($status)) {
        $whereClause = empty($whereClause) ? "WHERE l.status = ?" : $whereClause . " AND l.status = ?";
        $params[] = $status;
    }
    
    if (!empty($property_id)) {
        $whereClause = empty($whereClause) ? "WHERE u.property_id = ?" : $whereClause . " AND u.property_id = ?";
        $params[] = $property_id;
    }
    
    // Get total count
    $countSql = "
        SELECT COUNT(DISTINCT t.id) as total 
        FROM tenants t
        JOIN users usr ON t.user_id = usr.id
        LEFT JOIN leases l ON t.id = l.tenant_id
        LEFT JOIN units u ON l.unit_id = u.id
        $whereClause
    ";
    $stmt = $db->prepare($countSql);
    $stmt->execute($params);
    $totalTenants = $stmt->fetch()['total'];
    
    $totalPages = ceil($totalTenants / $limit);
    
    // Get tenants with comprehensive information
    $sql = "
        SELECT 
            t.id as tenant_id,
            usr.name as tenant_name,
            usr.email as tenant_email,
            usr.phone as tenant_phone,
            usr.created_at as tenant_since,
            
            -- Current lease information
            l.id as lease_id,
            l.status as lease_status,
            l.start_date as lease_start,
            l.end_date as lease_end,
            l.rent_amount as monthly_rent,
            l.deposit_amount as security_deposit,
            
            -- Unit and property information
            u.unit_code,
            u.status as unit_status,
            p.name as property_name,
            p.property_type,
            p.address as property_address,
            
            -- Payment information
            (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status = 'paid') as paid_invoices,
            (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as unpaid_invoices,
            (SELECT SUM(i.total_due - COALESCE(pay.total_paid, 0)) 
             FROM invoices i 
             LEFT JOIN (SELECT invoice_id, SUM(amount) as total_paid FROM payments GROUP BY invoice_id) pay ON pay.invoice_id = i.id 
             WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as outstanding_amount,
             
            -- Lease duration
            DATEDIFF(CURDATE(), l.start_date) as lease_duration_days,
            DATEDIFF(l.end_date, CURDATE()) as days_remaining
            
        FROM tenants t
        JOIN users usr ON t.user_id = usr.id
        LEFT JOIN leases l ON t.id = l.tenant_id AND l.status = 'active'
        LEFT JOIN units u ON l.unit_id = u.id
        LEFT JOIN properties p ON u.property_id = p.id
        $whereClause
        ORDER BY usr.name ASC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($params, [$limit, $offset]));
    $tenants = $stmt->fetchAll();
    
    // Get properties for filter dropdown
    $stmt = $db->prepare("SELECT id, name FROM properties ORDER BY name");
    $stmt->execute();
    $properties = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load tenant data: ' . $e->getMessage());
    $tenants = [];
    $totalTenants = 0;
    $totalPages = 1;
    $properties = [];
}

include __DIR__ . '/../views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-person-lines-fill mr-2 text-primary-600"></i>
                    List of All Tenants
                </h1>
                <p class="mt-1 text-xs text-gray-600">
                    Comprehensive directory of all tenants with contact information and lease details
                </p>
            </div>
            <div class="mt-2 sm:mt-0 flex space-x-2">
                <a href="reports.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Reports
                </a>
                <button onclick="window.print()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-printer mr-1"></i>
                    Print Report
                </button>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-4 py-2">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Search and Filter Section -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-primary-600 to-primary-800 rounded-t-xl">
                <h3 class="text-base font-semibold text-white flex items-center">
                    <i class="bi bi-funnel mr-2"></i>
                    Search & Filters
                </h3>
            </div>
            <div class="p-4">
                <form method="GET" class="space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Search Tenants</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <i class="bi bi-search text-gray-400 text-sm"></i>
                                </div>
                                <input type="text" name="search" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-sm" 
                                       placeholder="Search by name, email, or phone..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Lease Status</label>
                            <select name="status" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">All Statuses</option>
                                <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="ended" <?php echo $status === 'ended' ? 'selected' : ''; ?>>Ended</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Property</label>
                            <select name="property_id" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">All Properties</option>
                                <?php foreach ($properties as $property): ?>
                                    <option value="<?php echo $property['id']; ?>" <?php echo $property_id == $property['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($property['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="flex items-end">
                            <button type="submit" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                                <i class="bi bi-search mr-1"></i>
                                Search
                            </button>
                        </div>
                    </div>
                </form>
                
                <!-- Results Summary -->
                <div class="mt-3 flex justify-between items-center">
                    <span class="text-sm text-gray-600">
                        Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalTenants); ?> 
                        of <?php echo $totalTenants; ?> tenants
                    </span>
                    <?php if (!empty($search) || !empty($status) || !empty($property_id)): ?>
                        <a href="report_tenants_list.php" class="text-sm text-primary-600 hover:text-primary-700">
                            <i class="bi bi-x-circle mr-1"></i>Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Tenants List -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-people text-primary-600 mr-2"></i>
                    Tenant Directory
                </h3>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full table-modern">
                    <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                        <tr>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-person text-gray-500 text-xs"></i>
                                    <span class="text-xs">Tenant</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-building text-gray-500 text-xs"></i>
                                    <span class="text-xs">Property & Unit</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-calendar text-gray-500 text-xs"></i>
                                    <span class="text-xs">Lease Period</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                    <span class="text-xs">Rent</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-credit-card text-gray-500 text-xs"></i>
                                    <span class="text-xs">Payment Status</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-flag text-gray-500 text-xs"></i>
                                    <span class="text-xs">Lease Status</span>
                                </div>
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center justify-center space-x-1">
                                    <i class="bi bi-gear text-gray-500 text-xs"></i>
                                    <span class="text-xs">Actions</span>
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        <?php if (empty($tenants)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center">
                                        <i class="bi bi-person-x text-4xl text-gray-400 mb-2"></i>
                                        <h3 class="text-lg font-medium text-gray-900 mb-1">No Tenants Found</h3>
                                        <p class="text-sm text-gray-500">
                                            <?php echo (!empty($search) || !empty($status) || !empty($property_id)) ? 
                                                'No tenants match your search criteria.' : 
                                                'No tenants have been registered yet.'; ?>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($tenants as $tenant): ?>
                                <tr class="hover:bg-gradient-to-r hover:from-blue-50/30 hover:to-indigo-50/30 transition-all duration-200 group">
                                    <!-- Tenant Information -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="text-xs font-bold text-gray-900 group-hover:text-blue-600 transition-colors">
                                                <?php echo htmlspecialchars($tenant['tenant_name']); ?>
                                            </div>
                                            <div class="text-xs text-gray-500 mt-1">
                                                <i class="bi bi-envelope mr-1 text-xs"></i>
                                                <?php echo htmlspecialchars($tenant['tenant_email']); ?>
                                            </div>
                                            <?php if (!empty($tenant['tenant_phone'])): ?>
                                                <div class="text-xs text-gray-500">
                                                    <i class="bi bi-telephone mr-1 text-xs"></i>
                                                    <?php echo htmlspecialchars($tenant['tenant_phone']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <div class="text-xs text-gray-400 mt-1">
                                                <i class="bi bi-calendar-plus mr-1 text-xs"></i>
                                                Since <?php echo date('M Y', strtotime($tenant['tenant_since'])); ?>
                                            </div>
                                        </div>
                                    </td>
                                    
                                    <!-- Property & Unit -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <?php if (!empty($tenant['unit_code'])): ?>
                                                <div class="text-xs font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['unit_code']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($tenant['property_name']); ?></div>
                                                <div class="text-xs text-gray-500">
                                                    <i class="bi bi-building mr-1 text-xs"></i>
                                                    <?php echo ucfirst($tenant['property_type']); ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="text-xs text-gray-500 italic">No active lease</div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Lease Period -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <?php if (!empty($tenant['lease_start'])): ?>
                                                <div class="text-xs font-semibold text-gray-900"><?php echo formatDate($tenant['lease_start']); ?></div>
                                                <div class="text-xs text-gray-500">to <?php echo $tenant['lease_end'] ? formatDate($tenant['lease_end']) : 'Open-ended'; ?></div>
                                                <?php if ($tenant['days_remaining'] > 0 && $tenant['days_remaining'] <= 30): ?>
                                                    <div class="text-xs text-yellow-600 mt-1">
                                                        <i class="bi bi-clock mr-1 text-xs"></i>
                                                        <?php echo $tenant['days_remaining']; ?> days left
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div class="text-xs text-gray-500 italic">No active lease</div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Rent -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <?php if (!empty($tenant['monthly_rent'])): ?>
                                                <div class="text-xs font-bold text-gray-900">₱<?php echo number_format($tenant['monthly_rent'], 0); ?></div>
                                                <div class="text-xs text-gray-500">per month</div>
                                                <?php if (!empty($tenant['security_deposit'])): ?>
                                                    <div class="text-xs text-gray-500">
                                                        <i class="bi bi-shield-check mr-1 text-xs"></i>
                                                        ₱<?php echo number_format($tenant['security_deposit'], 0); ?> deposit
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div class="text-xs text-gray-500 italic">No active lease</div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Payment Status -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <?php 
                                            $outstandingAmount = $tenant['outstanding_amount'] ?? 0;
                                            $paidInvoices = $tenant['paid_invoices'] ?? 0;
                                            $unpaidInvoices = $tenant['unpaid_invoices'] ?? 0;
                                            
                                            if ($outstandingAmount > 0): ?>
                                                <div class="text-xs font-bold text-red-600">₱<?php echo number_format($outstandingAmount, 0); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo $unpaidInvoices; ?> unpaid</div>
                                                <div class="mt-1">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 border border-red-200">
                                                        <i class="bi bi-exclamation-triangle mr-1 text-xs"></i>
                                                        Outstanding
                                                    </span>
                                                </div>
                                            <?php elseif ($paidInvoices > 0): ?>
                                                <div class="text-xs font-bold text-green-600">Up to date</div>
                                                <div class="text-xs text-gray-500"><?php echo $paidInvoices; ?> paid</div>
                                                <div class="mt-1">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 border border-green-200">
                                                        <i class="bi bi-check-circle mr-1 text-xs"></i>
                                                        Current
                                                    </span>
                                                </div>
                                            <?php else: ?>
                                                <div class="text-xs text-gray-500 italic">No invoices</div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Lease Status -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="flex flex-col items-center">
                                            <?php if (!empty($tenant['lease_status'])): ?>
                                                <?php
                                                $statusClass = '';
                                                $statusText = '';
                                                $statusIcon = '';
                                                
                                                switch ($tenant['lease_status']) {
                                                    case 'active':
                                                        $statusClass = 'bg-green-100 text-green-800 border-green-200';
                                                        $statusText = 'Active';
                                                        $statusIcon = 'check-circle';
                                                        break;
                                                    case 'ended':
                                                        $statusClass = 'bg-gray-100 text-gray-800 border-gray-200';
                                                        $statusText = 'Ended';
                                                        $statusIcon = 'stop-circle';
                                                        break;
                                                    default:
                                                        $statusClass = 'bg-gray-100 text-gray-800 border-gray-200';
                                                        $statusText = ucfirst($tenant['lease_status']);
                                                        $statusIcon = 'circle';
                                                }
                                                ?>
                                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium border <?php echo $statusClass; ?>">
                                                    <i class="bi bi-<?php echo $statusIcon; ?> mr-1 text-xs"></i>
                                                    <?php echo $statusText; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium border bg-gray-100 text-gray-800 border-gray-200">
                                                    <i class="bi bi-dash-circle mr-1 text-xs"></i>
                                                    No Lease
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <!-- Actions -->
                                    <td class="px-3 py-3 whitespace-normal text-center">
                                        <div class="d-flex flex-column align-items-center">
                                            <!-- First Row: View Details and View Tenant -->
                                            <div class="d-flex mb-1">
                                                <?php if (!empty($tenant['lease_id'])): ?>
                                                    <a href="lease_view.php?id=<?php echo $tenant['lease_id']; ?>" class="btn btn-sm btn-outline-primary me-1" title="View Lease">
                                                        <i class="bi bi-eye" style="font-size: 1rem;"></i>
                                                    </a>
                                                <?php endif; ?>
                                                <a href="tenant_view.php?id=<?php echo $tenant['tenant_id']; ?>" class="btn btn-sm btn-outline-info" title="View Tenant">
                                                    <i class="bi bi-person" style="font-size: 1rem;"></i>
                                                </a>
                                            </div>
                                            
                                            <!-- Second Row: Payments and Contact -->
                                            <div class="d-flex">
                                                <?php if (!empty($tenant['lease_id'])): ?>
                                                    <a href="payments.php?lease_id=<?php echo $tenant['lease_id']; ?>" class="btn btn-sm btn-outline-success me-1" title="View Payments">
                                                        <i class="bi bi-credit-card" style="font-size: 1rem;"></i>
                                                    </a>
                                                <?php endif; ?>
                                                <a href="mailto:<?php echo htmlspecialchars($tenant['tenant_email']); ?>" class="btn btn-sm btn-outline-warning" title="Send Email">
                                                    <i class="bi bi-envelope" style="font-size: 1rem;"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="px-4 py-3 border-t border-gray-200">
                    <nav class="flex items-center justify-between">
                        <div class="flex-1 flex justify-between sm:hidden">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>&property_id=<?php echo urlencode($property_id); ?>" 
                                   class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                    Previous
                                </a>
                            <?php endif; ?>
                            <?php if ($page < $totalPages): ?>
                                <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>&property_id=<?php echo urlencode($property_id); ?>" 
                                   class="ml-3 relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                    Next
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm text-gray-700">
                                    Showing page <span class="font-medium"><?php echo $page; ?></span> of <span class="font-medium"><?php echo $totalPages; ?></span>
                                </p>
                            </div>
                            <div>
                                <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                        <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>&property_id=<?php echo urlencode($property_id); ?>" 
                                           class="relative inline-flex items-center px-4 py-2 border text-sm font-medium <?php echo $i === $page ? 'z-10 bg-primary-50 border-primary-500 text-primary-600' : 'bg-white border-gray-300 text-gray-500 hover:bg-gray-50'; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    <?php endfor; ?>
                                </nav>
                            </div>
                        </div>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
/* Enhanced Table Styling */
.table-modern {
    border-radius: 0.75rem;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    width: 100%;
    table-layout: auto;
    max-width: 100%;
}

.table-modern thead th {
    background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    border-bottom: 2px solid #e2e8f0;
    font-weight: 700;
    color: #374151;
    padding: 0.5rem;
    position: relative;
    white-space: nowrap;
}

.table-modern tbody td {
    padding: 0.5rem;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: top;
    word-wrap: break-word;
    word-break: break-word;
}

.table-modern tbody tr {
    transition: all 0.2s ease;
}

/* Alternating row colors */
.table-modern tbody tr:nth-child(odd) {
    background-color: #f8f9fa;
}

.table-modern tbody tr:nth-child(even) {
    background-color: #ffffff;
}

.table-modern tbody tr:hover {
    background: linear-gradient(135deg, rgba(59, 130, 246, 0.1) 0%, rgba(139, 92, 246, 0.1) 100%) !important;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }
    
    .table-modern {
        box-shadow: none;
        border: 1px solid #ddd;
    }
    
    .table-modern tbody tr:hover {
        background: #f8f9fa !important;
        transform: none;
        box-shadow: none;
    }
}
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>

