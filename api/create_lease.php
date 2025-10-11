<?php
/**
 * Create Lease API
 * Handles lease creation via AJAX
 */

// Prevent any output before JSON response
ob_start();

// Suppress any PHP warnings or notices
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 0);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Check authentication
if (!isLoggedIn()) {
    ob_clean(); // Clear any output before JSON
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Check if user has permission
if (!isAdmin() && !isStaff()) {
    ob_clean(); // Clear any output before JSON
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

// Check if this is an AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_lease') {
    
    // Get form data
    $tenantId = trim($_POST['tenant_id'] ?? '');
    $unitId = trim($_POST['unit_id'] ?? '');
    $monthlyRent = floatval($_POST['monthly_rent'] ?? 0);
    $startDate = trim($_POST['start_date'] ?? '');
    $duration = trim($_POST['duration'] ?? '');
    $advancePayment = floatval($_POST['advance_payment'] ?? 0);
    $securityDeposit = floatval($_POST['security_deposit'] ?? 0);
    $cusaAmount = floatval($_POST['cusa_amount'] ?? 0);
    $waterInitialReading = floatval($_POST['water_initial_reading'] ?? 0);
    $includeParking = isset($_POST['include_parking']) && $_POST['include_parking'] === 'on';
    $parkingType = trim($_POST['parking_type'] ?? '');
    $parkingSpaceId = trim($_POST['parking_space_id'] ?? '');
    $parkingMonthlyRent = floatval($_POST['parking_monthly_rent'] ?? 0);
    
    // Calculate end date based on duration if not provided
    $endDate = trim($_POST['end_date'] ?? '');
    if (empty($endDate) && !empty($startDate) && !empty($duration)) {
        $startDateObj = new DateTime($startDate);
        if ($duration === '6months') {
            $startDateObj->add(new DateInterval('P6M'));
        } elseif ($duration === '1year') {
            $startDateObj->add(new DateInterval('P1Y'));
        }
        $endDate = $startDateObj->format('Y-m-d');
    }
    
    // Validate required fields
    $errors = [];
    if (empty($tenantId)) $errors[] = 'Tenant ID is required';
    if (empty($unitId)) $errors[] = 'Unit is required';
    if ($monthlyRent <= 0) $errors[] = 'Monthly rent must be greater than 0';
    if (empty($startDate)) $errors[] = 'Start date is required';
    if (empty($duration)) $errors[] = 'Duration is required';
    if (empty($endDate)) $errors[] = 'End date could not be calculated';
    
    if (!empty($errors)) {
        if ($isAjax) {
            ob_clean(); // Clear any output before JSON
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => implode(', ', $errors)]);
            exit;
        } else {
            setFlashMessage('error', implode(', ', $errors));
            redirect(SITE_URL . 'admin/tenants_management.php');
        }
    }
    
    try {
        error_log('Create Lease API: Starting database operations');
        $db = Database::getInstance();
        error_log('Create Lease API: Database instance obtained');
        
        $db->beginTransaction();
        error_log('Create Lease API: Transaction started');
        
        // Check if tenant exists
        $stmt = $db->prepare("SELECT id FROM tenants WHERE id = ?");
        $stmt->execute([$tenantId]);
        if (!$stmt->fetch()) {
            throw new Exception('Tenant not found');
        }
        
        // Check if unit is available
        $stmt = $db->prepare("
            SELECT id, unit_code, monthly_rent 
            FROM units 
            WHERE id = ? AND status = 'available'
        ");
        $stmt->execute([$unitId]);
        $unit = $stmt->fetch();
        if (!$unit) {
            throw new Exception('Unit not available');
        }
        
        // Check if unit is not already leased
        $stmt = $db->prepare("
            SELECT id FROM leases 
            WHERE unit_id = ? 
            AND status IN ('active', 'pending') 
            AND (end_date IS NULL OR end_date > CURDATE())
        ");
        $stmt->execute([$unitId]);
        if ($stmt->fetch()) {
            throw new Exception('Unit is already leased');
        }
        
        // Create lease record
        error_log('Create Lease API: Inserting lease record');
        $stmt = $db->prepare("
            INSERT INTO leases (
                tenant_id, unit_id, start_date, end_date, rent_amount, monthly_rent, 
                advance_amount, deposit_amount, cusa_amount, initial_water_reading, 
                last_water_reading, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())
        ");
        
        error_log('Create Lease API: Lease insert statement prepared');
        $stmt->execute([
            $tenantId, $unitId, $startDate, $endDate, $monthlyRent, $monthlyRent,
            $advancePayment, $securityDeposit, $cusaAmount, $waterInitialReading, $waterInitialReading
        ]);
        
        $leaseId = $db->getConnection()->lastInsertId();
        error_log('Create Lease API: Lease inserted with ID: ' . $leaseId);
        
        // Handle parking if included
        if ($includeParking && !empty($parkingSpaceId)) {
            error_log('Create Lease API: Handling parking assignment');
            error_log('Create Lease API: Parking space ID: ' . $parkingSpaceId);
            error_log('Create Lease API: Parking monthly rent: ' . $parkingMonthlyRent);
            
            $stmt = $db->prepare("
                INSERT INTO parking_assignments (lease_id, parking_space_id, start_date, monthly_fee, status, created_at) 
                VALUES (?, ?, ?, ?, 'active', NOW())
            ");
            $stmt->execute([$leaseId, $parkingSpaceId, $startDate, $parkingMonthlyRent]);
            error_log('Create Lease API: Parking assigned');
            
            // Update parking space status
            $stmt = $db->prepare("UPDATE parking_spaces SET status = 'occupied' WHERE id = ?");
            $stmt->execute([$parkingSpaceId]);
        } else if ($includeParking && empty($parkingSpaceId)) {
            error_log('Create Lease API: Warning - Parking included but no space ID provided');
        }
        
        // Update unit status to occupied
        $stmt = $db->prepare("UPDATE units SET status = 'occupied' WHERE id = ?");
        $stmt->execute([$unitId]);
        
        // Get tenant and unit names for response
        error_log('Create Lease API: Getting names for response');
        $stmt = $db->prepare("
            SELECT u.name as tenant_name, un.unit_code as unit_code
            FROM tenants t
            LEFT JOIN users u ON t.user_id = u.id
            LEFT JOIN units un ON un.id = ?
            WHERE t.id = ?
        ");
        $stmt->execute([$unitId, $tenantId]);
        $names = $stmt->fetch();
        error_log('Create Lease API: Names retrieved: ' . json_encode($names));
        
        $db->commit();
        error_log('Create Lease API: Transaction committed successfully');
        
        // Generate initial invoices for the lease
        try {
            error_log('Create Lease API: Generating initial invoices');
            require_once __DIR__ . '/../app/helpers/billing_functions.php';
            
            $result = createMoveInBilling($leaseId, $monthlyRent, $startDate, $waterInitialReading);
            if ($result) {
                error_log('Create Lease API: Initial invoices generated successfully');
            } else {
                error_log('Create Lease API: Warning - Failed to generate initial invoices');
            }
        } catch (Exception $billingError) {
            error_log('Create Lease API: Error generating initial invoices: ' . $billingError->getMessage());
            // Don't fail the lease creation if invoice generation fails
        }
        
        // Log the action
        try {
            if (isset($_SESSION['user_id'])) {
                logAction($_SESSION['user_id'], 'create', 'leases', $leaseId, "Created lease #{$leaseId} for tenant {$names['tenant_name']} in unit {$names['unit_code']}");
            }
        } catch (Exception $logError) {
            // Don't fail the lease creation if logging fails
            error_log('Failed to log lease creation: ' . $logError->getMessage());
        }
        
        if ($isAjax) {
            ob_clean(); // Clear any output before JSON
            header('Content-Type: application/json');
            error_log('Create Lease API: Sending success response');
            echo json_encode([
                'success' => true,
                'message' => 'Lease created successfully',
                'lease_id' => $leaseId,
                'tenant_name' => $names['tenant_name'],
                'unit_code' => $names['unit_code']
            ]);
            error_log('Create Lease API: Success response sent');
        } else {
            setFlashMessage('success', 'Lease created successfully');
            redirect(SITE_URL . 'admin/leases.php');
        }
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error creating lease: " . $e->getMessage());
        
        if ($isAjax) {
            ob_clean(); // Clear any output before JSON
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Failed to create lease: ' . $e->getMessage()]);
        } else {
            setFlashMessage('error', 'Failed to create lease: ' . $e->getMessage());
            redirect(SITE_URL . 'admin/tenants_management.php');
        }
    } catch (Error $e) {
        error_log("Fatal error creating lease: " . $e->getMessage());
        
        if ($isAjax) {
            ob_clean(); // Clear any output before JSON
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Fatal error occurred while creating lease']);
        } else {
            setFlashMessage('error', 'Fatal error occurred while creating lease');
            redirect(SITE_URL . 'admin/tenants_management.php');
        }
    }
    
} else {
    if ($isAjax) {
        ob_clean(); // Clear any output before JSON
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid request']);
    } else {
        setFlashMessage('error', 'Invalid request');
        redirect(SITE_URL . 'admin/tenants_management.php');
    }
}
?>
