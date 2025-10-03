<?php
/**
 * eLease - Create/Edit Tenant
 * Admin page for creating and editing tenant information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Create Tenant';
$isEdit = false;
$tenant = null;
$tenantId = 0;

// Check if editing existing tenant
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $tenantId = intval($_GET['edit']);
    $isEdit = true;
    $pageTitle = 'Edit Tenant';
    
    try {
        $db = Database::getInstance();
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
            header('Location: tenants.php');
            exit;
        }
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to load tenant: ' . $e->getMessage());
        header('Location: tenants.php');
        exit;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $phone = preg_replace('/[^0-9+]/', '', $phone);
    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');
    
    // Generate password automatically for new tenants
    if (!$isEdit) {
        $password = generateSecurePassword(12);
    }
    
    // Validation
    $errors = [];
    
    if (empty($name)) $errors[] = 'Name is required.';
    if (empty($email)) $errors[] = 'Email is required.';
    if (!validateEmail($email)) $errors[] = 'Invalid email format.';
    if (empty($phone)) $errors[] = 'Phone is required.';
    if (empty($emergency_contact_name)) $errors[] = 'Emergency contact name is required.';
    if (empty($emergency_contact_phone)) $errors[] = 'Emergency contact phone is required.';
    
    // ID Document validation
    if (!$isEdit && (!isset($_FILES['id_document']) || $_FILES['id_document']['error'] === UPLOAD_ERR_NO_FILE)) {
        $errors[] = 'ID document is required.';
    }
    
    // Additional validations
    if (!validatePhone($phone)) {
        $errors[] = 'Invalid phone number.';
    }

    if (!$isEdit) {
        // Password is auto-generated, so no validation needed
        // The generated password will always meet security requirements
    }

    // Pre-check email uniqueness to avoid DB constraint errors (skip if tenant has active lease)
    if (!($isEdit && !empty($tenant['has_active_lease']))) {
        try {
            $db = Database::getInstance();
            if ($isEdit) {
                $exists = $db->fetch("SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?", [$email, $tenant['user_id']]);
            } else {
                $exists = $db->fetch("SELECT id FROM users WHERE LOWER(email) = LOWER(?)", [$email]);
            }
            if ($exists) {
                $errors[] = "Email '{$email}' is already registered. Please use a different email address.";
            }
        } catch (Exception $e) {
            // Ignore here; main try/catch below will handle any DB issues
        }
    }
    
    if (empty($errors)) {
        try {
            $db = Database::getInstance();
            
            if ($isEdit) {
                // Update existing tenant
                $db->beginTransaction();
                
                // Update user info
                if (!empty($tenant['has_active_lease'])) {
                    // Tenant has active lease - email cannot be changed
                    $stmt = $db->prepare("UPDATE users SET name = ?, phone = ? WHERE id = ?");
                    $stmt->execute([$name, $phone, $tenant['user_id']]);
                } else {
                    // Tenant has no active lease - email can be changed
                    $emailChanged = ($email !== $tenant['email']);
                    
                    if ($emailChanged) {
                        // Generate new password for email change
                        $newPassword = generateSecurePassword(12);
                        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                        
                        // Update user with new email and password
                        $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ?, password_hash = ? WHERE id = ?");
                        $stmt->execute([$name, $email, $phone, $hashedPassword, $tenant['user_id']]);
                        
                        // Send new credentials to the new email
                        $subject = 'Updated Login Credentials - ' . SITE_NAME;
                        $message = "
                            <h2>Login Credentials Updated</h2>
                            <p>Hello {$name},</p>
                            <p>Your email address has been updated and new login credentials have been generated.</p>
                            
                            <div style='background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                                <h3>New Login Information:</h3>
                                <p><strong>Email:</strong> {$email}</p>
                                <p><strong>Password:</strong> {$newPassword}</p>
                            </div>
                            
                            <p>Please use these new credentials to log in to your tenant portal.</p>
                            <p>For security reasons, please change your password after logging in.</p>
                            
                            <p>Best regards,<br>" . SITE_NAME . " Team</p>
                        ";
                        
                        $emailSent = sendEmail($email, $subject, $message);
                        if (!$emailSent) {
                            error_log("Failed to send new credentials to {$email} for tenant {$tenantId}");
                        }
                    } else {
                        // Email unchanged - normal update
                        $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
                        $stmt->execute([$name, $email, $phone, $tenant['user_id']]);
                    }
                }
                
                // Update tenant info
                $stmt = $db->prepare("UPDATE tenants SET emergency_contact_name = ?, emergency_contact_phone = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$emergency_contact_name, $emergency_contact_phone, $tenantId]);

                // Handle ID document upload (optional)
                if (!empty($_FILES['id_document']['tmp_name'])) {
                    $upload = handleFileUpload($_FILES['id_document'], UPLOAD_PATH . 'tenants');
                    if (!empty($upload['success'])) {
                        $stmt = $db->prepare("UPDATE tenants SET id_document_path = ?, updated_at = NOW() WHERE id = ?");
                        $relPath = 'uploads/tenants/' . $upload['filename'];
                        $stmt->execute([$relPath, $tenantId]);
                    }
                }
                
                $db->commit();
                
                logAction($_SESSION['user_id'], 'update', 'tenants', $tenantId, "Updated tenant: $name");
                // Set appropriate success message
                if (!empty($tenant['has_active_lease'])) {
                    setFlashMessage('success', 'Tenant updated successfully.');
                } else {
                    $emailChanged = ($email !== $tenant['email']);
                    if ($emailChanged) {
                        setFlashMessage('success', 'Tenant updated successfully. New login credentials have been sent to the updated email address.');
                    } else {
                        setFlashMessage('success', 'Tenant updated successfully.');
                    }
                }
                
            } else {
                // Create new tenant
                $db->beginTransaction();
                
                // Create user account
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("INSERT INTO users (role, name, email, phone, password_hash) VALUES ('tenant', ?, ?, ?, ?)");
                $stmt->execute([$name, $email, $phone, $passwordHash]);
                $userId = $db->getConnection()->lastInsertId();
                
                // Debug: Log the user creation
                error_log('Tenant created: User ID ' . $userId . ' with role "tenant" for email ' . $email);
                
                // Create tenant record
                $stmt = $db->prepare("INSERT INTO tenants (user_id, emergency_contact_name, emergency_contact_phone) VALUES (?, ?, ?)");
                $stmt->execute([$userId, $emergency_contact_name, $emergency_contact_phone]);
                $newTenantId = $db->getConnection()->lastInsertId();
                
                $db->commit();

                // Handle ID document upload (optional)
                if (!empty($_FILES['id_document']['tmp_name'])) {
                    $upload = handleFileUpload($_FILES['id_document'], UPLOAD_PATH . 'tenants');
                    if (!empty($upload['success'])) {
                        $stmt = $db->prepare("UPDATE tenants SET id_document_path = ?, updated_at = NOW() WHERE id = ?");
                        $relPath = 'uploads/tenants/' . $upload['filename'];
                        $stmt->execute([$relPath, $newTenantId]);
                    }
                }
                
                logAction($_SESSION['user_id'], 'create', 'tenants', $newTenantId, "Created tenant: $name");
                
                // Send welcome email with login credentials (optional for performance)
                if (!defined('SKIP_WELCOME_EMAIL') || !SKIP_WELCOME_EMAIL) {
                    try {
                    // Store email data for background processing
                    $emailData = [
                        'to' => $email,
                        'subject' => 'Welcome to ' . SITE_NAME . ' - Your Account is Ready',
                        'name' => $name,
                        'password' => $password,
                        'tenant_id' => $newTenantId
                    ];
                    
                    // Try to send email with timeout protection
                    $emailSent = false;
                    $startTime = microtime(true);
                    
                    try {
                        $subject = 'Welcome to ' . SITE_NAME . ' - Your Account is Ready';
                        $html = '
                            <!DOCTYPE html>
                            <html lang="en">
                            <head>
                                <meta charset="UTF-8">
                                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                                <title>Welcome to ' . SITE_NAME . '</title>
                                <style>
                                    @import url("https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap");
                                </style>
                            </head>
                            <body style="margin:0;padding:0;background-color:#f8fafc;font-family:\'Inter\',-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;line-height:1.6;">
                                <div style="max-width:680px;margin:0 auto;background-color:#ffffff;box-shadow:0 10px 25px rgba(0,0,0,0.08);border-radius:12px;overflow:hidden;">
                                    
                                    <!-- Header -->
                                    <div style="background:linear-gradient(135deg,#1e40af 0%,#3b82f6 50%,#60a5fa 100%);color:white;padding:48px 40px;text-align:center;">
                                        <div style="margin:0 auto 32px;text-align:center;">
                                            <div style="font-size:48px;font-weight:800;color:white;line-height:1;margin-bottom:4px;text-shadow:0 2px 4px rgba(0,0,0,0.1);">PMS</div>
                                            <div style="font-size:16px;font-weight:600;color:rgba(255,255,255,0.9);letter-spacing:2px;text-transform:uppercase;">LEASE</div>
                                        </div>
                                        <h1 style="margin:0;font-size:32px;font-weight:700;letter-spacing:-0.025em;">Welcome to ' . SITE_NAME . '</h1>
                                        <p style="margin:12px 0 0 0;font-size:18px;opacity:0.9;font-weight:400;">Your Property Management Portal</p>
                                    </div>
                                    
                                    <!-- Main Content -->
                                    <div style="padding:48px 40px;">
                                        <div style="text-align:center;margin-bottom:40px;">
                                            <h2 style="color:#1f2937;font-size:28px;margin:0 0 16px 0;font-weight:600;letter-spacing:-0.025em;">Hello ' . htmlspecialchars($name) . '!</h2>
                                            <p style="color:#6b7280;font-size:18px;line-height:1.6;margin:0;max-width:480px;margin:0 auto;">
                                                Your tenant account has been successfully created. You now have access to our comprehensive property management platform.
                                            </p>
                                        </div>
                                        
                                        <!-- Login Credentials Card -->
                                        <div style="background:linear-gradient(135deg,#f8fafc 0%,#f1f5f9 100%);border:1px solid #e2e8f0;border-radius:16px;padding:32px;margin:32px 0;position:relative;box-shadow:0 4px 6px rgba(0,0,0,0.05);">
                                            <div style="position:absolute;top:-12px;left:32px;background:#1e40af;color:white;padding:8px 20px;border-radius:24px;font-size:14px;font-weight:600;letter-spacing:0.025em;">
                                                🔐 Login Credentials
                                            </div>
                                            <div style="margin-top:16px;">
                                                <div style="display:flex;align-items:center;margin:20px 0;padding:20px;background:white;border-radius:12px;border:1px solid #e5e7eb;">
                                                    <div style="background:#3b82f6;color:white;width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;margin-right:16px;">
                                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                                            <path d="M4 4H20C21.1 4 22 4.9 22 6V18C22 19.1 21.1 20 20 20H4C2.9 20 2 19.1 2 18V6C2 4.9 2.9 4 4 4Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                                            <polyline points="22,6 12,13 2,6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                                        </svg>
                                                    </div>
                                                    <div>
                                                        <div style="color:#6b7280;font-size:14px;margin-bottom:4px;font-weight:500;text-transform:uppercase;letter-spacing:0.05em;">Email Address</div>
                                                        <div style="color:#1f2937;font-size:18px;font-weight:600;font-family:\'SF Mono\',Monaco,monospace;">' . htmlspecialchars($email) . '</div>
                                                    </div>
                                                </div>
                                                <div style="display:flex;align-items:center;margin:20px 0;padding:20px;background:white;border-radius:12px;border:1px solid #e5e7eb;">
                                                    <div style="background:#10b981;color:white;width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;margin-right:16px;">
                                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2" stroke="currentColor" stroke-width="2"/>
                                                            <circle cx="12" cy="16" r="1" stroke="currentColor" stroke-width="2"/>
                                                            <path d="M7 11V7a5 5 0 0 1 10 0v4" stroke="currentColor" stroke-width="2"/>
                                                        </svg>
                                                    </div>
                                                    <div style="flex:1;">
                                                        <div style="color:#6b7280;font-size:14px;margin-bottom:4px;font-weight:500;text-transform:uppercase;letter-spacing:0.05em;">Temporary Password</div>
                                                        <div style="color:#1f2937;font-size:18px;font-weight:600;font-family:\'SF Mono\',Monaco,monospace;background:#f9fafb;padding:12px 16px;border-radius:8px;border:1px solid #d1d5db;letter-spacing:0.05em;">' . htmlspecialchars($password) . '</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- CTA Button -->
                                        <div style="text-align:center;margin:40px 0;">
                                            <a href="' . appUrl('login.php') . '" style="background:linear-gradient(135deg,#1e40af 0%,#3b82f6 100%);color:white;padding:18px 40px;text-decoration:none;border-radius:12px;display:inline-block;font-weight:600;font-size:18px;box-shadow:0 8px 25px rgba(30,64,175,0.3);transition:all 0.3s ease;letter-spacing:0.025em;">
                                                <span style="margin-right:8px;">🚀</span>Access Your Portal
                                            </a>
                                        </div>
                                        
                                        <!-- Security Notice -->
                                        <div style="background:#fef3c7;border:1px solid #f59e0b;border-radius:12px;padding:24px;margin:32px 0;">
                                            <div style="display:flex;align-items:flex-start;">
                                                <div style="background:#f59e0b;color:white;width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;margin-right:16px;flex-shrink:0;">
                                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                                        <path d="M12 9V13M12 17H12.01M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                                    </svg>
                                                </div>
                                                <div>
                                                    <h4 style="color:#92400e;margin:0 0 8px 0;font-size:18px;font-weight:600;">Security Reminder</h4>
                                                    <p style="color:#92400e;margin:0;font-size:16px;line-height:1.6;">
                                                        For your security, please change your password after your first login. Use a strong password with a combination of letters, numbers, and special characters.
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        
                                        <!-- Contact Information -->
                                        <div style="border-top:1px solid #e5e7eb;padding-top:32px;margin-top:40px;text-align:center;">
                                            <p style="color:#6b7280;font-size:16px;margin:0 0 12px 0;line-height:1.6;">
                                                Best regards,<br>
                                                <strong style="color:#1f2937;font-weight:600;">' . htmlspecialchars(MAIL_FROM_NAME) . '</strong><br>
                                                <span style="color:#3b82f6;font-weight:500;">Property Management Team</span>
                                            </p>
                                            <div style="margin-top:24px;padding:20px;background:#f8fafc;border-radius:12px;border:1px solid #e2e8f0;">
                                                <p style="color:#6b7280;font-size:14px;margin:0;font-weight:500;">
                                                    Need help? Contact us at <a href="mailto:' . SITE_EMAIL . '" style="color:#3b82f6;text-decoration:none;font-weight:600;">' . SITE_EMAIL . '</a>
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Footer -->
                                    <div style="background:#f8fafc;padding:32px 40px;text-align:center;border-top:1px solid #e5e7eb;">
                                        <div style="margin-bottom:16px;">
                                            <div style="width:40px;height:2px;background:linear-gradient(90deg,#3b82f6,#1e40af);margin:0 auto 16px;border-radius:1px;"></div>
                                        </div>
                                        <p style="color:#6b7280;font-size:14px;margin:0 0 8px 0;font-weight:500;">
                                            © ' . date('Y') . ' ' . SITE_NAME . '. All rights reserved.
                                        </p>
                                        <p style="color:#9ca3af;font-size:12px;margin:0;font-weight:400;">
                                            This is an automated message from our property management system.
                                        </p>
                                    </div>
                                </div>
                            </body>
                            </html>';
                        $text = "WELCOME TO " . SITE_NAME . " - YOUR ACCOUNT IS READY!\n" .
                                "===============================================\n\n" .
                                "Hello " . $name . "!\n\n" .
                                "Your tenant account has been successfully created. You now have access to our comprehensive property management platform.\n\n" .
                                "LOGIN CREDENTIALS:\n" .
                                "==================\n" .
                                "Email Address: " . $email . "\n" .
                                "Temporary Password: " . $password . "\n\n" .
                                "ACCESS YOUR PORTAL:\n" .
                                "===================\n" .
                                appUrl('login.php') . "\n\n" .
                                "SECURITY REMINDER:\n" .
                                "==================\n" .
                                "For your security, please change your password after your first login. Use a strong password with a combination of letters, numbers, and special characters.\n\n" .
                                "SUPPORT:\n" .
                                "========\n" .
                                "Need help? Contact us at " . SITE_EMAIL . "\n\n" .
                                "Best regards,\n" . MAIL_FROM_NAME . "\nProperty Management Team\n\n" .
                                "© " . date('Y') . " " . SITE_NAME . ". All rights reserved.\n" .
                                "This is an automated message from our property management system.";
                        
                        // Set a maximum time limit for email sending
                        set_time_limit(15); // Allow 15 seconds max for email
                        $emailSent = sendEmail($email, $subject, $html, $text);
                        
                        // Log email result for debugging
                        if ($emailSent) {
                            error_log("Email sent successfully to {$email} for tenant {$newTenantId}");
                        } else {
                            error_log("Email failed to send to {$email} for tenant {$newTenantId}");
                        }
                        
                        $elapsedTime = microtime(true) - $startTime;
                        if ($elapsedTime > 10) {
                            error_log("Email sending took {$elapsedTime} seconds for tenant {$newTenantId}");
                        }
                        
                    } catch (Exception $emailException) {
                        error_log('Email sending exception: ' . $emailException->getMessage());
                        $emailSent = false; // Ensure emailSent is set to false on exception
                    }
                    
                    if ($emailSent) {
                        setFlashMessage('success', 'Tenant created successfully. Login credentials have been sent to ' . htmlspecialchars($email) . '.');
                    } else {
                        setFlashMessage('warning', 'Tenant created successfully, but email failed to send. <br><strong>Manual Credentials:</strong><br>Email (Username): ' . htmlspecialchars($email) . '<br>Password: ' . htmlspecialchars($password) . '<br><br>Please provide these credentials to the tenant manually or use the <a href="tenant_credentials_fix.php" class="text-primary-600 underline">Credentials Fix Tool</a>.');
                    }
                    } catch (Exception $e) {
                        error_log('Failed to send tenant welcome email: ' . $e->getMessage());
                        setFlashMessage('warning', 'Tenant created successfully, but there was an issue sending the email. <br><strong>Manual Credentials:</strong><br>Email (Username): ' . htmlspecialchars($email) . '<br>Password: ' . htmlspecialchars($password) . '<br><br>Please provide these credentials to the tenant manually or use the <a href="tenant_credentials_fix.php" class="text-primary-600 underline">Credentials Fix Tool</a>.');
                    }
                } else {
                    // Skip email for performance
                    setFlashMessage('success', 'Tenant created successfully. Please provide login credentials manually.');
                }
            }
            
            header('Location: tenants.php');
            exit;
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            $msg = $e->getMessage();
            if (strpos($msg, '1062') !== false && stripos($msg, 'email') !== false) {
                setFlashMessage('error', 'Email is already registered. Please use a different email address.');
            } else {
                setFlashMessage('error', 'Failed to ' . ($isEdit ? 'update' : 'create') . ' tenant: ' . $msg);
            }
        }
    } else {
        setFlashMessage('error', implode('<br>', $errors));
    }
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
                        <i class="bi bi-person-plus mr-2 text-primary-600"></i>
                        <?php echo $pageTitle; ?>
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">
                        <?php echo $isEdit ? 'Update tenant information and settings' : 'Add a new tenant to the system'; ?>
                    </p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <a href="tenants.php" class="inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded-lg shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-arrow-left mr-1"></i>Back to Tenants
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
        
        <!-- Main Content -->
        <div class="px-4 pb-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 lg:gap-4">
                <!-- Main Form -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-4 py-3 border-b border-gray-200 bg-white">
                            <div class="flex items-center mb-1 lg:mb-0">
                                <div class="w-6 h-6 bg-primary-100 rounded-lg flex items-center justify-center mr-2">
                                    <i class="bi bi-person text-primary-600 text-sm"></i>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-gray-900">Tenant Information</h3>
                                    <p class="text-gray-600 text-xs">Complete the form below to <?php echo $isEdit ? 'update' : 'create'; ?> tenant details</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-4">
                            <form method="POST" enctype="multipart/form-data">
                                <?php echo getCsrfTokenField(); ?>
                                
                                <!-- Personal Information -->
                                <div class="mb-4">
                                    <h4 class="text-sm font-semibold text-gray-900 mb-2 flex items-center">
                                        <i class="bi bi-person text-blue-600 mr-2"></i>Personal Information
                                    </h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label for="name" class="block text-xs font-medium text-gray-700 mb-1">
                                                <i class="bi bi-person mr-1 text-gray-500"></i>Full Name *
                                            </label>
                                            <input type="text" id="name" name="name" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors text-sm" 
                                                   value="<?php echo htmlspecialchars($tenant['name'] ?? ''); ?>" required>
                                        </div>
                                        <div>
                                            <label for="email" class="block text-xs font-medium text-gray-700 mb-1">
                                                <i class="bi bi-envelope mr-1 text-gray-500"></i>Email Address *
                                            </label>
                                            <input type="email" id="email" name="email" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors text-sm <?php echo ($isEdit && !empty($tenant['has_active_lease'])) ? 'bg-gray-100 cursor-not-allowed' : ''; ?>" 
                                                   value="<?php echo htmlspecialchars($tenant['email'] ?? ''); ?>" 
                                                   <?php echo ($isEdit && !empty($tenant['has_active_lease'])) ? 'disabled' : 'required'; ?>>
                                            <?php if ($isEdit && !empty($tenant['has_active_lease'])): ?>
                                                <p class="mt-1 text-xs text-yellow-600">
                                                    <i class="bi bi-exclamation-triangle mr-1"></i>
                                                    Email cannot be changed while tenant has an active lease.
                                                </p>
                                            <?php elseif ($isEdit && empty($tenant['has_active_lease'])): ?>
                                                <p class="mt-1 text-xs text-blue-600">
                                                    <i class="bi bi-info-circle mr-1"></i>
                                                    Changing email will generate new login credentials.
                                                </p>
                                            <?php else: ?>
                                                <p class="mt-1 text-xs text-gray-500">Login credentials will be sent to this email</p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Contact Information -->
                                <div class="mb-4">
                                    <h4 class="text-sm font-semibold text-gray-900 mb-2 flex items-center">
                                        <i class="bi bi-telephone text-green-600 mr-2"></i>Contact Information
                                    </h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label for="phone" class="block text-xs font-medium text-gray-700 mb-1">
                                                <i class="bi bi-phone mr-1 text-gray-500"></i>Phone Number *
                                            </label>
                                            <input type="tel" id="phone" name="phone" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors text-sm" 
                                                   value="<?php echo htmlspecialchars($tenant['phone'] ?? ''); ?>" required>
                                        </div>
                                        <div>
                                            <label for="emergency_contact_name" class="block text-xs font-medium text-gray-700 mb-1">
                                                <i class="bi bi-person mr-1 text-gray-500"></i>Emergency Contact Name *
                                            </label>
                                            <input type="text" id="emergency_contact_name" name="emergency_contact_name" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" 
                                                   value="<?php echo htmlspecialchars($tenant['emergency_contact_name'] ?? ''); ?>" required>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <label for="emergency_contact_phone" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-phone mr-1 text-gray-500"></i>Emergency Contact Phone *
                                        </label>
                                        <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors text-sm" 
                                               value="<?php echo htmlspecialchars($tenant['emergency_contact_phone'] ?? ''); ?>" required>
                                    </div>
                                </div>

                                <!-- Documents -->
                                <div class="mb-4">
                                    <h4 class="text-sm font-semibold text-gray-900 mb-2 flex items-center">
                                        <i class="bi bi-file-earmark text-yellow-600 mr-2"></i>Documents
                                    </h4>
                                    <div>
                                        <label for="id_document" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-file-earmark-text mr-1 text-gray-500"></i>Tenant ID Document (image/PDF) *
                                        </label>
                                        <input type="file" id="id_document" name="id_document" accept=".jpg,.jpeg,.png,.gif,.pdf"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors text-sm">
                                        <?php if ($isEdit && !empty($tenant['id_document_path'])): ?>
                                            <p class="mt-1 text-xs text-gray-600">
                                                <i class="bi bi-file-earmark mr-1"></i>
                                                Current: <a href="<?php echo htmlspecialchars($tenant['id_document_path']); ?>" target="_blank" class="text-primary-600 hover:text-primary-800">View file</a>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Password Information -->
                                <div class="mb-4">
                                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-2">
                                        <div class="flex items-start">
                                            <i class="bi bi-key text-blue-600 mr-2 mt-0.5 flex-shrink-0 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-blue-800 mb-1">Password Information</div>
                                                <div class="text-xs text-blue-700">A secure password will be automatically generated and sent to the tenant via email.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Form Actions -->
                                <div class="flex items-center justify-end space-x-2 pt-3 border-t border-gray-200">
                                    <a href="tenants.php" class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors">
                                        Cancel
                                    </a>
                                    <button type="submit" class="px-3 py-1.5 border border-transparent rounded-lg text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" id="submitBtn">
                                        <i class="bi bi-check-circle mr-1"></i><?php echo $isEdit ? 'Update Tenant' : 'Create Tenant'; ?>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Sidebar -->
                <div class="lg:col-span-1">
                    <div class="space-y-3">
                        <!-- Important Notes -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden sticky top-4">
                            <div class="px-3 py-2 border-b border-gray-200 bg-white">
                                <div class="flex items-center">
                                    <div class="w-5 h-5 bg-blue-100 rounded-lg flex items-center justify-center mr-2">
                                        <i class="bi bi-info-circle text-blue-600 text-xs"></i>
                                    </div>
                                    <h3 class="text-xs font-semibold text-gray-900">Important Notes</h3>
                                </div>
                            </div>
                            <div class="p-3">
                                <div class="space-y-2">
                                    <!-- Process Steps -->
                                    <div>
                                        <h4 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                                            <i class="bi bi-list-ol text-blue-600 mr-1"></i>Process Steps
                                        </h4>
                                        <ul class="space-y-1 text-xs text-gray-600">
                                            <li class="flex items-start">
                                                <i class="bi bi-check-circle text-green-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Complete all required fields
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-check-circle text-green-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Upload ID document (required)
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-check-circle text-green-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Add emergency contact information
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-check-circle text-green-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Review and submit the form
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-check-circle text-green-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Tenant receives login credentials via email
                                            </li>
                                        </ul>
                                    </div>
                                    
                                    <!-- Key Information -->
                                    <div>
                                        <h4 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                                            <i class="bi bi-key text-purple-600 mr-1"></i>Key Information
                                        </h4>
                                        <ul class="space-y-1 text-xs text-gray-600">
                                            <li class="flex items-start">
                                                <i class="bi bi-envelope-check text-green-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Tenant will receive login credentials via email
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-key text-blue-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Secure password will be auto-generated
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-shield-check text-green-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                ID document upload required for verification
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-house-door text-primary-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Unit assignment done through lease creation
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-people text-yellow-500 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Household companions can be added later
                                            </li>
                                        </ul>
                                    </div>
                                    
                                    <!-- Quick Tips -->
                                    <div>
                                        <h4 class="text-xs font-semibold text-gray-900 mb-1 flex items-center">
                                            <i class="bi bi-lightbulb text-yellow-600 mr-1"></i>Quick Tips
                                        </h4>
                                        <ul class="space-y-1 text-xs text-gray-600">
                                            <li class="flex items-start">
                                                <i class="bi bi-arrow-right text-gray-400 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Use accurate contact information for better communication
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-arrow-right text-gray-400 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Emergency contact should be someone easily reachable
                                            </li>
                                            <li class="flex items-start">
                                                <i class="bi bi-arrow-right text-gray-400 mr-1 mt-0.5 flex-shrink-0 text-xs"></i>
                                                Upload clear, readable ID documents
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Processing Modal -->
<div class="modal fade" id="processingModal" tabindex="-1" aria-labelledby="processingModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="processingModalLabel">
                    <i class="bi bi-gear-fill me-2"></i>Creating Tenant Account
                </h5>
            </div>
            <div class="modal-body">
                <!-- Progress Bar -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold">Progress</span>
                        <span id="progressText" class="badge bg-primary fs-6">0%</span>
                    </div>
                    <div class="progress" style="height: 30px;">
                        <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" 
                             role="progressbar" style="width: 0%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                        </div>
                    </div>
                </div>

                <!-- Processing Steps -->
                <div id="processingSteps" class="row g-3 mb-4">
                    <div class="col-md-3 text-center">
                        <div class="processing-step" data-step="1">
                            <div class="step-icon">
                                <i class="bi bi-person-check fs-2"></i>
                            </div>
                            <div class="step-label mt-2">Validating Data</div>
                            <div class="step-status small text-muted">Waiting...</div>
                        </div>
                    </div>
                    <div class="col-md-3 text-center">
                        <div class="processing-step" data-step="2">
                            <div class="step-icon">
                                <i class="bi bi-database fs-2"></i>
                            </div>
                            <div class="step-label mt-2">Creating Account</div>
                            <div class="step-status small text-muted">Waiting...</div>
                        </div>
                    </div>
                    <div class="col-md-3 text-center">
                        <div class="processing-step" data-step="3">
                            <div class="step-icon">
                                <i class="bi bi-upload fs-2"></i>
                            </div>
                            <div class="step-label mt-2">Uploading Files</div>
                            <div class="step-status small text-muted">Waiting...</div>
                        </div>
                    </div>
                    <div class="col-md-3 text-center">
                        <div class="processing-step" data-step="4">
                            <div class="step-icon">
                                <i class="bi bi-envelope fs-2"></i>
                            </div>
                            <div class="step-label mt-2">Sending Email</div>
                            <div class="step-status small text-muted">Waiting...</div>
                        </div>
                    </div>
                </div>

                <!-- Status Message -->
                <div id="processingStatus" class="text-center">
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle me-2"></i>
                        <span id="statusText">Preparing to create tenant...</span>
                    </div>
                </div>

                <!-- File Upload Info (if applicable) -->
                <div id="fileUploadInfo" class="mt-3" style="display: none;">
                    <div class="alert alert-warning">
                        <i class="bi bi-upload me-2"></i>
                        <span id="fileUploadText">Processing file upload...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <div class="text-muted small">
                    <i class="bi bi-clock me-1"></i>
                    This process typically takes 10-15 seconds
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Processing Modal Styles */
.processing-step {
    transition: all 0.3s ease;
    padding: 15px;
    border-radius: 12px;
    border: 2px solid transparent;
    background-color: #f8f9fa;
}

