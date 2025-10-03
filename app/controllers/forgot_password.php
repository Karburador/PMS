<?php
/**
 * eLease - Forgot Password
 * Handles password reset requests
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if (isAdmin()) {
        redirect(SITE_URL . 'admin_dashboard.php');
    } else {
        redirect(SITE_URL . 'tenant_dashboard.php');
    }
}

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    
    if (empty($email)) {
        $error = 'Please enter your email address.';
    } else if (!validateEmail($email)) {
        $error = 'Please enter a valid email address.';
    } else {
        try {
            $db = Database::getInstance();
            
            // Check if user exists
            $stmt = $db->prepare("SELECT id, name FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            // Always show generic success to avoid email enumeration
            $message = 'If the email exists in our system, reset instructions have been sent.';
            
            // If user exists, create token and send email
            if ($user) {
                $resetUrl = createPasswordResetToken((int)$user['id']);
                $subject = 'Password Reset Request - PMS(lease)';
                $html = '
                    <!DOCTYPE html>
                    <html lang="en">
                    <head>
                        <meta charset="UTF-8">
                        <meta name="viewport" content="width=device-width, initial-scale=1.0">
                        <title>Password Reset - PMS(lease)</title>
                    </head>
                    <body style="margin:0;padding:0;background-color:#f8f9fa;font-family:\'Segoe UI\',Tahoma,Geneva,Verdana,sans-serif;">
                        <div style="max-width:600px;margin:0 auto;background-color:#ffffff;box-shadow:0 4px 6px rgba(0,0,0,0.1);">
                            <!-- Header -->
                            <div style="background:linear-gradient(135deg,#dc3545 0%,#c82333 100%);color:white;padding:40px 30px;text-align:center;">
                                <div style="background:white;width:80px;height:80px;border-radius:50%;margin:0 auto 20px;display:flex;align-items:center;justify-content:center;">
                                    <span style="font-size:32px;color:#dc3545;">🔐</span>
                                </div>
                                <h1 style="margin:0;font-size:28px;font-weight:600;">Password Reset Request</h1>
                                <p style="margin:10px 0 0 0;font-size:16px;opacity:0.9;">PMS(lease) Property Management System</p>
                            </div>
                            
                            <!-- Main Content -->
                            <div style="padding:40px 30px;">
                                <h2 style="color:#333;font-size:24px;margin:0 0 20px 0;font-weight:500;">Hello ' . htmlspecialchars($user['name'] ?? 'there') . '!</h2>
                                
                                <p style="color:#666;font-size:16px;line-height:1.6;margin:0 0 25px 0;">
                                    We received a request to reset your password for your PMS(lease) account. If you made this request, please click the button below to reset your password.
                                </p>
                                
                                <!-- Reset Button -->
                                <div style="text-align:center;margin:35px 0;">
                                    <a href="' . htmlspecialchars($resetUrl) . '" style="background:linear-gradient(135deg,#dc3545 0%,#c82333 100%);color:white;padding:15px 35px;text-decoration:none;border-radius:8px;display:inline-block;font-weight:600;font-size:16px;box-shadow:0 4px 15px rgba(220,53,69,0.3);transition:all 0.3s ease;">
                                        🔑 Reset My Password
                                    </a>
                                </div>
                                
                                <!-- Alternative Link -->
                                <div style="background:#f8f9fa;border:1px solid #dee2e6;border-radius:8px;padding:20px;margin:25px 0;">
                                    <h4 style="color:#333;margin:0 0 10px 0;font-size:16px;">Alternative Method:</h4>
                                    <p style="color:#666;font-size:14px;margin:0 0 10px 0;">If the button doesn\'t work, copy and paste this link into your browser:</p>
                                    <div style="background:#fff;border:1px solid #dee2e6;padding:12px;border-radius:6px;word-break:break-all;">
                                        <a href="' . htmlspecialchars($resetUrl) . '" style="color:#dc3545;text-decoration:none;font-size:14px;">' . htmlspecialchars($resetUrl) . '</a>
                                    </div>
                                </div>
                                
                                <!-- Security Information -->
                                <div style="background:#d1ecf1;border:1px solid #bee5eb;border-radius:8px;padding:20px;margin:25px 0;">
                                    <div style="display:flex;align-items:flex-start;">
                                        <span style="color:#0c5460;font-size:20px;margin-right:12px;">🛡️</span>
                                        <div>
                                            <h4 style="color:#0c5460;margin:0 0 12px 0;font-size:16px;">Security Information</h4>
                                            <ul style="color:#0c5460;margin:0;padding-left:20px;font-size:14px;line-height:1.6;">
                                                <li>This link will expire in ' . (int)PASSWORD_RESET_EXPIRY_MINUTES . ' minutes</li>
                                                <li>If you did not request this password reset, please ignore this email</li>
                                                <li>Your account security has not been compromised</li>
                                                <li>This link can only be used once</li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Security Tips -->
                                <div style="background:#fff3cd;border:1px solid #ffeaa7;border-radius:8px;padding:20px;margin:25px 0;">
                                    <div style="display:flex;align-items:flex-start;">
                                        <span style="color:#856404;font-size:20px;margin-right:12px;">💡</span>
                                        <div>
                                            <h4 style="color:#856404;margin:0 0 8px 0;font-size:16px;">Password Security Tips</h4>
                                            <p style="color:#856404;margin:0;font-size:14px;line-height:1.5;">
                                                When creating your new password, use a combination of uppercase and lowercase letters, numbers, and special characters. Avoid using personal information or common words.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                
                                <div style="border-top:1px solid #e9ecef;padding-top:25px;margin-top:30px;">
                                    <p style="color:#666;font-size:16px;margin:0 0 10px 0;">
                                        Best regards,<br>
                                        <strong style="color:#333;">' . htmlspecialchars(MAIL_FROM_NAME) . '</strong><br>
                                        <span style="color:#dc3545;">Security Team - PMS(lease)</span>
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
                $text = "🔐 PASSWORD RESET REQUEST - PMS(LEASE)\n" .
                        "=====================================\n\n" .
                        "Hello " . ($user['name'] ?? 'there') . "!\n\n" .
                        "We received a request to reset your password for your PMS(lease) account. If you made this request, please use the link below to reset your password.\n\n" .
                        "🔑 RESET YOUR PASSWORD:\n" . $resetUrl . "\n\n" .
                        "🛡️ SECURITY INFORMATION:\n" .
                        "- This link will expire in " . (int)PASSWORD_RESET_EXPIRY_MINUTES . " minutes\n" .
                        "- If you did not request this password reset, please ignore this email\n" .
                        "- Your account security has not been compromised\n" .
                        "- This link can only be used once\n\n" .
                        "💡 PASSWORD SECURITY TIPS:\n" .
                        "When creating your new password, use a combination of uppercase and lowercase letters, numbers, and special characters. Avoid using personal information or common words.\n\n" .
                        "Best regards,\n" . MAIL_FROM_NAME . "\nSecurity Team - PMS(lease)\n\n" .
                        "© " . date('Y') . " PMS(lease). All rights reserved.\n" .
                        "This is an automated message from our property management system.";
                // Email sending disabled - only tenant creation emails are allowed
                // Password reset emails are not sent
                // Log the request
                logAction($user['id'], 'password_reset_request', 'users', $user['id'], 'Password reset requested for email: ' . $email);
            }
        } catch (Exception $e) {
            $error = 'Failed to process your request. Please try again.';
            if (DEBUG_MODE) {
                $error .= ' Error: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - PMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            200: '#bfdbfe',
                            300: '#93c5fd',
                            400: '#60a5fa',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                        }
                    }
                }
            }
        }
    </script>
</head>
<body class="min-h-screen bg-gradient-to-br from-blue-50 via-white to-indigo-50">
    <div class="min-h-screen flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-md w-full space-y-8">
            <!-- Logo and Title -->
            <div class="text-center">
                <div class="mx-auto h-20 w-20 bg-primary-600 rounded-2xl flex items-center justify-center shadow-lg">
                    <i class="bi bi-key text-3xl text-white"></i>
                </div>
                <h1 class="mt-6 text-3xl font-bold text-gray-900">PMS</h1>
                <p class="mt-2 text-sm text-gray-600">Property Management System (Lease)</p>
            </div>
            
            <!-- Forgot Password Form -->
            <div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
                <div class="px-8 py-8">
                    <div class="text-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-900">Reset Password</h2>
                        <p class="mt-2 text-sm text-gray-600">Enter your email to receive reset instructions</p>
                    </div>
                    
                    <?php if ($error): ?>
                        <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-xl">
                            <div class="flex items-center">
                                <i class="bi bi-exclamation-triangle text-red-500 mr-2"></i>
                                <span class="text-sm text-red-700"><?php echo htmlspecialchars($error); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($message): ?>
                        <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-xl">
                            <div class="flex items-center">
                                <i class="bi bi-check-circle text-green-500 mr-2"></i>
                                <span class="text-sm text-green-700"><?php echo htmlspecialchars($message); ?></span>
                            </div>
                        </div>
                        
                        <div class="text-center">
                            <div class="mb-4">
                                <i class="bi bi-envelope-check text-4xl text-green-500"></i>
                            </div>
                            <h3 class="text-lg font-semibold text-gray-900 mb-2">Check Your Email</h3>
                            <p class="text-sm text-gray-600 mb-6">
                                We've sent password reset instructions to your email address. Please check your inbox and follow the instructions to reset your password.
                            </p>
                            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-6">
                                <div class="flex items-start">
                                    <i class="bi bi-info-circle text-blue-500 mr-2 mt-0.5"></i>
                                    <div class="text-sm text-blue-700">
                                        <p class="font-medium mb-1">Didn't receive the email?</p>
                                        <ul class="text-xs space-y-1">
                                            <li>• Check your spam/junk folder</li>
                                            <li>• Make sure you entered the correct email address</li>
                                            <li>• Wait a few minutes and try again</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!$message): ?>
                        <div class="mb-6">
                            <p class="text-sm text-gray-600 text-center">
                                Enter your email address and we'll send you instructions to reset your password.
                            </p>
                        </div>
                        
                        <form method="POST" id="forgotPasswordForm" class="space-y-6">
                            <div>
                                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <i class="bi bi-envelope text-gray-400"></i>
                                    </div>
                                    <input type="email" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                           class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors"
                                           placeholder="Enter your email address" required>
                                </div>
                            </div>
                            
                            <div>
                                <button type="submit" 
                                        class="group relative w-full flex justify-center py-3 px-4 border border-transparent text-sm font-medium rounded-xl text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors shadow-lg">
                                    <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                                        <i class="bi bi-send text-primary-500 group-hover:text-primary-400"></i>
                                    </span>
                                    Send Reset Instructions
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                    
                    <div class="text-center mt-6">
                        <a href="login.php" 
                           class="inline-flex items-center text-sm text-primary-600 hover:text-primary-500 font-medium transition-colors">
                            <i class="bi bi-arrow-left mr-1"></i>
                            Back to Login
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="text-center">
                <p class="text-xs text-gray-500">
                    &copy; <?php echo date('Y'); ?> PMS (Lease). All rights reserved.
                </p>
            </div>
        </div>
    </div>
    
    <script>
        // Form validation
        document.getElementById('forgotPasswordForm')?.addEventListener('submit', function(e) {
            const email = document.getElementById('email').value.trim();
            
            if (!email) {
                e.preventDefault();
                alert('Please enter your email address.');
                return;
            }
            
            // Email validation
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                e.preventDefault();
                alert('Please enter a valid email address.');
                return;
            }
            
            // Add loading state to submit button
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            
            submitBtn.innerHTML = '<i class="bi bi-hourglass-split mr-2"></i>Sending Instructions...';
            submitBtn.disabled = true;
            
            // Re-enable after 5 seconds in case of network issues
            setTimeout(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }, 5000);
        });
        
        // Auto-focus email input when page loads
        document.addEventListener('DOMContentLoaded', function() {
            const emailInput = document.getElementById('email');
            if (emailInput && !emailInput.value) {
                emailInput.focus();
            }
        });
    </script>
</body>
</html>