<?php
/**
 * Transient Daily Lease Process Controller
 * Comprehensive system for managing daily transient leases
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Check authentication
if (!isLoggedIn()) {
    redirect(SITE_URL . 'login.php');
}

// Check if user has permission
if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'staff') {
    setFlashMessage('error', 'You do not have permission to access this page.');
    redirect(SITE_URL . 'dashboard.php');
}

$db = Database::getInstance();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create_transient_lease':
                $unitId = $_POST['unit_id'] ?? 0;
                $guestName = trim($_POST['guest_name'] ?? '');
                $guestPhone = trim($_POST['guest_phone'] ?? '');
                $guestEmail = trim($_POST['guest_email'] ?? '');
                $guestIdType = trim($_POST['guest_id_type'] ?? '');
                $guestIdNumber = trim($_POST['guest_id_number'] ?? '');
                $checkInDate = $_POST['check_in_date'] ?? '';
                $checkOutDate = $_POST['check_out_date'] ?? '';
                $checkInTime = $_POST['check_in_time'] ?? '14:00';
                $checkOutTime = $_POST['check_out_time'] ?? '11:00';
                $dailyRate = floatval($_POST['daily_rate'] ?? 0);
                $notes = trim($_POST['notes'] ?? '');
                
                if (empty($unitId) || empty($guestName) || empty($guestPhone) || empty($checkInDate) || $dailyRate <= 0) {
                    setFlashMessage('error', 'All required fields must be filled and daily rate must be greater than 0.');
                } else {
                    try {
                        $db->beginTransaction();
                        
                        // Get unit details
                        $unit = $db->fetch("SELECT * FROM units WHERE id = ? AND unit_type = 'transient'", [$unitId]);
                        if (!$unit) {
                            throw new Exception('Invalid transient unit selected.');
                        }
                        
                        // Create or find guest record
                        $guestId = null;
                        
                        // First, try to find existing guest by phone number
                        $existingGuest = $db->fetch("
                            SELECT t.id, u.name, u.phone, u.email 
                            FROM tenants t 
                            JOIN users u ON t.user_id = u.id 
                            WHERE u.phone = ?
                        ", [$guestPhone]);
                        
                        if ($existingGuest) {
                            // Check if the new email already exists for a different user
                            $emailExists = $db->fetch("
                                SELECT id FROM users 
                                WHERE email = ? AND id != ?
                            ", [$guestEmail, $existingGuest['user_id']]);
                            
                            if ($emailExists) {
                                throw new Exception("Email '{$guestEmail}' is already registered to another user. Please use a different email address.");
                            }
                            
                            // Update existing guest information
                            $db->query("
                                UPDATE users u 
                                JOIN tenants t ON t.user_id = u.id 
                                SET u.name = ?, u.phone = ?, u.email = ?
                                WHERE u.phone = ?
                            ", [$guestName, $guestPhone, $guestEmail, $guestPhone]);
                            $guestId = $existingGuest['id'];
                        } else {
                            // Check if email already exists for new guest
                            $emailExists = $db->fetch("
                                SELECT id FROM users 
                                WHERE email = ?
                            ", [$guestEmail]);
                            
                            if ($emailExists) {
                                throw new Exception("Email '{$guestEmail}' is already registered. Please use a different email address.");
                            }
                            
                            // Create new guest record
                            // First create user account
                            $stmt = $db->prepare("
                                INSERT INTO users (name, email, phone, password_hash, role, created_at) 
                                VALUES (?, ?, ?, ?, 'tenant', NOW())
                            ");
                            $password = password_hash('guest123', PASSWORD_DEFAULT); // Default password
                            $stmt->execute([$guestName, $guestEmail, $guestPhone, $password]);
                            $userId = $db->getConnection()->lastInsertId();
                            
                            // Then create tenant record
                            $stmt = $db->prepare("
                                INSERT INTO tenants (user_id, created_at) 
                                VALUES (?, NOW())
                            ");
                            $stmt->execute([$userId]);
                            $guestId = $db->getConnection()->lastInsertId();
                        }
                        
                        // Check if unit is available for the date range
                        $conflictCheck = $db->fetch("
                            SELECT COUNT(*) as count FROM transient_occupancy 
                            WHERE unit_id = ? AND status = 'active' 
                            AND (
                                (check_in_date <= ? AND check_out_date > ?) OR
                                (check_in_date < ? AND check_out_date >= ?) OR
                                (check_in_date >= ? AND check_out_date <= ?)
                            )
                        ", [$unitId, $checkInDate, $checkInDate, $checkOutDate, $checkOutDate, $checkInDate, $checkOutDate]);
                        
                        if ($conflictCheck['count'] > 0) {
                            throw new Exception('Unit is not available for the selected date range.');
                        }
                        
                        // Calculate total days and amounts based on duration
                        $stayDuration = (int)($_POST['stay_duration'] ?? 1);
                        $totalDays = max(1, $stayDuration); // Ensure minimum 1 day
                        $totalAmount = $totalDays * $dailyRate;
                        
                        // Calculate check-out date based on duration
                        $checkIn = new DateTime($checkInDate);
                        $checkOut = clone $checkIn;
                        $checkOut->add(new DateInterval("P{$totalDays}D"));
                        $calculatedCheckOutDate = $checkOut->format('Y-m-d');
                        
                        // Create transient occupancy record
                        $stmt = $db->prepare("
                            INSERT INTO transient_occupancy 
                            (unit_id, tenant_id, check_in_date, check_out_date, check_in_time, check_out_time, 
                             daily_rate, total_days, total_amount, notes, status) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
                        ");
                        // Add ID information to notes
                        $idInfo = '';
                        if (!empty($guestIdType) && !empty($guestIdNumber)) {
                            $idInfo = "\nID: {$guestIdType} - {$guestIdNumber}";
                        }
                        $fullNotes = $notes . $idInfo;
                        
                        $stmt->execute([
                            $unitId, $guestId, $checkInDate, 
                            $calculatedCheckOutDate, 
                            $checkInTime, $checkOutTime,
                            $dailyRate, $totalDays, $totalAmount, $fullNotes
                        ]);
                        
                        $occupancyId = $db->getConnection()->lastInsertId();
                        
                        // Create a minimal lease record for transient stays (required for invoices)
                        $stmt = $db->prepare("
                            INSERT INTO leases 
                            (unit_id, tenant_id, start_date, end_date, rent_amount, status, initial_water_reading, last_water_reading, deposit_amount, advance_amount, lease_type) 
                            VALUES (?, ?, ?, ?, ?, 'active', 0, 0, 0, 0, 'transient')
                        ");
                        $stmt->execute([
                            $unitId, $guestId, $checkInDate, 
                            $calculatedCheckOutDate, 
                            $dailyRate
                        ]);
                        $leaseId = $db->getConnection()->lastInsertId();
                        
                        // Create daily billing records
                        $currentDate = clone $checkIn;
                        // Create billing for each day based on duration
                        for ($i = 0; $i < $totalDays; $i++) {
                                $stmt = $db->prepare("
                                    INSERT INTO transient_billing 
                                    (occupancy_id, unit_id, tenant_id, billing_date, daily_rate, amount, status) 
                                    VALUES (?, ?, ?, ?, ?, ?, 'pending')
                                ");
                                $stmt->execute([
                                    $occupancyId, $unitId, $guestId, $currentDate->format('Y-m-d'), 
                                    $dailyRate, $dailyRate
                                ]);
                                $currentDate->add(new DateInterval('P1D'));
                            }
                        
                        // Create invoice for the entire stay
                        $invoiceNo = generateInvoiceNumber('transient');
                        $stayDescription = "Transient stay: {$checkInDate} to {$calculatedCheckOutDate} ({$totalDays} days)";
                        
                        $stmt = $db->prepare("
                            INSERT INTO invoices 
                            (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes, invoice_type) 
                            VALUES (?, ?, ?, ?, 'unpaid', ?, ?, ?, 'transient')
                        ");
                        $stmt->execute([
                            $leaseId, $invoiceNo, $checkInDate, $checkInDate, $totalAmount, $totalAmount, $stayDescription
                        ]);
                        $invoiceId = $db->getConnection()->lastInsertId();
                        
                        // Create invoice item for the transient stay
                        $stmt = $db->prepare("
                            INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                            VALUES (?, 'other', ?, ?, ?, ?, NOW())
                        ");
                        $itemDescription = "Transient Stay - {$totalDays} day" . ($totalDays > 1 ? 's' : '') . " @ ₱" . number_format($dailyRate, 2) . "/day";
                        $stmt->execute([
                            $invoiceId,
                            $itemDescription,
                            $totalDays,
                            $dailyRate,
                            $totalAmount
                        ]);
                        
                        // Log invoice creation
                        logAction($_SESSION['user_id'], 'create', 'invoices', $invoiceId, 
                            "Created transient invoice {$invoiceNo} for {$guestName} - Amount: ₱" . number_format($totalAmount, 2));
                        
                        // Update unit status to occupied
                        $db->query("UPDATE units SET status = 'occupied' WHERE id = ?", [$unitId]);
                        
                        // Log unit status change
                        logAction($_SESSION['user_id'], 'update', 'units', $unitId, 
                            "Unit {$unit['unit_code']} marked as occupied for transient stay");
                        
                        // Create ledger entries
                        $ledgerDescription = "Transient Stay - {$totalDays} days";
                        createLedgerEntry($guestId, 'debit', 'transient', $ledgerDescription, $totalAmount, $invoiceId, 'invoice', $checkInDate);
                        
                        $db->commit();
                        
                        $durationText = "{$totalDays} days";
                        logAction($_SESSION['user_id'], 'create', 'transient_occupancy', $occupancyId, 
                            "Created transient lease for {$guestName} in unit {$unit['unit_code']} - {$durationText} | Amount: ₱" . number_format($totalAmount, 2));
                        
                        setFlashMessage('success', "Transient lease created successfully! Invoice #{$invoiceNo} generated.");
                        header('Location: transient_lease_process.php');
                        exit;
                        
                    } catch (Exception $e) {
                        if ($db->inTransaction()) {
                            $db->rollback();
                        }
                        setFlashMessage('error', 'Failed to create transient lease: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'check_out':
                $occupancyId = $_POST['occupancy_id'] ?? 0;
                $actualCheckOut = $_POST['actual_check_out'] ?? date('Y-m-d');
                $actualCheckOutTime = $_POST['actual_check_out_time'] ?? date('H:i');
                $finalNotes = trim($_POST['final_notes'] ?? '');
                
                if (empty($occupancyId)) {
                    setFlashMessage('error', 'Invalid occupancy ID.');
                } else {
                    try {
                        $db->beginTransaction();
                        
                        // Get occupancy details
                        $occupancy = $db->fetch("
                            SELECT to_occ.*, u.unit_code, usr.name as tenant_name 
                            FROM transient_occupancy to_occ
                            JOIN units u ON to_occ.unit_id = u.id
                            JOIN tenants t ON to_occ.tenant_id = t.id
                            JOIN users usr ON t.user_id = usr.id
                            WHERE to_occ.id = ? AND to_occ.status = 'active'
                        ", [$occupancyId]);
                        
                        if (!$occupancy) {
                            throw new Exception('Invalid or inactive occupancy record.');
                        }
                        
                        // Calculate any additional charges for late checkout
                        $scheduledCheckOut = new DateTime($occupancy['check_out_date'] . ' ' . $occupancy['check_out_time']);
                        $actualCheckOutDateTime = new DateTime($actualCheckOut . ' ' . $actualCheckOutTime);
                        $lateCheckoutHours = 0;
                        $lateCheckoutFee = 0;
                        
                        if ($actualCheckOutDateTime > $scheduledCheckOut) {
                            // Calculate total hours late (including partial hours)
                            $timeDiff = $actualCheckOutDateTime->getTimestamp() - $scheduledCheckOut->getTimestamp();
                            $lateCheckoutHours = ceil($timeDiff / 3600); // Round up to next hour
                            $lateCheckoutFee = $lateCheckoutHours * 100; // ₱100 per hour
                        }
                        
                        // Update occupancy record
                        $stmt = $db->prepare("
                            UPDATE transient_occupancy 
                            SET status = 'completed', actual_check_out_date = ?, actual_check_out_time = ?, 
                                late_checkout_hours = ?, late_checkout_fee = ?, final_notes = ?, completed_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $actualCheckOut, $actualCheckOutTime, $lateCheckoutHours, $lateCheckoutFee, 
                            $finalNotes, $occupancyId
                        ]);
                        
                        // Update unit status to available
                        $db->query("UPDATE units SET status = 'available' WHERE id = ?", [$occupancy['unit_id']]);
                        
                        // Log unit status change
                        logAction($_SESSION['user_id'], 'update', 'units', $occupancy['unit_id'], 
                            "Unit {$occupancy['unit_code']} made available after check-out");
                        
                        // Create additional billing for late checkout if applicable
                        if ($lateCheckoutFee > 0) {
                            $stmt = $db->prepare("
                                INSERT INTO transient_billing 
                                (occupancy_id, unit_id, tenant_id, billing_date, daily_rate, amount, status) 
                                VALUES (?, ?, ?, ?, 0, ?, 'pending')
                            ");
                            $stmt->execute([
                                $occupancyId, $occupancy['unit_id'], $occupancy['tenant_id'], 
                                $actualCheckOut, $lateCheckoutFee
                            ]);
                            
                            // Log late checkout billing
                            logAction($_SESSION['user_id'], 'create', 'transient_billing', $db->getConnection()->lastInsertId(), 
                                "Created late checkout billing of ₱" . number_format($lateCheckoutFee, 2) . " for {$lateCheckoutHours} hours - Unit: {$occupancy['unit_code']}");
                        }
                        
                        $db->commit();
                        
                        logAction($_SESSION['user_id'], 'update', 'transient_occupancy', $occupancyId, 
                            "Checked out guest from unit {$occupancy['unit_code']} - Final amount: ₱" . number_format($finalAmount, 2) . " | Late checkout fee: ₱" . number_format($lateCheckoutFee, 2));
                        
                        setFlashMessage('success', 'Guest checked out successfully.');
                        header('Location: transient_lease_process.php');
                        exit;
                        
                    } catch (Exception $e) {
                        if ($db->inTransaction()) {
                            $db->rollback();
                        }
                        setFlashMessage('error', 'Failed to check out guest: ' . $e->getMessage());
                    }
                }
                break;
                
            // Payment processing now redirects to payments.php
        }
    }
}

// Get data for display
try {
    // Get available transient units (not currently occupied)
    $transientUnits = $db->fetchAll("
        SELECT u.*, p.name as property_name 
        FROM units u
        JOIN properties p ON u.property_id = p.id
        WHERE u.unit_type = 'transient' 
        AND u.id NOT IN (
            SELECT DISTINCT unit_id 
            FROM transient_occupancy 
            WHERE status = 'active'
        )
        ORDER BY u.unit_code
    ");
    
    // No need to load tenants since we're collecting guest info directly
    
    // Get active occupancies
    $activeOccupancies = $db->fetchAll("
        SELECT to_occ.*, u.unit_code, p.name as property_name, 
               usr.name as tenant_name, usr.phone, usr.email
        FROM transient_occupancy to_occ
        JOIN units u ON to_occ.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        JOIN tenants t ON to_occ.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE to_occ.status = 'active'
        ORDER BY to_occ.check_in_date DESC
    ");
    
    // Get completed occupancies (last 30 days)
    $completedOccupancies = $db->fetchAll("
        SELECT to_occ.*, u.unit_code, p.name as property_name, 
               usr.name as tenant_name, usr.phone, usr.email
        FROM transient_occupancy to_occ
        JOIN units u ON to_occ.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        JOIN tenants t ON to_occ.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE to_occ.status = 'completed' AND to_occ.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ORDER BY to_occ.created_at DESC
    ");
    
    // Get pending billing
    $pendingBilling = $db->fetchAll("
        SELECT tb.*, u.unit_code, p.name as property_name, 
               usr.name as tenant_name, usr.phone, usr.email
        FROM transient_billing tb
        JOIN transient_occupancy to_occ ON tb.occupancy_id = to_occ.id
        JOIN units u ON tb.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        JOIN tenants t ON tb.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE tb.status = 'pending'
        ORDER BY tb.billing_date ASC
    ");
    
    // Get summary statistics
    $summary = $db->fetch("
        SELECT 
            COUNT(CASE WHEN status = 'active' THEN 1 END) as active_occupancies,
            COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_occupancies,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount END), 0) as total_revenue,
            COALESCE(AVG(CASE WHEN status = 'completed' THEN total_days END), 0) as avg_stay_days
        FROM transient_occupancy 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    
} catch (Exception $e) {
    $error = 'Failed to load data: ' . $e->getMessage();
    $transientUnits = [];
    $activeOccupancies = [];
    $completedOccupancies = [];
    $pendingBilling = [];
    $summary = ['active_occupancies' => 0, 'completed_occupancies' => 0, 'total_revenue' => 0, 'avg_stay_days' => 0];
}

$pageTitle = 'Transient Daily Lease Process';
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
                        <i class="bi bi-calendar-event mr-2 text-orange-600"></i>
                        Transient Daily Lease Process
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Manage daily transient leases, track occupancy, and process payments</p>
                </div>
                <div class="mt-2 lg:mt-0 flex flex-col sm:flex-row gap-2">
                    <button type="button" class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-orange-600 hover:bg-orange-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500 transition-colors" data-bs-toggle="modal" data-bs-target="#createLeaseModal">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create New Lease
                    </button>
                </div>
            </div>
        </div>
    
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
        
        <!-- Statistics Cards -->
        <div class="px-4 pb-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
                
                <!-- Active Leases -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-medium text-gray-600">Active Leases</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $summary['active_occupancies']; ?></p>
                            <p class="text-xs text-gray-500 mt-1">Currently occupied</p>
                        </div>
                        <div class="w-10 h-10 bg-orange-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-house-door text-orange-600 text-lg"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Revenue (30 days) -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-medium text-gray-600">Revenue (30 days)</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1">₱<?php echo number_format($summary['total_revenue'], 0); ?></p>
                            <p class="text-xs text-gray-500 mt-1">Total earnings</p>
                        </div>
                        <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-wallet2 text-green-600 text-lg"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Average Stay -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-medium text-gray-600">Avg Stay (Days)</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo number_format($summary['avg_stay_days'], 1); ?></p>
                            <p class="text-xs text-gray-500 mt-1">Per guest</p>
                        </div>
                        <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-calendar-range text-blue-600 text-lg"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Pending Payments -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-medium text-gray-600">Pending Payments</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo count($pendingBilling); ?></p>
                            <p class="text-xs text-gray-500 mt-1">Awaiting payment</p>
                        </div>
                        <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-clock text-yellow-600 text-lg"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Active Leases -->
        <div class="px-1 mb-4">
            <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
                <div class="bg-white border-b border-gray-200 px-4 py-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-house-door mr-2 text-orange-600"></i>
                            Active Leases
                        </h3>
                        <span class="text-xs text-gray-500">
                            <?php echo count($activeOccupancies); ?> active lease(s)
                        </span>
                    </div>
                </div>
                <div class="p-4">
                    <?php if (empty($activeOccupancies)): ?>
                        <div class="text-center py-8">
                            <i class="bi bi-house-door text-4xl text-gray-400"></i>
                            <h6 class="mt-3 text-gray-600 font-medium">No Active Leases</h6>
                            <p class="text-gray-500 text-sm mt-2">Create a new transient lease to get started.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full divide-y divide-gray-200 table-fixed">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                        <th class="w-40 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Guest</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Check-in</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Check-out</th>
                                        <th class="w-24 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Days</th>
                                        <th class="w-24 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Daily Rate</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Total Amount</th>
                                        <th class="w-28 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="w-24 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($activeOccupancies as $occupancy): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm font-medium text-blue-600"><?php echo htmlspecialchars($occupancy['unit_code']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($occupancy['property_name']); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="flex items-center">
                                                <div class="flex-shrink-0 h-6 w-6">
                                                    <div class="h-6 w-6 rounded-full bg-orange-600 flex items-center justify-center">
                                                        <span class="text-sm font-medium text-white">
                                                            <?php echo strtoupper(substr($occupancy['tenant_name'], 0, 1)); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="ml-2">
                                                    <div class="text-sm font-medium text-gray-900 truncate"><?php echo htmlspecialchars($occupancy['tenant_name']); ?></div>
                                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($occupancy['phone']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm font-medium text-gray-900"><?php echo date('M d, Y', strtotime($occupancy['check_in_date'])); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo $occupancy['check_in_time']; ?></div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm font-medium text-gray-900"><?php echo date('M d, Y', strtotime($occupancy['check_out_date'])); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo $occupancy['check_out_time']; ?></div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-orange-100 text-orange-800">
                                                <?php echo $occupancy['total_days']; ?> days
                                            </span>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="text-sm font-semibold text-green-600">₱<?php echo number_format($occupancy['daily_rate'], 0); ?></div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="text-sm font-semibold text-gray-900">₱<?php echo number_format($occupancy['total_amount'], 0); ?></div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="bi bi-check-circle mr-1"></i>Active
                                            </span>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="flex flex-col space-y-1 items-center">
                                                <div class="flex items-center space-x-1">
                                                    <button type="button" class="inline-flex items-center justify-center w-6 h-6 text-blue-600 bg-blue-50 border border-blue-200 rounded hover:bg-blue-100 hover:text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            onclick="viewOccupancyDetails(<?php echo $occupancy['id']; ?>)" 
                                                            title="View Details">
                                                        <i class="bi bi-eye text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                    <button type="button" class="inline-flex items-center justify-center w-6 h-6 text-green-600 bg-green-50 border border-green-200 rounded hover:bg-green-100 hover:text-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            onclick="checkOutGuest(<?php echo $occupancy['id']; ?>)" 
                                                            title="Check Out">
                                                        <i class="bi bi-box-arrow-right text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                    <button type="button" class="inline-flex items-center justify-center w-6 h-6 text-red-600 bg-red-50 border border-red-200 rounded hover:bg-red-100 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                            onclick="cancelTransientStay(<?php echo $occupancy['id']; ?>, '<?php echo htmlspecialchars($occupancy['tenant_name']); ?>', '<?php echo htmlspecialchars($occupancy['unit_code']); ?>')" 
                                                            title="Cancel Stay">
                                                        <i class="bi bi-x-circle text-sm group-hover/btn:scale-110 transition-transform"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Hourly Billing Information -->
        <div class="px-1 mb-4">
            <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
                <div class="bg-white border-b border-gray-200 px-4 py-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-clock-history mr-2 text-red-600"></i>
                            Hourly Billing Status
                        </h3>
                        <span class="text-xs text-gray-500">
                            ₱100 per hour for overdue stays
                        </span>
                    </div>
                </div>
                <div class="px-4 py-3">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <!-- Overdue Stays -->
                        <div class="bg-red-50 rounded-lg p-3 border border-red-200">
                            <div class="flex items-center">
                                <i class="bi bi-exclamation-triangle text-red-600 text-lg mr-2"></i>
                                <div>
                                    <p class="text-sm font-medium text-red-800">Overdue Stays</p>
                                    <p class="text-xs text-red-600">Check for late checkout fees</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Hourly Rate -->
                        <div class="bg-blue-50 rounded-lg p-3 border border-blue-200">
                            <div class="flex items-center">
                                <i class="bi bi-wallet2 text-blue-600 text-lg mr-2"></i>
                                <div>
                                    <p class="text-sm font-medium text-blue-800">Hourly Rate</p>
                                    <p class="text-xs text-blue-600">₱100 per hour overdue</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Auto Billing -->
                        <div class="bg-green-50 rounded-lg p-3 border border-green-200">
                            <div class="flex items-center">
                                <i class="bi bi-arrow-clockwise text-green-600 text-lg mr-2"></i>
                                <div>
                                    <p class="text-sm font-medium text-green-800">Auto Billing</p>
                                    <p class="text-xs text-green-600">Runs every hour</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4 p-3 bg-yellow-50 rounded-lg border border-yellow-200">
                        <div class="flex items-start">
                            <i class="bi bi-info-circle text-yellow-600 text-sm mr-2 mt-0.5"></i>
                            <div class="text-xs text-yellow-800">
                                <p class="font-medium">How Hourly Billing Works:</p>
                                <ul class="mt-1 space-y-1 list-disc list-inside">
                                    <li>Guests are charged ₱100 for every hour past their scheduled checkout time</li>
                                    <li>Partial hours are rounded up to the next full hour</li>
                                    <li>Charges are automatically calculated and added to their bill</li>
                                    <li>Late checkout fees appear as separate billing items</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pending Payments -->
        <div class="px-1 mb-4">
            <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
                <div class="bg-white border-b border-gray-200 px-4 py-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-clock mr-2 text-yellow-600"></i>
                            Pending Payments
                        </h3>
                        <span class="text-xs text-gray-500">
                            <?php echo count($pendingBilling); ?> pending payment(s)
                        </span>
                    </div>
                </div>
                <div class="p-4">
                    <?php if (empty($pendingBilling)): ?>
                        <div class="text-center py-8">
                            <i class="bi bi-check-circle text-4xl text-green-400"></i>
                            <h6 class="mt-3 text-green-600 font-medium">All Payments Up to Date</h6>
                            <p class="text-gray-500 text-sm mt-2">No pending payments at this time.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full divide-y divide-gray-200 table-fixed">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                        <th class="w-40 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Guest</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Billing Date</th>
                                        <th class="w-32 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                        <th class="w-24 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                        <th class="w-24 px-2 py-1 text-center text-sm font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($pendingBilling as $billing): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-sm font-medium text-blue-600"><?php echo htmlspecialchars($billing['unit_code']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($billing['property_name']); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($billing['tenant_name']); ?></div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="text-sm font-medium text-gray-900"><?php echo date('M d, Y', strtotime($billing['billing_date'])); ?></div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <?php
                                            $billingType = $billing['billing_type'] ?? 'daily';
                                            $typeLabels = [
                                                'daily' => 'Daily Rate',
                                                'deposit' => 'Deposit',
                                                'late_checkout' => 'Late Checkout'
                                            ];
                                            $typeLabel = $typeLabels[$billingType] ?? ucfirst($billingType);
                                            $typeColors = [
                                                'daily' => 'bg-blue-100 text-blue-800',
                                                'deposit' => 'bg-purple-100 text-purple-800',
                                                'late_checkout' => 'bg-red-100 text-red-800'
                                            ];
                                            $typeColor = $typeColors[$billingType] ?? 'bg-gray-100 text-gray-800';
                                            ?>
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $typeColor; ?>">
                                                <?php echo $typeLabel; ?>
                                            </span>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <div class="text-sm font-semibold text-green-600">₱<?php echo number_format($billing['amount'], 0); ?></div>
                                        </td>
                                        <td class="px-2 py-1 whitespace-nowrap text-center">
                                            <a href="payments.php" class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                                <i class="bi bi-credit-card mr-1"></i>Pay
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Create Lease Modal -->
<div class="modal fade" id="createLeaseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-orange-600 border-b border-orange-700 py-2">
                <h5 class="modal-title text-white font-semibold flex items-center text-sm">
                    <i class="bi bi-calendar-event mr-2"></i>
                    Create New Transient Lease
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-3">
                    <input type="hidden" name="action" value="create_transient_lease">
                    
                    <!-- Basic Info -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="unit_id" class="block text-xs font-medium text-gray-700 mb-1">Transient Unit *</label>
                            <select class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="unit_id" name="unit_id" required>
                                <option value="">Select Unit</option>
                                <?php if (empty($transientUnits)): ?>
                                    <option value="" disabled>No available units - All transient units are currently occupied</option>
                                <?php else: ?>
                                    <?php foreach ($transientUnits as $unit): ?>
                                        <option value="<?php echo $unit['id']; ?>" 
                                                data-daily-rate="<?php echo $unit['daily_rate']; ?>">
                                            <?php echo htmlspecialchars($unit['unit_code']); ?> - 
                                            <?php echo htmlspecialchars($unit['property_name']); ?> 
                                            (₱<?php echo number_format($unit['daily_rate'], 2); ?>/day)
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div>
                            <label for="guest_name" class="block text-xs font-medium text-gray-700 mb-1">Guest Name *</label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="guest_name" name="guest_name" required placeholder="Enter guest's full name">
                        </div>
                    </div>
                    
                    <!-- Contact & ID Info -->
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-3">
                        <div>
                            <label for="guest_phone" class="block text-xs font-medium text-gray-700 mb-1">Phone Number *</label>
                            <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="guest_phone" name="guest_phone" required placeholder="Enter phone number">
                        </div>
                        <div>
                            <label for="guest_email" class="block text-xs font-medium text-gray-700 mb-1">Email Address</label>
                            <input type="email" class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="guest_email" name="guest_email" placeholder="Email (optional)">
                        </div>
                        <div>
                            <label for="guest_id_type" class="block text-xs font-medium text-gray-700 mb-1">ID Type</label>
                            <select class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="guest_id_type" name="guest_id_type">
                                <option value="">Select ID Type</option>
                                <option value="Driver's License">Driver's License</option>
                                <option value="Passport">Passport</option>
                                <option value="National ID">National ID</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label for="guest_id_number" class="block text-xs font-medium text-gray-700 mb-1">ID Number</label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="guest_id_number" name="guest_id_number" placeholder="Enter ID number">
                        </div>
                    </div>
                    
                    <!-- Duration & Dates -->
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3 mb-3">
                        <div>
                            <label for="stay_duration" class="block text-xs font-medium text-gray-700 mb-1">Duration *</label>
                            <div class="flex items-center">
                                <button type="button" onclick="decreaseDays()" class="px-2 py-1.5 border border-gray-300 rounded-l hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-orange-500">
                                    <i class="bi bi-dash text-xs"></i>
                                </button>
                                <input type="number" id="stay_duration" name="stay_duration" value="1" min="1" max="365" 
                                       class="w-12 text-center px-1 py-1.5 border-t border-b border-gray-300 text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" 
                                       onchange="calculateTotal()" required>
                                <button type="button" onclick="increaseDays()" class="px-2 py-1.5 border border-gray-300 rounded-r hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-orange-500">
                                    <i class="bi bi-plus text-xs"></i>
                                </button>
                            </div>
                        </div>
                        <div>
                            <label for="check_in_date" class="block text-xs font-medium text-gray-700 mb-1">Check-in Date *</label>
                            <input type="date" class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="check_in_date" name="check_in_date" 
                                   value="<?php echo date('Y-m-d'); ?>" onchange="calculateCheckout()" required>
                        </div>
                        <div>
                            <label for="check_out_date" class="block text-xs font-medium text-gray-700 mb-1">Check-out Date</label>
                            <input type="date" class="block w-full px-2 py-1.5 border border-gray-300 rounded bg-gray-100 text-gray-600 text-xs" id="check_out_date" name="check_out_date" readonly>
                        </div>
                        <div>
                            <label for="check_in_time" class="block text-xs font-medium text-gray-700 mb-1">Check-in Time</label>
                            <input type="time" class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="check_in_time" name="check_in_time" value="14:00">
                        </div>
                        <div>
                            <label for="check_out_time" class="block text-xs font-medium text-gray-700 mb-1">Check-out Time</label>
                            <input type="time" class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="check_out_time" name="check_out_time" value="11:00">
                        </div>
                    </div>
                    
                    <!-- Rate & Notes -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-3">
                        <div>
                            <label for="daily_rate" class="block text-xs font-medium text-gray-700 mb-1">Daily Rate *</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-xs">₱</span>
                                </div>
                                <input type="number" class="block w-full pl-6 pr-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="daily_rate" name="daily_rate" 
                                       step="0.01" min="0" required>
                            </div>
                        </div>
                        <div class="md:col-span-2">
                            <label for="notes" class="block text-xs font-medium text-gray-700 mb-1">Notes</label>
                            <textarea class="block w-full px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-orange-500 focus:border-orange-500" id="notes" name="notes" rows="2" placeholder="Additional notes..."></textarea>
                        </div>
                    </div>
                    
                    <!-- Booking Summary -->
                    <div class="p-2 bg-orange-50 border border-orange-200 rounded">
                        <div class="flex items-center justify-between text-xs">
                            <div class="flex items-center space-x-4">
                                <span class="text-gray-600">Duration: <strong id="durationDisplay" class="text-orange-600">1 day</strong></span>
                                <span class="text-gray-600">Rate: <strong id="dailyRateDisplay" class="text-orange-600">₱0.00</strong></span>
                            </div>
                            <div class="text-right">
                                <span class="text-gray-600">Total: </span>
                                <strong id="totalAmount" class="text-lg text-orange-700">₱0.00</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-3 py-2 flex justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded text-xs font-medium text-white bg-orange-600 hover:bg-orange-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create Lease
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Check-out Modal -->
<div class="modal fade" id="checkOutModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-green-600 border-b border-green-700">
                <h5 class="modal-title text-white font-semibold flex items-center">
                    <i class="bi bi-box-arrow-right mr-2"></i>
                    Check Out Guest
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-6">
                    <input type="hidden" name="action" value="check_out">
                    <input type="hidden" name="occupancy_id" id="checkout_occupancy_id">
                    
                    <div class="mb-4">
                        <label for="actual_check_out" class="block text-sm font-medium text-gray-700 mb-1">Actual Check-out Date</label>
                        <input type="date" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 text-sm" id="actual_check_out" name="actual_check_out" 
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="actual_check_out_time" class="block text-sm font-medium text-gray-700 mb-1">Actual Check-out Time</label>
                        <input type="time" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 text-sm" id="actual_check_out_time" name="actual_check_out_time" 
                               value="<?php echo date('H:i'); ?>" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="final_notes" class="block text-sm font-medium text-gray-700 mb-1">Final Notes</label>
                        <textarea class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 text-sm" id="final_notes" name="final_notes" rows="3" placeholder="Any final observations or notes..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-6 py-4 flex justify-end space-x-3">
                    <button type="button" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                        <i class="bi bi-box-arrow-right mr-1"></i>
                        Check Out
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Payment processing now redirects to payments.php -->

<script>
// Auto-calculate daily rate when unit is selected
document.getElementById('unit_id').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const dailyRate = selectedOption.getAttribute('data-daily-rate');
    if (dailyRate) {
        document.getElementById('daily_rate').value = dailyRate;
        calculateTotal();
    }
});

// Duration control functions
function increaseDays() {
    const durationInput = document.getElementById('stay_duration');
    const currentValue = parseInt(durationInput.value) || 1;
    if (currentValue < 365) {
        durationInput.value = currentValue + 1;
        calculateTotal();
        calculateCheckout();
    }
}

function decreaseDays() {
    const durationInput = document.getElementById('stay_duration');
    const currentValue = parseInt(durationInput.value) || 1;
    if (currentValue > 1) {
        durationInput.value = currentValue - 1;
        calculateTotal();
        calculateCheckout();
    }
}

// Calculate check-out date based on duration
function calculateCheckout() {
    const checkInDate = document.getElementById('check_in_date').value;
    const duration = parseInt(document.getElementById('stay_duration').value) || 1;
    
    if (checkInDate) {
        const startDate = new Date(checkInDate);
        const endDate = new Date(startDate);
        endDate.setDate(startDate.getDate() + duration);
        
        // Format date for input
        const year = endDate.getFullYear();
        const month = String(endDate.getMonth() + 1).padStart(2, '0');
        const day = String(endDate.getDate()).padStart(2, '0');
        
        document.getElementById('check_out_date').value = `${year}-${month}-${day}`;
    }
}

// Calculate total when dates or rate change
document.getElementById('check_in_date').addEventListener('change', function() {
    calculateCheckout();
    calculateTotal();
});
document.getElementById('daily_rate').addEventListener('input', calculateTotal);

function calculateTotal() {
    const duration = parseInt(document.getElementById('stay_duration').value) || 1;
    const dailyRate = parseFloat(document.getElementById('daily_rate').value) || 0;
    const totalAmount = dailyRate * duration;
    
    // Update display elements
    document.getElementById('durationDisplay').textContent = `${duration} day${duration > 1 ? 's' : ''}`;
    document.getElementById('dailyRateDisplay').textContent = `₱${dailyRate.toFixed(2)}`;
    document.getElementById('totalAmount').textContent = `₱${totalAmount.toFixed(2)}`;
    
    // Update calculation text
    const calculationText = document.getElementById('calculationText');
    if (dailyRate > 0) {
        calculationText.textContent = `${duration} day${duration > 1 ? 's' : ''} × ₱${dailyRate.toFixed(2)} = ₱${totalAmount.toFixed(2)}`;
    } else {
        calculationText.textContent = 'Select unit to see daily rate';
    }
}

// Initialize calculations on page load
document.addEventListener('DOMContentLoaded', function() {
    calculateTotal();
    calculateCheckout();
});

function checkOutGuest(occupancyId) {
    document.getElementById('checkout_occupancy_id').value = occupancyId;
    new bootstrap.Modal(document.getElementById('checkOutModal')).show();
}

// Payment processing now redirects to payments.php

function viewOccupancyDetails(occupancyId) {
    // This would open a detailed view modal
    alert('Occupancy details for ID: ' + occupancyId);
}

function cancelTransientStay(occupancyId, guestName, unitCode) {
    if (confirm(`Are you sure you want to cancel the transient stay for ${guestName} in ${unitCode}?\n\nThis action cannot be undone and will make the unit available again.`)) {
        // Redirect to cancellation page
        window.location.href = `transient_cancellation.php?occupancy_id=${occupancyId}`;
    }
}
</script>

<style>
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

/* Table enhancements */
.table-hover tbody tr:hover {
    background-color: rgba(249, 115, 22, 0.05);
}

/* Button group styling */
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

/* Responsive adjustments */
@media (max-width: 768px) {
    .grid {
        grid-template-columns: 1fr;
    }
}

/* Focus states for better accessibility */
.focus\:ring-orange-500:focus {
    --tw-ring-color: rgb(249 115 22 / 0.5);
}

.focus\:ring-green-500:focus {
    --tw-ring-color: rgb(34 197 94 / 0.5);
}

.focus\:ring-blue-500:focus {
    --tw-ring-color: rgb(59 130 246 / 0.5);
}
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>
