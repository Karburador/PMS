<?php
/**
 * eLease - Staff Management
 * Admin-only page to manage staff users (create, edit, reset password, delete)
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Auth: only Admin can manage Staff
requireAuth();
if (!isAdmin()) {
    setFlashMessage('error', 'Access denied.');
    header('Location: ' . SITE_URL . 'admin_dashboard.php');
    exit;
}

$pageTitle = 'Staff Management';

$errors = [];
$success = null;

try {
    $db = Database::getInstance();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        // Basic CSRF if helpers available
        if (function_exists('validateCsrfToken')) {
            $tokenField = defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : 'csrf_token';
            if (!validateCsrfToken($_POST[$tokenField] ?? '')) {
                setFlashMessage('error', 'Invalid CSRF token.');
                header('Location: staffs.php');
                exit;
            }
        }

        switch ($action) {
            case 'create':
                $name = trim($_POST['name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                
                // Generate secure password automatically
                $password = generateSecurePassword(12);

                if ($name === '') $errors[] = 'Name is required.';
                if ($email === '' || !validateEmail($email)) $errors[] = 'Valid email is required.';
                // Password is auto-generated, so no validation needed

                if (empty($errors)) {
                    // Unique email
                    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    if ($stmt->fetch()) {
                        $errors[] = 'A user with this email already exists.';
                    } else {
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        $stmt = $db->prepare("INSERT INTO users (role, name, email, phone, password_hash, created_at, updated_at) VALUES ('staff', ?, ?, ?, ?, NOW(), NOW())");
                        $stmt->execute([$name, $email, $phone, $hash]);

                        $newId = $db->getConnection()->lastInsertId();
                        
                        // Send welcome email with login credentials
                        try {
                            $subject = 'Welcome to PMS(lease) - Your Staff Portal is Ready!';
                            $html = '
                                <!DOCTYPE html>
                                <html lang="en">
                                <head>
                                    <meta charset="UTF-8">
                                    <meta name="viewport" content="width=device-width, initial-scale=1.0">
                                    <title>Welcome to PMS(lease) Staff Portal</title>
                                </head>
                                <body style="margin:0;padding:0;background-color:#f8f9fa;font-family:\'Segoe UI\',Tahoma,Geneva,Verdana,sans-serif;">
                                    <div style="max-width:600px;margin:0 auto;background-color:#ffffff;box-shadow:0 4px 6px rgba(0,0,0,0.1);">
                                        <!-- Header -->
                                        <div style="background:linear-gradient(135deg,#6f42c1 0%,#e83e8c 100%);color:white;padding:40px 30px;text-align:center;">
                                            <div style="background:white;width:80px;height:80px;border-radius:50%;margin:0 auto 20px;display:flex;align-items:center;justify-content:center;">
                                                <span style="font-size:32px;color:#6f42c1;">👥</span>
                                            </div>
                                            <h1 style="margin:0;font-size:28px;font-weight:600;">Welcome to PMS(lease)</h1>
                                            <p style="margin:10px 0 0 0;font-size:16px;opacity:0.9;">Staff Portal Access</p>
                                        </div>
                                        
                                        <!-- Main Content -->
                                        <div style="padding:40px 30px;">
                                            <h2 style="color:#333;font-size:24px;margin:0 0 20px 0;font-weight:500;">Hello ' . htmlspecialchars($name) . '!</h2>
                                            
                                            <p style="color:#666;font-size:16px;line-height:1.6;margin:0 0 25px 0;">
                                                Welcome to the PMS(lease) staff team! Your staff account has been successfully created and you can now access the staff portal with administrative privileges.
                                            </p>
                                            
                                            <!-- Login Credentials Card -->
                                            <div style="background:linear-gradient(135deg,#f8f9fa 0%,#e9ecef 100%);border:2px solid #dee2e6;border-radius:12px;padding:25px;margin:25px 0;position:relative;">
                                                <div style="position:absolute;top:-12px;left:25px;background:#6f42c1;color:white;padding:6px 15px;border-radius:20px;font-size:14px;font-weight:600;">
                                                    🔐 Staff Login Credentials
                                                </div>
                                                <div style="margin-top:10px;">
                                                    <div style="display:flex;align-items:center;margin:15px 0;">
                                                        <span style="background:#6f42c1;color:white;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:15px;font-size:14px;">📧</span>
                                                        <div>
                                                            <div style="color:#666;font-size:14px;margin-bottom:2px;">Email Address</div>
                                                            <div style="color:#333;font-size:16px;font-weight:600;">' . htmlspecialchars($email) . '</div>
                                                        </div>
                                                    </div>
                                                    <div style="display:flex;align-items:center;margin:15px 0;">
                                                        <span style="background:#6f42c1;color:white;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:15px;font-size:14px;">🔑</span>
                                                        <div>
                                                            <div style="color:#666;font-size:14px;margin-bottom:2px;">Temporary Password</div>
                                                            <div style="color:#333;font-size:16px;font-weight:600;font-family:monospace;background:#fff;padding:8px 12px;border-radius:6px;border:1px solid #dee2e6;">' . htmlspecialchars($password) . '</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- CTA Button -->
                                            <div style="text-align:center;margin:35px 0;">
                                                <a href="' . appUrl('login.php') . '" style="background:linear-gradient(135deg,#6f42c1 0%,#e83e8c 100%);color:white;padding:15px 35px;text-decoration:none;border-radius:8px;display:inline-block;font-weight:600;font-size:16px;box-shadow:0 4px 15px rgba(111,66,193,0.3);transition:all 0.3s ease;">
                                                    🚀 Access Staff Portal
                                                </a>
                                            </div>
                                            
                                            <!-- Security Notice -->
                                            <div style="background:#fff3cd;border:1px solid #ffeaa7;border-radius:8px;padding:20px;margin:25px 0;">
                                                <div style="display:flex;align-items:flex-start;">
                                                    <span style="color:#856404;font-size:20px;margin-right:12px;">⚠️</span>
                                                    <div>
                                                        <h4 style="color:#856404;margin:0 0 8px 0;font-size:16px;">Security Reminder</h4>
                                                        <p style="color:#856404;margin:0;font-size:14px;line-height:1.5;">
                                                            For your security, please change your password after your first login. Use a strong password with a combination of letters, numbers, and symbols.
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Staff Features Preview -->
                                            <div style="margin:30px 0;">
                                                <h3 style="color:#333;font-size:20px;margin:0 0 20px 0;">Staff Portal Features:</h3>
                                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;">
                                                    <div style="display:flex;align-items:center;padding:12px;background:#f8f9fa;border-radius:8px;">
                                                        <span style="color:#6f42c1;margin-right:10px;font-size:18px;">🏢</span>
                                                        <span style="color:#333;font-size:14px;">Manage Properties</span>
                                                    </div>
                                                    <div style="display:flex;align-items:center;padding:12px;background:#f8f9fa;border-radius:8px;">
                                                        <span style="color:#6f42c1;margin-right:10px;font-size:18px;">🏠</span>
                                                        <span style="color:#333;font-size:14px;">Manage Units</span>
                                                    </div>
                                                    <div style="display:flex;align-items:center;padding:12px;background:#f8f9fa;border-radius:8px;">
                                                        <span style="color:#6f42c1;margin-right:10px;font-size:18px;">👥</span>
                                                        <span style="color:#333;font-size:14px;">Manage Tenants</span>
                                                    </div>
                                                    <div style="display:flex;align-items:center;padding:12px;background:#f8f9fa;border-radius:8px;">
                                                        <span style="color:#6f42c1;margin-right:10px;font-size:18px;">📊</span>
                                                        <span style="color:#333;font-size:14px;">View Reports</span>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div style="border-top:1px solid #e9ecef;padding-top:25px;margin-top:30px;">
                                                <p style="color:#666;font-size:16px;margin:0 0 10px 0;">
                                                    Best regards,<br>
                                                    <strong style="color:#333;">' . htmlspecialchars(MAIL_FROM_NAME) . '</strong><br>
                                                    <span style="color:#6f42c1;">Administration Team - PMS(lease)</span>
                                                </p>
                                            </div>
                                        </div>
                                        
                                        <!-- Footer -->
                                        <div style="background:#f8f9fa;padding:25px 30px;text-align:center;border-top:1px solid #e9ecef;">
                                            <p style="color:#6c757d;font-size:14px;margin:0 0 8px 0;">
                                                © ' . date('Y') . ' PMS(lease). All rights reserved.
                                            </p>
                                            <p style="color:#6c757d;font-size:12px;margin:0;">
                                                This is an automated message from our property management system.
                                            </p>
                                        </div>
                                    </div>
                                </body>
                                </html>';
                            $text = "👥 WELCOME TO PMS(LEASE) - YOUR STAFF PORTAL IS READY!\n" .
                                    "====================================================\n\n" .
                                    "Hello " . $name . "!\n\n" .
                                    "Welcome to the PMS(lease) staff team! Your staff account has been successfully created and you can now access the staff portal with administrative privileges.\n\n" .
                                    "🔐 STAFF LOGIN CREDENTIALS:\n" .
                                    "Email Address: " . $email . "\n" .
                                    "Temporary Password: " . $password . "\n\n" .
                                    "🚀 ACCESS STAFF PORTAL:\n" .
                                    appUrl('login.php') . "\n\n" .
                                    "⚠️ SECURITY REMINDER:\n" .
                                    "For your security, please change your password after your first login. Use a strong password with a combination of letters, numbers, and symbols.\n\n" .
                                    "📊 STAFF PORTAL FEATURES:\n" .
                                    "• Manage Properties\n" .
                                    "• Manage Units\n" .
                                    "• Manage Tenants\n" .
                                    "• View Reports\n\n" .
                                    "Best regards,\n" . MAIL_FROM_NAME . "\nAdministration Team - PMS(lease)\n\n" .
                                    "© " . date('Y') . " PMS(lease). All rights reserved.\n" .
                                    "This is an automated message from our property management system.";
                            
                            if (sendEmail($email, $subject, $html, $text)) {
                                setFlashMessage('success', 'Staff user created successfully. Login credentials have been sent to ' . htmlspecialchars($email) . '.');
                            } else {
                                setFlashMessage('success', 'Staff user created successfully, but there was an issue sending the email. Please provide the login credentials manually: ' . htmlspecialchars($password));
                            }
                        } catch (Exception $e) {
                            error_log('Failed to send staff welcome email: ' . $e->getMessage());
                            setFlashMessage('success', 'Staff user created successfully, but there was an issue sending the email. Please provide the login credentials manually: ' . htmlspecialchars($password));
                        }
                        
                        logAction($_SESSION['user_id'] ?? null, 'create', 'staff', $newId, "Created staff user {$email}");
                        header('Location: staffs.php');
                        exit;
                    }
                }
                break;

            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');

                if ($id <= 0) $errors[] = 'Invalid staff ID.';
                if ($name === '') $errors[] = 'Name is required.';
                if ($email === '' || !validateEmail($email)) $errors[] = 'Valid email is required.';

                if (empty($errors)) {
                    // Ensure user exists and is staff
                    $u = $db->fetch("SELECT id FROM users WHERE id = ? AND role = 'staff'", [$id]);
                    if (!$u) {
                        $errors[] = 'Staff not found.';
                    } else {
                        // Check email uniqueness (excluding this ID)
                        $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                        $stmt->execute([$email, $id]);
                        if ($stmt->fetch()) {
                            $errors[] = 'Another user already uses this email.';
                        } else {
                            $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ?, updated_at = NOW() WHERE id = ? AND role = 'staff'");
                            $stmt->execute([$name, $email, $phone, $id]);
                            logAction($_SESSION['user_id'] ?? null, 'update', 'staff', $id, "Updated staff {$email}");
                            setFlashMessage('success', 'Staff details updated.');
                            header('Location: staffs.php');
                            exit;
                        }
                    }
                }
                break;

            case 'reset_password':
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) $errors[] = 'Invalid staff ID.';
                if (empty($errors)) {
                    // Ensure staff exists
                    $u = $db->fetch("SELECT id, email FROM users WHERE id = ? AND role = 'staff'", [$id]);
                    if (!$u) {
                        $errors[] = 'Staff not found.';
                    } else {
                        $temp = randomString(12);
                        $hash = password_hash($temp, PASSWORD_BCRYPT);
                        $stmt = $db->prepare("UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ? AND role = 'staff'");
                        $stmt->execute([$hash, $id]);
                        logAction($_SESSION['user_id'] ?? null, 'update', 'staff', $id, "Reset staff password");
                        setFlashMessage('success', "Temporary password generated: {$temp}");
                        header('Location: staffs.php');
                        exit;
                    }
                }
                break;

            case 'delete':
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) $errors[] = 'Invalid staff ID.';
                if ($id === (int)($_SESSION['user_id'] ?? 0)) $errors[] = 'You cannot delete your own account.';
                if (empty($errors)) {
                    $u = $db->fetch("SELECT id, email FROM users WHERE id = ? AND role = 'staff'", [$id]);
                    if (!$u) {
                        $errors[] = 'Staff not found.';
                    } else {
                        $stmt = $db->prepare("DELETE FROM users WHERE id = ? AND role = 'staff'");
                        $stmt->execute([$id]);
                        logAction($_SESSION['user_id'] ?? null, 'delete', 'staff', $id, "Deleted staff account");
                        setFlashMessage('success', 'Staff user deleted.');
                        header('Location: staffs.php');
                        exit;
                    }
                }
                break;
        }
    }

    // List staff
    $staffUsers = $db->fetchAll("SELECT id, name, email, phone, created_at, updated_at FROM users WHERE role = 'staff' ORDER BY created_at DESC");

} catch (Exception $e) {
    $errors[] = 'Failed to load staff data: ' . $e->getMessage();
    $staffUsers = [];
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
                        <i class="bi bi-people-gear mr-2 text-primary-600"></i>
                        Staff Management
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Create and manage staff accounts</p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <button class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" data-bs-toggle="modal" data-bs-target="#createStaffModal">
                        <i class="bi bi-plus-circle mr-1"></i>New Staff
                    </button>
                </div>
            </div>
        </div>

        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php
            if (!empty($errors)) {
                echo '<div class="bg-red-50 border border-red-200 rounded-lg p-3 mb-3"><div class="flex"><div class="flex-shrink-0"><i class="bi bi-exclamation-triangle text-red-400 text-sm"></i></div><div class="ml-2"><h3 class="text-xs font-medium text-red-800">Please correct the following errors:</h3><div class="mt-1 text-xs text-red-700"><ul class="list-disc pl-4 space-y-1">';
                foreach ($errors as $er) {
                    echo '<li>' . htmlspecialchars($er) . '</li>';
                }
                echo '</ul></div></div></div></div>';
            }
            displayFlashMessage();
            ?>
        </div>
        
        <!-- System Information -->
        <div class="px-4 mb-4">
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="bi bi-info-circle text-blue-400 text-sm"></i>
                    </div>
                    <div class="ml-2">
                        <h3 class="text-xs font-medium text-blue-800">Staff Account Information</h3>
                        <div class="mt-1 text-xs text-blue-700">
                            <p>When creating new staff members, secure passwords are automatically generated and sent via email. No manual password entry required.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Staff List -->
        <div class="px-6 mb-8">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-8 py-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-xl font-semibold text-gray-900">
                                <i class="bi bi-people text-primary-600 mr-3"></i>Staff List
                            </h3>
                        </div>
                        <?php if (!empty($staffUsers)): ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800"><?php echo count($staffUsers); ?> staff members</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="p-0">
                    <?php if (empty($staffUsers)): ?>
                        <div class="text-center py-12">
                            <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                <i class="bi bi-people text-2xl text-gray-400"></i>
                            </div>
                            <h5 class="text-lg font-medium text-gray-900 mb-2">No Staff Members</h5>
                            <p class="text-gray-500 mb-6">Get started by creating your first staff member.</p>
                            <button class="inline-flex items-center justify-center px-4 py-2 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" data-bs-toggle="modal" data-bs-target="#createStaffModal">
                                <i class="bi bi-plus-circle mr-2"></i>Add First Staff Member
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Phone</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Updated</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($staffUsers as $u): ?>
                                        <tr class="hover:bg-gray-50 transition-colors duration-200">
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="flex items-center">
                                                    <div class="w-8 h-8 bg-primary-100 rounded-full flex items-center justify-center mr-3">
                                                        <i class="bi bi-person text-primary-600 text-sm"></i>
                                                    </div>
                                                    <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($u['name']); ?></div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-900"><?php echo htmlspecialchars($u['email']); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-900"><?php echo htmlspecialchars($u['phone']); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-500"><?php echo formatDateTime($u['created_at']); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-500"><?php echo formatDateTime($u['updated_at']); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                                <div class="flex items-center justify-end space-x-2">
                                                    <!-- Edit -->
                                                    <button class="inline-flex items-center px-2 py-1 text-xs font-medium text-blue-700 bg-blue-100 border border-blue-300 rounded-md hover:bg-blue-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 transition-colors"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editStaffModal"
                                                        data-id="<?php echo (int)$u['id']; ?>"
                                                        data-name="<?php echo htmlspecialchars($u['name'], ENT_QUOTES); ?>"
                                                        data-email="<?php echo htmlspecialchars($u['email'], ENT_QUOTES); ?>"
                                                        data-phone="<?php echo htmlspecialchars($u['phone'], ENT_QUOTES); ?>"
                                                        title="Edit Staff">
                                                        <i class="bi bi-pencil mr-1"></i>Edit
                                                    </button>
                                                    <!-- Reset Password -->
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="action" value="reset_password">
                                                        <?php echo getCsrfTokenField(); ?>
                                                        <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                                        <button type="submit" class="inline-flex items-center px-2 py-1 text-xs font-medium text-yellow-700 bg-yellow-100 border border-yellow-300 rounded-md hover:bg-yellow-200 focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:ring-offset-1 transition-colors" onclick="return confirm('Generate a temporary password for this staff?');" title="Reset Password">
                                                            <i class="bi bi-key mr-1"></i>Reset
                                                        </button>
                                                    </form>
                                                    <!-- Delete -->
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="action" value="delete">
                                                        <?php echo getCsrfTokenField(); ?>
                                                        <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                                        <button type="submit" class="inline-flex items-center px-2 py-1 text-xs font-medium text-red-700 bg-red-100 border border-red-300 rounded-md hover:bg-red-200 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-1 transition-colors" onclick="return confirm('Delete this staff account? This cannot be undone.');" title="Delete Staff">
                                                            <i class="bi bi-trash mr-1"></i>Delete
                                                        </button>
                                                    </form>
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
    </main>
</div>

<!-- Create Staff Modal -->
<div class="modal fade" id="createStaffModal" tabindex="-1" aria-labelledby="createStaffModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content rounded-xl overflow-hidden" method="POST">
            <input type="hidden" name="action" value="create">
            <?php echo getCsrfTokenField(); ?>
            <div class="modal-header bg-gradient-to-r from-primary-600 to-primary-800 text-white border-0">
                <h5 class="modal-title text-xl font-semibold" id="createStaffModalLabel">
                    <i class="bi bi-person-plus mr-3"></i>Create New Staff Member
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-8">
                <div class="space-y-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-person mr-2 text-gray-500"></i>Full Name *
                        </label>
                        <input type="text" name="name" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" required maxlength="255" placeholder="Enter staff member's full name">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-envelope mr-2 text-gray-500"></i>Email Address *
                        </label>
                        <input type="email" name="email" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" required maxlength="255" placeholder="Enter staff member's email address">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-telephone mr-2 text-gray-500"></i>Phone Number
                        </label>
                        <input type="text" name="phone" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" maxlength="50" placeholder="Enter staff member's phone number">
                    </div>
                    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="bi bi-info-circle text-blue-400 text-lg"></i>
                            </div>
                            <div class="ml-3">
                                <h3 class="text-sm font-medium text-blue-800">Password Information</h3>
                                <div class="mt-2 text-sm text-blue-700">
                                    <p>A secure password will be automatically generated and sent to the staff member via email. They can change it after their first login.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer px-8 py-4 bg-gray-50 border-t border-gray-200">
                <div class="flex items-center justify-end space-x-3">
                    <button class="px-6 py-3 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" type="button" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button class="px-6 py-3 border border-transparent rounded-lg text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" type="submit">
                        <i class="bi bi-check-circle mr-2"></i>Create Staff Member
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Staff Modal -->
<div class="modal fade" id="editStaffModal" tabindex="-1" aria-labelledby="editStaffModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content rounded-xl overflow-hidden" method="POST">
            <input type="hidden" name="action" value="update">
            <?php echo getCsrfTokenField(); ?>
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-800 text-white border-0">
                <h5 class="modal-title text-xl font-semibold" id="editStaffModalLabel">
                    <i class="bi bi-pencil mr-3"></i>Edit Staff Member
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-8">
                <div class="space-y-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-person mr-2 text-gray-500"></i>Full Name *
                        </label>
                        <input type="text" name="name" id="edit_name" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" required maxlength="255" placeholder="Enter staff member's full name">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-envelope mr-2 text-gray-500"></i>Email Address *
                        </label>
                        <input type="email" name="email" id="edit_email" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" required maxlength="255" placeholder="Enter staff member's email address">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="bi bi-telephone mr-2 text-gray-500"></i>Phone Number
                        </label>
                        <input type="text" name="phone" id="edit_phone" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" maxlength="50" placeholder="Enter staff member's phone number">
                    </div>
                    <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="bi bi-key text-yellow-400 text-lg"></i>
                            </div>
                            <div class="ml-3">
                                <h3 class="text-sm font-medium text-yellow-800">Password Management</h3>
                                <div class="mt-2 text-sm text-yellow-700">
                                    <p>To change the password, use the yellow "Reset" button in the staff list to generate a temporary password.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer px-8 py-4 bg-gray-50 border-t border-gray-200">
                <div class="flex items-center justify-end space-x-3">
                    <button class="px-6 py-3 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" type="button" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button class="px-6 py-3 border border-transparent rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" type="submit">
                        <i class="bi bi-check-circle mr-2"></i>Save Changes
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
// Populate edit staff modal
document.getElementById('editStaffModal')?.addEventListener('show.bs.modal', function (event) {
    const btn = event.relatedTarget;
    if (!btn) return;
    const id = btn.getAttribute('data-id');
    const name = btn.getAttribute('data-name');
    const email = btn.getAttribute('data-email');
    const phone = btn.getAttribute('data-phone');

    document.getElementById('edit_id').value = id;
    document.getElementById('edit_name').value = name || '';
    document.getElementById('edit_email').value = email || '';
    document.getElementById('edit_phone').value = phone || '';
});
</script>

<style>
.card { border: none; box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,.15)!important; }
.card-header { color: white!important; background: linear-gradient(135deg,#4e73df 0%,#2e59d9 100%)!important; }
.card-header h6 { color: white!important; }
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>