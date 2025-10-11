<?php
/**
 * eLease - Leases Management
 * Admin page for managing rental leases
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Leases Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'terminate':
                $id = $_POST['id'] ?? 0;
                $final_water_reading = floatval($_POST['final_water_reading'] ?? 0);
                $move_out_condition = trim($_POST['move_out_condition'] ?? '');
                $security_deposit_return = floatval($_POST['security_deposit_return'] ?? 0);
                $final_billing_amount = floatval($_POST['final_billing_amount'] ?? 0);
                $move_out_notes = trim($_POST['move_out_notes'] ?? '');
                
                // Simplified validation - only essential fields
                $errors = [];
                if ($final_water_reading < 0) $errors[] = 'Final water reading cannot be negative.';
                if ($security_deposit_return < 0) $errors[] = 'Security deposit return amount cannot be negative.';
                if ($final_billing_amount < 0) $errors[] = 'Final billing amount cannot be negative.';
                if (empty($move_out_condition)) $errors[] = 'Unit condition is required.';
                
                if (empty($errors)) {
                    try {
                        $db = Database::getInstance();
                        $db->getConnection()->beginTransaction();
                        
                        // Get lease details for logging
                        $stmt = $db->prepare("
                            SELECT l.*, t.id as tenant_id, u.unit_code, usr.name as tenant_name
                            FROM leases l
                            JOIN tenants t ON l.tenant_id = t.id
                            JOIN units u ON l.unit_id = u.id
                            JOIN users usr ON t.user_id = usr.id
                            WHERE l.id = ?
                        ");
                        $stmt->execute([$id]);
                        $leaseDetails = $stmt->fetch();
                        
                        if (!$leaseDetails) {
                            throw new Exception('Lease not found.');
                        }
                        
                        // Update lease with termination details
                        $stmt = $db->prepare("
                            UPDATE leases SET 
                                status = 'ended',
                                end_date = CURDATE(),
                                final_water_reading = ?,
                                move_out_condition = ?,
                                security_deposit_return = ?,
                                final_billing_amount = ?,
                                move_out_notes = ?,
                                checklist_items = ?,
                                updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $final_water_reading, $move_out_condition, $security_deposit_return,
                            $final_billing_amount, $move_out_notes, json_encode($checklist_items), $id
                        ]);
                        
                        // Clear tenant's unit assignment
                        $stmt = $db->prepare("UPDATE tenants SET unit_id = NULL WHERE id = ?");
                        $stmt->execute([$leaseDetails['tenant_id']]);
                        
                        // Update unit status to available
                        $stmt = $db->prepare("UPDATE units SET status = 'available' WHERE id = ?");
                        $stmt->execute([$leaseDetails['unit_id']]);
                        
                        // Handle outstanding invoices
                        $stmt = $db->prepare("
                            SELECT id, invoice_no, total_due, status 
                            FROM invoices 
                            WHERE lease_id = ? AND status IN ('unpaid', 'partial')
                        ");
                        $stmt->execute([$id]);
                        $outstandingInvoices = $stmt->fetchAll();
                        
                        if (!empty($outstandingInvoices)) {
                            $totalOutstanding = array_sum(array_column($outstandingInvoices, 'total_due'));
                            
                            // Update invoices to void status
                            $stmt = $db->prepare("
                                UPDATE invoices 
                                SET status = 'void', 
                                    notes = CONCAT(COALESCE(notes, ''), '\n\nVOIDED: Lease terminated on ', CURDATE()),
                                    updated_at = NOW()
                                WHERE lease_id = ? AND status IN ('unpaid', 'partial')
                            ");
                            $stmt->execute([$id]);
                            
                            // Create ledger entry for voided invoices
                            $stmt = $db->prepare("
                                INSERT INTO ledger_entries (lease_id, type, description, amount, created_at)
                                VALUES (?, 'payment', ?, ?, NOW())
                            ");
                            $stmt->execute([$id, "VOIDED INVOICES: " . count($outstandingInvoices) . " invoices totaling ₱" . number_format($totalOutstanding, 2), -$totalOutstanding]);
                        }
                        
                        // Create termination ledger entry
                        $stmt = $db->prepare("
                            INSERT INTO ledger_entries (lease_id, type, description, amount, created_at)
                            VALUES (?, 'payment', ?, 0, NOW())
                        ");
                        $stmt->execute([$id, "LEASE TERMINATION: " . $move_out_condition]);
                        
                        $db->getConnection()->commit();
                        
                        // Simplified termination logging
                        $terminationData = [
                            'type' => 'normal',
                            'water_reading' => $final_water_reading,
                            'condition' => $move_out_condition,
                            'deposit_return' => $security_deposit_return,
                            'final_billing' => $final_billing_amount,
                            'notes' => $move_out_notes
                        ];
                        logLeaseTermination($id, $_SESSION['user_id'], $terminationData);
                        
                        $invoiceMessage = !empty($outstandingInvoices) ? 
                            " Voided " . count($outstandingInvoices) . " outstanding invoices." : "";
                        
                        logAction($_SESSION['user_id'], 'end', 'leases', $id, 
                            "Terminated lease for {$leaseDetails['tenant_name']} in {$leaseDetails['unit_code']}. " .
                            "Move-out condition: {$move_out_condition}" . $invoiceMessage
                        );
                        
                        setFlashMessage('success', 'Lease terminated successfully.' . $invoiceMessage);
                        header('Location: leases.php');
                        exit;
                    } catch (Exception $e) {
                        if (isset($db)) {
                            $db->getConnection()->rollBack();
                        }
                        setFlashMessage('error', 'Failed to terminate lease: ' . $e->getMessage());
                    }
                } else {
                    setFlashMessage('error', implode('<br>', $errors));
                }
                break;
                
            case 'force_terminate':
                $id = $_POST['id'] ?? 0;
                $force_reason = trim($_POST['force_reason'] ?? '');
                $admin_confirmation = $_POST['admin_confirmation'] ?? '';
                
                // Validation for force terminate
                $errors = [];
                if (empty($force_reason)) $errors[] = 'Force termination reason is required.';
                if ($admin_confirmation !== 'FORCE_TERMINATE') $errors[] = 'Admin confirmation code is incorrect.';
                
                if (empty($errors)) {
                    try {
                        $db = Database::getInstance();
                        $db->getConnection()->beginTransaction();
                        
                        // Get lease details for logging
                        $stmt = $db->prepare("
                            SELECT l.*, t.id as tenant_id, u.unit_code, usr.name as tenant_name
                            FROM leases l
                            JOIN tenants t ON l.tenant_id = t.id
                            JOIN units u ON l.unit_id = u.id
                            JOIN users usr ON t.user_id = usr.id
                            WHERE l.id = ?
                        ");
                        $stmt->execute([$id]);
                        $leaseDetails = $stmt->fetch();
                        
                        if (!$leaseDetails) {
                            throw new Exception('Lease not found.');
                        }
                        
                        // Force terminate lease with minimal data
                        $stmt = $db->prepare("
                            UPDATE leases SET 
                                status = 'ended',
                                end_date = CURDATE(),
                                updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$id]);
                        
                        // Clear tenant's unit assignment
                        $stmt = $db->prepare("UPDATE tenants SET unit_id = NULL WHERE id = ?");
                        $stmt->execute([$leaseDetails['tenant_id']]);
                        
                        // Update unit status to available
                        $stmt = $db->prepare("UPDATE units SET status = 'available' WHERE id = ?");
                        $stmt->execute([$leaseDetails['unit_id']]);
                        
                        // Handle outstanding invoices for force termination
                        $stmt = $db->prepare("
                            SELECT id, invoice_no, total_due, status 
                            FROM invoices 
                            WHERE lease_id = ? AND status IN ('unpaid', 'partial')
                        ");
                        $stmt->execute([$id]);
                        $outstandingInvoices = $stmt->fetchAll();
                        
                        if (!empty($outstandingInvoices)) {
                            $totalOutstanding = array_sum(array_column($outstandingInvoices, 'total_due'));
                            
                            // Update invoices to void status
                            $stmt = $db->prepare("
                                UPDATE invoices 
                                SET status = 'void', 
                                    notes = CONCAT(COALESCE(notes, ''), '\n\nFORCE VOIDED: Lease force terminated on ', CURDATE(), ' - ', ?),
                                    updated_at = NOW()
                                WHERE lease_id = ? AND status IN ('unpaid', 'partial')
                            ");
                            $stmt->execute([$force_reason, $id]);
                            
                            // Create ledger entry for voided invoices
                            $stmt = $db->prepare("
                                INSERT INTO ledger_entries (lease_id, type, description, amount, created_at)
                                VALUES (?, 'payment', ?, ?, NOW())
                            ");
                            $stmt->execute([$id, "FORCE VOIDED INVOICES: " . count($outstandingInvoices) . " invoices totaling ₱" . number_format($totalOutstanding, 2), -$totalOutstanding]);
                        }
                        
                        // Create force termination ledger entry
                        $stmt = $db->prepare("
                            INSERT INTO ledger_entries (lease_id, type, description, amount, created_at)
                            VALUES (?, 'payment', ?, 0, NOW())
                        ");
                        $stmt->execute([$id, "FORCE TERMINATION: " . $force_reason]);
                        
                        $db->getConnection()->commit();
                        
                        $invoiceMessage = !empty($outstandingInvoices) ? 
                            " Force voided " . count($outstandingInvoices) . " outstanding invoices." : "";
                        
                        logAction($_SESSION['user_id'], 'force_end', 'leases', $id, 
                            "FORCE TERMINATED lease for {$leaseDetails['tenant_name']} in {$leaseDetails['unit_code']}. " .
                            "Reason: {$force_reason}" . $invoiceMessage
                        );
                        
                        setFlashMessage('success', 'Lease force terminated successfully. This action has been logged for audit purposes.' . $invoiceMessage);
                        header('Location: leases.php');
                        exit;
                    } catch (Exception $e) {
                        if (isset($db)) {
                            $db->getConnection()->rollBack();
                        }
                        setFlashMessage('error', 'Failed to force terminate lease: ' . $e->getMessage());
                    }
                } else {
                    setFlashMessage('error', implode('<br>', $errors));
                }
                break;
        }
    }
}

// Get leases list with search and pagination
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

try {
    $db = Database::getInstance();
    
    // Build search query
    $whereClause = '';
    $params = [];
    
    if (!empty($search)) {
        $whereClause = "WHERE usr.name LIKE ? OR u.unit_code LIKE ?";
        $searchTerm = "%$search%";
        $params = [$searchTerm, $searchTerm];
    }
    
    if (!empty($status)) {
        $whereClause = empty($whereClause) ? "WHERE l.status = ?" : $whereClause . " AND l.status = ?";
        $params[] = $status;
    }
    
    // Get total count
    $countSql = "
        SELECT COUNT(*) as total 
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN units u ON l.unit_id = u.id
        JOIN users usr ON t.user_id = usr.id
        $whereClause
    ";
    $stmt = $db->prepare($countSql);
    $stmt->execute($params);
    $totalLeases = $stmt->fetch()['total'];
    
    $totalPages = ceil($totalLeases / $limit);
    
    // Get leases with enhanced data including payment and performance metrics
    $sql = "
        SELECT l.*, 
               usr.name as tenant_name,
               usr.email as tenant_email,
               usr.phone as tenant_phone,
               u.unit_code,
               l.rent_amount as monthly_rent,
               l.initial_water_reading,
               l.end_date,
               l.deposit_amount,
               DATEDIFF(l.end_date, CURDATE()) as days_remaining,
               CASE 
                   WHEN l.status = 'active' AND l.end_date < CURDATE() THEN 'expired'
                   WHEN l.status = 'active' AND DATEDIFF(l.end_date, CURDATE()) <= 30 THEN 'expiring_soon'
                   ELSE l.status 
               END as display_status,
               
               /* Payment Performance */
               (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status = 'paid') as paid_invoices,
               (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as unpaid_invoices,
               (SELECT SUM(i.total_due - COALESCE(p.total_paid, 0)) FROM invoices i LEFT JOIN (SELECT invoice_id, SUM(amount) as total_paid FROM payments GROUP BY invoice_id) p ON p.invoice_id = i.id WHERE i.lease_id = l.id AND i.status IN ('unpaid', 'partial')) as outstanding_amount,
               
               /* Lease Duration */
               DATEDIFF(CURDATE(), l.start_date) as lease_duration_days,
               
               /* Property Information */
               p.name as property_name,
               p.property_type,
               
               /* Water Reading Information */
               (SELECT current_reading FROM water_readings wr WHERE wr.unit_id = u.id ORDER BY wr.reading_date DESC LIMIT 1) as latest_water_reading
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN units u ON l.unit_id = u.id
        JOIN users usr ON t.user_id = usr.id
        LEFT JOIN properties p ON u.property_id = p.id
        $whereClause
        ORDER BY l.start_date DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($params, [$limit, $offset]));
    $leases = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load leases: ' . $e->getMessage());
    $leases = [];
    $totalLeases = 0;
    $totalPages = 1;
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-3 py-2">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-lg font-bold text-gray-900 flex items-center">
                        <i class="bi bi-file-text mr-1 text-primary-600"></i>
                        Leases
                    </h1>
                    <p class="mt-0.5 text-xs text-gray-600">Manage lease agreements and tenant occupancy</p>
                </div>
                <div class="mt-1 lg:mt-0 flex flex-col sm:flex-row gap-2">
                    <a href="tenants_management.php" class="inline-flex items-center justify-center px-2 py-1 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create Lease
                    </a>
                </div>
            </div>
        </div>
    
    <!-- Flash Messages -->
    <div class="px-3 py-1">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Statistics Cards -->
    <div class="px-3 pb-3">
        <?php
        // Calculate comprehensive lease statistics
        $activeLeases = 0;
        $endedLeases = 0;
        $expiringLeases = 0;
        $expiredLeases = 0;
        $totalRent = 0;
        $totalOutstanding = 0;
        $totalPaidInvoices = 0;
        $totalUnpaidInvoices = 0;
        
        foreach ($leases as $lease) {
            if ($lease['status'] === 'active') {
                $activeLeases++;
                $totalRent += $lease['monthly_rent'];
                
                // Check lease expiry status
                if ($lease['days_remaining'] <= 0) {
                    $expiredLeases++;
                } elseif ($lease['days_remaining'] <= 30) {
                    $expiringLeases++;
                }
            } elseif ($lease['status'] === 'ended') {
                $endedLeases++;
            }
            
            // Payment statistics
            $totalOutstanding += $lease['outstanding_amount'] ?? 0;
            $totalPaidInvoices += $lease['paid_invoices'] ?? 0;
            $totalUnpaidInvoices += $lease['unpaid_invoices'] ?? 0;
        }
        
        $averageRent = $activeLeases > 0 ? $totalRent / $activeLeases : 0;
        $collectionRate = ($totalPaidInvoices + $totalUnpaidInvoices) > 0 ? 
            ($totalPaidInvoices / ($totalPaidInvoices + $totalUnpaidInvoices)) * 100 : 0;
        
        // Calculate trends (simplified - would need historical data for real trends)
        $totalLeasesLastMonth = $totalLeases; // Placeholder
        $leaseGrowth = 0; // Placeholder
        ?>
        
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
            
            <!-- Total Leases -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Leases</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $totalLeases; ?></p>
                        <p class="text-xs text-gray-500">All lease agreements</p>
                    </div>
                    <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-file-earmark-text text-blue-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Active Leases -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Active Leases</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $activeLeases; ?></p>
                        <div>
                            <div class="w-full bg-gray-200 rounded-full h-1">
                                <div class="bg-green-500 h-1 rounded-full" style="width: <?php echo $totalLeases > 0 ? ($activeLeases / $totalLeases) * 100 : 0; ?>%"></div>
                            </div>
                            <p class="text-xs text-gray-500"><?php echo $totalLeases > 0 ? round(($activeLeases / $totalLeases) * 100, 1) : 0; ?>% of total</p>
                        </div>
                    </div>
                    <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-check-circle text-green-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Expiring Soon -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Expiring Soon</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo $expiringLeases; ?></p>
                        <p class="text-xs text-gray-500">Within 30 days</p>
                        <?php if ($expiredLeases > 0): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                <?php echo $expiredLeases; ?> expired
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-calendar-exclamation text-yellow-600 text-sm"></i>
                    </div>
                </div>
            </div>
            
            <!-- Collection Rate -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Collection Rate</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo round($collectionRate, 1); ?>%</p>
                        <div>
                            <div class="w-full bg-gray-200 rounded-full h-1">
                                <div class="h-1 rounded-full <?php echo $collectionRate >= 80 ? 'bg-green-500' : ($collectionRate >= 60 ? 'bg-yellow-500' : 'bg-red-500'); ?>" 
                                     style="width: <?php echo $collectionRate; ?>%"></div>
                            </div>
                            <p class="text-xs text-gray-500">₱<?php echo number_format($totalOutstanding, 0); ?> outstanding</p>
                        </div>
                    </div>
                    <div class="w-8 h-8 bg-indigo-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-graph-up text-indigo-600 text-sm"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Search and Filters -->
        <div class="px-3 mb-2">
            <div class="bg-white rounded-lg shadow-lg border border-gray-200 overflow-hidden">
                <!-- Clean Header with Toggle -->
                <div class="bg-white border-b border-gray-200 px-3 py-2">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex items-center mb-2 lg:mb-0">
                            <div class="w-6 h-6 bg-primary-100 rounded-lg flex items-center justify-center mr-2">
                                <i class="bi bi-funnel text-primary-600 text-sm"></i>
                            </div>
                            <h3 class="text-sm font-semibold text-gray-900">Search & Filters</h3>
                        </div>
                        <button type="button" class="text-xs text-primary-600 hover:text-primary-700 font-medium" onclick="toggleAdvancedFilters()">
                            <i class="bi bi-chevron-down mr-1" id="filterToggleIcon"></i>
                            Advanced Filters
                        </button>
                    </div>
                </div>
                
                <!-- Search Form -->
                <div class="px-3 py-2">
                    <form method="GET" class="space-y-2">
                        <!-- Main Search Row -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Search Leases</label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                        <i class="bi bi-search text-gray-400 text-sm"></i>
                                    </div>
                                    <input type="text" name="search" class="block w-full pl-7 pr-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs" 
                                           placeholder="Search tenants, units, or properties..." 
                                           value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                                <select name="status" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                    <option value="">All Statuses</option>
                                    <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="ended" <?php echo $status === 'ended' ? 'selected' : ''; ?>>Ended</option>
                                    <option value="expiring_soon" <?php echo $status === 'expiring_soon' ? 'selected' : ''; ?>>Expiring Soon</option>
                                    <option value="expired" <?php echo $status === 'expired' ? 'selected' : ''; ?>>Expired</option>
                                </select>
                            </div>
                            
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Payment Status</label>
                                <select name="payment_status" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                    <option value="">All Payment Status</option>
                                    <option value="paid" <?php echo ($_GET['payment_status'] ?? '') === 'paid' ? 'selected' : ''; ?>>Paid</option>
                                    <option value="outstanding" <?php echo ($_GET['payment_status'] ?? '') === 'outstanding' ? 'selected' : ''; ?>>Outstanding</option>
                                    <option value="partial" <?php echo ($_GET['payment_status'] ?? '') === 'partial' ? 'selected' : ''; ?>>Partial</option>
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
                    
                    <!-- Advanced Filters -->
                    <div class="mt-3 hidden" id="advancedFilters">
                        <div class="border-t border-gray-200 pt-3">
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Property Type</label>
                                    <select name="property_type" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                        <option value="">All Properties</option>
                                        <option value="residential" <?php echo ($_GET['property_type'] ?? '') === 'residential' ? 'selected' : ''; ?>>Residential</option>
                                        <option value="commercial" <?php echo ($_GET['property_type'] ?? '') === 'commercial' ? 'selected' : ''; ?>>Commercial</option>
                                        <option value="mix-use" <?php echo ($_GET['property_type'] ?? '') === 'mix-use' ? 'selected' : ''; ?>>Mix-use</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Rent Range</label>
                                    <select name="rent_range" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                        <option value="">All Rents</option>
                                        <option value="0-5000" <?php echo ($_GET['rent_range'] ?? '') === '0-5000' ? 'selected' : ''; ?>>₱0 - ₱5,000</option>
                                        <option value="5000-10000" <?php echo ($_GET['rent_range'] ?? '') === '5000-10000' ? 'selected' : ''; ?>>₱5,000 - ₱10,000</option>
                                        <option value="10000+" <?php echo ($_GET['rent_range'] ?? '') === '10000+' ? 'selected' : ''; ?>>₱10,000+</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Lease Duration</label>
                                    <select name="lease_duration" class="block w-full px-3 py-1.5 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm">
                                        <option value="">All Durations</option>
                                        <option value="new" <?php echo ($_GET['lease_duration'] ?? '') === 'new' ? 'selected' : ''; ?>>New (< 30 days)</option>
                                        <option value="short" <?php echo ($_GET['lease_duration'] ?? '') === 'short' ? 'selected' : ''; ?>>Short (30-180 days)</option>
                                        <option value="long" <?php echo ($_GET['lease_duration'] ?? '') === 'long' ? 'selected' : ''; ?>>Long (180+ days)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Quick Filters</label>
                                    <div class="space-y-1">
                                        <button type="button" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-yellow-300 rounded-lg shadow-sm text-xs font-medium text-yellow-700 bg-yellow-50 hover:bg-yellow-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors" onclick="setQuickFilter('expiring')">
                                            <i class="bi bi-clock mr-1"></i>Expiring This Month
                                        </button>
                                        <button type="button" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-red-300 rounded-lg shadow-sm text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors" onclick="setQuickFilter('overdue')">
                                            <i class="bi bi-exclamation-triangle mr-1"></i>Overdue Payments
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Results Summary -->
                    <div class="flex items-center justify-between mt-3 pt-3 border-t border-gray-200">
                        <span class="text-xs text-gray-500">
                            Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalLeases); ?> of <?php echo $totalLeases; ?> leases
                        </span>
                        <?php if (!empty($search) || !empty($status) || !empty($_GET['payment_status'])): ?>
                            <a href="leases.php" class="inline-flex items-center px-3 py-1.5 border border-red-300 rounded-lg shadow-sm text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors">
                                <i class="bi bi-x-circle mr-1"></i>Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
        <!-- Leases List -->
        <div class="px-1">
            <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
                <div class="bg-white border-b border-gray-200 px-4 py-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900">Leases List</h3>
                        <span class="text-xs text-gray-500">
                            Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalLeases); ?> of <?php echo $totalLeases; ?> leases
                        </span>
                    </div>
                </div>
                <div class="p-4">
                    <?php if (empty($leases)): ?>
                        <div class="text-center py-8">
                            <i class="bi bi-file-text text-4xl text-gray-400"></i>
                            <h6 class="mt-3 text-gray-600 font-medium">
                                <?php echo (!empty($search) || !empty($status)) ? 'No leases found matching your criteria.' : 'No Leases Found'; ?>
                            </h6>
                            <?php if (empty($search) && empty($status)): ?>
                                <p class="text-gray-500 text-sm mt-2">To create a lease, first select a tenant from the Tenants page.</p>
                                <a href="tenants_management.php" class="inline-flex items-center px-3 py-2 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors mt-3">
                                    <i class="bi bi-people mr-1"></i>Go to Tenants
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full divide-y divide-gray-200 table-fixed">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="w-40 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Unit & Property</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Lease Period</th>
                                        <th class="w-24 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Rent</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Payment Status</th>
                                        <th class="w-28 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Lease Status</th>
                                        <th class="w-24 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($leases as $lease): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="flex items-center">
                                                <div class="flex-shrink-0 h-6 w-6">
                                                    <div class="h-6 w-6 rounded-full bg-primary-600 flex items-center justify-center">
                                                        <span class="text-sm font-medium text-white">
                                                            <?php echo strtoupper(substr($lease['tenant_name'], 0, 1)); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="ml-2">
                                                    <div class="text-sm font-medium text-gray-900 truncate"><?php echo htmlspecialchars($lease['tenant_name']); ?></div>
                                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($lease['tenant_email']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm font-medium text-blue-600"><?php echo htmlspecialchars($lease['unit_code']); ?></div>
                                                <?php if (!empty($lease['property_name'])): ?>
                                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($lease['property_name']); ?></div>
                                                    <?php if (!empty($lease['property_type'])): ?>
                                                        <span class="inline-flex items-center px-1 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800"><?php echo ucfirst($lease['property_type']); ?></span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm font-medium text-gray-900"><?php echo formatDate($lease['start_date']); ?></div>
                                                <div class="text-xs text-gray-500">to <?php echo $lease['end_date'] ? formatDate($lease['end_date']) : 'Open-ended'; ?></div>
                                                <?php if ($lease['lease_duration_days'] > 0): ?>
                                                    <div class="text-xs text-blue-600">
                                                        <i class="bi bi-calendar-check mr-1"></i>
                                                        <?php echo getCoveredMonth($lease['start_date'], $lease['end_date']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="text-sm font-semibold text-green-600">₱<?php echo number_format($lease['monthly_rent'], 0); ?></div>
                                            <div class="text-xs text-gray-500">per month</div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <?php 
                                            $outstandingAmount = $lease['outstanding_amount'] ?? 0;
                                            $paidInvoices = $lease['paid_invoices'] ?? 0;
                                            $unpaidInvoices = $lease['unpaid_invoices'] ?? 0;
                                            
                                            if ($outstandingAmount > 0): ?>
                                                <div class="flex items-center justify-center">
                                                    <div class="w-2 h-2 bg-red-500 rounded-full mr-2"></div>
                                                    <div>
                                                        <div class="text-sm font-semibold text-red-600">₱<?php echo number_format($outstandingAmount, 0); ?></div>
                                                        <div class="text-xs text-gray-500"><?php echo $unpaidInvoices; ?> unpaid</div>
                                                    </div>
                                                </div>
                                            <?php elseif ($paidInvoices > 0): ?>
                                                <div class="flex items-center justify-center">
                                                    <div class="w-2 h-2 bg-green-500 rounded-full mr-2"></div>
                                                    <div>
                                                        <div class="text-sm font-semibold text-green-600">Up to date</div>
                                                        <div class="text-xs text-gray-500"><?php echo $paidInvoices; ?> paid</div>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <div class="flex items-center justify-center">
                                                    <div class="w-2 h-2 bg-gray-400 rounded-full mr-2"></div>
                                                    <div>
                                                        <div class="text-sm font-semibold text-gray-600">No invoices</div>
                                                        <div class="text-xs text-gray-500">New lease</div>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <?php 
                                            $statusClasses = '';
                                            $statusText = '';
                                            $statusIcon = '';
                                            
                                            switch ($lease['display_status']) {
                                                case 'active':
                                                    $statusClasses = 'bg-green-100 text-green-800';
                                                    $statusText = 'Active';
                                                    $statusIcon = 'check-circle';
                                                    break;
                                                case 'expiring_soon':
                                                    $statusClasses = 'bg-yellow-100 text-yellow-800';
                                                    $statusText = 'Expiring Soon';
                                                    $statusIcon = 'clock';
                                                    break;
                                                case 'expired':
                                                    $statusClasses = 'bg-red-100 text-red-800';
                                                    $statusText = 'Expired';
                                                    $statusIcon = 'exclamation-triangle';
                                                    break;
                                                case 'ended':
                                                    $statusClasses = 'bg-gray-100 text-gray-800';
                                                    $statusText = 'Ended';
                                                    $statusIcon = 'stop-circle';
                                                    break;
                                                default:
                                                    $statusClasses = 'bg-gray-100 text-gray-800';
                                                    $statusText = ucfirst($lease['status']);
                                                    $statusIcon = 'circle';
                                            }
                                            ?>
                                            <div class="flex flex-col items-center space-y-1">
                                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium <?php echo $statusClasses; ?>">
                                                    <i class="bi bi-<?php echo $statusIcon; ?> mr-1"></i><?php echo $statusText; ?>
                                                </span>
                                                <?php if ($lease['days_remaining'] > 0 && $lease['days_remaining'] <= 30): ?>
                                                    <div class="text-xs text-yellow-600">
                                                        <i class="bi bi-clock mr-1"></i><?php echo $lease['days_remaining']; ?> days left
                                                    </div>
                                                <?php elseif ($lease['days_remaining'] <= 0 && $lease['status'] === 'active'): ?>
                                                    <div class="text-xs text-red-600">
                                                        <i class="bi bi-exclamation-triangle mr-1"></i>Overdue
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="flex flex-col space-y-1 items-center">
                                                <!-- First Row: View Details and View Tenant -->
                                                <div class="flex items-center space-x-1">
                                                    <!-- View Details -->
                                                    <a href="lease_view.php?id=<?php echo $lease['id']; ?>" 
                                                       class="action-btn inline-flex items-center justify-center w-6 h-6 text-blue-600 bg-blue-50 border border-blue-200 rounded hover:bg-blue-100 hover:text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                       title="View Details">
                                                        <i class="bi bi-eye text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                    </a>
                                                    
                                                    <!-- View Tenant -->
                                                    <?php if ($lease['status'] === 'active'): ?>
                                                        <a href="#" onclick="openTenantModal(<?php echo $lease['tenant_id']; ?>); return false;" 
                                                           class="action-btn inline-flex items-center justify-center w-6 h-6 text-purple-600 bg-purple-50 border border-purple-200 rounded hover:bg-purple-100 hover:text-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                           title="View Tenant">
                                                            <i class="bi bi-person text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <!-- Second Row: Record Payment and Renew/End Lease -->
                                                <div class="flex items-center space-x-1">
                                                    <!-- Record Payment -->
                                                    <?php if ($lease['status'] === 'active' && $outstandingAmount > 0): ?>
                                                        <a href="payments.php?lease_id=<?php echo $lease['id']; ?>" 
                                                           class="action-btn inline-flex items-center justify-center w-6 h-6 text-green-600 bg-green-50 border border-green-200 rounded hover:bg-green-100 hover:text-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                           title="Record Payment">
                                                            <i class="bi bi-credit-card text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    
                                                    <!-- Renew Lease or End Lease -->
                                                    <?php if ($lease['status'] === 'active'): ?>
                                                        <?php if ($lease['days_remaining'] <= 30 && $lease['days_remaining'] > 0): ?>
                                                            <a href="lease_create.php?tenant_id=<?php echo $lease['tenant_id']; ?>&renew=true" 
                                                               class="action-btn inline-flex items-center justify-center w-6 h-6 text-yellow-600 bg-yellow-50 border border-yellow-200 rounded hover:bg-yellow-100 hover:text-yellow-700 focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                               title="Renew Lease">
                                                                <i class="bi bi-arrow-clockwise text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                        
                                                        <button type="button" 
                                                                onclick="endLease(<?php echo $lease['id']; ?>, '<?php echo htmlspecialchars($lease['tenant_name']); ?>', '<?php echo htmlspecialchars($lease['unit_code']); ?>', '<?php echo $lease['deposit_amount']; ?>', '<?php echo $lease['latest_water_reading'] ?? 'N/A'; ?>')" 
                                                                class="action-btn inline-flex items-center justify-center w-6 h-6 text-red-600 bg-red-50 border border-red-200 rounded hover:bg-red-100 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                                title="End Lease">
                                                            <i class="bi bi-stop-circle text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                        <div class="flex items-center justify-center mt-4">
                            <nav class="flex items-center space-x-1">
                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>" 
                                       class="px-3 py-2 text-sm font-medium rounded-lg transition-colors <?php echo $i === $page ? 'bg-primary-600 text-white' : 'text-gray-500 hover:text-gray-700 hover:bg-gray-100'; ?>">
                                        <?php echo $i; ?>
                                    </a>
                                <?php endfor; ?>
                            </nav>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>


<!-- Simplified End Lease Modal -->
<div class="modal fade" id="endLeaseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content bg-white rounded-lg shadow-xl border-0 overflow-hidden">
            <form method="POST" id="endLeaseForm">
                <input type="hidden" name="action" value="terminate">
                <input type="hidden" name="id" id="end_lease_id">
                
                <!-- Header -->
                <div class="bg-gradient-to-r from-red-600 to-red-800 text-white px-4 py-3">
                    <div class="flex items-center justify-between">
                        <h5 class="text-lg font-bold flex items-center">
                            <i class="bi bi-stop-circle mr-2"></i>End Lease
                        </h5>
                        <button type="button" class="text-white hover:text-gray-200 transition-colors" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg text-xl"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Body -->
                <div class="p-4 space-y-4">
                    <!-- Lease Info -->
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                        <div class="grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <span class="text-blue-800 font-medium">Tenant:</span>
                                <p class="text-blue-900 font-semibold" id="end_tenant_name"></p>
                            </div>
                            <div>
                                <span class="text-blue-800 font-medium">Unit:</span>
                                <p class="text-blue-900 font-semibold" id="end_unit_code"></p>
                            </div>
                        </div>
                    </div>

                    <!-- Essential Fields -->
                    <div class="space-y-4">
                        <!-- Final Water Reading -->
                        <div>
                            <label for="final_water_reading" class="block text-sm font-semibold text-gray-700 mb-1">
                                Final Water Reading <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="number" id="final_water_reading" name="final_water_reading" 
                                       step="0.01" min="0" required
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                    <span class="text-gray-500 text-sm">m³</span>
                                </div>
                            </div>
                            <p class="text-xs text-gray-600 mt-1">Previous: <span id="previous_water_reading" class="font-medium">N/A</span></p>
                        </div>
                        
                        <!-- Unit Condition -->
                        <div>
                            <label for="move_out_condition" class="block text-sm font-semibold text-gray-700 mb-1">
                                Unit Condition <span class="text-red-500">*</span>
                            </label>
                            <select id="move_out_condition" name="move_out_condition" required
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">Select condition</option>
                                <option value="excellent">Excellent</option>
                                <option value="good">Good</option>
                                <option value="fair">Fair</option>
                                <option value="poor">Poor</option>
                                <option value="damaged">Damaged</option>
                            </select>
                        </div>
                        
                        <!-- Security Deposit Return -->
                        <div>
                            <label for="security_deposit_return" class="block text-sm font-semibold text-gray-700 mb-1">
                                Security Deposit Return
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-sm">₱</span>
                                </div>
                                <input type="number" id="security_deposit_return" name="security_deposit_return" 
                                       step="0.01" min="0" value="0"
                                       class="w-full pl-8 pr-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <p class="text-xs text-gray-600 mt-1">Original deposit: <span id="original_deposit" class="font-medium">₱0.00</span></p>
                        </div>
                        
                        <!-- Final Billing Amount -->
                        <div>
                            <label for="final_billing_amount" class="block text-sm font-semibold text-gray-700 mb-1">
                                Final Billing Amount
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-sm">₱</span>
                                </div>
                                <input type="number" id="final_billing_amount" name="final_billing_amount" 
                                       step="0.01" min="0" value="0"
                                       class="w-full pl-8 pr-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>
                        
                        <!-- Notes -->
                        <div>
                            <label for="move_out_notes" class="block text-sm font-semibold text-gray-700 mb-1">
                                Notes (Optional)
                            </label>
                            <textarea id="move_out_notes" name="move_out_notes" rows="3"
                                      class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                      placeholder="Additional notes about the lease termination..."></textarea>
                        </div>
                    </div>
                </div>
                
                <!-- Footer -->
                <div class="px-4 py-3 bg-gray-50 border-t border-gray-200 flex justify-end space-x-2">
                    <button type="button" class="px-4 py-2 border border-gray-300 rounded text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-md hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition-colors">
                        <i class="bi bi-stop-circle mr-1"></i>End Lease
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Force Terminate Lease Modal -->
<div class="modal fade" id="forceTerminateLeaseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Force Terminate Lease</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="force_terminate">
                <input type="hidden" name="id" id="force_terminate_lease_id">
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle"></i>
                        <strong>Danger:</strong> This action will immediately terminate the lease without proper move-out procedures. Use only in emergency situations.
                    </div>
                    
                    <p><strong>Tenant:</strong> <span id="force_terminate_tenant_name"></span></p>
                    <p><strong>Unit:</strong> <span id="force_terminate_unit_code"></span></p>
                    
                    <div class="mb-3">
                        <label for="force_reason" class="form-label">Force Termination Reason *</label>
                        <textarea class="form-control" id="force_reason" name="force_reason" rows="3" 
                                  placeholder="Explain why this lease must be force terminated..." required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label for="admin_confirmation" class="form-label">Admin Confirmation *</label>
                        <input type="text" class="form-control" id="admin_confirmation" name="admin_confirmation" 
                               placeholder="Type: FORCE_TERMINATE" required>
                        <div class="form-text">Type "FORCE_TERMINATE" to confirm this action</div>
                    </div>
                    
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="confirm_force_termination" required>
                        <label class="form-check-label" for="confirm_force_termination">
                            I understand this action cannot be undone
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" id="force_terminate_submit_btn" disabled>
                        <i class="bi bi-exclamation-triangle me-1"></i>Force Terminate
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Simplified end lease function
function endLease(id, tenantName, unitCode, originalDeposit, previousWaterReading) {
    document.getElementById('end_lease_id').value = id;
    
    // Populate lease information
    document.getElementById('end_tenant_name').textContent = tenantName;
    document.getElementById('end_unit_code').textContent = unitCode;
    document.getElementById('original_deposit').textContent = originalDeposit ? '₱' + parseFloat(originalDeposit).toFixed(2) : '₱0.00';
    document.getElementById('previous_water_reading').textContent = previousWaterReading || 'N/A';
    
    // Reset form
    document.getElementById('final_water_reading').value = '';
    document.getElementById('move_out_condition').value = '';
    document.getElementById('security_deposit_return').value = '0';
    document.getElementById('final_billing_amount').value = '0';
    document.getElementById('move_out_notes').value = '';
    
    const modal = new bootstrap.Modal(document.getElementById('endLeaseModal'));
    modal.show();
}

// Force terminate function
function forceTerminateLease(id, tenantName, unitCode) {
    document.getElementById('force_terminate_lease_id').value = id;
    
    // Populate lease information
    document.getElementById('force_terminate_tenant_name').textContent = tenantName;
    document.getElementById('force_terminate_unit_code').textContent = unitCode;
    
    // Reset form
    document.getElementById('force_reason').value = '';
    document.getElementById('admin_confirmation').value = '';
    document.getElementById('confirm_force_termination').checked = false;
    
    // Disable submit button initially
    document.getElementById('force_terminate_submit_btn').disabled = true;
    
    const modal = new bootstrap.Modal(document.getElementById('forceTerminateLeaseModal'));
    modal.show();
}


// Force terminate form validation
document.addEventListener('DOMContentLoaded', function() {
    const confirmCheckbox = document.getElementById('confirm_force_termination');
    const submitBtn = document.getElementById('force_terminate_submit_btn');
    const requiredFields = ['force_reason', 'admin_confirmation'];
    
    function validateForceForm() {
        let isValid = confirmCheckbox.checked;
        
        // Check required fields
        requiredFields.forEach(fieldId => {
            const field = document.getElementById(fieldId);
            if (!field.value.trim()) {
                isValid = false;
            }
        });
        
        // Check admin confirmation
        const adminConfirmation = document.getElementById('admin_confirmation').value;
        if (adminConfirmation !== 'FORCE_TERMINATE') {
            isValid = false;
        }
        
        submitBtn.disabled = !isValid;
    }
    
    // Add event listeners
    if (confirmCheckbox) {
        confirmCheckbox.addEventListener('change', validateForceForm);
    }
    
    requiredFields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            field.addEventListener('input', validateForceForm);
            field.addEventListener('change', validateForceForm);
        }
    });
    
    // Quick filter functions
    function setQuickFilter(type) {
        const form = document.querySelector('form');
        const statusSelect = form.querySelector('select[name="status"]');
        const paymentSelect = form.querySelector('select[name="payment_status"]');
        
        // Clear existing selections
        statusSelect.value = '';
        paymentSelect.value = '';
        
        switch(type) {
            case 'expiring':
                statusSelect.value = 'expiring_soon';
                break;
            case 'overdue':
                paymentSelect.value = 'outstanding';
                break;
        }
        
        form.submit();
    }
});
</script>

