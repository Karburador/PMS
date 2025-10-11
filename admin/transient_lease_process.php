<?php
/**
 * Transient Daily Lease Process Controller
 * Comprehensive system for managing daily transient leases
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/helpers/billing_functions.php';

// Check authentication
if (!isLoggedIn()) {
    redirect(SITE_URL . 'login.php');
}

// Check if user has permission
if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'staff') {
    setFlashMessage('error', 'You do not have permission to access this page.');
    redirect(SITE_URL . 'dashboard.php');
}

// Handle AJAX request for occupancy details
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_occupancy_details') {
    header('Content-Type: application/json');
    
    $occupancyId = $_POST['occupancy_id'] ?? '';
    
    if (!$occupancyId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
        exit;
    }
    
    try {
        $db = Database::getInstance();
        
        // Fetch occupancy details with related information
        $stmt = $db->prepare("
            SELECT 
                t.*,
                u.unit_code,
                u.daily_rate,
                u.unit_type,
                p.name as property_name,
                usr.name as tenant_name,
                usr.phone,
                usr.email
            FROM transient_occupancy t
            LEFT JOIN units u ON t.unit_id = u.id
            LEFT JOIN properties p ON u.property_id = p.id
            LEFT JOIN tenants tn ON t.tenant_id = tn.id
            LEFT JOIN users usr ON tn.user_id = usr.id
            WHERE t.id = ?
        ");
        
        $stmt->execute([$occupancyId]);
        $occupancy = $stmt->fetch();
        
        if (!$occupancy) {
            echo json_encode(['success' => false, 'error' => 'Occupancy not found']);
            exit;
        }
        
        // Return the occupancy data
        echo json_encode([
            'success' => true,
            'occupancy' => $occupancy
        ]);
        
    } catch (Exception $e) {
        error_log("Error fetching occupancy details: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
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
                
                // Check for duplicate submission within last 5 seconds
                $duplicateKey = 'transient_lease_' . $unitId . '_' . $guestName . '_' . $checkInDate . '_' . $checkOutDate;
                if (isset($_SESSION['last_transient_lease_submission']) && 
                    $_SESSION['last_transient_lease_submission']['key'] === $duplicateKey &&
                    (time() - $_SESSION['last_transient_lease_submission']['time']) < 5) {
                    setFlashMessage('error', 'Duplicate submission detected. Please wait a moment before trying again.');
                    header('Location: transient_lease_process.php');
                    exit;
                }
                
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
                        
                        // Create single consolidated billing record for the entire stay
                        $stmt = $db->prepare("
                            INSERT INTO transient_billing 
                            (occupancy_id, unit_id, tenant_id, billing_date, daily_rate, amount, status, billing_type) 
                            VALUES (?, ?, ?, ?, ?, ?, 'pending', 'consolidated')
                        ");
                        $stmt->execute([
                            $occupancyId, $unitId, $guestId, $checkInDate, 
                            $dailyRate, $totalAmount
                        ]);
                        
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
                        
                        // Store submission info to prevent duplicates
                        $_SESSION['last_transient_lease_submission'] = [
                            'key' => $duplicateKey,
                            'time' => time()
                        ];
                        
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
    
    // Get summary statistics (exclude cancelled transactions)
    $summary = $db->fetch("
        SELECT 
            COUNT(CASE WHEN status = 'active' THEN 1 END) as active_occupancies,
            COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_occupancies,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount END), 0) as total_revenue,
            COALESCE(AVG(CASE WHEN status = 'completed' THEN total_days END), 0) as avg_stay_days
        FROM transient_occupancy 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        AND status != 'cancelled'
    ");
    
    // Get expiring leases (within 3 hours)
    $expiringLeases = $db->fetchAll("
        SELECT to_occ.*, u.unit_code, p.name as property_name, 
               usr.name as tenant_name, usr.phone, usr.email,
               TIMESTAMPDIFF(HOUR, NOW(), CONCAT(to_occ.check_out_date, ' ', to_occ.check_out_time)) as hours_remaining,
               TIMESTAMPDIFF(MINUTE, NOW(), CONCAT(to_occ.check_out_date, ' ', to_occ.check_out_time)) as minutes_remaining
        FROM transient_occupancy to_occ
        JOIN units u ON to_occ.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        JOIN tenants t ON to_occ.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE to_occ.status = 'active'
        AND CONCAT(to_occ.check_out_date, ' ', to_occ.check_out_time) BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 3 HOUR)
        ORDER BY to_occ.check_out_date, to_occ.check_out_time
    ");
    
} catch (Exception $e) {
    $error = 'Failed to load data: ' . $e->getMessage();
    $transientUnits = [];
    $activeOccupancies = [];
    $completedOccupancies = [];
    $pendingBilling = [];
    $expiringLeases = [];
    $summary = ['active_occupancies' => 0, 'completed_occupancies' => 0, 'total_revenue' => 0, 'avg_stay_days' => 0];
}

$pageTitle = 'Transient Daily Lease Process';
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
                        <i class="bi bi-calendar-event mr-1 text-orange-600"></i>
                        Transient Leases
                    </h1>
                    <p class="mt-0.5 text-xs text-gray-600">Manage daily transient leases and occupancy</p>
                </div>
                <div class="mt-1 lg:mt-0 flex flex-col sm:flex-row gap-2">
                    <button type="button" class="inline-flex items-center justify-center px-2 py-1 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-orange-600 hover:bg-orange-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500 transition-colors" data-bs-toggle="modal" data-bs-target="#createLeaseModal">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create New Lease
                    </button>
                </div>
            </div>
        </div>
    
        <!-- Flash Messages -->
        <div class="px-3 py-1">
            <?php displayFlashMessage(); ?>
        </div>
        
        <!-- Expiring Leases Warning -->
        <?php if (!empty($expiringLeases)): ?>
        <div class="px-3 py-1">
            <div class="bg-red-50 border border-red-200 rounded-lg p-3">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-exclamation-triangle text-red-400 text-lg"></i>
                    </div>
                    <div class="ml-3">
                        <h3 class="text-sm font-medium text-red-800">Leases Expiring Soon!</h3>
                        <div class="mt-2 text-xs text-red-700">
                            <p>The following leases will expire within 3 hours:</p>
                            <ul class="mt-1 space-y-1">
                                <?php foreach ($expiringLeases as $expiring): ?>
                                <li class="flex items-center justify-between">
                                    <span>
                                        <strong><?php echo htmlspecialchars($expiring['tenant_name']); ?></strong> 
                                        in Unit <strong><?php echo htmlspecialchars($expiring['unit_code']); ?></strong>
                                        - Check-out: <?php echo $expiring['check_out_time']; ?>
                                    </span>
                                    <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                        <?php 
                                        if ($expiring['hours_remaining'] > 0) {
                                            echo $expiring['hours_remaining'] . 'h ' . ($expiring['minutes_remaining'] % 60) . 'm';
                                        } else {
                                            echo ($expiring['minutes_remaining'] % 60) . 'm';
                                        }
                                        ?>
                                    </span>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        

        <!-- Active Leases -->
        <div class="px-3 mb-3">
            <div class="bg-white rounded-lg shadow-lg border border-gray-200 overflow-hidden">
                <div class="bg-white border-b border-gray-200 px-3 py-2">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-house-door mr-1 text-orange-600"></i>
                            Active Leases
                        </h3>
                        <span class="text-xs text-gray-500">
                            <?php echo count($activeOccupancies); ?> active lease(s)
                        </span>
                    </div>
                </div>
                <div class="p-3">
                    <?php if (empty($activeOccupancies)): ?>
                        <div class="text-center py-6">
                            <i class="bi bi-house-door text-3xl text-gray-400"></i>
                            <h6 class="mt-2 text-gray-600 font-medium">No Active Leases</h6>
                            <p class="text-gray-500 text-xs mt-1">Create a new transient lease to get started.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full divide-y divide-gray-200 table-fixed">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="w-24 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                        <th class="w-32 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Guest</th>
                                        <th class="w-24 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Check-in</th>
                                        <th class="w-24 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Check-out</th>
                                        <th class="w-16 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Days</th>
                                        <th class="w-20 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Rate</th>
                                        <th class="w-24 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                        <th class="w-20 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="w-20 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($activeOccupancies as $occupancy): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-xs font-medium text-blue-600"><?php echo htmlspecialchars($occupancy['unit_code']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($occupancy['property_name']); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="flex items-center justify-center">
                                                <div class="flex-shrink-0 h-5 w-5">
                                                    <div class="h-5 w-5 rounded-full bg-orange-600 flex items-center justify-center">
                                                        <span class="text-xs font-medium text-white">
                                                            <?php echo strtoupper(substr($occupancy['tenant_name'], 0, 1)); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="ml-1">
                                                    <div class="text-xs font-medium text-gray-900 truncate"><?php echo htmlspecialchars($occupancy['tenant_name']); ?></div>
                                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($occupancy['phone']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-xs font-medium text-gray-900"><?php echo date('M d, Y', strtotime($occupancy['check_in_date'])); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo $occupancy['check_in_time']; ?></div>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-xs font-medium text-gray-900"><?php echo date('M d, Y', strtotime($occupancy['check_out_date'])); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo $occupancy['check_out_time']; ?></div>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-800">
                                                <?php echo $occupancy['total_days']; ?>d
                                            </span>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="text-xs font-semibold text-green-600">₱<?php echo number_format($occupancy['daily_rate'], 0); ?></div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="text-xs font-semibold text-gray-900">₱<?php echo number_format($occupancy['total_amount'], 0); ?></div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="bi bi-check-circle mr-0.5 text-xs"></i>Active
                                            </span>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="flex items-center space-x-0.5">
                                                <button type="button" class="inline-flex items-center justify-center w-5 h-5 text-blue-600 bg-blue-50 border border-blue-200 rounded hover:bg-blue-100 hover:text-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                        onclick="viewOccupancyDetails(<?php echo $occupancy['id']; ?>)" 
                                                        title="View Details">
                                                    <i class="bi bi-eye text-xs group-hover/btn:scale-110 transition-transform"></i>
                                                </button>
                                                <button type="button" class="inline-flex items-center justify-center w-5 h-5 text-green-600 bg-green-50 border border-green-200 rounded hover:bg-green-100 hover:text-green-700 focus:outline-none focus:ring-1 focus:ring-green-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                        onclick="checkOutGuest(<?php echo $occupancy['id']; ?>)" 
                                                        title="Check Out">
                                                    <i class="bi bi-box-arrow-right text-xs group-hover/btn:scale-110 transition-transform"></i>
                                                </button>
                                                <button type="button" class="inline-flex items-center justify-center w-5 h-5 text-red-600 bg-red-50 border border-red-200 rounded hover:bg-red-100 hover:text-red-700 focus:outline-none focus:ring-1 focus:ring-red-500 focus:ring-offset-1 transition-all duration-200 group/btn" 
                                                        onclick="cancelTransientStay(<?php echo $occupancy['id']; ?>, '<?php echo htmlspecialchars($occupancy['tenant_name']); ?>', '<?php echo htmlspecialchars($occupancy['unit_code']); ?>')" 
                                                        title="Cancel Stay">
                                                    <i class="bi bi-x-circle text-xs group-hover/btn:scale-110 transition-transform"></i>
                                                </button>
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
        <div class="px-3 mb-3">
            <div class="bg-white rounded-lg shadow-lg border border-gray-200 overflow-hidden">
                <div class="bg-white border-b border-gray-200 px-3 py-2">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-clock-history mr-1 text-red-600"></i>
                            Hourly Billing Status
                        </h3>
                        <span class="text-xs text-gray-500">
                            ₱100 per hour for overdue stays
                        </span>
                    </div>
                </div>
                <div class="px-3 py-2">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <!-- Overdue Stays -->
                        <div class="bg-red-50 rounded-lg p-2 border border-red-200">
                            <div class="flex items-center">
                                <i class="bi bi-exclamation-triangle text-red-600 text-sm mr-1"></i>
                                <div>
                                    <p class="text-xs font-medium text-red-800">Overdue Stays</p>
                                    <p class="text-xs text-red-600">Check for late checkout fees</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Hourly Rate -->
                        <div class="bg-blue-50 rounded-lg p-2 border border-blue-200">
                            <div class="flex items-center">
                                <i class="bi bi-wallet2 text-blue-600 text-sm mr-1"></i>
                                <div>
                                    <p class="text-xs font-medium text-blue-800">Hourly Rate</p>
                                    <p class="text-xs text-blue-600">₱100 per hour overdue</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Auto Billing -->
                        <div class="bg-green-50 rounded-lg p-2 border border-green-200">
                            <div class="flex items-center">
                                <i class="bi bi-arrow-clockwise text-green-600 text-sm mr-1"></i>
                                <div>
                                    <p class="text-xs font-medium text-green-800">Auto Billing</p>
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
        <div class="px-3 mb-3">
            <div class="bg-white rounded-lg shadow-lg border border-gray-200 overflow-hidden">
                <div class="bg-white border-b border-gray-200 px-3 py-2">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-clock mr-1 text-yellow-600"></i>
                            Pending Payments
                        </h3>
                        <span class="text-xs text-gray-500">
                            <?php echo count($pendingBilling); ?> pending payment(s)
                        </span>
                    </div>
                </div>
                <div class="p-3">
                    <?php if (empty($pendingBilling)): ?>
                        <div class="text-center py-6">
                            <i class="bi bi-check-circle text-3xl text-green-400"></i>
                            <h6 class="mt-2 text-green-600 font-medium">All Payments Up to Date</h6>
                            <p class="text-gray-500 text-xs mt-1">No pending payments at this time.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full divide-y divide-gray-200 table-fixed">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="w-24 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                        <th class="w-32 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Guest</th>
                                        <th class="w-24 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="w-24 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                        <th class="w-20 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                        <th class="w-20 px-1 py-0 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($pendingBilling as $billing): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div>
                                                <div class="text-xs font-medium text-blue-600"><?php echo htmlspecialchars($billing['unit_code']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($billing['property_name']); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($billing['tenant_name']); ?></div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="text-xs font-medium text-gray-900"><?php echo date('M d, Y', strtotime($billing['billing_date'])); ?></div>
                                        </td>
                                        <td class="px-1 py-0.5 whitespace-nowrap text-center">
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
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium <?php echo $typeColor; ?>">
                                                <?php echo $typeLabel; ?>
                                            </span>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <div class="text-xs font-semibold text-green-600">₱<?php echo number_format($billing['amount'], 0); ?></div>
                                        </td>
                                        <td class="px-1 py-0 whitespace-nowrap text-center">
                                            <a href="payments.php" class="inline-flex items-center justify-center px-2 py-1 border border-transparent rounded shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-1 focus:ring-offset-1 focus:ring-green-500 transition-colors">
                                                <i class="bi bi-credit-card mr-1 text-xs"></i>Pay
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

<!-- Transient Occupancy Details Modal -->
<div class="modal fade" id="occupancyDetailsModal" tabindex="-1" aria-labelledby="occupancyDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl">
            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-800 rounded-t-xl">
                <div class="flex items-center justify-between">
                    <h5 class="modal-title text-base font-semibold text-white" id="occupancyDetailsModalLabel">
                        <i class="bi bi-eye mr-2"></i>Transient Occupancy Details
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            
            <div class="p-4">
                <div id="occupancyDetailsContent">
                    <!-- Content will be loaded here -->
                </div>
            </div>
            
            <div class="px-4 py-3 bg-gray-50 border-t border-gray-200 rounded-b-xl">
                <div class="flex items-center justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg mr-1"></i>
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create Lease Modal -->
<div class="modal fade" id="createLeaseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl overflow-hidden">
            <div class="modal-header bg-gradient-to-r from-orange-600 to-orange-700 text-white border-0 py-2">
                <h5 class="modal-title text-base font-semibold flex items-center">
                    <i class="bi bi-calendar-event mr-1"></i>
                    Create New Transient Lease
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="transientLeaseForm">
                <div class="modal-body p-3">
                    <input type="hidden" name="action" value="create_transient_lease">
                    
                    <!-- Basic Info -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="unit_id" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building text-gray-500 mr-1"></i>Transient Unit *
                            </label>
                            <select class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="unit_id" name="unit_id" required>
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
                            <label for="guest_name" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-person text-gray-500 mr-1"></i>Guest Name *
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="guest_name" name="guest_name" required placeholder="Enter guest's full name">
                        </div>
                    </div>
                    
                    <!-- Contact & ID Info -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
                        <div>
                            <label for="guest_phone" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-telephone text-gray-500 mr-1"></i>Phone Number *
                            </label>
                            <input type="tel" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="guest_phone" name="guest_phone" required placeholder="Enter phone number">
                        </div>
                        <div>
                            <label for="guest_email" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-envelope text-gray-500 mr-1"></i>Email Address
                            </label>
                            <input type="email" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="guest_email" name="guest_email" placeholder="Email (optional)">
                        </div>
                        <div>
                            <label for="guest_id_type" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-card-text text-gray-500 mr-1"></i>ID Type
                            </label>
                            <select class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="guest_id_type" name="guest_id_type">
                                <option value="">Select ID Type</option>
                                <option value="Driver's License">Driver's License</option>
                                <option value="Passport">Passport</option>
                                <option value="National ID">National ID</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label for="guest_id_number" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-hash text-gray-500 mr-1"></i>ID Number
                            </label>
                            <input type="text" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="guest_id_number" name="guest_id_number" placeholder="Enter ID number">
                        </div>
                    </div>
                    
                    <!-- Duration & Dates -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3 mb-3">
                        <div>
                            <label for="stay_duration" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar-range text-gray-500 mr-1"></i>Duration *
                            </label>
                            <div class="flex items-center">
                                <button type="button" onclick="decreaseDays()" class="px-2 py-1.5 border border-gray-300 rounded-l-md hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-orange-500">
                                    <i class="bi bi-dash text-sm"></i>
                                </button>
                                <input type="number" id="stay_duration" name="stay_duration" value="1" min="1" max="365" 
                                       class="w-14 text-center px-1 py-1.5 border-t border-b border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" 
                                       onchange="calculateTotal()" required>
                                <button type="button" onclick="increaseDays()" class="px-2 py-1.5 border border-gray-300 rounded-r-md hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-orange-500">
                                    <i class="bi bi-plus text-sm"></i>
                                </button>
                            </div>
                        </div>
                        <div>
                            <label for="check_in_date" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar-check text-gray-500 mr-1"></i>Check-in Date *
                            </label>
                            <input type="date" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="check_in_date" name="check_in_date" 
                                   value="<?php echo date('Y-m-d'); ?>" onchange="calculateCheckout()" required>
                        </div>
                        <div>
                            <label for="check_out_date" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-calendar-x text-gray-500 mr-1"></i>Check-out Date
                            </label>
                            <input type="date" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md bg-gray-50 text-gray-600 text-sm" id="check_out_date" name="check_out_date" readonly>
                        </div>
                        <div>
                            <label for="check_in_time" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-clock text-gray-500 mr-1"></i>Check-in Time
                            </label>
                            <input type="time" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="check_in_time" name="check_in_time" value="14:00">
                        </div>
                        <div>
                            <label for="check_out_time" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-clock text-gray-500 mr-1"></i>Check-out Time
                            </label>
                            <input type="time" class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="check_out_time" name="check_out_time" value="11:00">
                        </div>
                    </div>
                    
                    <!-- Rate & Notes -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-3">
                        <div>
                            <label for="daily_rate" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-house text-gray-500 mr-1"></i>Daily Rate *
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                    <span class="text-gray-500 text-sm">₱</span>
                                </div>
                                <input type="number" class="block w-full pl-6 pr-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="daily_rate" name="daily_rate" 
                                       step="0.01" min="0" required>
                            </div>
                        </div>
                        <div class="md:col-span-2">
                            <label for="notes" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-sticky text-gray-500 mr-1"></i>Notes
                            </label>
                            <textarea class="block w-full px-2 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500" id="notes" name="notes" rows="2" placeholder="Additional notes..."></textarea>
                        </div>
                    </div>
                    
                    <!-- Booking Summary -->
                    <div class="p-3 bg-gradient-to-r from-orange-50 to-orange-100 border border-orange-200 rounded-md">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-4">
                                <div class="text-center">
                                    <div class="text-xs text-gray-600">Duration</div>
                                    <div class="text-base font-semibold text-orange-600" id="durationDisplay">1 day</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-xs text-gray-600">Rate</div>
                                    <div class="text-base font-semibold text-orange-600" id="dailyRateDisplay">₱0.00</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs text-gray-600">Total</div>
                                <div class="text-xl font-bold text-orange-700" id="totalAmount">₱0.00</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-3 py-2 flex justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500 transition-colors" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle mr-1"></i>
                        Cancel
                    </button>
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-orange-600 hover:bg-orange-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500 transition-colors" onclick="confirmCreateLease()">
                        <i class="bi bi-plus-circle mr-1"></i>
                        Create Lease
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Check-out Modal -->
<div class="modal fade" id="checkOutModal" tabindex="-1" aria-labelledby="checkOutModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-green-600 to-green-800 rounded-t-xl">
                <div class="flex items-center justify-between">
                    <h5 class="modal-title text-base font-semibold text-white" id="checkOutModalLabel">
                        <i class="bi bi-box-arrow-right mr-2"></i>
                        Check Out Guest
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            
            <form method="POST" id="checkOutForm">
                <input type="hidden" name="action" value="check_out">
                <input type="hidden" name="occupancy_id" id="checkout_occupancy_id">
                <?php echo getCsrfTokenField(); ?>
                <button type="submit" style="display: none;" id="hiddenCheckoutSubmitButton"></button>
                
                <div class="p-4">
                    <div class="mb-4">
                        <label for="actual_check_out" class="block text-xs font-medium text-gray-700 mb-1">Actual Check-out Date *</label>
                        <input type="date" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 text-sm" id="actual_check_out" name="actual_check_out" 
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="actual_check_out_time" class="block text-xs font-medium text-gray-700 mb-1">Actual Check-out Time *</label>
                        <input type="time" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 text-sm" id="actual_check_out_time" name="actual_check_out_time" 
                               value="<?php echo date('H:i'); ?>" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="final_notes" class="block text-xs font-medium text-gray-700 mb-1">Final Notes</label>
                        <textarea class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 text-sm" id="final_notes" name="final_notes" rows="3" placeholder="Any final observations or notes..."></textarea>
                    </div>
                </div>
                <div class="px-4 py-3 bg-gray-50 border-t border-gray-200 rounded-b-xl">
                    <div class="flex items-center justify-between">
                        <div class="text-xs text-gray-500">
                            <i class="bi bi-info-circle mr-1"></i>
                            Fields marked with * are required
                        </div>
                        <div class="flex space-x-2">
                            <button type="button" 
                                    class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500" 
                                    data-bs-dismiss="modal">
                                <i class="bi bi-x-lg mr-1"></i>
                                Cancel
                            </button>
                            <button type="button" 
                                    onclick="confirmCheckOut()"
                                    class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                <i class="bi bi-box-arrow-right mr-1"></i>
                                Check Out Guest
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Checkout Confirmation Modal -->
<div class="modal fade" id="confirmCheckoutModal" tabindex="-1" aria-labelledby="confirmCheckoutModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl">
            <div class="px-4 py-3 border-b border-gray-200 bg-gradient-to-r from-green-600 to-green-800 rounded-t-xl">
                <div class="flex items-center justify-between">
                    <h5 class="modal-title text-base font-semibold text-white" id="confirmCheckoutModalLabel">
                        <i class="bi bi-check-circle mr-2"></i>Confirm Check Out
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            
            <div class="p-4">
                <div class="mb-4">
                    <div class="flex items-center mb-3">
                        <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center mr-3">
                            <i class="bi bi-info-circle text-green-600 text-lg"></i>
                        </div>
                        <div>
                            <h6 class="text-sm font-semibold text-gray-900">Please review checkout details</h6>
                            <p class="text-xs text-gray-600">Confirm the checkout information before proceeding</p>
                        </div>
                    </div>
                </div>
                
                <div id="checkoutConfirmationDetails" class="bg-gray-50 rounded-lg p-3 mb-4">
                    <!-- Checkout details will be populated here -->
                </div>
                
                <div class="flex items-center justify-end space-x-2">
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg mr-1"></i>
                        Cancel
                    </button>
                    <button type="button" onclick="proceedWithCheckOut()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                        <i class="bi bi-check-circle mr-1"></i>
                        Confirm Check Out
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmLeaseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-orange-600 text-white">
                <h5 class="modal-title text-sm font-semibold flex items-center">
                    <i class="bi bi-check-circle mr-2"></i>
                    Confirm Lease Creation
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="text-center mb-3">
                    <i class="bi bi-exclamation-triangle text-orange-500 text-3xl mb-2"></i>
                    <h6 class="text-sm font-medium text-gray-900">Are you sure you want to create this transient lease?</h6>
                    <p class="text-xs text-gray-600 mt-1">Please review the details below before proceeding.</p>
                </div>
                
                <div id="leaseConfirmationDetails" class="bg-gray-50 rounded-lg p-3 text-xs">
                    <!-- Details will be populated by JavaScript -->
                </div>
            </div>
            <div class="modal-footer bg-gray-50 px-4 py-3 flex justify-end space-x-2">
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle mr-1"></i>
                    Cancel
                </button>
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md text-xs font-medium text-white bg-orange-600 hover:bg-orange-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-orange-500 disabled:opacity-50 disabled:cursor-not-allowed" onclick="proceedWithLeaseCreation()">
                    <i class="bi bi-check-circle mr-1"></i>
                    Confirm & Create Lease
                </button>
            </div>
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
        document.getElementById('daily_rate').value = parseFloat(dailyRate).toFixed(2);
        calculateTotal();
    } else {
        document.getElementById('daily_rate').value = '';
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

// Calculate check-out date and time based on duration and check-in time
function calculateCheckout() {
    const checkInDate = document.getElementById('check_in_date').value;
    const checkInTime = document.getElementById('check_in_time').value;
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
        
        // Auto-calculate checkout time based on check-in time
        if (checkInTime) {
            calculateCheckoutTime(checkInTime);
        }
    }
}

// Calculate checkout time based on check-in time
function calculateCheckoutTime(checkInTime) {
    if (!checkInTime) return;
    
    // Parse check-in time
    const [hours, minutes] = checkInTime.split(':').map(Number);
    
    // Calculate checkout time (same time as check-in)
    const checkoutHours = String(hours).padStart(2, '0');
    const checkoutMinutes = String(minutes).padStart(2, '0');
    
    document.getElementById('check_out_time').value = `${checkoutHours}:${checkoutMinutes}`;
}

// Calculate total when dates or rate change
document.getElementById('check_in_date').addEventListener('change', function() {
    calculateCheckout();
    calculateTotal();
});

document.getElementById('check_in_time').addEventListener('change', function() {
    calculateCheckoutTime(this.value);
});

document.getElementById('daily_rate').addEventListener('input', function() {
    // Format the input to 2 decimal places
    const value = parseFloat(this.value);
    if (!isNaN(value)) {
        this.value = value.toFixed(2);
    }
    calculateTotal();
});

document.getElementById('stay_duration').addEventListener('input', function() {
    const value = parseInt(this.value);
    if (value < 1) this.value = 1;
    if (value > 365) this.value = 365;
    calculateTotal();
    calculateCheckout();
});

function calculateTotal() {
    const duration = parseInt(document.getElementById('stay_duration').value) || 1;
    const dailyRate = parseFloat(document.getElementById('daily_rate').value) || 0;
    const totalAmount = dailyRate * duration;
    
    // Update display elements
    document.getElementById('durationDisplay').textContent = `${duration} day${duration > 1 ? 's' : ''}`;
    document.getElementById('dailyRateDisplay').textContent = `₱${dailyRate.toFixed(2)}`;
    document.getElementById('totalAmount').textContent = `₱${totalAmount.toFixed(2)}`;
}

// Form validation
document.getElementById('transientLeaseForm').addEventListener('submit', function(e) {
    const unitId = document.getElementById('unit_id').value;
    const guestName = document.getElementById('guest_name').value.trim();
    const guestPhone = document.getElementById('guest_phone').value.trim();
    const checkInDate = document.getElementById('check_in_date').value;
    const dailyRate = parseFloat(document.getElementById('daily_rate').value) || 0;
    
    if (!unitId) {
        e.preventDefault();
        alert('Please select a unit.');
        document.getElementById('unit_id').focus();
        return false;
    }
    
    if (!guestName) {
        e.preventDefault();
        alert('Please enter the guest name.');
        document.getElementById('guest_name').focus();
        return false;
    }
    
    if (!guestPhone) {
        e.preventDefault();
        alert('Please enter the guest phone number.');
        document.getElementById('guest_phone').focus();
        return false;
    }
    
    if (!checkInDate) {
        e.preventDefault();
        alert('Please select a check-in date.');
        document.getElementById('check_in_date').focus();
        return false;
    }
    
    if (dailyRate <= 0) {
        e.preventDefault();
        alert('Please enter a valid daily rate greater than 0.');
        document.getElementById('daily_rate').focus();
        return false;
    }
    
    // Check if check-in date is not in the past
    const today = new Date();
    const checkIn = new Date(checkInDate);
    today.setHours(0, 0, 0, 0);
    checkIn.setHours(0, 0, 0, 0);
    
    if (checkIn < today) {
        e.preventDefault();
        alert('Check-in date cannot be in the past.');
        document.getElementById('check_in_date').focus();
        return false;
    }
});

// Initialize calculations on page load
document.addEventListener('DOMContentLoaded', function() {
    calculateTotal();
    calculateCheckout();
    
    // Set minimum date to today
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('check_in_date').setAttribute('min', today);
});

function checkOutGuest(occupancyId) {
    document.getElementById('checkout_occupancy_id').value = occupancyId;
    new bootstrap.Modal(document.getElementById('checkOutModal')).show();
}

// Checkout confirmation functions
function confirmCheckOut() {
    // Validate form first
    if (!validateCheckOutForm()) {
        return;
    }
    
    // Get form data
    const formData = getCheckOutFormData();
    
    // Populate confirmation details
    populateCheckOutConfirmationDetails(formData);
    
    // Show confirmation modal
    const confirmModalElement = document.getElementById('confirmCheckoutModal');
    
    if (confirmModalElement) {
        const confirmModal = new bootstrap.Modal(confirmModalElement);
        confirmModal.show();
    } else {
        alert('Confirmation modal not found. Please refresh the page and try again.');
    }
}

function validateCheckOutForm() {
    const checkOutDate = document.getElementById('actual_check_out');
    const checkOutTime = document.getElementById('actual_check_out_time');
    
    let isValid = true;
    
    // Clear previous validation errors
    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    
    // Validate checkout date
    if (!checkOutDate.value) {
        checkOutDate.classList.add('is-invalid');
        isValid = false;
    }
    
    // Validate checkout time
    if (!checkOutTime.value) {
        checkOutTime.classList.add('is-invalid');
        isValid = false;
    }
    
    if (!isValid) {
        alert('Please fill in all required fields correctly.');
    }
    
    return isValid;
}

function getCheckOutFormData() {
    const checkOutDate = document.getElementById('actual_check_out').value;
    const checkOutTime = document.getElementById('actual_check_out_time').value;
    const finalNotes = document.getElementById('final_notes').value;
    
    return {
        checkOutDate: checkOutDate,
        checkOutTime: checkOutTime,
        finalNotes: finalNotes
    };
}

function populateCheckOutConfirmationDetails(formData) {
    const detailsContainer = document.getElementById('checkoutConfirmationDetails');
    
    const confirmationHTML = `
        <div class="grid grid-cols-1 gap-2 text-xs">
            <div class="flex justify-between">
                <span class="text-gray-500">Check-out Date:</span>
                <span class="text-gray-900 font-medium">${formData.checkOutDate}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Check-out Time:</span>
                <span class="text-gray-900 font-medium">${formData.checkOutTime}</span>
            </div>
            ${formData.finalNotes ? `
            <div class="mt-2">
                <span class="text-gray-500 block mb-1">Final Notes:</span>
                <span class="text-gray-900">${formData.finalNotes}</span>
            </div>
            ` : ''}
        </div>
    `;
    
    detailsContainer.innerHTML = confirmationHTML;
}

function proceedWithCheckOut() {
    // Hide confirmation modal
    const confirmModal = bootstrap.Modal.getInstance(document.getElementById('confirmCheckoutModal'));
    if (confirmModal) {
        confirmModal.hide();
    }
    
    // Show loading state on the Check Out button
    const checkOutButton = document.querySelector('button[onclick="confirmCheckOut()"]');
    if (checkOutButton) {
        const originalText = checkOutButton.innerHTML;
        checkOutButton.disabled = true;
        checkOutButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing...';
        
        // Submit the form using the hidden submit button
        document.getElementById('hiddenCheckoutSubmitButton').click();
        
        // Restore button after a delay (in case of errors)
        setTimeout(() => {
            checkOutButton.disabled = false;
            checkOutButton.innerHTML = originalText;
        }, 5000);
    } else {
        // Fallback: submit form directly
        document.getElementById('checkOutForm').submit();
    }
}

// Payment processing now redirects to payments.php

function viewOccupancyDetails(occupancyId) {
    // Show loading state
    const contentDiv = document.getElementById('occupancyDetailsContent');
    contentDiv.innerHTML = `
        <div class="flex items-center justify-center py-8">
            <div class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2 text-sm text-gray-600">Loading occupancy details...</p>
            </div>
        </div>
    `;
    
    // Show the modal
    const modal = new bootstrap.Modal(document.getElementById('occupancyDetailsModal'));
    modal.show();
    
    // Fetch occupancy details via AJAX
    fetch(window.location.href, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `occupancy_id=${occupancyId}&action=get_occupancy_details`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            populateOccupancyDetails(data.occupancy);
        } else {
            contentDiv.innerHTML = `
                <div class="text-center py-8">
                    <i class="bi bi-exclamation-triangle text-red-500 text-4xl mb-3"></i>
                    <h6 class="text-red-600 font-semibold">Error Loading Details</h6>
                    <p class="text-sm text-gray-600">${data.error || 'Unable to load occupancy details'}</p>
                </div>
            `;
        }
    })
    .catch(error => {
        console.error('Error fetching occupancy details:', error);
        contentDiv.innerHTML = `
            <div class="text-center py-8">
                <i class="bi bi-exclamation-triangle text-red-500 text-4xl mb-3"></i>
                <h6 class="text-red-600 font-semibold">Connection Error</h6>
                <p class="text-sm text-gray-600">Unable to connect to server. Please try again.</p>
            </div>
        `;
    });
}

function populateOccupancyDetails(occupancy) {
    const contentDiv = document.getElementById('occupancyDetailsContent');
    
    // Calculate duration
    const checkIn = new Date(occupancy.check_in_date);
    const checkOut = new Date(occupancy.check_out_date);
    const duration = Math.ceil((checkOut - checkIn) / (1000 * 60 * 60 * 24));
    
    // Format dates
    const formatDate = (dateStr) => {
        return new Date(dateStr).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    };
    
    // Format time
    const formatTime = (timeStr) => {
        return timeStr ? timeStr.substring(0, 5) : 'N/A';
    };
    
    // Status badge
    const statusBadge = occupancy.status === 'active' 
        ? '<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800"><i class="bi bi-check-circle mr-1"></i>Active</span>'
        : occupancy.status === 'completed'
        ? '<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800"><i class="bi bi-check-circle mr-1"></i>Completed</span>'
        : '<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800"><i class="bi bi-x-circle mr-1"></i>Cancelled</span>';
    
    contentDiv.innerHTML = `
        <div class="space-y-2">
            <!-- Header Section -->
            <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-lg p-2">
                <div class="flex items-center justify-between">
                    <div>
                        <h6 class="text-sm font-semibold text-gray-900">${occupancy.unit_code}</h6>
                        <p class="text-xs text-gray-600">${occupancy.property_name}</p>
                    </div>
                    <div class="text-right">
                        ${statusBadge}
                        <p class="text-xs text-gray-500">#${occupancy.id}</p>
                    </div>
                </div>
            </div>
            
            <!-- Guest Information -->
            <div class="bg-white border border-gray-200 rounded-lg p-2">
                <h6 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                    <i class="bi bi-person-circle text-blue-600 mr-1 text-xs"></i>
                    Guest
                </h6>
                <div class="text-xs space-y-0.5">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Name:</span>
                        <span class="text-gray-900 font-medium">${occupancy.tenant_name}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Phone:</span>
                        <span class="text-gray-900">${occupancy.phone || 'N/A'}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Email:</span>
                        <span class="text-gray-900">${occupancy.email || 'N/A'}</span>
                    </div>
                </div>
            </div>
            
            <!-- Stay Details -->
            <div class="bg-white border border-gray-200 rounded-lg p-2">
                <h6 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                    <i class="bi bi-calendar-event text-green-600 mr-1 text-xs"></i>
                    Stay
                </h6>
                <div class="text-xs space-y-0.5">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Check-in:</span>
                        <span class="text-gray-900">${formatDate(occupancy.check_in_date)} ${formatTime(occupancy.check_in_time)}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Check-out:</span>
                        <span class="text-gray-900">${formatDate(occupancy.check_out_date)} ${formatTime(occupancy.check_out_time)}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Duration:</span>
                        <span class="text-gray-900 font-medium">${duration} day${duration !== 1 ? 's' : ''}</span>
                    </div>
                </div>
            </div>
            
            <!-- Financial Information -->
            <div class="bg-white border border-gray-200 rounded-lg p-2">
                <h6 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                    <i class="bi bi-currency-peso text-orange-600 mr-1 text-xs"></i>
                    Financial
                </h6>
                <div class="grid grid-cols-3 gap-2 text-center text-xs">
                    <div>
                        <span class="text-gray-500 block">Rate</span>
                        <p class="font-semibold text-gray-900">₱${parseFloat(occupancy.daily_rate).toLocaleString()}</p>
                    </div>
                    <div>
                        <span class="text-gray-500 block">Days</span>
                        <p class="font-semibold text-gray-900">${occupancy.total_days}</p>
                    </div>
                    <div>
                        <span class="text-gray-500 block">Total</span>
                        <p class="font-semibold text-orange-600">₱${parseFloat(occupancy.total_amount).toLocaleString()}</p>
                    </div>
                </div>
            </div>
            
            <!-- Additional Information -->
            ${occupancy.notes || occupancy.final_notes ? `
            <div class="bg-white border border-gray-200 rounded-lg p-2">
                <h6 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                    <i class="bi bi-sticky text-purple-600 mr-1 text-xs"></i>
                    Notes
                </h6>
                <div class="text-xs space-y-0.5">
                    ${occupancy.notes ? `
                    <div>
                        <span class="text-gray-500">Initial:</span>
                        <span class="text-gray-900">${occupancy.notes}</span>
                    </div>
                    ` : ''}
                    ${occupancy.final_notes ? `
                    <div>
                        <span class="text-gray-500">Final:</span>
                        <span class="text-gray-900">${occupancy.final_notes}</span>
                    </div>
                    ` : ''}
                </div>
            </div>
            ` : ''}
            
            <!-- Timestamps -->
            <div class="bg-gray-50 rounded-lg p-2">
                <h6 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                    <i class="bi bi-clock text-gray-600 mr-1 text-xs"></i>
                    Timestamps
                </h6>
                <div class="text-xs text-gray-600 space-y-0.5">
                    <div>
                        <span class="font-medium">Created:</span> ${new Date(occupancy.created_at).toLocaleString()}
                    </div>
                    <div>
                        <span class="font-medium">Updated:</span> ${new Date(occupancy.updated_at).toLocaleString()}
                    </div>
                    ${occupancy.completed_at ? `
                    <div>
                        <span class="font-medium">Completed:</span> ${new Date(occupancy.completed_at).toLocaleString()}
                    </div>
                    ` : ''}
                </div>
            </div>
        </div>
    `;
}

function cancelTransientStay(occupancyId, guestName, unitCode) {
    if (confirm(`Are you sure you want to cancel the transient stay for ${guestName} in ${unitCode}?\n\nThis action cannot be undone and will make the unit available again.`)) {
        // Redirect to cancellation page
        window.location.href = `transient_cancellation.php?occupancy_id=${occupancyId}`;
    }
}

function confirmCreateLease() {
    // Validate form first
    const unitId = document.getElementById('unit_id').value;
    const guestName = document.getElementById('guest_name').value.trim();
    const guestPhone = document.getElementById('guest_phone').value.trim();
    const checkInDate = document.getElementById('check_in_date').value;
    const checkOutDate = document.getElementById('check_out_date').value;
    const checkInTime = document.getElementById('check_in_time').value;
    const checkOutTime = document.getElementById('check_out_time').value;
    const duration = document.getElementById('stay_duration').value;
    const dailyRate = parseFloat(document.getElementById('daily_rate').value) || 0;
    const guestEmail = document.getElementById('guest_email').value.trim();
    const guestIdType = document.getElementById('guest_id_type').value;
    const guestIdNumber = document.getElementById('guest_id_number').value.trim();
    const notes = document.getElementById('notes').value.trim();
    
    // Validation
    if (!unitId) {
        alert('Please select a unit.');
        document.getElementById('unit_id').focus();
        return;
    }
    
    if (!guestName) {
        alert('Please enter the guest name.');
        document.getElementById('guest_name').focus();
        return;
    }
    
    if (!guestPhone) {
        alert('Please enter the guest phone number.');
        document.getElementById('guest_phone').focus();
        return;
    }
    
    if (!checkInDate) {
        alert('Please select a check-in date.');
        document.getElementById('check_in_date').focus();
        return;
    }
    
    if (dailyRate <= 0) {
        alert('Please enter a valid daily rate greater than 0.');
        document.getElementById('daily_rate').focus();
        return;
    }
    
    // Check if check-in date is not in the past
    const today = new Date();
    const checkIn = new Date(checkInDate);
    today.setHours(0, 0, 0, 0);
    checkIn.setHours(0, 0, 0, 0);
    
    if (checkIn < today) {
        alert('Check-in date cannot be in the past.');
        document.getElementById('check_in_date').focus();
        return;
    }
    
    // Get unit details
    const selectedOption = document.getElementById('unit_id').options[document.getElementById('unit_id').selectedIndex];
    const unitText = selectedOption.text;
    
    // Calculate total amount
    const totalAmount = dailyRate * parseInt(duration);
    
    // Generate confirmation details
    const confirmationDetails = `
        <div class="grid grid-cols-2 gap-3">
            <div>
                <strong>Unit:</strong><br>
                <span class="text-blue-600">${unitText}</span>
            </div>
            <div>
                <strong>Guest:</strong><br>
                <span class="text-gray-900">${guestName}</span><br>
                <span class="text-gray-600">${guestPhone}</span>
            </div>
            <div>
                <strong>Check-in:</strong><br>
                <span class="text-gray-900">${checkInDate}</span><br>
                <span class="text-gray-600">${checkInTime}</span>
            </div>
            <div>
                <strong>Check-out:</strong><br>
                <span class="text-gray-900">${checkOutDate}</span><br>
                <span class="text-gray-600">${checkOutTime}</span>
            </div>
            <div>
                <strong>Duration:</strong><br>
                <span class="text-orange-600 font-semibold">${duration} day${duration > 1 ? 's' : ''}</span>
            </div>
            <div>
                <strong>Daily Rate:</strong><br>
                <span class="text-green-600 font-semibold">₱${dailyRate.toFixed(2)}</span>
            </div>
            <div class="col-span-2">
                <strong>Total Amount:</strong><br>
                <span class="text-lg font-bold text-orange-600">₱${totalAmount.toFixed(2)}</span>
            </div>
            ${guestEmail ? `<div><strong>Email:</strong><br><span class="text-gray-600">${guestEmail}</span></div>` : ''}
            ${guestIdType && guestIdNumber ? `<div><strong>ID:</strong><br><span class="text-gray-600">${guestIdType} - ${guestIdNumber}</span></div>` : ''}
            ${notes ? `<div class="col-span-2"><strong>Notes:</strong><br><span class="text-gray-600">${notes}</span></div>` : ''}
        </div>
    `;
    
    // Populate confirmation details
    document.getElementById('leaseConfirmationDetails').innerHTML = confirmationDetails;
    
    // Show confirmation modal
    new bootstrap.Modal(document.getElementById('confirmLeaseModal')).show();
}

function proceedWithLeaseCreation() {
    // Prevent double submission
    const submitButton = document.querySelector('#confirmLeaseModal button[onclick="proceedWithLeaseCreation()"]');
    if (submitButton.disabled) {
        return; // Already submitting
    }
    
    // Disable the submit button to prevent double submission
    submitButton.disabled = true;
    submitButton.innerHTML = '<i class="bi bi-hourglass-split mr-1"></i>Creating...';
    
    // Hide confirmation modal
    bootstrap.Modal.getInstance(document.getElementById('confirmLeaseModal')).hide();
    
    // Submit the form
    document.getElementById('transientLeaseForm').submit();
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

<?php include __DIR__ . '/../app/views/footer.php'; ?>
