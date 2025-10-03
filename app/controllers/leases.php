<?php
/**
 * eLease - Leases Management
 * Admin page for managing rental leases
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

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
                
                // Get checklist items
                $checklist_items = [
                    'keys_returned' => isset($_POST['keys_returned']) ? 1 : 0,
                    'unit_cleaned' => isset($_POST['unit_cleaned']) ? 1 : 0,
                    'utilities_disconnected' => isset($_POST['utilities_disconnected']) ? 1 : 0,
                    'mail_forwarded' => isset($_POST['mail_forwarded']) ? 1 : 0,
                    'damages_assessed' => isset($_POST['damages_assessed']) ? 1 : 0,
                    'final_inspection' => isset($_POST['final_inspection']) ? 1 : 0
                ];
                
                // Enhanced validation
                $errors = [];
                if ($final_water_reading < 0) $errors[] = 'Final water reading cannot be negative.';
                if ($security_deposit_return < 0) $errors[] = 'Security deposit return amount cannot be negative.';
                if ($final_billing_amount < 0) $errors[] = 'Final billing amount cannot be negative.';
                if (empty($move_out_condition)) $errors[] = 'Move-out condition is required.';
                
                // Check minimum checklist completion (at least 4 out of 6)
                $completed_checklist = array_sum($checklist_items);
                if ($completed_checklist < 4) {
                    $errors[] = 'At least 4 move-out checklist items must be completed.';
                }
                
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
                        
                        // Enhanced termination logging
                        $terminationData = [
                            'type' => 'normal',
                            'water_reading' => $final_water_reading,
                            'condition' => $move_out_condition,
                            'deposit_return' => $security_deposit_return,
                            'final_billing' => $final_billing_amount,
                            'notes' => $move_out_notes,
                            'checklist' => $checklist_items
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

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-file-text mr-2 text-primary-600"></i>
                        Leases Management
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Manage lease agreements, track expiration dates, and monitor tenant occupancy</p>
                </div>
                <div class="mt-2 lg:mt-0 flex flex-col sm:flex-row gap-2">
                    <a href="tenants.php" class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create Lease
                    </a>
                </div>
            </div>
        </div>
    
    <!-- Flash Messages -->
    <div class="px-4 py-2">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Statistics Cards -->
    <div class="px-4 pb-4">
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
        
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            
            <!-- Total Leases -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Total Leases</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $totalLeases; ?></p>
                        <p class="text-xs text-gray-500 mt-1">All lease agreements</p>
                    </div>
                    <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-file-earmark-text text-blue-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Active Leases -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Active Leases</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $activeLeases; ?></p>
                        <div class="mt-1">
                            <div class="w-full bg-gray-200 rounded-full h-1.5">
                                <div class="bg-green-500 h-1.5 rounded-full" style="width: <?php echo $totalLeases > 0 ? ($activeLeases / $totalLeases) * 100 : 0; ?>%"></div>
                            </div>
                            <p class="text-xs text-gray-500 mt-1"><?php echo $totalLeases > 0 ? round(($activeLeases / $totalLeases) * 100, 1) : 0; ?>% of total</p>
                        </div>
                    </div>
                    <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-check-circle text-green-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Expiring Soon -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Expiring Soon</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $expiringLeases; ?></p>
                        <p class="text-xs text-gray-500 mt-1">Within 30 days</p>
                        <?php if ($expiredLeases > 0): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 mt-1">
                                <?php echo $expiredLeases; ?> expired
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-calendar-exclamation text-yellow-600 text-lg"></i>
                    </div>
                </div>
            </div>
            
            <!-- Collection Rate -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Collection Rate</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo round($collectionRate, 1); ?>%</p>
                        <div class="mt-1">
                            <div class="w-full bg-gray-200 rounded-full h-1.5">
                                <div class="h-1.5 rounded-full <?php echo $collectionRate >= 80 ? 'bg-green-500' : ($collectionRate >= 60 ? 'bg-yellow-500' : 'bg-red-500'); ?>" 
                                     style="width: <?php echo $collectionRate; ?>%"></div>
                            </div>
                            <p class="text-xs text-gray-500 mt-1">₱<?php echo number_format($totalOutstanding, 0); ?> outstanding</p>
                        </div>
                    </div>
                    <div class="w-10 h-10 bg-indigo-100 rounded-lg flex items-center justify-center">
                        <i class="bi bi-graph-up text-indigo-600 text-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Search and Filters -->
        <div class="px-1 mb-2">
            <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
                <!-- Clean Header with Toggle -->
                <div class="bg-white border-b border-gray-200 px-4 py-3">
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
                <div class="px-4 py-3">
                    <form method="GET" class="space-y-3">
                        <!-- Main Search Row -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Search Leases</label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                        <i class="bi bi-search text-gray-400 text-sm"></i>
                                    </div>
                                    <input type="text" name="search" class="block w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-sm" 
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
                                <a href="tenants.php" class="inline-flex items-center px-3 py-2 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors mt-3">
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
                                                        <a href="tenant_view.php?id=<?php echo $lease['tenant_id']; ?>" 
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
                                                                onclick="terminateLease(<?php echo $lease['id']; ?>, '<?php echo htmlspecialchars($lease['tenant_name']); ?>', '<?php echo htmlspecialchars($lease['unit_code']); ?>', '<?php echo $lease['end_date']; ?>', '<?php echo $lease['deposit_amount']; ?>', '<?php echo $lease['latest_water_reading'] ?? 'N/A'; ?>')" 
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

<!-- Compact Terminate Lease Modal -->
<div class="modal fade" id="terminateLeaseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content bg-white rounded-lg shadow-xl border-0 overflow-hidden">
            <!-- Compact Header -->
            <div class="bg-gradient-to-r from-amber-500 to-orange-600 text-white px-4 py-3">
                <div class="flex items-center justify-between">
                    <h5 class="text-lg font-bold flex items-center">
                        <i class="bi bi-house-door mr-2"></i>Lease Termination - Move-Out Process
                    </h5>
                    <button type="button" class="text-white hover:text-gray-200 transition-colors" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg text-xl"></i>
                    </button>
                </div>
                <!-- Compact Progress -->
                <div class="mt-2">
                    <div class="w-full bg-amber-200 rounded-full h-1.5">
                        <div class="bg-white h-1.5 rounded-full transition-all duration-300" style="width: 0%" id="terminationProgress"></div>
                    </div>
                    <p class="text-xs text-amber-100 mt-1">Complete all sections to proceed</p>
                </div>
            </div>
            
            <form method="POST" id="terminateForm">
                <input type="hidden" name="action" value="terminate">
                <input type="hidden" name="id" id="terminate_lease_id">
                
                <div class="p-4 space-y-4 max-h-96 overflow-y-auto">
                    <!-- Compact Lease Info -->
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                        <div class="grid grid-cols-3 gap-3 text-sm">
                            <div>
                                <span class="text-blue-800 font-medium">Tenant:</span>
                                <p class="text-blue-900 font-semibold" id="terminate_tenant_name"></p>
                            </div>
                            <div>
                                <span class="text-blue-800 font-medium">Unit:</span>
                                <p class="text-blue-900 font-semibold" id="terminate_unit_code"></p>
                            </div>
                            <div>
                                <span class="text-blue-800 font-medium">Lease End:</span>
                                <p class="text-blue-900 font-semibold" id="terminate_end_date"></p>
                            </div>
                        </div>
                    </div>

                    <!-- Compact Checklist -->
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                        <h6 class="text-sm font-semibold text-gray-800 mb-3 flex items-center">
                            <i class="bi bi-list-check mr-2 text-blue-600"></i>Move-Out Checklist
                        </h6>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex items-center space-x-2 cursor-pointer text-sm">
                                <input type="checkbox" id="keys_returned" name="keys_returned" 
                                       class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                                <span class="text-gray-700">Keys returned</span>
                            </label>
                            <label class="flex items-center space-x-2 cursor-pointer text-sm">
                                <input type="checkbox" id="unit_cleaned" name="unit_cleaned" 
                                       class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                                <span class="text-gray-700">Unit cleaned</span>
                            </label>
                            <label class="flex items-center space-x-2 cursor-pointer text-sm">
                                <input type="checkbox" id="utilities_disconnected" name="utilities_disconnected" 
                                       class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                                <span class="text-gray-700">Utilities disconnected</span>
                            </label>
                            <label class="flex items-center space-x-2 cursor-pointer text-sm">
                                <input type="checkbox" id="mail_forwarded" name="mail_forwarded" 
                                       class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                                <span class="text-gray-700">Mail forwarded</span>
                            </label>
                            <label class="flex items-center space-x-2 cursor-pointer text-sm">
                                <input type="checkbox" id="damages_assessed" name="damages_assessed" 
                                       class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                                <span class="text-gray-700">Damages assessed</span>
                            </label>
                            <label class="flex items-center space-x-2 cursor-pointer text-sm">
                                <input type="checkbox" id="final_inspection" name="final_inspection" 
                                       class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                                <span class="text-gray-700">Final inspection</span>
                            </label>
                        </div>
                    </div>

                    <!-- Compact Financial Inputs -->
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="final_water_reading" class="block text-xs font-semibold text-gray-700 mb-1">
                                Final Water Reading <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="number" id="final_water_reading" name="final_water_reading" 
                                       step="0.01" min="0" required
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                <div class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
                                    <span class="text-gray-500 text-xs">m³</span>
                                </div>
                            </div>
                            <p class="text-xs text-gray-600 mt-1">Prev: <span id="previous_water_reading" class="font-medium">N/A</span></p>
                        </div>
                        
                        <div>
                            <label for="move_out_condition" class="block text-xs font-semibold text-gray-700 mb-1">
                                Unit Condition <span class="text-red-500">*</span>
                            </label>
                            <select id="move_out_condition" name="move_out_condition" required
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">Select condition...</option>
                                <option value="Excellent">Excellent - No issues</option>
                                <option value="Good">Good - Minor wear</option>
                                <option value="Fair">Fair - Some damage</option>
                                <option value="Poor">Poor - Significant damage</option>
                                <option value="Damaged">Damaged - Major repairs needed</option>
                            </select>
                        </div>
                    </div>

                    <!-- Compact Financial Summary -->
                    <div class="bg-green-50 border border-green-200 rounded-lg p-3">
                        <h6 class="text-sm font-semibold text-gray-800 mb-3 flex items-center">
                            <i class="bi bi-calculator mr-2 text-green-600"></i>Financial Summary
                        </h6>
                        <div class="grid grid-cols-2 gap-3 mb-3">
                            <div>
                                <label for="security_deposit_return" class="block text-xs font-semibold text-gray-700 mb-1">Deposit Return (₱)</label>
                                <input type="number" id="security_deposit_return" name="security_deposit_return" 
                                       step="0.01" min="0" value="0"
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-1 focus:ring-green-500 focus:border-green-500">
                                <p class="text-xs text-gray-600 mt-1">Original: <span id="original_deposit" class="font-medium text-green-700">₱0.00</span></p>
                            </div>
                            
                            <div>
                                <label for="final_billing_amount" class="block text-xs font-semibold text-gray-700 mb-1">Final Billing (₱)</label>
                                <input type="number" id="final_billing_amount" name="final_billing_amount" 
                                       step="0.01" min="0" value="0"
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-1 focus:ring-green-500 focus:border-green-500">
                                <p class="text-xs text-gray-600 mt-1">Includes outstanding balances</p>
                            </div>
                        </div>
                        
                        <!-- Compact Calculation Display -->
                        <div class="bg-white border border-gray-200 rounded-md p-3">
                            <div class="grid grid-cols-3 gap-3 text-center">
                                <div>
                                    <p class="text-xs font-semibold text-gray-600">Net Due</p>
                                    <p class="text-lg font-bold text-blue-600" id="net_amount">₱0.00</p>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold text-gray-600">Deposit Return</p>
                                    <p class="text-lg font-bold text-green-600" id="deposit_return_display">₱0.00</p>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold text-gray-600">Final Balance</p>
                                    <p class="text-lg font-bold text-indigo-600" id="final_balance">₱0.00</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Compact Notes -->
                    <div>
                        <label for="move_out_notes" class="block text-xs font-semibold text-gray-700 mb-1">Move-Out Notes</label>
                        <textarea id="move_out_notes" name="move_out_notes" rows="2" 
                                  placeholder="Describe damages, cleaning needed, repairs required..."
                                  class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-1 focus:ring-blue-500 focus:border-blue-500 resize-none"></textarea>
                    </div>

                    <!-- Compact Confirmation -->
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3">
                        <label class="flex items-start space-x-2 cursor-pointer">
                            <input type="checkbox" id="confirm_termination" required
                                   class="w-4 h-4 text-amber-600 rounded focus:ring-amber-500 mt-0.5">
                            <span class="text-sm text-amber-800 font-semibold">
                                I confirm all move-out procedures completed and want to terminate this lease.
                            </span>
                        </label>
                    </div>
                </div>
                
                <!-- Compact Footer -->
                <div class="bg-gray-50 px-4 py-3 border-t border-gray-200 flex justify-end space-x-2">
                    <button type="button" class="px-4 py-2 bg-gray-500 text-white text-sm rounded-md hover:bg-gray-600 focus:ring-2 focus:ring-gray-500 focus:ring-offset-1 transition-colors flex items-center" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle mr-1"></i>Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-gradient-to-r from-amber-500 to-orange-600 text-white text-sm rounded-md hover:from-amber-600 hover:to-orange-700 focus:ring-2 focus:ring-amber-500 focus:ring-offset-1 transition-all flex items-center disabled:opacity-50 disabled:cursor-not-allowed" id="terminate_submit_btn" disabled>
                        <i class="bi bi-check-circle mr-1"></i>Complete Termination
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
// Enhanced terminate lease function
function terminateLease(id, tenantName, unitCode, leaseEndDate, originalDeposit, previousWaterReading) {
    document.getElementById('terminate_lease_id').value = id;
    
    // Populate lease information
    document.getElementById('terminate_tenant_name').textContent = tenantName;
    document.getElementById('terminate_unit_code').textContent = unitCode;
    document.getElementById('terminate_end_date').textContent = leaseEndDate || 'N/A';
    document.getElementById('original_deposit').textContent = originalDeposit ? '₱' + parseFloat(originalDeposit).toFixed(2) : '₱0.00';
    document.getElementById('previous_water_reading').textContent = previousWaterReading || 'N/A';
    
    // Reset form
    document.getElementById('final_water_reading').value = '';
    document.getElementById('move_out_condition').value = '';
    document.getElementById('security_deposit_return').value = '0';
    document.getElementById('final_billing_amount').value = '0';
    document.getElementById('move_out_notes').value = '';
    document.getElementById('confirm_termination').checked = false;
    
    // Reset checklist
    const checkboxes = document.querySelectorAll('#terminateForm input[type="checkbox"]:not(#confirm_termination)');
    checkboxes.forEach(checkbox => checkbox.checked = false);
    
    // Reset progress bar
    document.getElementById('terminationProgress').style.width = '0%';
    
    // Reset financial calculations
    document.getElementById('net_amount').textContent = '₱0.00';
    document.getElementById('deposit_return_display').textContent = '₱0.00';
    document.getElementById('final_balance').textContent = '₱0.00';
    
    // Disable submit button initially
    document.getElementById('terminate_submit_btn').disabled = true;
    
    const modal = new bootstrap.Modal(document.getElementById('terminateLeaseModal'));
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

// Enhanced form validation with real-time calculations
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('terminateForm');
    const submitBtn = document.getElementById('terminate_submit_btn');
    const progressBar = document.getElementById('terminationProgress');
    
    if (!form || !submitBtn || !progressBar) return; // Exit if elements don't exist
    
    // Required fields
    const requiredFields = [
        'final_water_reading', 'move_out_condition', 'confirm_termination'
    ];
    
    // Financial fields for calculation
    const financialFields = [
        'security_deposit_return', 'final_billing_amount'
    ];
    
    function validateForm() {
        let completedSections = 0;
        let isValid = true;
        
        // Check required fields
        requiredFields.forEach(fieldId => {
            const field = document.getElementById(fieldId);
            if (!field || (!field.value.trim() && field.type !== 'checkbox') || (field.type === 'checkbox' && !field.checked)) {
                isValid = false;
            }
        });
        
        // Check checklist completion (at least 4 out of 6)
        const checkboxes = form.querySelectorAll('input[type="checkbox"]:not(#confirm_termination)');
        const checkedCount = Array.from(checkboxes).filter(cb => cb.checked).length;
        if (checkedCount < 4) {
            isValid = false;
        } else {
            completedSections++;
        }
        
        // Check financial section
        const hasFinancialData = document.getElementById('final_water_reading').value.trim() !== '';
        if (hasFinancialData) {
            completedSections++;
        }
        
        // Check required fields completion
        const hasRequiredFields = document.getElementById('final_water_reading').value.trim() !== '' && 
                                 document.getElementById('move_out_condition').value.trim() !== '';
        if (hasRequiredFields) {
            completedSections++;
        }
        
        // Update progress bar
        const progress = (completedSections / 3) * 100;
        progressBar.style.width = progress + '%';
        
        submitBtn.disabled = !isValid;
        return isValid;
    }
    
    function calculateFinancials() {
        const depositReturn = parseFloat(document.getElementById('security_deposit_return').value) || 0;
        const finalBilling = parseFloat(document.getElementById('final_billing_amount').value) || 0;
        
        const netAmount = finalBilling - depositReturn;
        
        document.getElementById('net_amount').textContent = `₱${netAmount.toFixed(2)}`;
        document.getElementById('deposit_return_display').textContent = `₱${depositReturn.toFixed(2)}`;
        document.getElementById('final_balance').textContent = `₱${netAmount.toFixed(2)}`;
    }
    
    // Add event listeners
    requiredFields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            field.addEventListener('input', validateForm);
            field.addEventListener('change', validateForm);
        }
    });
    
    financialFields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            field.addEventListener('input', () => {
                calculateFinancials();
                validateForm();
            });
        }
    });
    
    // Checklist validation
    form.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
        checkbox.addEventListener('change', validateForm);
    });
    
    // Initial validation
    validateForm();
});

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

<?php include __DIR__ . '/../views/footer.php'; ?>