.processing-step.active {
    background-color: #e3f2fd;
    border-color: #1976d2;
    color: #1976d2;
    transform: scale(1.05);
}

.processing-step.active .step-icon i {
    color: #1976d2 !important;
}

.processing-step.active .step-status {
    color: #1976d2 !important;
    font-weight: 500;
}

.processing-step.completed {
    background-color: #e8f5e8;
    border-color: #2e7d32;
    color: #2e7d32;
}

.processing-step.completed .step-icon i {
    color: #2e7d32 !important;
}

.processing-step.completed .step-status {
    color: #2e7d32 !important;
    font-weight: 500;
}

.processing-step.error {
    background-color: #ffebee;
    border-color: #c62828;
    color: #c62828;
}

.processing-step.error .step-icon i {
    color: #c62828 !important;
}

.processing-step.error .step-status {
    color: #c62828 !important;
    font-weight: 500;
}

.step-icon {
    margin-bottom: 8px;
}

.step-label {
    font-weight: 600;
    font-size: 14px;
}

.step-status {
    font-size: 12px;
    margin-top: 4px;
}

.progress-bar {
    font-weight: bold;
    font-size: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
}

#processingModal .modal-content {
    border: none;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
    border-radius: 15px;
}

#processingModal .modal-header {
    border-radius: 15px 15px 0 0;
    border-bottom: none;
}

