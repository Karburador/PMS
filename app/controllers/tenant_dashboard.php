<?php
/**
 * eLease - Tenant Dashboard
 * Modern tenant dashboard with analytics and insights
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Tenant Dashboard';

// Get tenant information
try {
    $userId = $_SESSION['user_id'];
    $db = Database::getInstance();

    // Get tenant details
    $tenant = $db->fetch("
        SELECT t.*, u.unit_code, u.monthly_rent, user.name as tenant_name, user.email, user.phone
        FROM tenants t
        LEFT JOIN units u ON t.unit_id = u.id
        JOIN users user ON t.user_id = user.id
        WHERE t.user_id = ?
    ", [$userId]);
    
    if (!$tenant) {
        setFlashMessage('error', 'Tenant information not found.');
        redirect('login.php');
    }
    
    // Get active lease first
    $lease = $db->fetch("
        SELECT * FROM leases 
        WHERE tenant_id = ? AND status = 'active'
        ORDER BY created_at DESC 
        LIMIT 1
    ", [$tenant['id']]);
    
    // Fallback: derive unit assignment from active lease if tenant record lacks unit
    if (empty($tenant['unit_id']) || empty($tenant['unit_code'])) {
        $leaseUnit = $db->fetch("
            SELECT l.unit_id, u.unit_code, u.monthly_rent
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            WHERE l.tenant_id = ? AND l.status = 'active'
            ORDER BY l.created_at DESC
            LIMIT 1
        ", [$tenant['id']]);
        if ($leaseUnit) {
            $tenant['unit_id'] = $tenant['unit_id'] ?: $leaseUnit['unit_id'];
            $tenant['unit_code'] = $tenant['unit_code'] ?? $leaseUnit['unit_code'];
            $tenant['monthly_rent'] = $tenant['monthly_rent'] ?? $leaseUnit['monthly_rent'];
        }
    }
    
    // Data cleanup: if tenant has unit_id but no active lease, clear it
    if ($tenant['unit_id'] && !$lease) {
        $stmt = $db->prepare("UPDATE tenants SET unit_id = NULL WHERE id = ?");
        $stmt->execute([$tenant['id']]);
        $tenant['unit_id'] = null;
        $tenant['unit_code'] = null;
        $tenant['monthly_rent'] = null;
    }
    
    // Initialize arrays to prevent errors
    $openInvoices = [];
    $recentPayments = [];
    $maintenanceRequests = [];
    $companions = [];
    $announcements = [];
    $totalDue = 0;

    // Safe defaults to avoid undefined notices when no active lease
    $nextDueDate = null;
    $lastPayment = null;
    $currentYM = date('Y-m');
    $currentWaterUnits = 0.0;
    $currentBalance = 0.0;
    $totalPaid = 0.0;
    $leaseProgressPct = 0;
    $elapsedDays = 0;
    $totalDays = 0;
    $leaseEndStr = null;
    $pendingTermination = null;
    
    if ($lease) {
        // Get open invoices
        // Open invoices summarized per-invoice (avoid duplicates from invoice_items)
        $openInvoices = $db->fetchAll("
            SELECT
                i.id,
                i.invoice_no,
                i.due_date,
                i.status,
                i.total_due,
                i.invoice_type,
                -- aggregated kinds (types) for display (fallback for old invoices)
                (SELECT GROUP_CONCAT(DISTINCT ii.kind ORDER BY ii.kind SEPARATOR ', ')
                   FROM invoice_items ii
                  WHERE ii.invoice_id = i.id) AS kinds,
                -- total paid against this invoice
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = i.id), 0) AS paid_amount
            FROM invoices i
            WHERE i.lease_id = ?
              AND i.status IN ('unpaid', 'partial')
            ORDER BY i.due_date ASC
        ", [$lease['id']]);
        
        // Get recent payments
        $recentPayments = $db->fetchAll("
            SELECT p.*, i.invoice_no, i.total_due
            FROM payments p
            JOIN invoices i ON p.invoice_id = i.id
            WHERE p.lease_id = ?
            ORDER BY p.paid_at DESC
            LIMIT 5
        ", [$lease['id']]);
        
        // Calculate total due (remaining balance per invoice)
        $totalDue = 0;
        foreach ($openInvoices as $invoice) {
            $balance = max(0, (float)($invoice['total_due'] ?? 0) - (float)($invoice['paid_amount'] ?? 0));
            $totalDue += $balance;
        }

        // Dashboard analytics datasets (last 6 months)
        // Build baseline month labels (YYYY-MM) for the last 6 months including current
        $monthLabels = [];
        $monthCursor = new DateTime('first day of this month');
        for ($i = 5; $i >= 0; $i--) {
            $label = (clone $monthCursor)->modify("-{$i} month")->format('Y-m');
            $monthLabels[] = $label;
        }

        // Rent totals by month
        $rentByMonth = array_fill_keys($monthLabels, 0);
        $rentRows = $db->fetchAll("
            SELECT DATE_FORMAT(i.issue_date, '%Y-%m') AS ym, SUM(ii.total) AS total
            FROM invoices i
            JOIN invoice_items ii ON ii.invoice_id = i.id
            WHERE i.lease_id = ?
              AND ii.kind = 'rent'
              AND i.issue_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            GROUP BY ym
            ORDER BY ym
        ", [$lease['id']]);
        foreach ($rentRows as $r) {
            if (!empty($r['ym'])) { $rentByMonth[$r['ym']] = (float)$r['total']; }
        }

        // Water consumption (units) by month
        $waterByMonth = array_fill_keys($monthLabels, 0);
        $waterRows = $db->fetchAll("
            SELECT DATE_FORMAT(i.issue_date, '%Y-%m') AS ym, SUM(ii.qty) AS units
            FROM invoices i
            JOIN invoice_items ii ON ii.invoice_id = i.id
            WHERE i.lease_id = ?
              AND ii.kind = 'water'
              AND i.issue_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            GROUP BY ym
            ORDER BY ym
        ", [$lease['id']]);
        foreach ($waterRows as $w) {
            if (!empty($w['ym'])) { $waterByMonth[$w['ym']] = (float)$w['units']; }
        }

        // Payments by month
        $paymentsByMonth = array_fill_keys($monthLabels, 0);
        $paymentRows = $db->fetchAll("
            SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS total
            FROM payments p
            WHERE p.lease_id = ?
              AND p.paid_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
            GROUP BY ym
            ORDER BY ym
        ", [$lease['id']]);
        foreach ($paymentRows as $p) {
            if (!empty($p['ym'])) { $paymentsByMonth[$p['ym']] = (float)$p['total']; }
        }

        // Total payments to date for this lease
        $totalPaidRow = $db->fetch("
            SELECT COALESCE(SUM(amount), 0) AS total
            FROM payments
            WHERE lease_id = ?
        ", [$lease['id']]);
        $totalPaid = (float)($totalPaidRow['total'] ?? 0.0);

        // Water reading logic (current reading is shown only after at least one recorded reading)
        $waterReadingsCountRow = $db->fetch("
            SELECT COUNT(*) AS cnt
            FROM ledger_entries
            WHERE lease_id = ? AND type = 'water'
        ", [$lease['id']]);
        $waterReadingsCount = (int)($waterReadingsCountRow['cnt'] ?? 0);

        // Upcoming due invoices within 7 days
        $dueSoon = $db->fetchAll("
            SELECT i.id, i.invoice_no, i.due_date, i.total_due, i.status
            FROM invoices i
            WHERE i.lease_id = ?
              AND i.status IN ('unpaid','partial')
              AND i.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
            ORDER BY i.due_date ASC
        ", [$lease['id']]);

        // Prepare data for front-end charts
        $chartMonthLabels = array_map(function($ym){
            $dt = DateTime::createFromFormat('Y-m', $ym);
            return $dt ? $dt->format('M Y') : $ym;
        }, $monthLabels);

        // Dashboard KPI helpers
        $nextDueDate = null;
        foreach ($openInvoices as $inv) {
            if (in_array($inv['status'], ['unpaid','partial'])) {
                $d = $inv['due_date'];
                if ($d && ($nextDueDate === null || $d < $nextDueDate)) {
                    $nextDueDate = $d;
                }
            }
        }
        $lastPayment = $recentPayments[0] ?? null;
        $currentYM = date('Y-m');
        $currentWaterUnits = isset($waterByMonth[$currentYM]) ? (float)$waterByMonth[$currentYM] : 0;

        // KPI: balances and lease progress
        $currentBalance = (float)$totalDue;

        $leaseStart = !empty($lease['start_date']) ? new DateTime($lease['start_date']) : null;
        $leaseEnd = !empty($lease['end_date']) ? new DateTime($lease['end_date']) : ($leaseStart ? (clone $leaseStart)->modify('+12 months') : null);
        $today = new DateTime();

        if ($leaseStart && $leaseEnd && $leaseEnd > $leaseStart) {
            $totalDays = (int)$leaseStart->diff($leaseEnd)->days;
            $elapsedBase = ($today < $leaseEnd) ? $today : $leaseEnd;
            $elapsedDays = (int)$leaseStart->diff($elapsedBase)->days;
            $leaseProgressPct = $totalDays > 0 ? max(0, min(100, round(($elapsedDays / $totalDays) * 100))) : 0;
            $leaseEndStr = $leaseEnd->format('Y-m-d');
        } else {
            $totalDays = 0;
            $elapsedDays = 0;
            $leaseProgressPct = 0;
            $leaseEndStr = null;
        }

        // Check if there is an existing pending lease termination request
        $pendingTermination = $db->fetch("
            SELECT id, preferred_end_date, requested_at, status
            FROM lease_termination_requests
            WHERE lease_id = ? AND status = 'pending'
            ORDER BY requested_at DESC
            LIMIT 1
        ", [$lease['id']]);

    }
    
    // Handle lease termination request submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_termination') {
        try {
            if (!$lease) {
                throw new Exception('No active lease found.');
            }

            // CSRF validation if available
            if (function_exists('verifyCsrfToken')) {
                if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                    throw new Exception('Invalid CSRF token.');
                }
            }

            // Prevent duplicate pending requests
            $existing = $db->fetch("
                SELECT id FROM lease_termination_requests
                WHERE lease_id = ? AND status = 'pending' LIMIT 1
            ", [$lease['id']]);
            if ($existing) {
                setFlashMessage('warning', 'A termination request is already pending review.');
                redirect('tenant_dashboard.php');
                exit;
            }

            // Validate inputs
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($reason === '') {
                throw new Exception('Reason is required.');
            }
            $reason = mb_substr($reason, 0, 1000);

            $preferredRaw = trim((string)($_POST['preferred_end_date'] ?? ''));
            $preferredDate = null;
            if ($preferredRaw !== '') {
                $dt = DateTime::createFromFormat('Y-m-d', $preferredRaw);
                $valid = $dt && $dt->format('Y-m-d') === $preferredRaw;
                if (!$valid) {
                    throw new Exception('Invalid preferred end date.');
                }
                $preferredDate = $dt->format('Y-m-d');
            }

            // Insert request
            $stmt = $db->prepare("
                INSERT INTO lease_termination_requests (lease_id, tenant_id, reason, preferred_end_date, status)
                VALUES (?, ?, ?, ?, 'pending')
            ");
            $stmt->execute([$lease['id'], $tenant['id'], $reason, $preferredDate]);

            setFlashMessage('success', 'Lease termination request submitted. We will notify you once reviewed.');
            redirect('tenant_dashboard.php');
            exit;
        } catch (Exception $e) {
            error_log('Lease termination request error: ' . $e->getMessage());
            setFlashMessage('error', $e->getMessage());
            redirect('tenant_dashboard.php');
            exit;
        }
    }

    // Get maintenance requests
    $maintenanceRequests = $db->fetchAll("
        SELECT mr.*
        FROM maintenance_requests mr
        JOIN tenants t ON mr.tenant_id = t.id
        WHERE t.user_id = ?
        ORDER BY mr.created_at DESC
        LIMIT 5
    ", [$userId]);
    
    // Get companions
    $companions = $db->fetchAll("
        SELECT * FROM tenant_companions
        WHERE tenant_id = ?
        ORDER BY created_at ASC
    ", [$tenant['id']]);
    
    // Get recent announcements
    $announcements = $db->fetchAll("
        SELECT * FROM announcements
        WHERE (target_audience = 'all' OR target_audience = 'tenants')
        ORDER BY created_at DESC
        LIMIT 5
    ");
    
} catch (Exception $e) {
    error_log('Tenant dashboard error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading dashboard data.');
}

include __DIR__ . '/../views/header.php';
?>

<div class="container mx-auto px-6 py-8">
<!-- Dashboard Header -->
<div class="mb-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div>
            <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                <i class="bi bi-house mr-2 text-blue-600"></i>
                Welcome back, <?php echo htmlspecialchars($_SESSION['user_name']); ?>! 👋
                    </h1>
            <p class="mt-1 text-sm text-gray-600 flex items-center">
                <i class="bi bi-house-door mr-2"></i>
                        Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
                        <?php if (isset($tenant['monthly_rent'])): ?>
                            • <?php echo formatCurrency($tenant['monthly_rent']); ?>/month
                        <?php endif; ?>
                    </p>
                </div>
        <div class="mt-2 sm:mt-0">
            <button type="button" onclick="refreshDashboard()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-clockwise mr-1"></i>
                Refresh
                        </button>
                    </div>
                </div>
            </div>

<!-- KPI Cards Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <!-- Current Balance -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
                            <div>
                <p class="text-xs font-medium text-gray-600">Current Balance</p>
                <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo formatCurrency($currentBalance); ?></p>
                            </div>
            <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-wallet2 text-yellow-600 text-lg"></i>
                        </div>
                    </div>
                </div>

    <!-- Next Due Date -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
                            <div>
                <p class="text-xs font-medium text-gray-600">Next Due Date</p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?php echo $nextDueDate ? formatDate($nextDueDate) : '—'; ?></p>
                            </div>
            <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-calendar-event text-blue-600 text-lg"></i>
                        </div>
                    </div>
                </div>

    <!-- Total Paid -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
                            <div>
                <p class="text-xs font-medium text-gray-600">Total Paid</p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?php echo formatCurrency($totalPaid); ?></p>
                            </div>
            <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-credit-card-2-front text-green-600 text-lg"></i>
                        </div>
                    </div>
                </div>

    <!-- Water Consumption -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
        <div class="flex items-center justify-between">
                            <div>
                <p class="text-xs font-medium text-gray-600">Water Consumption</p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?php echo number_format($currentWaterUnits, 2); ?> units</p>
                            </div>
            <div class="w-10 h-10 bg-cyan-100 rounded-lg flex items-center justify-center">
                <i class="bi bi-droplet-half text-cyan-600 text-lg"></i>
                        </div>
                    </div>
                </div>
            </div>

            
            <?php displayFlashMessage(); ?>
            
            <!-- System Information Box -->
<div class="mb-4">
    <div class="bg-blue-50 border border-blue-200 rounded-md p-3">
        <div class="flex">
            <div class="flex-shrink-0">
                <i class="bi bi-info-circle text-blue-400"></i>
            </div>
            <div class="ml-2">
                <p class="text-sm text-blue-800">
                        <strong>Account Security:</strong> Your account uses a secure auto-generated password. For your security, we recommend changing your password regularly through your profile settings.
                </p>
            </div>
                    </div>
                </div>
            </div>
            
<!-- Main Content Grid -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
                <!-- Lease Information -->
    <div class="lg:col-span-1">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-file-earmark-text mr-2 text-blue-600"></i>Lease Details
                            </h6>
                        </div>
            <div class="p-4">
                            <?php if ($lease): ?>
                                <?php
                                    $paymentDay = $lease['payment_anniversary_day'] ?? null;
                                    $paymentDayText = 'Not set';
                                    if (!is_null($paymentDay)) {
                                        $paymentDayText = (int)$paymentDay . date('S', mktime(0, 0, 0, 1, (int)$paymentDay, 2000)) . ' of each month';
                                    }
                                ?>
                    <div class="mb-4 p-3 rounded-lg border border-gray-200 bg-gray-50 flex justify-between items-center">
                                    <div>
                            <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Unit</div>
                            <div class="text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?></div>
                                    </div>
                        <div class="text-right">
                            <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Status</div>
                                        <div><?php echo getStatusBadge($lease['status'] ?? 'active'); ?></div>
                                    </div>
                                </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="space-y-3">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">Start Date</span>
                                <span class="text-sm font-semibold text-gray-900"><?php echo formatDate($lease['start_date']); ?></span>
                                    </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">End Date</span>
                                <span class="text-sm font-semibold text-gray-900"><?php echo !empty($lease['end_date']) ? formatDate($lease['end_date']) : '—'; ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">Monthly Rent</span>
                                <span class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($lease['rent_amount']); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">Payment Day</span>
                                <span class="text-sm font-semibold text-gray-900"><?php echo $paymentDayText; ?></span>
                            </div>
                        </div>
                        <div class="space-y-3">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">Advance</span>
                                <span class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($lease['advance_amount']); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">Deposit</span>
                                <span class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($lease['deposit_amount']); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">Initial Water Reading</span>
                                <span class="text-sm font-semibold text-gray-900"><?php echo number_format((float)$lease['initial_water_reading'], 2); ?> units</span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-600">Current Water Reading</span>
                                <span class="text-sm font-semibold text-gray-900">
                                                    <?php
                                                    // Show current reading only if at least one water reading has been recorded
                                                    if (isset($waterReadingsCount) && $waterReadingsCount > 0) {
                                                        echo number_format((float)($lease['last_water_reading'] ?? 0), 2) . ' units';
                                                    } else {
                                        echo '<span class="text-gray-500">Not recorded</span>';
                                                    }
                                                    ?>
                                                </span>
                            </div>
                                    </div>
                                </div>

                    <div class="mt-4 p-3 bg-blue-50 border border-blue-200 rounded-lg flex items-center">
                        <i class="bi bi-calendar-event text-blue-600 mr-2"></i>
                                    <div>
                            <strong class="text-sm text-blue-900">Next Due Date:</strong>
                            <span class="ml-1 text-sm text-blue-800"><?php echo $nextDueDate ? formatDate($nextDueDate) : '—'; ?></span>
                                    </div>
                                </div>

                                <?php if (!empty($pendingTermination)): ?>
                    <div class="mt-3 p-3 bg-yellow-50 border border-yellow-200 rounded-lg flex items-center">
                        <i class="bi bi-hourglass-split text-yellow-600 mr-2"></i>
                                    <div>
                            <strong class="text-sm text-yellow-900">Termination Request:</strong>
                            <span class="ml-1 text-sm text-yellow-800">Pending — Preferred end date: <?php echo formatDate($pendingTermination['preferred_end_date'] ?? null); ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>

                    <div class="text-center mt-4">
                        <a href="tenant_profile.php" class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                            <i class="bi bi-eye mr-1"></i>View Full Details
                                    </a>
                                </div>
                            <?php else: ?>
                    <div class="text-center py-8">
                        <i class="bi bi-exclamation-triangle text-yellow-500 text-4xl"></i>
                        <h6 class="mt-3 text-sm font-medium text-gray-900">No Active Lease</h6>
                        <p class="text-sm text-gray-500">Please contact your administrator.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Payment Summary -->
    <div class="lg:col-span-2">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
                <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-receipt mr-2 text-blue-600"></i>Outstanding Invoices
                            </h6>
                <a href="tenant_payments.php" class="inline-flex items-center px-3 py-1.5 border border-blue-300 text-xs font-medium rounded-md text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-credit-card mr-1"></i>Make Payment
                            </a>
                        </div>
            <div class="p-4">
                            <?php if (!empty($lease) && !empty($dueSoon)): ?>
                    <div class="mb-4 p-3 bg-blue-50 border border-blue-200 rounded-lg flex items-center">
                        <i class="bi bi-bell text-blue-600 mr-2"></i>
                                    <div>
                            <strong class="text-sm text-blue-900">Upcoming due invoices:</strong>
                                        <?php foreach ($dueSoon as $i => $d): ?>
                                <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                                #<?php echo htmlspecialchars($d['invoice_no']); ?> due <?php echo formatDate($d['due_date']); ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($openInvoices)): ?>
                    <div class="overflow-x-auto">
                        <table class="w-full table-modern" style="min-width: 100%;" id="invoicesTable">
                            <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice #</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Types</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Paid</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                            </tr>
                                        </thead>
                            <tbody class="bg-white divide-y divide-gray-100">
                                            <?php foreach ($openInvoices as $invoice): ?>
                                                <?php $balance = max(0, (float)($invoice['total_due'] ?? 0) - (float)($invoice['paid_amount'] ?? 0)); ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            <a href="tenant_invoice_view.php?id=<?php echo $invoice['id']; ?>" class="text-sm font-semibold text-blue-600 hover:text-blue-800">
                                                            <?php echo htmlspecialchars($invoice['invoice_no']); ?>
                                                        </a>
                                                    </td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                                        <?php
                                                            // Check for new invoice_type first, then fall back to kinds
                                                            $invoiceType = $invoice['invoice_type'] ?? '';
                                                            $kinds = array_filter(array_map('trim', explode(',', (string)($invoice['kinds'] ?? ''))));
                                                            
                                                            if (!empty($invoiceType)) {
                                                                // Use new invoice_type system
                                                                $color = 'gray';
                                                                $label = $invoiceType;
                                                                
                                                                switch ($invoiceType) {
                                                                    case 'rent':
                                                                        $color = 'blue';
                                                                        $label = 'Rent';
                                                                        break;
                                                                    case 'water':
                                                                        $color = 'cyan';
                                                                        $label = 'Water';
                                                                        break;
                                                                    case 'advance':
                                                                        $color = 'green';
                                                                        $label = 'Advance';
                                                                        break;
                                                                    case 'deposit':
                                                                        $color = 'yellow';
                                                                        $label = 'Deposit';
                                                                        break;
                                                                    case 'cusa':
                                                                        $color = 'orange';
                                                                        $label = 'CUSA (Common Use Service Area)';
                                                                        break;
                                                                    case 'parking':
                                                                        $color = 'purple';
                                                                        $label = 'Parking';
                                                                        break;
                                                                    default:
                                                                        $color = 'gray';
                                                                        $label = ucfirst($invoiceType);
                                                                }
                                                                
                                                                echo '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-' . $color . '-100 text-' . $color . '-800">' . htmlspecialchars($label) . '</span>';
                                                            } elseif (!empty($kinds)) {
                                                                // Fall back to old kinds system
                                                                foreach ($kinds as $k) {
                                                                    $color = ($k === 'rent') ? 'blue' : (($k === 'water') ? 'cyan' : 'gray');
                                                                    echo '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-' . $color . '-100 text-' . $color . '-800 mr-1">' . htmlspecialchars(ucfirst($k)) . '</span>';
                                                                }
                                                            } else {
                                                                echo '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">—</span>';
                                                            }
                                                        ?>
                                                    </td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                                        <?php
                                                        $dueDate = $invoice['due_date'];
                                                        $isOverdue = isOverdue($dueDate);
                                            $dueClass = $isOverdue ? 'text-red-600' : 'text-gray-900';
                                                        ?>
                                            <span class="text-sm <?php echo $dueClass; ?>">
                                                            <?php echo formatDate($dueDate); ?>
                                                            <?php if ($isOverdue): ?>
                                                    <i class="bi bi-exclamation-triangle ml-1"></i>
                                                            <?php endif; ?>
                                                        </span>
                                                    </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-gray-900"><?php echo formatCurrency($invoice['total_due']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-green-600"><?php echo formatCurrency($invoice['paid_amount']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold <?php echo $balance > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                                        <?php echo formatCurrency($balance); ?>
                                                    </td>
                                        <td class="px-3 py-2 whitespace-nowrap"><?php echo getStatusBadge($invoice['status']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            <a href="tenant_invoice_view.php?id=<?php echo $invoice['id']; ?>" class="inline-flex items-center px-2 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" title="View Details">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                    <div class="mt-4 p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
                        <div class="flex items-center">
                            <i class="bi bi-exclamation-triangle text-yellow-600 mr-2"></i>
                            <strong class="text-sm text-yellow-900">Total Outstanding:</strong> 
                            <span class="ml-2 text-lg font-bold text-yellow-800"><?php echo formatCurrency($totalDue); ?></span>
                                    </div>
                                </div>
                            <?php else: ?>
                    <div class="text-center py-8">
                        <div class="w-20 h-20 bg-green-100 rounded-full inline-flex items-center justify-center mb-4">
                            <i class="bi bi-check-circle text-green-600 text-3xl"></i>
                                    </div>
                        <h5 class="text-green-600 font-semibold mb-2">All Caught Up!</h5>
                        <p class="text-gray-500">You have no outstanding invoices.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Second Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
                <!-- Recent Payments -->
    <div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-credit-card mr-2 text-blue-600"></i>Recent Payments
                            </h6>
                        </div>
            <div class="p-4">
                            <?php if (!empty($recentPayments)): ?>
                    <div class="overflow-x-auto">
                        <table class="w-full table-modern" style="min-width: 100%;" id="paymentsTable">
                            <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice #</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                            </tr>
                                        </thead>
                            <tbody class="bg-white divide-y divide-gray-100">
                                            <?php foreach ($recentPayments as $payment): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500"><?php echo formatDate($payment['paid_at']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($payment['invoice_no']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm font-bold text-green-600"><?php echo formatCurrency($payment['amount']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                                            <?php 
                                                            $methodRaw = (string)$payment['method'];
                                                            $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                                            echo $methodLabel;
                                                            ?>
                                                        </span>
                                                    </td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            <a href="tenant_payment_view.php?id=<?php echo $payment['id']; ?>" class="inline-flex items-center px-2 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" title="View Details">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                    <div class="text-center mt-4">
                        <a href="tenant_ledger.php" class="inline-flex items-center px-3 py-1.5 border border-green-300 text-xs font-medium rounded-md text-green-700 bg-green-50 hover:bg-green-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                            <i class="bi bi-eye mr-1"></i>View Full Payment History
                                    </a>
                                </div>
                            <?php else: ?>
                    <div class="text-center py-8">
                        <i class="bi bi-credit-card text-gray-400 text-4xl"></i>
                        <h6 class="mt-3 text-sm font-medium text-gray-900">No Payment History</h6>
                        <p class="text-sm text-gray-500">Payments will appear here once made.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Maintenance Requests -->
    <div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
                <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-tools mr-2 text-blue-600"></i>Maintenance Requests
                            </h6>
                <a href="tenant_maintenance.php" class="inline-flex items-center px-3 py-1.5 border border-blue-300 text-xs font-medium rounded-md text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-plus mr-1"></i>New Request
                            </a>
                        </div>
            <div class="p-4">
                            <?php if (!empty($maintenanceRequests)): ?>
                    <div class="space-y-3">
                                <?php foreach ($maintenanceRequests as $request): ?>
                            <div class="p-3 bg-blue-50 border border-blue-200 rounded-lg">
                                <div class="flex justify-between items-start">
                                    <div class="flex-1">
                                        <h6 class="text-sm font-semibold text-gray-900 mb-1"><?php echo htmlspecialchars($request['title'] ?? $request['category']); ?></h6>
                                        <p class="text-xs text-gray-600 mb-1">
                                                        <?php echo truncate($request['description'], 80); ?>
                                                    </p>
                                                </div>
                                    <div class="text-right ml-3">
                                                    <?php echo getStatusBadge($request['status']); ?>
                                                    <br>
                                        <small class="text-xs text-gray-500">
                                                        <?php echo timeAgo($request['created_at']); ?>
                                                    </small>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                    </div>
                            <?php else: ?>
                    <div class="text-center py-8">
                        <i class="bi bi-tools text-gray-400 text-4xl"></i>
                        <h6 class="mt-3 text-sm font-medium text-gray-900">No Maintenance Requests</h6>
                        <p class="text-sm text-gray-500">All systems are working properly.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Third Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
                <!-- Companions -->
    <div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-people mr-2 text-blue-600"></i>Household Companions
                            </h6>
                        </div>
            <div class="p-4">
                            <?php if (!empty($companions)): ?>
                    <div class="overflow-x-auto">
                        <table class="w-full table-modern" style="min-width: 100%;" id="companionsTable">
                            <thead class="bg-gradient-to-r from-slate-50 to-gray-100">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Relationship</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID Number</th>
                                            </tr>
                                        </thead>
                            <tbody class="bg-white divide-y divide-gray-100">
                                            <?php foreach ($companions as $companion): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($companion['full_name']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                                            <?php echo htmlspecialchars($companion['relationship']); ?>
                                                        </span>
                                                    </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500">
                                                        <?php if ($companion['government_id_no']): ?>
                                                            <?php echo htmlspecialchars($companion['government_id_no']); ?>
                                                        <?php else: ?>
                                                <span class="text-gray-400">Not provided</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                    <div class="text-center py-8">
                        <i class="bi bi-people text-gray-400 text-4xl"></i>
                        <h6 class="mt-3 text-sm font-medium text-gray-900">No Companions</h6>
                        <p class="text-sm text-gray-500">No household companions registered.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Announcements -->
    <div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-megaphone mr-2 text-blue-600"></i>Recent Announcements
                            </h6>
                        </div>
            <div class="p-4">
                            <?php if (!empty($announcements)): ?>
                    <div class="space-y-3">
                                <?php foreach ($announcements as $announcement): ?>
                            <div class="p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
                                <h6 class="text-sm font-semibold text-gray-900 mb-2">
                                                <?php echo htmlspecialchars($announcement['title']); ?>
                                            </h6>

                                            <!-- Preview body (short) -->
                                <p class="text-xs text-gray-600 mb-3">
                                                <?php echo truncate($announcement['body'], 160); ?>
                                            </p>

                                            <!-- Hidden full body to load into modal -->
                                <div id="ann-full-<?php echo (int)$announcement['id']; ?>" class="hidden ann-full">
                                                <?php echo nl2br(htmlspecialchars($announcement['body'])); ?>
                                            </div>

                                <div class="flex justify-between items-center">
                                    <small class="text-xs text-gray-500">
                                                    <?php echo timeAgo($announcement['created_at']); ?>
                                                </small>
                                    <div class="flex items-center space-x-2">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 mr-2">
                                                        <?php echo ucfirst($announcement['priority'] ?? 'normal'); ?>
                                                    </span>
                                                    <button
                                                        type="button"
                                            class="inline-flex items-center px-2 py-1 border border-yellow-300 text-xs font-medium rounded text-yellow-800 bg-yellow-50 hover:bg-yellow-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#announcementModal"
                                                        data-ann-id="<?php echo (int)$announcement['id']; ?>"
                                                        data-ann-title="<?php echo htmlspecialchars($announcement['title'], ENT_QUOTES); ?>"
                                                        data-ann-created="<?php echo formatDate($announcement['created_at']); ?>"
                                                        data-ann-priority="<?php echo ucfirst($announcement['priority'] ?? 'normal'); ?>"
                                                    >
                                                        Read full
                                                    </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                    </div>
                            <?php else: ?>
                    <div class="text-center py-8">
                        <i class="bi bi-megaphone text-gray-400 text-4xl"></i>
                        <h6 class="mt-3 text-sm font-medium text-gray-900">No Announcements</h6>
                        <p class="text-sm text-gray-500">No recent announcements available.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                <i class="bi bi-lightning mr-2 text-blue-600"></i>Quick Actions
                            </h6>
                        </div>
        <div class="p-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <a href="tenant_maintenance.php" class="block p-4 border border-gray-300 rounded-lg text-center hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                        <i class="bi bi-tools text-3xl text-blue-600 mb-2"></i>
                        <span class="text-sm font-medium text-gray-900">Maintenance Request</span>
                                    </a>
                                </div>
                <div>
                    <a href="tenant_invoices.php" class="block p-4 border border-gray-300 rounded-lg text-center hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                        <i class="bi bi-receipt text-3xl text-blue-600 mb-2"></i>
                        <span class="text-sm font-medium text-gray-900">View Invoices</span>
                                    </a>
                                </div>
                <div>
                    <a href="tenant_payments.php" class="block p-4 border border-gray-300 rounded-lg text-center hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                        <i class="bi bi-credit-card text-3xl text-green-600 mb-2"></i>
                        <span class="text-sm font-medium text-gray-900">Make Payment</span>
                                    </a>
                                </div>
                <div>
                    <a href="tenant_parking_cancel.php" class="block p-4 border border-gray-300 rounded-lg text-center hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors">
                        <i class="bi bi-car-front text-3xl text-red-600 mb-2"></i>
                        <span class="text-sm font-medium text-gray-900">Cancel Parking</span>
                    </a>
                </div>
                <div>
                    <a href="tenant_profile.php" class="block p-4 border border-gray-300 rounded-lg text-center hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors">
                        <i class="bi bi-person text-3xl text-gray-600 mb-2"></i>
                        <span class="text-sm font-medium text-gray-900">Update Profile</span>
                    </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <!-- Announcement Modal -->
        <div class="modal fade" id="announcementModal" tabindex="-1" aria-labelledby="announcementModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="announcementModalLabel">Announcement</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <small class="text-muted ann-created"></small>
                            <span class="badge bg-warning text-dark ann-priority"></span>
                        </div>
                        <div class="ann-body"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>


        </main>

        <style>
/* White background and clean layout */
body {
    background-color: #f8f9fa;
}