<style>
/* Status Indicators */
.status-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
}

/* Avatar Styling */
.avatar-sm {
    width: 32px;
    height: 32px;
    font-size: 14px;
    font-weight: bold;
}

/* Enhanced Table Styling */
.table-hover tbody tr:hover {
    background-color: rgba(0, 123, 255, 0.05);
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
}

/* Button Group Styling */
.btn-group .btn {
    border-radius: 0;
}

.btn-group .btn:first-child {
    border-top-left-radius: 0.375rem;
    border-bottom-left-radius: 0.375rem;
}

.btn-group .btn:last-child {
    border-top-right-radius: 0.375rem;
    border-bottom-right-radius: 0.375rem;
}

/* Badge Enhancements */
.badge {
    font-size: 0.75rem;
    padding: 0.375rem 0.75rem;
}

/* Card Enhancements */
.card-header.bg-white {
    background-color: #fff !important;
}

/* Progress Bar Enhancements */
.progress {
    border-radius: 10px;
}

.progress-bar {
    border-radius: 10px;
}

/* Custom styles for enhanced interactions */
.card-hover {
    transition: all 0.2s ease-in-out;
}

.card-hover:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
}

/* Modal enhancements */
.modal-content {
    border: none;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .grid {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
// Toggle advanced filters
function toggleAdvancedFilters() {
    const advancedFilters = document.getElementById('advancedFilters');
    const toggleIcon = document.getElementById('filterToggleIcon');
    
    if (advancedFilters.style.display === 'none' || advancedFilters.style.display === '') {
        advancedFilters.style.display = 'block';
        toggleIcon.className = 'bi bi-chevron-up mr-1';
    } else {
        advancedFilters.style.display = 'none';
        toggleIcon.className = 'bi bi-chevron-down mr-1';
    }
}

// Initialize advanced filters as hidden
document.addEventListener('DOMContentLoaded', function() {
    const advancedFilters = document.getElementById('advancedFilters');
    if (advancedFilters) {
        advancedFilters.style.display = 'none';
    }
});
</script>

<!-- Include tenant modal functionality -->
<script>
// Function to open tenant details modal
function openTenantModal(tenantId) {
    // Create modal if it doesn't exist
    if (!document.getElementById('tenantDetailsModal')) {
        createTenantModal();
    }
    
    document.getElementById('modalTenantId').value = tenantId;
    
    // Show loading spinner and hide content
    document.getElementById('modalLoadingSpinner').classList.remove('d-none');
    document.getElementById('modalContent').classList.add('d-none');
    document.getElementById('modalError').classList.add('d-none');
    
    // Show modal with backdrop disabled
    const modal = new bootstrap.Modal(document.getElementById('tenantDetailsModal'), {
        backdrop: 'static',
        keyboard: false
    });
    modal.show();
    
    // Fetch tenant details
    fetch(`../api/get_tenant_details.php?id=${tenantId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                populateModal(data.data);
            } else {
                showModalError(data.error || 'Failed to load tenant details');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showModalError('Network error occurred while loading tenant details');
        });
}

// Function to create modal dynamically
function createTenantModal() {
    const modalHTML = `
        <div class="modal fade" id="tenantDetailsModal" tabindex="-1" aria-labelledby="tenantDetailsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white">
                        <h5 class="modal-title d-flex align-items-center" id="tenantDetailsModalLabel">
                            <i class="bi bi-person me-2"></i>
                            <span id="modalTenantName">Tenant Details</span>
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-0">
                        <div id="modalLoadingSpinner" class="d-flex justify-content-center align-items-center py-5">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <span class="ms-3">Loading tenant details...</span>
                        </div>
                        <div id="modalContent" class="d-none">
                            <!-- Modal content will be populated here -->
                            <div class="p-3">
                                <!-- Personal Information -->
                                <div class="card border-0 shadow-sm mb-3">
                                    <div class="card-header bg-light border-bottom">
                                        <h6 class="mb-0 d-flex align-items-center">
                                            <i class="bi bi-person me-2 text-blue-600"></i>
                                            Personal Information
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Name:</span>
                                                    <span class="text-xs text-dark font-medium ms-2" id="personalName"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Email:</span>
                                                    <span class="text-xs text-dark ms-2" id="personalEmail"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Phone:</span>
                                                    <span class="text-xs text-dark ms-2" id="personalPhone"></span>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Role:</span>
                                                    <span class="badge bg-blue-100 text-blue-800 ms-2" id="personalRole"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Member Since:</span>
                                                    <span class="text-xs text-dark ms-2" id="memberSince"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Documents & Identification -->
                                <div class="card border-0 shadow-sm mb-3">
                                    <div class="card-header bg-light border-bottom">
                                        <h6 class="mb-0 d-flex align-items-center">
                                            <i class="bi bi-file-earmark-text me-2 text-purple-600"></i>
                                            Documents & Identification
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">ID Document:</span>
                                                    <div class="text-xs text-dark ms-2" id="idDocument"></div>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Contract Document:</span>
                                                    <div class="text-xs text-dark ms-2" id="contractDocument"></div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Lease Contract:</span>
                                                    <div class="text-xs text-dark ms-2" id="leaseContract"></div>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Last Updated:</span>
                                                    <span class="text-xs text-dark ms-2" id="lastUpdated"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Current Lease & Financial Summary -->
                                <div class="row g-3 mb-3">
                                    <!-- Current Lease -->
                                    <div class="col-lg-6">
                                        <div class="card border-0 shadow-sm" id="currentLeaseCard" style="display: none;">
                                            <div class="card-header bg-success bg-opacity-10 border-bottom">
                                                <h6 class="mb-0 d-flex align-items-center">
                                                    <i class="bi bi-house-check me-2 text-green-600"></i>
                                                    Current Lease
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Unit:</span>
                                                    <span class="text-xs text-dark ms-2" id="leaseUnit"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Rent:</span>
                                                    <span class="text-xs text-dark ms-2" id="leaseRent"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Start Date:</span>
                                                    <span class="text-xs text-dark ms-2" id="leaseStartDate"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">End Date:</span>
                                                    <span class="text-xs text-dark ms-2" id="leaseEndDate"></span>
                                                </div>
                                                <div class="mb-2" id="advancePaymentRow" style="display: none;">
                                                    <span class="text-xs font-medium text-muted">Advance:</span>
                                                    <span class="text-xs text-success ms-2" id="advancePayment"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Financial Summary -->
                                    <div class="col-lg-6">
                                        <div class="card border-0 shadow-sm">
                                            <div class="card-header bg-light border-bottom">
                                                <h6 class="mb-0 d-flex align-items-center">
                                                    <i class="bi bi-graph-up me-2 text-blue-600"></i>
                                                    Financial Summary
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Total Invoiced:</span>
                                                    <span class="text-xs text-dark ms-2" id="totalInvoiced"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Total Paid:</span>
                                                    <span class="text-xs text-success ms-2" id="totalPaid"></span>
                                                </div>
                                                <div class="mb-2">
                                                    <span class="text-xs font-medium text-muted">Balance:</span>
                                                    <span class="text-xs ms-2" id="balance"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Additional content sections would go here -->
                        </div>
                        <div id="modalError" class="d-none p-4 text-center">
                            <div class="text-danger mb-3">
                                <i class="bi bi-exclamation-triangle fs-1"></i>
                            </div>
                            <h5 class="text-danger">Error Loading Tenant Details</h5>
                            <p class="text-muted">Unable to load tenant information. Please try again.</p>
                            <button type="button" class="btn btn-primary" onclick="openTenantModal(document.getElementById('modalTenantId').value)">
                                <i class="bi bi-arrow-clockwise me-2"></i>Retry
                            </button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg me-2"></i>Close
                        </button>
                        <a href="#" class="btn btn-primary" id="editTenantBtn">
                            <i class="bi bi-pencil me-2"></i>Edit Tenant
                        </a>
                        <a href="#" class="btn btn-success" id="createLeaseBtn">
                            <i class="bi bi-file-earmark-text me-2"></i>Create Lease
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <input type="hidden" id="modalTenantId" value="">
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
}

// Function to populate modal with tenant data
function populateModal(data) {
    const tenant = data.tenant;
    const currentLease = data.currentLease;
    const financialSummary = data.financialSummary;
    
    // Update modal title and tenant name
    document.getElementById('modalTenantName').textContent = tenant.name;
    document.getElementById('modalTenantNameCard').textContent = tenant.name;
    
    // Update status
    const statusIconContainer = document.getElementById('statusIconContainer');
    const statusIcon = document.getElementById('statusIcon');
    const statusText = document.getElementById('statusText');
    
    if (currentLease) {
        statusIconContainer.className = 'w-8 h-8 bg-green-100 rounded-lg d-flex align-items-center justify-content-center';
        statusIcon.className = 'bi bi-house-check text-sm text-green-600';
        statusText.textContent = 'Leasing';
        statusText.className = 'text-sm font-semibold text-green-600 mb-0';
    } else {
        statusIconContainer.className = 'w-8 h-8 bg-gray-100 rounded-lg d-flex align-items-center justify-content-center';
        statusIcon.className = 'bi bi-house-x text-sm text-gray-600';
        statusText.textContent = 'Available';
        statusText.className = 'text-sm font-semibold text-gray-600 mb-0';
    }
    
    // Update personal information
    document.getElementById('personalName').textContent = tenant.name;
    document.getElementById('personalEmail').textContent = tenant.email;
    document.getElementById('personalPhone').textContent = tenant.phone;
    
    // Update role and member since
    document.getElementById('personalRole').textContent = tenant.role.charAt(0).toUpperCase() + tenant.role.slice(1);
    document.getElementById('memberSince').textContent = formatDate(tenant.user_created_at);
    
    // Update ID document
    const idDocumentElement = document.getElementById('idDocument');
    if (data.idDocWeb) {
        idDocumentElement.innerHTML = `<a href="/PMS/${data.idDocWeb}" target="_blank" class="text-primary text-decoration-none"><i class="bi bi-file-earmark-text me-1"></i>View ID Document</a>`;
    } else {
        idDocumentElement.textContent = 'Not uploaded';
    }
    
    // Update contract document
    const contractDocumentElement = document.getElementById('contractDocument');
    if (data.contractDocWeb) {
        contractDocumentElement.innerHTML = `<a href="/PMS/${data.contractDocWeb}" target="_blank" class="text-primary text-decoration-none"><i class="bi bi-file-earmark-text me-1"></i>View Contract</a>`;
    } else {
        contractDocumentElement.textContent = 'Not uploaded';
    }
    
    // Update lease contract
    const leaseContractElement = document.getElementById('leaseContract');
    if (data.leaseContractWeb) {
        leaseContractElement.innerHTML = `<a href="/PMS/${data.leaseContractWeb}" target="_blank" class="text-primary text-decoration-none"><i class="bi bi-file-earmark-text me-1"></i>View Lease Contract</a>`;
    } else {
        leaseContractElement.textContent = 'Not available';
    }
    
    // Update last updated
    document.getElementById('lastUpdated').textContent = formatDate(tenant.updated_at || tenant.user_created_at);
    
    // Update current lease information
    const currentLeaseCard = document.getElementById('currentLeaseCard');
    if (currentLease) {
        currentLeaseCard.style.display = 'block';
        document.getElementById('leaseUnit').textContent = currentLease.unit_code;
        document.getElementById('leaseRent').textContent = formatCurrency(currentLease.monthly_rent);
        document.getElementById('leaseStartDate').textContent = formatDate(currentLease.start_date);
        document.getElementById('leaseEndDate').textContent = formatDate(currentLease.end_date);
        
        // Show advance payment if available
        if (data.advancePayment > 0) {
            document.getElementById('advancePaymentRow').style.display = 'block';
            document.getElementById('advancePayment').textContent = formatCurrency(data.advancePayment);
        } else {
            document.getElementById('advancePaymentRow').style.display = 'none';
        }
    } else {
        currentLeaseCard.style.display = 'none';
    }
    
    // Update financial summary
    document.getElementById('totalInvoiced').textContent = formatCurrency(financialSummary.total_invoiced);
    document.getElementById('totalPaid').textContent = formatCurrency(financialSummary.total_paid);
    
    const balanceElement = document.getElementById('balance');
    const balance = financialSummary.balance;
    balanceElement.textContent = formatCurrency(balance);
    balanceElement.className = balance > 0 ? 'text-xs text-danger ms-2' : 'text-xs text-success ms-2';
    
    // Update action buttons
    document.getElementById('editTenantBtn').href = `tenant_add.php?edit=${tenant.id}`;
    document.getElementById('createLeaseBtn').href = `lease_create.php?tenant_id=${tenant.id}`;
    
    // Hide loading spinner and show content
    document.getElementById('modalLoadingSpinner').classList.add('d-none');
    document.getElementById('modalContent').classList.remove('d-none');
}

// Function to show modal error
function showModalError(message) {
    document.getElementById('modalLoadingSpinner').classList.add('d-none');
    document.getElementById('modalContent').classList.add('d-none');
    document.getElementById('modalError').classList.remove('d-none');
}

// Helper function to format currency
function formatCurrency(amount) {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP'
    }).format(amount);
}
</script>

                </div> <!-- End of page content container -->
            </main>
        </div> <!-- End of main content area -->
    </div> <!-- End of flex layout -->

<?php include __DIR__ . '/../app/views/footer.php'; ?>