#processingModal .modal-body {
    padding: 30px;
}

#processingModal .modal-footer {
    border-top: none;
    padding: 15px 30px;
    background-color: #f8f9fa;
    border-radius: 0 0 15px 15px;
}

/* Animation for processing steps */
@keyframes pulse {
    0% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.7; transform: scale(1.1); }
    100% { opacity: 1; transform: scale(1); }
}

@keyframes bounce {
    0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
    40% { transform: translateY(-10px); }
    60% { transform: translateY(-5px); }
}

.processing-step.active .step-icon i {
    animation: pulse 1.5s infinite;
}

.processing-step.completed .step-icon i {
    animation: bounce 0.6s ease-in-out;
}

/* Progress bar enhancement */
.progress {
    border-radius: 15px;
    overflow: hidden;
    box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
}

.progress-bar {
    border-radius: 15px;
    background: linear-gradient(45deg, #007bff, #0056b3);
}

/* Modal backdrop */
.modal-backdrop {
    background-color: rgba(0, 0, 0, 0.6);
}
</style>

<script>
// Processing Modal Management
class ProcessingModal {
    constructor() {
        this.modal = document.getElementById('processingModal');
        this.progressBar = document.getElementById('progressBar');
        this.progressText = document.getElementById('progressText');
        this.processingSteps = document.querySelectorAll('.processing-step');
        this.statusText = document.getElementById('statusText');
        this.fileUploadInfo = document.getElementById('fileUploadInfo');
        this.fileUploadText = document.getElementById('fileUploadText');
        this.currentStep = 0;
        this.totalSteps = 4;
        this.bootstrapModal = null;
    }

    show() {
        // Initialize Bootstrap modal if not already done
        if (!this.bootstrapModal) {
            this.bootstrapModal = new bootstrap.Modal(this.modal, {
                backdrop: 'static',
                keyboard: false
            });
        }
        
        // Reset all steps
        this.resetSteps();
        
        // Show modal
        this.bootstrapModal.show();
    }

    hide() {
        if (this.bootstrapModal) {
            this.bootstrapModal.hide();
        }
    }

    resetSteps() {
        this.processingSteps.forEach(step => {
            step.classList.remove('active', 'completed', 'error');
            const statusElement = step.querySelector('.step-status');
            if (statusElement) {
                statusElement.textContent = 'Waiting...';
            }
        });
        this.updateProgress(0, 'Preparing to create tenant...');
    }

    updateProgress(percentage, status) {
        this.progressBar.style.width = percentage + '%';
        this.progressBar.setAttribute('aria-valuenow', percentage);
        this.progressText.textContent = Math.round(percentage) + '%';
        this.statusText.textContent = status;
    }

    setStepActive(stepNumber) {
        // Reset all steps
        this.processingSteps.forEach(step => {
            step.classList.remove('active', 'completed', 'error');
        });

        // Set current step as active
        const currentStepElement = document.querySelector(`[data-step="${stepNumber}"]`);
        if (currentStepElement) {
            currentStepElement.classList.add('active');
            const statusElement = currentStepElement.querySelector('.step-status');
            if (statusElement) {
                statusElement.textContent = 'Processing...';
            }
        }

        this.currentStep = stepNumber;
    }

    setStepCompleted(stepNumber) {
        const stepElement = document.querySelector(`[data-step="${stepNumber}"]`);
        if (stepElement) {
            stepElement.classList.remove('active');
            stepElement.classList.add('completed');
            const statusElement = stepElement.querySelector('.step-status');
            if (statusElement) {
                statusElement.textContent = 'Completed';
            }
        }
    }

    setStepError(stepNumber) {
        const stepElement = document.querySelector(`[data-step="${stepNumber}"]`);
        if (stepElement) {
            stepElement.classList.remove('active');
            stepElement.classList.add('error');
            const statusElement = stepElement.querySelector('.step-status');
            if (statusElement) {
                statusElement.textContent = 'Error';
            }
        }
    }

    showFileUpload(fileName, fileSize) {
        this.fileUploadInfo.style.display = 'block';
        this.fileUploadText.textContent = `Processing file: ${fileName} (${fileSize} MB)...`;
    }

    hideFileUpload() {
        this.fileUploadInfo.style.display = 'none';
    }

    simulateProgress() {
        const steps = [
            { step: 1, progress: 25, status: 'Validating tenant information...' },
            { step: 2, progress: 50, status: 'Creating user account and tenant record...' },
            { step: 3, progress: 75, status: 'Processing file uploads...' },
            { step: 4, progress: 100, status: 'Sending welcome email...' }
        ];

        let currentIndex = 0;

        const processStep = () => {
            if (currentIndex < steps.length) {
                const step = steps[currentIndex];
                this.setStepActive(step.step);
                this.updateProgress(step.progress, step.status);

                // Simulate processing time
                setTimeout(() => {
                    this.setStepCompleted(step.step);
                    currentIndex++;
                    processStep();
                }, 1500 + Math.random() * 1000); // Random delay between 1.5-2.5 seconds
            } else {
                // All steps completed
                this.updateProgress(100, 'Tenant created successfully! Redirecting...');
                setTimeout(() => {
                    this.hide();
                }, 2000);
            }
        };

        processStep();
    }
}

// Form validation and enhancements
document.addEventListener('DOMContentLoaded', function() {
    // Email validation
    const emailInput = document.getElementById('email');
    const emailError = document.getElementById('email-error');
    const emailSuccess = document.getElementById('email-success');
    
    if (emailInput) {
        // Real-time email validation
        emailInput.addEventListener('input', function() {
            validateEmailRealTime(this);
        });
        
        emailInput.addEventListener('blur', function() {
            validateEmailRealTime(this);
        });
    }
    
    // Real-time phone validation
    const phoneInput = document.getElementById('phone');
    if (phoneInput) {
        phoneInput.addEventListener('input', function() {
            validatePhoneRealTime(this);
        });
        
        phoneInput.addEventListener('blur', function() {
            validatePhoneRealTime(this);
        });
    }
    
    // Optimize file upload handling
    const fileInput = document.getElementById('id_document');
    const submitButton = document.querySelector('button[type="submit"]');
    const form = document.querySelector('form');
    
    if (fileInput && submitButton && form) {
        // Initialize processing modal
        const processingModal = new ProcessingModal();
        
        // Show loading state during form submission
        form.addEventListener('submit', function(e) {
            // Show processing modal
            processingModal.show();
            
            // Disable submit button
            submitButton.disabled = true;
            submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Processing...';
            
            // Start progress simulation
            processingModal.simulateProgress();
            
            // Show file upload info in modal if file is selected
            if (fileInput.files.length > 0) {
                const file = fileInput.files[0];
                const fileSize = (file.size / 1024 / 1024).toFixed(2); // Size in MB
                processingModal.showFileUpload(file.name, fileSize);
            }
        });
        
        // File input change handler with immediate feedback
        fileInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                // Validate file size immediately
                const maxSize = 10 * 1024 * 1024; // 10MB
                if (file.size > maxSize) {
                    alert('File size exceeds 10MB limit. Please choose a smaller file.');
                    this.value = '';
                    return;
                }
                
                // Validate file type immediately
                const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'application/pdf'];
                if (!allowedTypes.includes(file.type)) {
                    alert('Invalid file type. Please select an image (JPG, PNG, GIF) or PDF file.');
                    this.value = '';
                    return;
                }
                
                // Show file info
                const fileSize = (file.size / 1024 / 1024).toFixed(2);
                const fileInfo = document.createElement('small');
                fileInfo.className = 'text-success mt-1 d-block';
                fileInfo.innerHTML = `<i class="bi bi-check-circle me-1"></i>File ready: ${file.name} (${fileSize} MB)`;
                
                // Remove existing file info
                const existingInfo = this.parentNode.querySelector('.text-success');
                if (existingInfo) {
                    existingInfo.remove();
                }
                
                this.parentNode.appendChild(fileInfo);
            }
        });
    }
});