/* Sidebar styling */
.sidebar {
    background-color: #ffffff !important;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
}

.sidebar .nav-link {
    color: #495057;
    padding: 0.75rem 1rem;
    border-radius: 0.375rem;
    margin-bottom: 0.25rem;
    transition: all 0.2s;
}

.sidebar .nav-link:hover {
    color: #4e73df;
    background-color: #f8f9fc;
}

.sidebar .nav-link.active {
    color: #4e73df;
    background-color: #eef2ff;
    font-weight: 600;
}

/* Card styling */
.card {
    border: none;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15) !important;
    border-radius: 0.5rem;
}

.card-header {
    background-color: #ffffff;
    border-bottom: 1px solid #e3e6f0;
    padding: 1rem 1.25rem;
}

.card-header h6 {
    font-size: 1.1rem;
    font-weight: 700;
    color: inherit;
    margin: 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Border left styling for cards */
.border-left-primary { border-left: 4px solid #4e73df !important; }
.border-left-success { border-left: 4px solid #1cc88a !important; }
.border-left-warning { border-left: 4px solid #f6c23e !important; }
.border-left-info { border-left: 4px solid #36b9cc !important; }

/* Text styling */
.text-xs {
    font-size: 0.75rem;
    font-weight: 600;
}

.h5 {
    font-size: 1.75rem;
    font-weight: 700;
}

/* Table styling */
.table thead th {
    background-color: #f8f9fc;
    border-bottom: 2px solid #dee2e6;
    font-weight: 600;
    color: #495057;
    text-transform: uppercase;
    font-size: 0.85rem;
    letter-spacing: 0.5px;
}

.table td {
    vertical-align: middle;
}

/* Badge styling */
.badge {
    font-size: 0.75rem;
    font-weight: 600;
    padding: 0.5em 0.75em;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .sidebar {
        position: fixed;
        top: 0;
        bottom: 0;
        left: 0;
        z-index: 100;
        padding: 48px 0 0;
        box-shadow: inset -1px 0 0 rgba(0, 0, 0, .1);
    }
    
    .card-header h6 {
        font-size: 1rem;
    }
    
    .h5 {
        font-size: 1.5rem;
    }
}

/* Dropdown menu fixes */
.dropdown-menu {
    display: none !important;
    position: absolute !important;
    z-index: 1000 !important;
    min-width: 10rem !important;
    padding: 0.5rem 0 !important;
    margin: 0 !important;
    font-size: 1rem !important;
    color: #212529 !important;
    text-align: left !important;
    list-style: none !important;
    background-color: #fff !important;
    background-clip: padding-box !important;
    border: 1px solid rgba(0,0,0,.15) !important;
    border-radius: 0.375rem !important;
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,.175) !important;
}

.dropdown-menu.show {
    display: block !important;
}

.dropdown-menu-end {
    right: 0 !important;
    left: auto !important;
}

.dropdown-item {
    display: block !important;
    width: 100% !important;
    padding: 0.25rem 1rem !important;
    clear: both !important;
    font-weight: 400 !important;
    color: #212529 !important;
    text-align: inherit !important;
    text-decoration: none !important;
    white-space: nowrap !important;
    background-color: transparent !important;
    border: 0 !important;
    cursor: pointer !important;
}

.dropdown-item:hover,
.dropdown-item:focus {
    color: #1e2125 !important;
    background-color: #e9ecef !important;
}

.dropdown-item.active,
.dropdown-item:active {
    color: #fff !important;
    text-decoration: none !important;
    background-color: #0d6efd !important;
}

/* Ensure dropdown buttons are clickable */
[data-bs-toggle="dropdown"] {
    cursor: pointer !important;
    pointer-events: auto !important;
}
        </style>

<script>
// Refresh dashboard function
function refreshDashboard() {
    location.reload();
}

// Auto-refresh every 5 minutes
setInterval(function() {
    console.log('Dashboard refresh interval reached');
}, 300000);

// Simple dropdown fix - just make it work!
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Simple dropdown fix starting...');
    
    // Simple function to toggle dropdown
    function toggleDropdown(button, menu) {
        const isVisible = menu.style.display === 'block';
        
        // Close all other dropdowns
        document.querySelectorAll('.dropdown-menu').forEach(m => {
            m.style.display = 'none';
        });
        
        // Toggle current dropdown
        menu.style.display = isVisible ? 'none' : 'block';
        console.log(`Dropdown ${isVisible ? 'closed' : 'opened'}`);
    }
    
    // Setup notification dropdown
    const notificationBtn = document.getElementById('notificationsDropdown');
    const notificationMenu = notificationBtn?.nextElementSibling;
    
    if (notificationBtn && notificationMenu) {
        console.log('✅ Setting up notification dropdown');
        notificationBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(notificationBtn, notificationMenu);
        });
    }
    
    // Setup user dropdown
    const userBtn = document.getElementById('userDropdown');
    const userMenu = userBtn?.nextElementSibling;
    
    if (userBtn && userMenu) {
        console.log('✅ Setting up user dropdown');
        userBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(userBtn, userMenu);
        });
    }
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.relative')) {
            document.querySelectorAll('.dropdown-menu').forEach(menu => {
                menu.style.display = 'none';
            });
        }
    });
    
    // Add simple CSS
    const style = document.createElement('style');
    style.textContent = `
        .dropdown-menu {
            display: none !important;
            position: absolute !important;
            z-index: 1000 !important;
            background: white !important;
            border: 1px solid #ddd !important;
            border-radius: 8px !important;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15) !important;
            min-width: 200px !important;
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
        }
        
        .dropdown-menu a:hover {
            background-color: #f5f5f5 !important;
        }
    `;
    document.head.appendChild(style);
    
    console.log('🎉 Simple dropdown fix complete!');
});

