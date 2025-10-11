<?php
/**
 * API endpoint to update an existing tenant
 */

// Prevent any output before JSON response
ob_start();

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

// Set JSON header
header('Content-Type: application/json');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ob_clean();
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

try {
    error_log('Update Tenant API: Starting request processing');
    
    // Get tenant ID
    $tenantId = intval($_POST['tenant_id'] ?? 0);
    if (!$tenantId) {
        ob_clean();
        echo json_encode(['success' => false, 'error' => 'Tenant ID is required']);
        exit;
    }
    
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
    if ($business_ownership === '') {
        $business_ownership = null;
    }
    $business_address = trim($_POST['business_address'] ?? '');
    $business_phone = trim($_POST['business_phone'] ?? '');
    
    // Validation
    $errors = [];
    
    error_log('Update Tenant API: Validating form data');
    
    if (empty($name)) $errors[] = 'Name is required.';
    if (empty($email)) $errors[] = 'Email is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format.';
    if (empty($phone)) $errors[] = 'Phone is required.';
    if (empty($emergency_contact_name)) $errors[] = 'Emergency contact name is required.';
    if (empty($emergency_contact_phone)) $errors[] = 'Emergency contact phone is required.';
    
    error_log('Update Tenant API: Basic validation complete, checking email uniqueness');
    
    // Check if email already exists for other tenants
    $db = Database::getInstance();
    $stmt = $db->prepare("
        SELECT t.id FROM tenants t 
        JOIN users u ON t.user_id = u.id 
        WHERE u.email = ? AND t.id != ?
    ");
    $stmt->execute([$email, $tenantId]);
    if ($stmt->fetch()) {
        $errors[] = 'Email is already registered to another tenant.';
    }
    
    if (!empty($errors)) {
        ob_clean();
        error_log('Update Tenant API: Validation errors: ' . implode(', ', $errors));
        echo json_encode(['success' => false, 'error' => implode(' ', $errors)]);
        exit;
    }
    
    error_log('Update Tenant API: Validation passed, starting database transaction');
    
    // Start transaction
    $db->beginTransaction();
    
    try {
        error_log('Update Tenant API: Updating user account');
        
        // Update user account
        $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = (SELECT user_id FROM tenants WHERE id = ?)");
        $stmt->execute([$name, $email, $phone, $tenantId]);
        
        error_log('Update Tenant API: User updated');
        
        // Update tenant record
        $stmt = $db->prepare("UPDATE tenants SET emergency_contact_name = ?, emergency_contact_phone = ? WHERE id = ?");
        $stmt->execute([$emergency_contact_name, $emergency_contact_phone, $tenantId]);
        
        error_log('Update Tenant API: Tenant updated');
        
        // Update or create application details
        $stmt = $db->prepare("
            INSERT INTO tenant_application_details 
            (tenant_id, alias, address_city, address_province, birthday, birthplace,
             company_name, position, company_phone, salary, other_allowances,
             spouse_name, spouse_company, spouse_position, spouse_phone,
             spouse_salary, spouse_allowances, business_nature, business_name,
             business_ownership, business_address, business_phone)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            alias = VALUES(alias),
            address_city = VALUES(address_city),
            address_province = VALUES(address_province),
            birthday = VALUES(birthday),
            birthplace = VALUES(birthplace),
            company_name = VALUES(company_name),
            position = VALUES(position),
            company_phone = VALUES(company_phone),
            salary = VALUES(salary),
            other_allowances = VALUES(other_allowances),
            spouse_name = VALUES(spouse_name),
            spouse_company = VALUES(spouse_company),
            spouse_position = VALUES(spouse_position),
            spouse_phone = VALUES(spouse_phone),
            spouse_salary = VALUES(spouse_salary),
            spouse_allowances = VALUES(spouse_allowances),
            business_nature = VALUES(business_nature),
            business_name = VALUES(business_name),
            business_ownership = VALUES(business_ownership),
            business_address = VALUES(business_address),
            business_phone = VALUES(business_phone)
        ");
        $stmt->execute([
            $tenantId, $alias, $address_city, $address_province, $birthday, $birthplace,
            $company_name, $position, $company_phone, $salary, $other_allowances,
            $spouse_name, $spouse_company, $spouse_position, $spouse_phone,
            $spouse_salary, $spouse_allowances, $business_nature, $business_name,
            $business_ownership, $business_address, $business_phone
        ]);
        
        error_log('Update Tenant API: Application details updated');
        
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
        
        // Update tenant with document paths if files were uploaded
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
        
        // Handle occupants - delete existing and insert new ones
        $stmt = $db->prepare("DELETE FROM tenant_occupants WHERE tenant_id = ?");
        $stmt->execute([$tenantId]);
        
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
        logAction($_SESSION['user_id'], 'update', 'tenants', $tenantId, "Updated tenant: $name");
        
        // Commit transaction
        $db->commit();
        
        // Return success response
        ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Tenant updated successfully.',
            'tenant_id' => $tenantId,
            'tenant_name' => $name
        ]);
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    error_log('Error updating tenant: ' . $e->getMessage());
    ob_clean();
    echo json_encode([
        'success' => false,
        'error' => 'Failed to update tenant: ' . $e->getMessage()
    ]);
}
?>
