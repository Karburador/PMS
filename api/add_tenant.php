<?php
/**
 * API endpoint to add a new tenant
 */

// Set execution time limit
set_time_limit(30);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/helpers/email_templates.php';

// Require admin access
requireAdmin();

// Set JSON header
header('Content-Type: application/json');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

try {
    error_log('Add Tenant API: Starting request processing');
    
    // Get form data
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $phone = preg_replace('/[^0-9+]/', '', $phone);
    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');
    
    // Application details
    $alias = trim($_POST['alias'] ?? '');
    $address_city = trim($_POST['address_city'] ?? '');
    $address_province = trim($_POST['address_province'] ?? '');
    $birthday = $_POST['birthday'] ?? null;
    $birthplace = trim($_POST['birthplace'] ?? '');
    
    // Employment information
    $company_name = trim($_POST['company_name'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $company_phone = trim($_POST['company_phone'] ?? '');
    $salary = floatval($_POST['salary'] ?? 0);
    $other_allowances = floatval($_POST['other_allowances'] ?? 0);
    
    // Spouse information
    $spouse_name = trim($_POST['spouse_name'] ?? '');
    $spouse_company = trim($_POST['spouse_company'] ?? '');
    $spouse_position = trim($_POST['spouse_position'] ?? '');
    $spouse_phone = trim($_POST['spouse_phone'] ?? '');
    $spouse_salary = floatval($_POST['spouse_salary'] ?? 0);
    $spouse_allowances = floatval($_POST['spouse_allowances'] ?? 0);
    
    // Business information
    $business_nature = trim($_POST['business_nature'] ?? '');
    $business_name = trim($_POST['business_name'] ?? '');
    $business_ownership = trim($_POST['business_ownership'] ?? '');
    // Convert empty string to NULL for enum field
    if ($business_ownership === '') {
        $business_ownership = null;
    }
    $business_address = trim($_POST['business_address'] ?? '');
    $business_phone = trim($_POST['business_phone'] ?? '');
    
    // Validation
    $errors = [];
    
    error_log('Add Tenant API: Validating form data');
    
    if (empty($name)) $errors[] = 'Name is required.';
    if (empty($email)) $errors[] = 'Email is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format.';
    if (empty($phone)) $errors[] = 'Phone is required.';
    if (empty($emergency_contact_name)) $errors[] = 'Emergency contact name is required.';
    if (empty($emergency_contact_phone)) $errors[] = 'Emergency contact phone is required.';
    
    error_log('Add Tenant API: Basic validation complete, checking email uniqueness');
    
    // Check if email already exists
    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $errors[] = 'Email is already registered.';
    }
    
    if (!empty($errors)) {
        error_log('Add Tenant API: Validation errors: ' . implode(', ', $errors));
        echo json_encode(['success' => false, 'error' => implode(' ', $errors)]);
        exit;
    }
    
    error_log('Add Tenant API: Validation passed, generating password');
    
    // Generate password
    $password = generateSecurePassword(12);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    
    error_log('Add Tenant API: Starting database transaction');
    
    // Start transaction
    $db->beginTransaction();
    
    try {
        error_log('Add Tenant API: Creating user account');
        
        // Create user account
        $stmt = $db->prepare("INSERT INTO users (role, name, email, phone, password_hash) VALUES ('tenant', ?, ?, ?, ?)");
        $stmt->execute([$name, $email, $phone, $passwordHash]);
        $userId = $db->getConnection()->lastInsertId();
        
        error_log('Add Tenant API: User created with ID: ' . $userId);
        
        // Create tenant record
        $stmt = $db->prepare("INSERT INTO tenants (user_id, emergency_contact_name, emergency_contact_phone) VALUES (?, ?, ?)");
        $stmt->execute([$userId, $emergency_contact_name, $emergency_contact_phone]);
        $tenantId = $db->getConnection()->lastInsertId();
        
        error_log('Add Tenant API: Tenant created with ID: ' . $tenantId);
        
        // Create application details
        $stmt = $db->prepare("
            INSERT INTO tenant_application_details 
            (tenant_id, alias, address_city, address_province, birthday, birthplace,
             company_name, position, company_phone, salary, other_allowances,
             spouse_name, spouse_company, spouse_position, spouse_phone,
             spouse_salary, spouse_allowances, business_nature, business_name,
             business_ownership, business_address, business_phone)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $tenantId, $alias, $address_city, $address_province, $birthday, $birthplace,
            $company_name, $position, $company_phone, $salary, $other_allowances,
            $spouse_name, $spouse_company, $spouse_position, $spouse_phone,
            $spouse_salary, $spouse_allowances, $business_nature, $business_name,
            $business_ownership, $business_address, $business_phone
        ]);
        
        // Handle file uploads
        $idDocumentPath = null;
        $contractDocumentPath = null;
        
        if (isset($_FILES['id_document']) && $_FILES['id_document']['error'] === UPLOAD_ERR_OK) {
            $uploadResult = handleFileUpload($_FILES['id_document'], 'uploads/tenants');
            if ($uploadResult['success']) {
                $idDocumentPath = $uploadResult['filepath'];
            }
        }
        
        if (isset($_FILES['contract_document']) && $_FILES['contract_document']['error'] === UPLOAD_ERR_OK) {
            $uploadResult = handleFileUpload($_FILES['contract_document'], 'uploads/tenants');
            if ($uploadResult['success']) {
                $contractDocumentPath = $uploadResult['filepath'];
            }
        }
        
        // Update tenant with document paths
        if ($idDocumentPath || $contractDocumentPath) {
            $updateFields = [];
            $updateValues = [];
            
            if ($idDocumentPath) {
                $updateFields[] = 'id_document_path = ?';
                $updateValues[] = $idDocumentPath;
            }
            
            if ($contractDocumentPath) {
                $updateFields[] = 'contract_document_path = ?';
                $updateValues[] = $contractDocumentPath;
            }
            
            $updateValues[] = $tenantId;
            $stmt = $db->prepare("UPDATE tenants SET " . implode(', ', $updateFields) . " WHERE id = ?");
            $stmt->execute($updateValues);
        }
        
        // Handle occupants
        if (isset($_POST['occupants']) && is_array($_POST['occupants'])) {
            foreach ($_POST['occupants'] as $occupant) {
                if (!empty($occupant['name'])) {
                    $stmt = $db->prepare("INSERT INTO tenant_occupants (tenant_id, name, age, relationship, contact_no) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([
                        $tenantId,
                        trim($occupant['name']),
                        intval($occupant['age'] ?? 0),
                        trim($occupant['relationship'] ?? ''),
                        trim($occupant['contact_no'] ?? '')
                    ]);
                }
            }
        }
        
        // Log action
        logAction($_SESSION['user_id'], 'create', 'tenants', $tenantId, "Added tenant: $name");
        
        // Send welcome email
        $emailSent = false;
        $emailError = null;
        try {
            error_log('Add Tenant API: Attempting to send welcome email');
            
            // Set a timeout for email sending to prevent hanging
            $oldTimeout = ini_get('default_socket_timeout');
            ini_set('default_socket_timeout', 10); // 10 second timeout
            
            $emailResult = sendTenantWelcomeEmail($tenantId, $password);
            
            // Restore original timeout
            ini_set('default_socket_timeout', $oldTimeout);
            
            if ($emailResult && isset($emailResult['success'])) {
                $emailSent = $emailResult['success'];
                if (!$emailSent && isset($emailResult['error'])) {
                    $emailError = $emailResult['error'];
                }
            } else {
                // Fallback for old email function format
                $emailSent = true; // Assume success if no error structure
            }
            
            error_log('Add Tenant API: Email result - Sent: ' . ($emailSent ? 'true' : 'false') . ', Error: ' . ($emailError ?? 'none'));
            
        } catch (Exception $emailException) {
            error_log('Add Tenant API: Email exception: ' . $emailException->getMessage());
            $emailError = $emailException->getMessage();
        }
        
        // Commit transaction
        $db->commit();
        
        // Return success response
        echo json_encode([
            'success' => true,
            'message' => 'Tenant created successfully.',
            'tenant_id' => $tenantId,
            'tenant_name' => $name,
            'email_sent' => $emailSent,
            'email_error' => $emailError
        ]);
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    error_log('Error creating tenant: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Failed to create tenant: ' . $e->getMessage()
    ]);
}
?>