// Announcement modal population
document.addEventListener('DOMContentLoaded', function () {
    var announcementModal = document.getElementById('announcementModal');
    if (!announcementModal) return;

    announcementModal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        if (!button) return;

        var id = button.getAttribute('data-ann-id');
        var title = button.getAttribute('data-ann-title') || 'Announcement';
        var created = button.getAttribute('data-ann-created') || '';
        var priority = button.getAttribute('data-ann-priority') || '';

        var fullBodyDiv = document.getElementById('ann-full-' + id);
        var bodyHtml = fullBodyDiv ? fullBodyDiv.innerHTML : '';

        var modalTitleEl = announcementModal.querySelector('.modal-title');
        var createdEl = announcementModal.querySelector('.ann-created');
        var priorityEl = announcementModal.querySelector('.ann-priority');
        var bodyEl = announcementModal.querySelector('.ann-body');

        if (modalTitleEl) modalTitleEl.textContent = title;
        if (createdEl) createdEl.textContent = created;
        if (priorityEl) priorityEl.textContent = priority;
        if (bodyEl) bodyEl.innerHTML = bodyHtml;
    });
});
</script>

<style>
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

/* Status Badge Enhancements */
.status-badge {
    position: relative;
    overflow: hidden;
}

.status-badge::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
    transition: left 0.5s;
}

.status-badge:hover::before {
    left: 100%;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .table-modern thead th,
    .table-modern tbody td {
        padding: 0.25rem;
        font-size: 0.75rem;
    }
    
    .table-modern {
        font-size: 0.75rem;
    }
    
    .table-modern thead th {
        font-size: 0.625rem;
    }
    
    .table-modern tbody td {
        font-size: 0.75rem;
    }
}

@media (max-width: 640px) {
    .table-modern thead th,
    .table-modern tbody td {
        padding: 0.125rem;
    }
}
</style>

</div> <!-- Close container -->

<?php include __DIR__ . '/../views/footer.php'; ?>
