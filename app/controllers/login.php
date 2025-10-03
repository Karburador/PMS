<?php
/**
 * eLease - User Login
 * Handles authentication for admin and tenant users
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if (isAdmin()) {
        redirect(SITE_URL . 'admin_dashboard.php');
    } elseif (isStaff()) {
        redirect(SITE_URL . 'staff_dashboard.php');
    } else {
        redirect(SITE_URL . 'tenant_dashboard.php');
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
            
            // Get user by email
            $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password_hash'])) {
                // Set user data (session already started by functions.php)
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                
                // Debug: Log the login
                error_log('User login: ID ' . $user['id'] . ' with role "' . $user['role'] . '" for email ' . $email);
                
                // Log successful login
                logAction($user['id'], 'login', 'users', $user['id'], 'User logged in successfully');
                
                // Redirect based on role
                if ($user['role'] === 'admin') {
                    redirect(SITE_URL . 'admin_dashboard.php');
                } elseif ($user['role'] === 'staff') {
                    redirect(SITE_URL . 'staff_dashboard.php');
                } elseif ($user['role'] === 'tenant') {
                    redirect(SITE_URL . 'tenant_dashboard.php');
                } else {
                    // Fallback for any other role or debugging
                    error_log('Login redirect issue: User role is "' . $user['role'] . '" for user ID ' . $user['id']);
                    redirect(SITE_URL . 'tenant_dashboard.php');
                }
            } else {
                $error = 'Invalid email or password.';
                logAction(null, 'login_failed', 'users', null, 'Failed login attempt for email: ' . $email);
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
                    <i class="bi bi-building text-3xl text-white"></i>
                </div>
                <h1 class="mt-6 text-3xl font-bold text-gray-900">PMS</h1>
                <p class="mt-2 text-sm text-gray-600">Property Management System (Lease)</p>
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
                    &copy; <?php echo date('Y'); ?> PMS (Lease). All rights reserved.
                </p>
            </div>
        </div>
    </div>
    
    <script>
        // Password visibility toggle
        document.getElementById('togglePassword').addEventListener('click', function() {
            const password = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                password.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        });
        
        // Form validation
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;
            
            if (!email || !password) {
                e.preventDefault();
                alert('Please fill in all required fields.');
            }
        });
        
        // Add loading state to submit button
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            
            submitBtn.innerHTML = '<i class="bi bi-hourglass-split mr-2"></i>Signing In...';
            submitBtn.disabled = true;
            
            // Re-enable after 3 seconds in case of network issues
            setTimeout(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }, 3000);
        });
    </script>
</body>
</html>