// Email validation function
    function validatePhoneRealTime(input) {
        const phoneValue = input.value.trim();
        const cleanPhone = phoneValue.replace(/[^0-9]/g, '');
        
        // Remove existing feedback
        const existingFeedback = input.parentNode.querySelector('.invalid-feedback');
        if (existingFeedback) {
            existingFeedback.remove();
        }
        
        // Clear previous validation classes
        input.classList.remove('is-valid', 'is-invalid');
        
        if (phoneValue.length === 0) {
            return; // Don't validate empty input
        }
        
        let isValid = true;
        let errorMessage = '';
        
        // Check length - must be exactly 11 digits
        if (cleanPhone.length !== 11) {
            isValid = false;
            errorMessage = 'Phone number must be exactly 11 digits.';
        }
        // Check for invalid patterns
        else if (/^0+$/.test(cleanPhone)) {
            isValid = false;
            errorMessage = 'Phone number cannot be all zeros.';
        }
        else if (/^1+$/.test(cleanPhone)) {
            isValid = false;
            errorMessage = 'Phone number cannot be all ones.';
        }
        else if (/^(\d)\1+$/.test(cleanPhone)) {
            isValid = false;
            errorMessage = 'Phone number cannot have all same digits.';
        }
        else if (/^12345678901$/.test(cleanPhone) || /^10987654321$/.test(cleanPhone)) {
            isValid = false;
            errorMessage = 'Phone number cannot be sequential.';
        }
        else if (!/^[0-9\s\-\(\)]{11}$/.test(phoneValue)) {
            isValid = false;
            errorMessage = 'Please enter a valid 11-digit phone number.';
        }
        
        if (isValid) {
            input.classList.add('is-valid');
        } else {
            input.classList.add('is-invalid');
            const feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.textContent = errorMessage;
            input.parentNode.appendChild(feedback);
        }
    }

    function validateEmailRealTime(input) {
    const email = input.value.trim();
    const emailError = document.getElementById('email-error');
    const emailSuccess = document.getElementById('email-success');
    
    // Clear previous states
    input.classList.remove('is-valid', 'is-invalid');
    emailError.style.display = 'none';
    emailSuccess.style.display = 'none';
    
    if (email === '') {
        // Empty email - no validation message
        return false;
    }
    
    // Comprehensive email validation regex
    const emailRegex = /^[a-zA-Z0-9.!#$%&'*+/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/;
    
    if (!emailRegex.test(email)) {
        // Invalid email format
        input.classList.add('is-invalid');
        emailError.style.display = 'block';
        emailError.textContent = 'Please enter a valid email address (e.g., user@example.com)';
        return false;
    }
    
    // Check for common email issues
    if (email.includes('..')) {
        input.classList.add('is-invalid');
        emailError.style.display = 'block';
        emailError.textContent = 'Email cannot contain consecutive dots';
        return false;
    }
    
    if (email.startsWith('.') || email.endsWith('.')) {
        input.classList.add('is-invalid');
        emailError.style.display = 'block';
        emailError.textContent = 'Email cannot start or end with a dot';
        return false;
    }
    
    if (email.includes('@.') || email.includes('.@')) {
        input.classList.add('is-invalid');
        emailError.style.display = 'block';
        emailError.textContent = 'Email cannot contain dots immediately before or after @';
        return false;
    }
    
    // Check for suspicious patterns
    if (email.includes('+') && !email.includes('@gmail.com') && !email.includes('@outlook.com')) {
        // Warn about plus signs in non-Gmail/Outlook emails
        input.classList.add('is-invalid');
        emailError.style.display = 'block';
        emailError.textContent = 'Plus signs (+) in email addresses may cause issues with some email providers';
        return false;
    }
    
    // Valid email
    input.classList.add('is-valid');
    emailSuccess.style.display = 'block';
    emailSuccess.textContent = 'Email format looks good!';
    
    // Check if email might already exist (optional - could be expensive)
    checkEmailAvailability(email);
    
    return true;
}

// Check email availability (optional feature)
function checkEmailAvailability(email) {
    // This could make an AJAX call to check if email exists
    // For now, we'll just show a note about uniqueness
    const emailSuccess = document.getElementById('email-success');
    if (emailSuccess && emailSuccess.style.display === 'block') {
        emailSuccess.innerHTML = 'Email format looks good! <small class="text-muted">(Uniqueness will be checked on submit)</small>';
    }
}

// Enhanced form submission validation
document.querySelector('form').addEventListener('submit', function(e) {
    // Initialize processing modal for validation
    const processingModal = new ProcessingModal();
    const emailInput = document.getElementById('email');
    const nameInput = document.getElementById('name');
    const phoneInput = document.getElementById('phone');
    
    let isValid = true;
    
    // Validate email (skip if disabled due to active lease)
    if (!emailInput.disabled && !validateEmailRealTime(emailInput)) {
        isValid = false;
    }
    
    // Validate name
    if (nameInput.value.trim().length < 2) {
        nameInput.classList.add('is-invalid');
        isValid = false;
    } else {
        nameInput.classList.remove('is-invalid');
        nameInput.classList.add('is-valid');
    }
    
    // Validate phone
    const phoneValue = phoneInput.value.trim();
    const cleanPhone = phoneValue.replace(/[^0-9]/g, '');
    
    let phoneValid = true;
    let phoneErrorMessage = '';
    
    // Check length - must be exactly 11 digits
    if (cleanPhone.length !== 11) {
        phoneValid = false;
        phoneErrorMessage = 'Phone number must be exactly 11 digits.';
    }
    // Check for invalid patterns
    else if (/^0+$/.test(cleanPhone)) {
        phoneValid = false;
        phoneErrorMessage = 'Phone number cannot be all zeros.';
    }
    else if (/^1+$/.test(cleanPhone)) {
        phoneValid = false;
        phoneErrorMessage = 'Phone number cannot be all ones.';
    }
    else if (/^(\d)\1+$/.test(cleanPhone)) {
        phoneValid = false;
        phoneErrorMessage = 'Phone number cannot have all same digits.';
    }
    else if (/^12345678901$/.test(cleanPhone) || /^10987654321$/.test(cleanPhone)) {
        phoneValid = false;
        phoneErrorMessage = 'Phone number cannot be sequential.';
    }
    else if (!/^[0-9\s\-\(\)]{11}$/.test(phoneValue)) {
        phoneValid = false;
        phoneErrorMessage = 'Please enter a valid 11-digit phone number.';
    }
    
    if (!phoneValid) {
        phoneInput.classList.add('is-invalid');
        isValid = false;
        
        // Show specific error message
        const phoneFeedback = document.createElement('div');
        phoneFeedback.className = 'invalid-feedback';
        phoneFeedback.textContent = phoneErrorMessage;
        phoneInput.parentNode.appendChild(phoneFeedback);
    } else {
        phoneInput.classList.remove('is-invalid');
        phoneInput.classList.add('is-valid');
        
        // Remove existing feedback
        const existingFeedback = phoneInput.parentNode.querySelector('.invalid-feedback');
        if (existingFeedback) {
            existingFeedback.remove();
        }
    }
    
    // Validate ID document (only for new tenants)
    const idDocumentInput = document.getElementById('id_document');
    const isEdit = window.location.search.includes('edit=');
    const hasExistingFile = document.querySelector('small.text-muted a[href]'); // Check if "View file" link exists
    
    if (!isEdit && (!idDocumentInput.files || idDocumentInput.files.length === 0)) {
        idDocumentInput.classList.add('is-invalid');
        isValid = false;
        
        // Show error message for ID document
        const idDocumentFeedback = document.createElement('div');
        idDocumentFeedback.className = 'invalid-feedback';
        idDocumentFeedback.textContent = 'ID document is required.';
        idDocumentInput.parentNode.appendChild(idDocumentFeedback);
    } else if (idDocumentInput) {
        idDocumentInput.classList.remove('is-invalid');
        idDocumentInput.classList.add('is-valid');
        
        // Remove existing feedback
        const existingFeedback = idDocumentInput.parentNode.querySelector('.invalid-feedback');
        if (existingFeedback) {
            existingFeedback.remove();
        }
    }
    
    if (!isValid) {
        e.preventDefault();
        
        // Hide processing modal if validation fails
        processingModal.hide();
        
        // Re-enable submit button
        const submitBtn = document.getElementById('submitBtn');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="bi bi-check-circle me-1"></i><?php echo $isEdit ? "Update" : "Create"; ?> Tenant';
        }
        
        // Show error message
        const errorAlert = document.createElement('div');
        errorAlert.className = 'alert alert-danger mt-3';
        errorAlert.innerHTML = '<i class="bi bi-exclamation-triangle me-2"></i>Please fix the validation errors above before submitting.';
        
        // Remove existing error alert
        const existingAlert = document.querySelector('.alert-danger');
        if (existingAlert) {
            existingAlert.remove();
        }
        
        // Add new error alert
        document.querySelector('form').appendChild(errorAlert);
        
        // Scroll to first error
        const firstError = document.querySelector('.is-invalid');
        if (firstError) {
            firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
            firstError.focus();
        }
    }
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
