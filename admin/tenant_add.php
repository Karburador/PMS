<?php
/**
 * eLease - Add/Edit Tenant (Comprehensive Application Form)
 * Admin page for creating and editing tenant information with detailed application
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/helpers/email_templates.php';

// Require admin access
requireAdmin();

// Handle success confirmation dialog
if (isset($_GET['success']) && $_GET['success'] == '1' && isset($_SESSION['new_tenant_id'])) {
    $newTenantId = $_SESSION['new_tenant_id'];
    $newTenantName = $_SESSION['new_tenant_name'] ?? 'Tenant';
    
    // Clear session data
    unset($_SESSION['new_tenant_id']);
    unset($_SESSION['new_tenant_name']);
    
    // Show confirmation dialog
    $showConfirmation = true;
} else {
    $showConfirmation = false;
}

$pageTitle = 'Add Tenant';
$isEdit = false;
$tenant = null;
$tenantId = 0;
$applicationDetails = null;
$occupants = [];

// Check if editing existing tenant
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $tenantId = intval($_GET['edit']);
    $isEdit = true;
    $pageTitle = 'Edit Tenant';
    
    try {
        $db = Database::getInstance();
        
        // Get tenant basic info
        $stmt = $db->prepare("
            SELECT t.*, u.name, u.email, u.phone, u.role,
                   CASE WHEN EXISTS (
                       SELECT 1 FROM leases l 
                       WHERE l.tenant_id = t.id AND l.status = 'active'
                   ) THEN 1 ELSE 0 END as has_active_lease
            FROM tenants t
            JOIN users u ON t.user_id = u.id
            WHERE t.id = ?
        ");
        $stmt->execute([$tenantId]);
        $tenant = $stmt->fetch();
        
        if (!$tenant) {
            setFlashMessage('error', 'Tenant not found.');
            header('Location: tenants_management.php');
            exit;
        }
        
        // Get application details
        $stmt = $db->prepare("SELECT * FROM tenant_application_details WHERE tenant_id = ?");
        $stmt->execute([$tenantId]);
        $applicationDetails = $stmt->fetch();
        
        // Get occupants
        $stmt = $db->prepare("SELECT * FROM tenant_occupants WHERE tenant_id = ? ORDER BY id");
        $stmt->execute([$tenantId]);
        $occupants = $stmt->fetchAll();
        
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to load tenant: ' . $e->getMessage());
        header('Location: tenants_management.php');
        exit;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Debug: Log that form was submitted
    error_log('Tenant form submitted');
    
    // Check if this is an AJAX request
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
              strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    
    // Basic tenant information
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
    $business_ownership = $_POST['business_ownership'] ?? null;
    $business_address = trim($_POST['business_address'] ?? '');
    $business_phone = trim($_POST['business_phone'] ?? '');
    
    // Unit details
    $unit_number = trim($_POST['unit_number'] ?? '');
    $unit_area = trim($_POST['unit_area'] ?? '');
    $monthly_rental = floatval($_POST['monthly_rental'] ?? 0);
    $other_dues = floatval($_POST['other_dues'] ?? 0);
    $parking_fee = floatval($_POST['parking_fee'] ?? 0);
    $electric_meter_no = trim($_POST['electric_meter_no'] ?? '');
    $water_meter_no = trim($_POST['water_meter_no'] ?? '');
    $water_consumption_rate = floatval($_POST['water_consumption_rate'] ?? 0);
    
    // Occupants data
    $occupants_data = [];
    if (isset($_POST['occupants']) && is_array($_POST['occupants'])) {
        foreach ($_POST['occupants'] as $occupant) {
            if (!empty($occupant['name'])) {
                $occupants_data[] = [
                    'name' => trim($occupant['name']),
                    'age' => intval($occupant['age'] ?? 0),
                    'relationship' => trim($occupant['relationship'] ?? ''),
                    'contact_no' => trim($occupant['contact_no'] ?? '')
                ];
            }
        }
    }
    
    // Generate password automatically for new tenants
    if (!$isEdit) {
        $password = generateSecurePassword(12);
    }
    
    // Validation
    $errors = [];
    
    // Required fields
    if (empty($name)) $errors[] = 'Name is required.';
    if (empty($email)) $errors[] = 'Email is required.';
    if (!validateEmail($email)) $errors[] = 'Invalid email format.';
    if (empty($phone)) $errors[] = 'Phone is required.';
    if (empty($emergency_contact_name)) $errors[] = 'Emergency contact name is required.';
    if (empty($emergency_contact_phone)) $errors[] = 'Emergency contact phone is required.';
    
    // Additional validations
    if (!validatePhone($phone)) {
        $errors[] = 'Invalid phone number.';
    }
    
    // ID Document validation for new tenants
    if (!$isEdit && (!isset($_FILES['id_document']) || $_FILES['id_document']['error'] === UPLOAD_ERR_NO_FILE)) {
        $errors[] = 'ID document is required.';
    }
    
    if (empty($errors)) {
        error_log('No validation errors, proceeding with tenant creation');
        try {
            // Set execution time limit to prevent hanging
            set_time_limit(30); // 30 seconds max
            
            $db = Database::getInstance();
            error_log('Database connection established');
            
            if ($isEdit) {
                // Update existing tenant
                $db->beginTransaction();
                
                // Update user account
                $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
                $stmt->execute([$name, $email, $phone, $tenant['user_id']]);
                
                // Update tenant record
                $stmt = $db->prepare("UPDATE tenants SET emergency_contact_name = ?, emergency_contact_phone = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$emergency_contact_name, $emergency_contact_phone, $tenantId]);
                
                // Update or create application details
                if ($applicationDetails) {
                    $stmt = $db->prepare("
                        UPDATE tenant_application_details SET 
                        alias = ?, address_city = ?, address_province = ?, birthday = ?, birthplace = ?,
                        company_name = ?, position = ?, company_phone = ?, salary = ?, other_allowances = ?,
                        spouse_name = ?, spouse_company = ?, spouse_position = ?, spouse_phone = ?, 
                        spouse_salary = ?, spouse_allowances = ?, business_nature = ?, business_name = ?,
                        business_ownership = ?, business_address = ?, business_phone = ?, unit_number = ?,
                        unit_area = ?, monthly_rental = ?, other_dues = ?, parking_fee = ?,
                        electric_meter_no = ?, water_meter_no = ?, water_consumption_rate = ?,
                        updated_at = NOW()
                        WHERE tenant_id = ?
                    ");
                    $stmt->execute([
                        $alias, $address_city, $address_province, $birthday, $birthplace,
                        $company_name, $position, $company_phone, $salary, $other_allowances,
                        $spouse_name, $spouse_company, $spouse_position, $spouse_phone,
                        $spouse_salary, $spouse_allowances, $business_nature, $business_name,
                        $business_ownership, $business_address, $business_phone, $unit_number,
                        $unit_area, $monthly_rental, $other_dues, $parking_fee,
                        $electric_meter_no, $water_meter_no, $water_consumption_rate,
                        $tenantId
                    ]);
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO tenant_application_details 
                        (tenant_id, alias, address_city, address_province, birthday, birthplace,
                         company_name, position, company_phone, salary, other_allowances,
                         spouse_name, spouse_company, spouse_position, spouse_phone,
                         spouse_salary, spouse_allowances, business_nature, business_name,
                         business_ownership, business_address, business_phone, unit_number,
                         unit_area, monthly_rental, other_dues, parking_fee,
                         electric_meter_no, water_meter_no, water_consumption_rate)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $tenantId, $alias, $address_city, $address_province, $birthday, $birthplace,
                        $company_name, $position, $company_phone, $salary, $other_allowances,
                        $spouse_name, $spouse_company, $spouse_position, $spouse_phone,
                        $spouse_salary, $spouse_allowances, $business_nature, $business_name,
                        $business_ownership, $business_address, $business_phone, $unit_number,
                        $unit_area, $monthly_rental, $other_dues, $parking_fee,
                        $electric_meter_no, $water_meter_no, $water_consumption_rate
                    ]);
                }
                
                // Update occupants
                $stmt = $db->prepare("DELETE FROM tenant_occupants WHERE tenant_id = ?");
                $stmt->execute([$tenantId]);
                
                foreach ($occupants_data as $occupant) {
                    $stmt = $db->prepare("
                        INSERT INTO tenant_occupants (tenant_id, name, age, relationship, contact_no)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $tenantId, $occupant['name'], $occupant['age'], 
                        $occupant['relationship'], $occupant['contact_no']
                    ]);
                }
                
                $db->commit();
                
                logAction($_SESSION['user_id'], 'update', 'tenants', $tenantId, "Updated tenant application: $name");
                setFlashMessage('success', 'Tenant application updated successfully.');
                
            } else {
                // Create new tenant
                error_log('Starting new tenant creation process');
                $db->beginTransaction();
                
                // Create user account
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("INSERT INTO users (role, name, email, phone, password_hash) VALUES ('tenant', ?, ?, ?, ?)");
                $stmt->execute([$name, $email, $phone, $passwordHash]);
                $userId = $db->getConnection()->lastInsertId();
                error_log('User created with ID: ' . $userId);
                
                // Create tenant record
                $stmt = $db->prepare("INSERT INTO tenants (user_id, emergency_contact_name, emergency_contact_phone) VALUES (?, ?, ?)");
                $stmt->execute([$userId, $emergency_contact_name, $emergency_contact_phone]);
                $newTenantId = $db->getConnection()->lastInsertId();
                error_log('Tenant created with ID: ' . $newTenantId);
                
                // Create application details
                $stmt = $db->prepare("
                    INSERT INTO tenant_application_details 
                    (tenant_id, alias, address_city, address_province, birthday, birthplace,
                     company_name, position, company_phone, salary, other_allowances,
                     spouse_name, spouse_company, spouse_position, spouse_phone,
                     spouse_salary, spouse_allowances, business_nature, business_name,
                     business_ownership, business_address, business_phone, unit_number,
                     unit_area, monthly_rental, other_dues, parking_fee,
                     electric_meter_no, water_meter_no, water_consumption_rate)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $newTenantId, $alias, $address_city, $address_province, $birthday, $birthplace,
                    $company_name, $position, $company_phone, $salary, $other_allowances,
                    $spouse_name, $spouse_company, $spouse_position, $spouse_phone,
                    $spouse_salary, $spouse_allowances, $business_nature, $business_name,
                    $business_ownership, $business_address, $business_phone, $unit_number,
                    $unit_area, $monthly_rental, $other_dues, $parking_fee,
                    $electric_meter_no, $water_meter_no, $water_consumption_rate
                ]);
                
                // Create occupants
                foreach ($occupants_data as $occupant) {
                    $stmt = $db->prepare("
                        INSERT INTO tenant_occupants (tenant_id, name, age, relationship, contact_no)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $newTenantId, $occupant['name'], $occupant['age'], 
                        $occupant['relationship'], $occupant['contact_no']
                    ]);
                }
                
                $db->commit();
                
                // Handle ID document upload
                if (!empty($_FILES['id_document']['tmp_name'])) {
                    $upload = handleFileUpload($_FILES['id_document'], UPLOAD_PATH . 'tenants');
                    if (!empty($upload['success'])) {
                        $stmt = $db->prepare("UPDATE tenants SET id_document_path = ?, updated_at = NOW() WHERE id = ?");
                        $relPath = 'uploads/tenants/' . $upload['filename'];
                        $stmt->execute([$relPath, $newTenantId]);
                    }
                }
                
                // Handle contract document upload
                if (!empty($_FILES['contract_document']['tmp_name'])) {
                    $upload = handleFileUpload($_FILES['contract_document'], UPLOAD_PATH . 'contracts');
                    if (!empty($upload['success'])) {
                        $stmt = $db->prepare("UPDATE tenants SET contract_document_path = ?, updated_at = NOW() WHERE id = ?");
                        $relPath = 'uploads/contracts/' . $upload['filename'];
                        $stmt->execute([$relPath, $newTenantId]);
                    }
                }
                
                logAction($_SESSION['user_id'], 'create', 'tenants', $newTenantId, "Added tenant application: $name");
                
                // Send welcome email to tenant (with timeout)
                try {
                    // Set a timeout for email sending to prevent hanging
                    $oldTimeout = ini_get('default_socket_timeout');
                    ini_set('default_socket_timeout', 10); // 10 second timeout
                    
                    $emailResult = sendTenantWelcomeEmail($newTenantId, $password);
                    
                    // Restore original timeout
                    ini_set('default_socket_timeout', $oldTimeout);
                    
                    if ($emailResult['success']) {
                        error_log('Welcome email sent successfully to: ' . $email);
                    } else {
                        error_log('Failed to send welcome email: ' . $emailResult['error']);
                    }
                } catch (Exception $emailError) {
                    error_log('Email sending error: ' . $emailError->getMessage());
                    // Don't fail the tenant creation if email fails
                }
                
                // Store tenant ID in session for confirmation dialog
                $_SESSION['new_tenant_id'] = $newTenantId;
                $_SESSION['new_tenant_name'] = $name;
                
                setFlashMessage('success', 'Tenant application added successfully.');
            }
            
            if ($isAjax) {
                // Return JSON response for AJAX requests
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'message' => 'Tenant application added successfully.',
                    'tenant_id' => $newTenantId,
                    'tenant_name' => $name
                ]);
                exit;
            } else {
                // Regular form submission - redirect
                if ($isEdit) {
                    header('Location: tenants_management.php');
                } else {
                    header('Location: tenant_add.php?success=1');
                }
                exit;
            }
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            $msg = $e->getMessage();
            if (strpos($msg, '1062') !== false && stripos($msg, 'email') !== false) {
                $errorMessage = 'Email is already registered. Please use a different email address.';
            } else {
                $errorMessage = 'Failed to ' . ($isEdit ? 'update' : 'create') . ' tenant application: ' . $msg;
            }
            
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'error' => $errorMessage
                ]);
                exit;
            } else {
                setFlashMessage('error', $errorMessage);
            }
        }
    } else {
        error_log('Validation errors: ' . implode(', ', $errors));
        $errorMessage = implode('<br>', $errors);
        
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => $errorMessage
            ]);
            exit;
        } else {
            setFlashMessage('error', $errorMessage);
        }
    }
}

include __DIR__ . '/../app/views/header.php';
?>

<?php if ($showConfirmation): ?>
<!-- Immediate confirmation modal - appears instantly -->
<div id="confirmationModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-6 border w-[420px] shadow-xl rounded-lg bg-white">
        <div class="mt-3 text-center">
            <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-emerald-50 mb-6">
                <i class="bi bi-check-circle text-emerald-600 text-3xl"></i>
            </div>
            <h3 class="text-xl font-semibold text-gray-900 mb-3">Tenant Successfully Added</h3>
            <div class="mt-2 px-6 py-4">
                <p class="text-sm text-gray-600 mb-2">
                    <span class="font-medium text-gray-900"><?php echo htmlspecialchars($newTenantName); ?></span> has been successfully registered in the system.
                </p>
                <p class="text-sm text-gray-500 mb-6">
                    Please select your next action:
                </p>
                <div class="flex flex-col gap-3">
                    <button onclick="viewTenant()" class="inline-flex items-center justify-center px-4 py-2.5 border border-transparent text-sm font-medium rounded-lg text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                        <i class="bi bi-person mr-2"></i>
                        View Tenant Profile
                    </button>
                    <button onclick="createLease()" class="inline-flex items-center justify-center px-4 py-2.5 border border-transparent text-sm font-medium rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500 transition-colors">
                        <i class="bi bi-file-earmark-text mr-2"></i>
                        Create Lease
                    </button>
                    <button onclick="closeModal()" class="inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 text-sm font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors">
                        <i class="bi bi-x-lg mr-2"></i>
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Immediate functions for confirmation modal
window.viewTenant = function() {
    // Open tenant details in modal if available, otherwise redirect to page
    if (typeof openTenantModal === 'function') {
        openTenantModal(<?php echo $newTenantId; ?>);
    } else {
        window.location.href = '../tenant/tenant_view.php?id=<?php echo $newTenantId; ?>';
    }
};

window.createLease = function() {
    window.location.href = 'lease_create.php?tenant_id=<?php echo $newTenantId; ?>';
};

window.closeModal = function() {
    document.getElementById('confirmationModal').remove();
    const form = document.getElementById('tenantForm');
    if (form) form.reset();
};

// Close modal when clicking outside
document.getElementById('confirmationModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>
<?php endif; ?>

<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-3 py-2">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-lg font-bold text-gray-900 flex items-center">
                    <i class="bi bi-person-plus mr-1 text-primary-600"></i>
                    <?= htmlspecialchars($pageTitle) ?>
                </h1>
                <p class="mt-0.5 text-xs text-gray-600">Complete tenant application form</p>
            </div>
            <div class="mt-1 sm:mt-0">
                <a href="tenants_management.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Tenants
                </a>
            </div>
        </div>
    </div>

    <!-- Flash Messages -->
    <div class="px-3 py-1">
        <?php if (isset($_SESSION['flash_message'])): ?>
            <div class="mb-3 rounded-md p-2 text-xs <?= $_SESSION['flash_type'] === 'error' ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-green-50 text-green-700 border border-green-200' ?>">
                <?= $_SESSION['flash_message'] ?>
            </div>
            <?php unset($_SESSION['flash_message'], $_SESSION['flash_type']); ?>
        <?php endif; ?>
    </div>

    <!-- Form Content -->
    <div class="px-3 pb-3">
        <form method="POST" enctype="multipart/form-data" class="space-y-3" id="tenantForm">
            <!-- Loading Overlay -->
            <div id="loadingOverlay" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50 flex items-center justify-center">
                <div class="bg-white rounded-lg shadow-xl p-6 max-w-sm w-full mx-4">
                    <div class="flex flex-col items-center">
                        <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mb-4"></div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-2">Processing...</h3>
                        <p class="text-sm text-gray-600 text-center">
                            <?= $isEdit ? 'Updating tenant information...' : 'Adding new tenant...' ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <!-- Personal Information -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                <div class="px-3 py-2 border-b border-gray-200">
                    <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-person mr-1 text-primary-600"></i>
                        Personal Information
                    </h3>
                </div>
                <div class="p-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                            <div>
                                <label for="name" class="block text-xs font-medium text-gray-700 mb-1">Full Name *</label>
                                <input type="text" id="name" name="name" required 
                                       value="<?= htmlspecialchars($tenant['name'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="alias" class="block text-xs font-medium text-gray-700 mb-1">Alias</label>
                                <input type="text" id="alias" name="alias" 
                                       value="<?= htmlspecialchars($applicationDetails['alias'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="email" class="block text-xs font-medium text-gray-700 mb-1">Email *</label>
                                <input type="email" id="email" name="email" required 
                                       value="<?= htmlspecialchars($tenant['email'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="phone" class="block text-xs font-medium text-gray-700 mb-1">Phone *</label>
                                <input type="tel" id="phone" name="phone" required 
                                       value="<?= htmlspecialchars($tenant['phone'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="address_city" class="block text-xs font-medium text-gray-700 mb-1">City</label>
                                <input type="text" id="address_city" name="address_city" 
                                       value="<?= htmlspecialchars($applicationDetails['address_city'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="address_province" class="block text-xs font-medium text-gray-700 mb-1">Province</label>
                                <input type="text" id="address_province" name="address_province" 
                                       value="<?= htmlspecialchars($applicationDetails['address_province'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="birthday" class="block text-xs font-medium text-gray-700 mb-1">Birthday</label>
                                <input type="date" id="birthday" name="birthday" 
                                       value="<?= htmlspecialchars($applicationDetails['birthday'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="birthplace" class="block text-xs font-medium text-gray-700 mb-1">Birthplace</label>
                                <input type="text" id="birthplace" name="birthplace" 
                                       value="<?= htmlspecialchars($applicationDetails['birthplace'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                        </div>
                    </div>
                </div>

            <!-- Employment Information -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                <div class="px-3 py-2 border-b border-gray-200">
                    <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-briefcase mr-1 text-primary-600"></i>
                        Employment Information
                    </h3>
                </div>
                <div class="p-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                            <div>
                                <label for="company_name" class="block text-xs font-medium text-gray-700 mb-1">Company</label>
                                <input type="text" id="company_name" name="company_name" 
                                       value="<?= htmlspecialchars($applicationDetails['company_name'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="position" class="block text-xs font-medium text-gray-700 mb-1">Position</label>
                                <input type="text" id="position" name="position" 
                                       value="<?= htmlspecialchars($applicationDetails['position'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="company_phone" class="block text-xs font-medium text-gray-700 mb-1">Work Phone</label>
                                <input type="tel" id="company_phone" name="company_phone" 
                                       value="<?= htmlspecialchars($applicationDetails['company_phone'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="salary" class="block text-xs font-medium text-gray-700 mb-1">Salary</label>
                                <input type="number" id="salary" name="salary" step="0.01" min="0" 
                                       value="<?= htmlspecialchars($applicationDetails['salary'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label for="other_allowances" class="block text-xs font-medium text-gray-700 mb-1">Other Allowances</label>
                                <input type="number" id="other_allowances" name="other_allowances" step="0.01" min="0" 
                                       value="<?= htmlspecialchars($applicationDetails['other_allowances'] ?? '') ?>"
                                       class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                        </div>
                    </div>
                </div>

            <!-- Spouse Information -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                <div class="px-3 py-2 border-b border-gray-200">
                    <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-heart mr-1 text-primary-600"></i>
                        Spouse Information
                    </h3>
                </div>
                <div class="p-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                            <div>
                                <label for="spouse_name" class="block text-xs font-medium text-gray-700 mb-1">Spouse Name</label>
                                <input type="text" id="spouse_name" name="spouse_name" 
                                       value="<?= htmlspecialchars($applicationDetails['spouse_name'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label for="spouse_company" class="block text-xs font-medium text-gray-700 mb-1">Company</label>
                                <input type="text" id="spouse_company" name="spouse_company" 
                                       value="<?= htmlspecialchars($applicationDetails['spouse_company'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label for="spouse_position" class="block text-xs font-medium text-gray-700 mb-1">Position</label>
                                <input type="text" id="spouse_position" name="spouse_position" 
                                       value="<?= htmlspecialchars($applicationDetails['spouse_position'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label for="spouse_phone" class="block text-xs font-medium text-gray-700 mb-1">Phone</label>
                                <input type="tel" id="spouse_phone" name="spouse_phone" 
                                       value="<?= htmlspecialchars($applicationDetails['spouse_phone'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label for="spouse_salary" class="block text-xs font-medium text-gray-700 mb-1">Salary</label>
                                <input type="number" id="spouse_salary" name="spouse_salary" step="0.01" min="0" 
                                       value="<?= htmlspecialchars($applicationDetails['spouse_salary'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label for="spouse_allowances" class="block text-xs font-medium text-gray-700 mb-1">Allowances</label>
                                <input type="number" id="spouse_allowances" name="spouse_allowances" step="0.01" min="0" 
                                       value="<?= htmlspecialchars($applicationDetails['spouse_allowances'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Business Information -->
                <div class="bg-white shadow-sm rounded-lg border border-gray-200">
                    <div class="px-3 py-2 border-b border-gray-200 bg-gray-50">
                        <h3 class="text-sm font-medium text-gray-900 flex items-center">
                            <i class="bi bi-shop mr-2 text-purple-600"></i>
                            Business Information
                        </h3>
                    </div>
                    <div class="p-3">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-3">
                            <div>
                                <label for="business_nature" class="block text-xs font-medium text-gray-700 mb-1">Nature of Business</label>
                                <input type="text" id="business_nature" name="business_nature" 
                                       value="<?= htmlspecialchars($applicationDetails['business_nature'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label for="business_name" class="block text-xs font-medium text-gray-700 mb-1">Business Name</label>
                                <input type="text" id="business_name" name="business_name" 
                                       value="<?= htmlspecialchars($applicationDetails['business_name'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Ownership</label>
                                <div class="flex space-x-3">
                                    <label class="flex items-center">
                                        <input type="radio" name="business_ownership" value="owned" 
                                               <?= ($applicationDetails['business_ownership'] ?? '') === 'owned' ? 'checked' : '' ?>
                                               class="mr-1 text-blue-600 focus:ring-blue-500">
                                        <span class="text-xs text-gray-700">Owned</span>
                                    </label>
                                    <label class="flex items-center">
                                        <input type="radio" name="business_ownership" value="shared" 
                                               <?= ($applicationDetails['business_ownership'] ?? '') === 'shared' ? 'checked' : '' ?>
                                               class="mr-1 text-blue-600 focus:ring-blue-500">
                                        <span class="text-xs text-gray-700">Shared</span>
                                    </label>
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <label for="business_address" class="block text-xs font-medium text-gray-700 mb-1">Business Address</label>
                                <textarea id="business_address" name="business_address" rows="2" 
                                          class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"><?= htmlspecialchars($applicationDetails['business_address'] ?? '') ?></textarea>
                            </div>
                            <div>
                                <label for="business_phone" class="block text-xs font-medium text-gray-700 mb-1">Business Phone</label>
                                <input type="tel" id="business_phone" name="business_phone" 
                                       value="<?= htmlspecialchars($applicationDetails['business_phone'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>
                    </div>
                </div>


                <!-- Occupants -->
                <div class="bg-white shadow-sm rounded-lg border border-gray-200">
                    <div class="px-3 py-2 border-b border-gray-200 bg-gray-50">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-medium text-gray-900 flex items-center">
                                <i class="bi bi-people mr-2 text-orange-600"></i>
                                Occupants
                            </h3>
                            <button type="button" id="add-occupant" class="inline-flex items-center px-2 py-1 text-xs font-medium text-blue-700 bg-blue-100 hover:bg-blue-200 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                <i class="bi bi-plus-circle mr-1"></i>
                                Add
                            </button>
                        </div>
                    </div>
                    <div class="p-3">
                        <div id="occupants-container" class="space-y-2">
                            <?php if (!empty($occupants)): ?>
                                <?php foreach ($occupants as $index => $occupant): ?>
                                    <div class="occupant-row grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-7 gap-2 p-2 bg-gray-50 rounded-md border">
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Name</label>
                                            <input type="text" name="occupants[<?= $index ?>][name]" 
                                                   value="<?= htmlspecialchars($occupant['name']) ?>"
                                                   class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Age</label>
                                            <input type="number" name="occupants[<?= $index ?>][age]" 
                                                   value="<?= htmlspecialchars($occupant['age']) ?>"
                                                   class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Relationship</label>
                                            <input type="text" name="occupants[<?= $index ?>][relationship]" 
                                                   value="<?= htmlspecialchars($occupant['relationship']) ?>"
                                                   class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Contact No.</label>
                                            <input type="tel" name="occupants[<?= $index ?>][contact_no]" 
                                                   value="<?= htmlspecialchars($occupant['contact_no']) ?>"
                                                   class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                        </div>
                                        <div class="flex items-end">
                                            <button type="button" class="remove-occupant w-full px-2 py-1 text-xs font-medium text-red-700 bg-red-100 hover:bg-red-200 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="occupant-row grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-7 gap-2 p-2 bg-gray-50 rounded-md border">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Name</label>
                                        <input type="text" name="occupants[0][name]" 
                                               class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Age</label>
                                        <input type="number" name="occupants[0][age]" 
                                               class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Relationship</label>
                                        <input type="text" name="occupants[0][relationship]" 
                                               class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Contact No.</label>
                                        <input type="tel" name="occupants[0][contact_no]" 
                                               class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                    <div class="flex items-end">
                                        <button type="button" class="remove-occupant w-full px-2 py-1 text-xs font-medium text-red-700 bg-red-100 hover:bg-red-200 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Emergency Contact -->
                <div class="bg-white shadow-sm rounded-lg border border-gray-200">
                    <div class="px-3 py-2 border-b border-gray-200 bg-gray-50">
                        <h3 class="text-sm font-medium text-gray-900 flex items-center">
                            <i class="bi bi-telephone mr-2 text-red-600"></i>
                            Emergency Contact
                        </h3>
                    </div>
                    <div class="p-3">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label for="emergency_contact_name" class="block text-xs font-medium text-gray-700 mb-1">Contact Name *</label>
                                <input type="text" id="emergency_contact_name" name="emergency_contact_name" required 
                                       value="<?= htmlspecialchars($tenant['emergency_contact_name'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <div>
                                <label for="emergency_contact_phone" class="block text-xs font-medium text-gray-700 mb-1">Contact Phone *</label>
                                <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone" required 
                                       value="<?= htmlspecialchars($tenant['emergency_contact_phone'] ?? '') ?>"
                                       class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ID Document -->
                <?php if (!$isEdit): ?>
                <div class="bg-white shadow-sm rounded-lg border border-gray-200">
                    <div class="px-3 py-2 border-b border-gray-200 bg-gray-50">
                        <h3 class="text-sm font-medium text-gray-900 flex items-center">
                            <i class="bi bi-file-earmark-text mr-2 text-gray-600"></i>
                            ID Document
                        </h3>
                    </div>
                    <div class="p-3">
                        <div>
                            <label for="id_document" class="block text-xs font-medium text-gray-700 mb-1">Upload ID Document *</label>
                            <input type="file" id="id_document" name="id_document" accept=".jpg,.jpeg,.png,.pdf" required 
                                   class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            <p class="mt-1 text-xs text-gray-500">Upload a clear photo or scan of valid government ID</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Contract Document -->
                <?php if (!$isEdit): ?>
                <div class="bg-white shadow-sm rounded-lg border border-gray-200">
                    <div class="px-3 py-2 border-b border-gray-200 bg-gray-50">
                        <h3 class="text-sm font-medium text-gray-900 flex items-center">
                            <i class="bi bi-file-earmark-text mr-2 text-gray-600"></i>
                            Contract Document
                        </h3>
                    </div>
                    <div class="p-3">
                        <div>
                            <label for="contract_document" class="block text-xs font-medium text-gray-700 mb-1">Upload Contract of Lease</label>
                            <input type="file" id="contract_document" name="contract_document" accept=".pdf,.doc,.docx" 
                                   class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            <p class="mt-1 text-xs text-gray-500">Upload lease agreement or contract document (PDF, DOC, DOCX)</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            <!-- Submit Buttons -->
            <div class="flex justify-end space-x-2 pt-3 border-t border-gray-200">
                <a href="tenants_management.php" class="inline-flex items-center px-3 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-x-circle mr-1"></i>
                    Cancel
                </a>
                <button type="submit" id="submitBtn" class="inline-flex items-center px-3 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="bi bi-check-circle mr-1" id="submitIcon"></i>
                    <span id="submitText"><?= $isEdit ? 'Update Tenant' : 'Add Tenant' ?></span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let occupantIndex = <?= count($occupants) ?>;
    
    // Add occupant functionality
    document.getElementById('add-occupant').addEventListener('click', function() {
        const container = document.getElementById('occupants-container');
        const newRow = document.createElement('div');
        newRow.className = 'occupant-row grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-7 gap-2 p-2 bg-gray-50 rounded-md border';
        
        newRow.innerHTML = `
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Name</label>
                <input type="text" name="occupants[${occupantIndex}][name]" 
                       class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Age</label>
                <input type="number" name="occupants[${occupantIndex}][age]" 
                       class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Relationship</label>
                <input type="text" name="occupants[${occupantIndex}][relationship]" 
                       class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Contact No.</label>
                <input type="tel" name="occupants[${occupantIndex}][contact_no]" 
                       class="w-full px-2 py-1 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div class="flex items-end">
                <button type="button" class="remove-occupant w-full px-2 py-1 text-xs font-medium text-red-700 bg-red-100 hover:bg-red-200 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        `;
        
        container.appendChild(newRow);
        occupantIndex++;
        
        // Add remove functionality to the new button
        newRow.querySelector('.remove-occupant').addEventListener('click', function() {
            newRow.remove();
        });
    });
    
    // Remove occupant functionality for existing rows
    document.querySelectorAll('.remove-occupant').forEach(button => {
        button.addEventListener('click', function() {
            this.closest('.occupant-row').remove();
        });
    });
    
    // Form submission loading functionality
    const form = document.getElementById('tenantForm');
    const submitBtn = document.getElementById('submitBtn');
    const submitIcon = document.getElementById('submitIcon');
    const submitText = document.getElementById('submitText');
    const loadingOverlay = document.getElementById('loadingOverlay');
    
    form.addEventListener('submit', function(e) {
        // Show loading state
        submitBtn.disabled = true;
        submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
        submitIcon.className = 'bi bi-arrow-clockwise mr-1 animate-spin';
        submitText.textContent = '<?= $isEdit ? 'Updating...' : 'Adding...' ?>';
        
        // Show loading overlay
        loadingOverlay.classList.remove('hidden');
        
        // Optional: Add a small delay to show the loading state
        setTimeout(() => {
            // The form will continue with its normal submission
        }, 100);
    });
});

</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>