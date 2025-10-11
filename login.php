<?php
/**
 * eLease - User Login
 * Handles authentication for admin and tenant users
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/helpers/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if (isAdmin()) {
        redirect(SITE_URL . 'admin/admin_dashboard.php');
    } elseif (isStaff()) {
        redirect(SITE_URL . 'admin/staff_dashboard.php');
    } elseif (isTenant()) {
        redirect(SITE_URL . 'tenant/tenant_dashboard.php');
    } else {
        // Handle unknown roles - destroy session and show login form
        session_destroy();
        $error = 'Invalid user role detected. Please log in again.';
    }
}

$error = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password.';
    } else {
        try {
            $db = Database::getInstance();
            
            // Get user by email (only select needed fields for performance)
            $stmt = $db->prepare("SELECT id, email, password_hash, role, name FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password_hash'])) {
                // Set user data (session already started by functions.php)
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['login_time'] = time(); // Track login time for session management
                
                // Log successful login asynchronously (non-blocking)
                register_shutdown_function(function() use ($user) {
                    try {
                        $db = Database::getInstance();
                        $sql = "INSERT INTO system_logs (user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)";
                        $db->query($sql, [$user['id'], 'login', 'users', $user['id'], 'User logged in successfully']);
                    } catch (Exception $e) {
                        error_log('Async login log failed: ' . $e->getMessage());
                    }
                });
                
                 // Redirect based on role (immediate redirect for better UX)
                 if ($user['role'] === 'admin') {
                     redirect(SITE_URL . 'admin/admin_dashboard.php');
                 } elseif ($user['role'] === 'staff') {
                     redirect(SITE_URL . 'admin/staff_dashboard.php');
                 } elseif ($user['role'] === 'tenant') {
                     redirect(SITE_URL . 'tenant/tenant_dashboard.php');
                 } else {
                     // Handle unknown roles - log error and redirect to login with error
                     error_log('Unknown user role encountered: ' . $user['role'] . ' for user ID: ' . $user['id']);
                     $error = 'Invalid user role. Please contact administrator.';
                     // Don't redirect, let the form show the error
                 }
            } else {
                $error = 'Invalid email or password.';
                // Log failed login asynchronously
                register_shutdown_function(function() use ($email) {
                    try {
                        $db = Database::getInstance();
                        $sql = "INSERT INTO system_logs (user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)";
                        $db->query($sql, [null, 'login_failed', 'users', null, 'Failed login attempt for email: ' . $email]);
                    } catch (Exception $e) {
                        error_log('Async failed login log failed: ' . $e->getMessage());
                    }
                });
            }
        } catch (Exception $e) {
            $error = 'Login failed. Please try again.';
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
    <title>Login - PMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        /* Inline critical CSS for faster loading */
        .btn-primary { background-color: #2563eb; }
        .btn-primary:hover { background-color: #1d4ed8; }
        .text-primary { color: #2563eb; }
        .border-primary { border-color: #2563eb; }
        .focus\:ring-primary:focus { --tw-ring-color: #2563eb; }
        .bg-primary-600 { background-color: #2563eb; }
        .bg-primary-700 { background-color: #1d4ed8; }
        .text-primary-500 { color: #3b82f6; }
        .text-primary-600 { color: #2563eb; }
        .bg-gradient-to-br { background-image: linear-gradient(to bottom right, var(--tw-gradient-stops)); }
        .from-blue-600 { --tw-gradient-from: #2563eb; --tw-gradient-stops: var(--tw-gradient-from), var(--tw-gradient-to, rgba(37, 99, 235, 0)); }
        .to-blue-700 { --tw-gradient-to: #1d4ed8; }
        .shadow-xl { box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); }
        .drop-shadow-sm { filter: drop-shadow(0 1px 1px rgba(0, 0, 0, 0.05)); }
        .animate-spin { animation: spin 1s linear infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-blue-50 via-white to-indigo-50">
    <div class="min-h-screen flex items-start justify-center pt-8 px-4 sm:px-6 lg:px-8">
        <div class="max-w-md w-full space-y-8">
            <!-- Logo and Title -->
            <div class="text-center">
                <div class="mx-auto h-20 w-20 bg-gradient-to-br from-blue-600 to-blue-700 rounded-2xl flex items-center justify-center shadow-xl">
                    <i class="bi bi-building text-3xl text-white drop-shadow-sm"></i>
                </div>
                <h1 class="mt-6 text-3xl font-bold text-gray-900">PMS</h1>
                <p class="mt-2 text-sm text-gray-600">Property Management System (eLeaseHub)</p>
            </div>
            
            <!-- Login Form -->
            <div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
                <div class="px-8 py-8">
                    <div class="text-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-900">Welcome Back</h2>
                        <p class="mt-2 text-sm text-gray-600">Sign in to your account</p>
                    </div>
                    
                    <?php if ($error): ?>
                        <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-xl">
                            <div class="flex items-center">
                                <i class="bi bi-exclamation-triangle text-red-500 mr-2"></i>
                                <span class="text-sm text-red-700"><?php echo htmlspecialchars($error); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" id="loginForm" class="space-y-6">
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="bi bi-envelope text-gray-400"></i>
                                </div>
                                <input type="email" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                       class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors"
                                       placeholder="Enter your email" required>
                            </div>
                        </div>
                        
                        <div>
                            <label for="password" class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="bi bi-lock text-gray-400"></i>
                                </div>
                                <input type="password" id="password" name="password" 
                                       class="block w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors"
                                       placeholder="Enter your password" required>
                                <button type="button" id="togglePassword" 
                                        class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 transition-colors">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div>
                            <button type="submit" 
                                    class="group relative w-full flex justify-center py-3 px-4 border border-transparent text-sm font-medium rounded-xl text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors shadow-lg">
                                <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                                    <i class="bi bi-box-arrow-in-right text-primary-500 group-hover:text-primary-400"></i>
                                </span>
                                Sign In
                            </button>
                        </div>
                        
                        <div class="text-center">
                            <a href="forgot_password.php" 
                               class="text-sm text-primary-600 hover:text-primary-500 font-medium transition-colors">
                                Forgot your password?
                            </a>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="text-center">
                <p class="text-xs text-gray-500">
                    &copy; <?php echo date('Y'); ?> PMS (eLeaseHub). All rights reserved.
                </p>
            </div>
        </div>
    </div>
    
    <script>
        // Optimized JavaScript for better performance
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('loginForm');
            const toggleBtn = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            
            // Password visibility toggle
            if (toggleBtn && passwordInput) {
                toggleBtn.addEventListener('click', function() {
                    const icon = this.querySelector('i');
                    if (passwordInput.type === 'password') {
                        passwordInput.type = 'text';
                        icon.className = 'bi bi-eye-slash';
                    } else {
                        passwordInput.type = 'password';
                        icon.className = 'bi bi-eye';
                    }
                });
            }
            
            // Form submission with simple loading state
            if (form) {
                form.addEventListener('submit', function(e) {
                    const email = document.getElementById('email').value.trim();
                    const password = document.getElementById('password').value;
                    
                    if (!email || !password) {
                        e.preventDefault();
                        alert('Please fill in all required fields.');
                        return;
                    }
                    
                    // Simple loading state
                    const submitBtn = this.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.innerHTML = '<i class="bi bi-hourglass-split mr-2 animate-spin"></i>Signing In...';
                        submitBtn.disabled = true;
                    }
                });
            }
        });
    </script>
</body>
</html>
