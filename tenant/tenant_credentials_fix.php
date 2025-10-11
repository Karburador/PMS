<?php
/**
 * Tenant Credentials Fix - Debug and Fix Login Issues
 * This script helps diagnose and fix tenant login credential problems
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenant Credentials Fix';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        $db = Database::getInstance();
        
        switch ($action) {
            case 'test_email':
                $testEmail = $_POST['test_email'] ?? '';
                if (!empty($testEmail) && validateEmail($testEmail)) {
                    $subject = 'PMS Email Test - ' . date('Y-m-d H:i:s');
                    $html = '
                        <h2>Email Test Successful!</h2>
                        <p>This is a test email from the PMS system.</p>
                        <p><strong>Sent at:</strong> ' . date('Y-m-d H:i:s') . '</p>
                        <p><strong>Email Provider:</strong> ' . MAIL_PROVIDER . '</p>
                        <p>If you received this email, the email system is working correctly.</p>
                    ';
                    $text = "Email Test Successful!\n\nThis is a test email from the PMS system.\nSent at: " . date('Y-m-d H:i:s') . "\nEmail Provider: " . MAIL_PROVIDER;
                    
                    // Email sending disabled - only tenant creation emails are allowed
                    setFlashMessage('info', 'Email sending is disabled except for tenant creation. Test email would have been sent to ' . htmlspecialchars($testEmail));
                } else {
                    setFlashMessage('error', 'Please provide a valid email address.');
                }
                break;
                
            case 'reset_tenant_password':
                $tenantId = intval($_POST['tenant_id'] ?? 0);
                if ($tenantId > 0) {
                    // Get tenant info
                    $tenant = $db->fetch("
                        SELECT t.*, u.name, u.email, u.id as user_id
                        FROM tenants t
                        JOIN users u ON t.user_id = u.id
                        WHERE t.id = ?
                    ", [$tenantId]);
                    
                    if ($tenant) {
                        // Generate new password
                        $newPassword = generateSecurePassword(12);
                        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                        
                        // Update password
                        $db->query("UPDATE users SET password_hash = ? WHERE id = ?", [$hashedPassword, $tenant['user_id']]);
                        
                        // Send new credentials email
                        $subject = 'New Login Credentials - ' . SITE_NAME;
                        $html = createCredentialsEmailHTML($tenant['name'], $tenant['email'], $newPassword);
                        $text = createCredentialsEmailText($tenant['name'], $tenant['email'], $newPassword);
                        
                        // Email sending disabled - only tenant creation emails are allowed
                        setFlashMessage('warning', 'New password generated but email sending is disabled except for tenant creation. Manual credentials: Email: ' . htmlspecialchars($tenant['email']) . ', Password: ' . htmlspecialchars($newPassword));
                    } else {
                        setFlashMessage('error', 'Tenant not found.');
                    }
                } else {
                    setFlashMessage('error', 'Invalid tenant ID.');
                }
                break;
                
            case 'send_credentials':
                $tenantId = intval($_POST['tenant_id'] ?? 0);
                if ($tenantId > 0) {
                    // Get tenant info
                    $tenant = $db->fetch("
                        SELECT t.*, u.name, u.email, u.id as user_id
                        FROM tenants t
                        JOIN users u ON t.user_id = u.id
                        WHERE t.id = ?
                    ", [$tenantId]);
                    
                    if ($tenant) {
                        // Generate temporary password for manual sending
                        $tempPassword = generateSecurePassword(12);
                        
                        $subject = 'Login Credentials - ' . SITE_NAME;
                        $html = createCredentialsEmailHTML($tenant['name'], $tenant['email'], $tempPassword);
                        $text = createCredentialsEmailText($tenant['name'], $tenant['email'], $tempPassword);
                        
                        // Email sending disabled - only tenant creation emails are allowed
                        setFlashMessage('info', 'Email sending is disabled except for tenant creation. Would have sent credentials with temporary password: ' . htmlspecialchars($tempPassword));
                    } else {
                        setFlashMessage('error', 'Tenant not found.');
                    }
                } else {
                    setFlashMessage('error', 'Invalid tenant ID.');
                }
                break;
        }
    } catch (Exception $e) {
        setFlashMessage('error', 'Error: ' . $e->getMessage());
    }
}

// Get all tenants for testing
try {
    $db = Database::getInstance();
    $tenants = $db->fetchAll("
        SELECT t.*, u.name, u.email, u.role, u.created_at as user_created,
               CASE WHEN EXISTS (
                   SELECT 1 FROM leases l 
                   WHERE l.tenant_id = t.id AND l.status = 'active'
               ) THEN 1 ELSE 0 END as has_active_lease
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        ORDER BY u.created_at DESC
        LIMIT 20
    ");
} catch (Exception $e) {
    $tenants = [];
    $error = 'Failed to load tenants: ' . $e->getMessage();
}

// Helper functions
function createCredentialsEmailHTML($name, $email, $password) {
    return '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Login Credentials - ' . SITE_NAME . '</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #1e40af, #3b82f6); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: white; padding: 30px; border: 1px solid #e5e7eb; }
                .credentials { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; margin: 20px 0; }
                .credential-item { margin: 10px 0; }
                .credential-label { font-weight: bold; color: #374151; }
                .credential-value { font-family: monospace; background: #fff; padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 4px; display: inline-block; margin-left: 10px; }
                .button { display: inline-block; background: #3b82f6; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin: 20px 0; }
                .footer { background: #f8fafc; padding: 20px; text-align: center; border-radius: 0 0 10px 10px; font-size: 12px; color: #6b7280; }
                .warning { background: #fef3c7; border: 1px solid #f59e0b; border-radius: 6px; padding: 15px; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>' . SITE_NAME . '</h1>
                    <p>Your Login Credentials</p>
                </div>
                <div class="content">
                    <h2>Hello ' . htmlspecialchars($name) . '!</h2>
                    <p>Your tenant account login credentials are ready. Use these to access your tenant portal.</p>
                    
                    <div class="credentials">
                        <h3>🔐 Login Information</h3>
                        <div class="credential-item">
                            <span class="credential-label">Email (Username):</span>
                            <span class="credential-value">' . htmlspecialchars($email) . '</span>
                        </div>
                        <div class="credential-item">
                            <span class="credential-label">Password:</span>
                            <span class="credential-value">' . htmlspecialchars($password) . '</span>
                        </div>
                    </div>
                    
                    <div class="warning">
                        <strong>⚠️ Important Security Notice:</strong><br>
                        Please change your password after your first login for security reasons.
                    </div>
                    
                    <p>
                        <a href="' . SITE_URL . 'login.php" class="button">Access Tenant Portal</a>
                    </p>
                    
                    <h3>📋 How to Login:</h3>
                    <ol>
                        <li>Go to: <a href="' . SITE_URL . 'login.php">' . SITE_URL . 'login.php</a></li>
                        <li>Enter your email address as the username</li>
                        <li>Enter the password provided above</li>
                        <li>Click "Sign In"</li>
                        <li>Change your password in your profile settings</li>
                    </ol>
                    
                    <p>If you have any issues logging in, please contact the property management office.</p>
                </div>
                <div class="footer">
                    <p>&copy; ' . date('Y') . ' ' . SITE_NAME . '. All rights reserved.</p>
                    <p>This is an automated message. Please do not reply to this email.</p>
                </div>
            </div>
        </body>
        </html>
    ';
}

function createCredentialsEmailText($name, $email, $password) {
    return "
LOGIN CREDENTIALS - " . SITE_NAME . "
=====================================

Hello " . $name . "!

Your tenant account login credentials are ready. Use these to access your tenant portal.

LOGIN INFORMATION:
==================
Email (Username): " . $email . "
Password: " . $password . "

IMPORTANT SECURITY NOTICE:
=========================
Please change your password after your first login for security reasons.

HOW TO LOGIN:
=============
1. Go to: " . SITE_URL . "login.php
2. Enter your email address as the username
3. Enter the password provided above
4. Click \"Sign In\"
5. Change your password in your profile settings

If you have any issues logging in, please contact the property management office.

Access Tenant Portal: " . SITE_URL . "login.php

© " . date('Y') . " " . SITE_NAME . ". All rights reserved.
This is an automated message. Please do not reply to this email.
    ";
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-tools mr-2 text-primary-600"></i>
                        Tenant Credentials Fix
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Debug and fix tenant login credential issues</p>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
        
        <!-- Main Content -->
        <div class="px-4 pb-4">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                
                <!-- Email Configuration Test -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-envelope-check text-green-600 mr-2"></i>
                            Email Configuration Test
                        </h3>
                    </div>
                    <div class="p-4">
                        <div class="mb-4">
                            <div class="grid grid-cols-2 gap-4 text-sm">
                                <div>
                                    <span class="font-medium text-gray-700">Provider:</span>
                                    <span class="ml-2 px-2 py-1 bg-blue-100 text-blue-800 rounded text-xs"><?php echo MAIL_PROVIDER; ?></span>
                                </div>
                                <div>
                                    <span class="font-medium text-gray-700">From Email:</span>
                                    <span class="ml-2 text-gray-600"><?php echo MAIL_FROM_ADDRESS; ?></span>
                                </div>
                                <div>
                                    <span class="font-medium text-gray-700">From Name:</span>
                                    <span class="ml-2 text-gray-600"><?php echo MAIL_FROM_NAME; ?></span>
                                </div>
                                <div>
                                    <span class="font-medium text-gray-700">AWS Region:</span>
                                    <span class="ml-2 text-gray-600"><?php echo AWS_REGION; ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <form method="POST" class="space-y-3">
                            <input type="hidden" name="action" value="test_email">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Test Email Address</label>
                                <input type="email" name="test_email" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-sm" placeholder="Enter email to test" required>
                            </div>
                            <button type="submit" class="w-full px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 text-sm font-medium">
                                <i class="bi bi-send mr-1"></i>Send Test Email
                            </button>
                        </form>
                    </div>
                </div>
                
                <!-- Login Process Info -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-info-circle text-blue-600 mr-2"></i>
                            Login Process Information
                        </h3>
                    </div>
                    <div class="p-4">
                        <div class="space-y-3 text-sm">
                            <div class="flex items-start">
                                <i class="bi bi-1-circle text-primary-600 mr-2 mt-0.5"></i>
                                <div>
                                    <div class="font-medium text-gray-900">Username Format</div>
                                    <div class="text-gray-600">Tenants use their <strong>email address</strong> as username, not a separate username field.</div>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <i class="bi bi-2-circle text-primary-600 mr-2 mt-0.5"></i>
                                <div>
                                    <div class="font-medium text-gray-900">Password Generation</div>
                                    <div class="text-gray-600">System generates secure 12-character passwords with mixed case, numbers, and symbols.</div>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <i class="bi bi-3-circle text-primary-600 mr-2 mt-0.5"></i>
                                <div>
                                    <div class="font-medium text-gray-900">Email Delivery</div>
                                    <div class="text-gray-600">Credentials are sent via email using Amazon SES with SMTP fallback.</div>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <i class="bi bi-4-circle text-primary-600 mr-2 mt-0.5"></i>
                                <div>
                                    <div class="font-medium text-gray-900">Login URL</div>
                                    <div class="text-gray-600">
                                        <a href="<?php echo SITE_URL; ?>login.php" target="_blank" class="text-primary-600 hover:text-primary-800"><?php echo SITE_URL; ?>login.php</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Tenant List -->
            <div class="mt-4 bg-white rounded-xl shadow-sm border border-gray-200">
                <div class="px-4 py-3 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-people text-purple-600 mr-2"></i>
                        Recent Tenants - Credential Management
                    </h3>
                </div>
                <div class="p-4">
                    <?php if (empty($tenants)): ?>
                        <div class="text-center py-6">
                            <i class="bi bi-people text-gray-400 text-3xl mb-2"></i>
                            <p class="text-gray-500">No tenants found.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($tenants as $tenant): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <div class="flex items-center">
                                                    <div class="w-8 h-8 bg-primary-100 rounded-full flex items-center justify-center mr-3">
                                                        <i class="bi bi-person text-primary-600 text-sm"></i>
                                                    </div>
                                                    <div>
                                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($tenant['name']); ?></div>
                                                        <div class="text-xs text-gray-500">ID: <?php echo $tenant['id']; ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <div class="text-sm text-gray-900"><?php echo htmlspecialchars($tenant['email']); ?></div>
                                                <div class="text-xs text-gray-500">Role: <?php echo $tenant['role']; ?></div>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <?php if ($tenant['has_active_lease']): ?>
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                        <i class="bi bi-check-circle mr-1"></i>Active Lease
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                                        <i class="bi bi-circle mr-1"></i>No Active Lease
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                                                <?php echo date('M j, Y', strtotime($tenant['user_created'])); ?>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap text-sm font-medium">
                                                <div class="flex space-x-2">
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="action" value="reset_tenant_password">
                                                        <input type="hidden" name="tenant_id" value="<?php echo $tenant['id']; ?>">
                                                        <button type="submit" class="text-blue-600 hover:text-blue-900 text-xs px-2 py-1 border border-blue-300 rounded hover:bg-blue-50" onclick="return confirm('Generate new password and send email to <?php echo htmlspecialchars($tenant['email']); ?>?')">
                                                            <i class="bi bi-key mr-1"></i>Reset Password
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="action" value="send_credentials">
                                                        <input type="hidden" name="tenant_id" value="<?php echo $tenant['id']; ?>">
                                                        <button type="submit" class="text-green-600 hover:text-green-900 text-xs px-2 py-1 border border-green-300 rounded hover:bg-green-50">
                                                            <i class="bi bi-envelope mr-1"></i>Test Email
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

<?php include __DIR__ . '/../app/views/footer.php'; ?>
