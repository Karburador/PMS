<!DOCTYPE html>
<html lang="en" class="no-js">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="#2563eb">
    <title><?php echo $pageTitle ?? 'PMS Dashboard'; ?> - Property Management System</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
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
                        },
                        secondary: {
                            50: '#f8fafc',
                            100: '#f1f5f9',
                            200: '#e2e8f0',
                            300: '#cbd5e1',
                            400: '#94a3b8',
                            500: '#64748b',
                            600: '#475569',
                            700: '#334155',
                            800: '#1e293b',
                            900: '#0f172a',
                        }
                    }
                }
            }
        }
    </script>
    
    <!-- Bootstrap 5 CSS (for compatibility) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="<?php echo SITE_URL; ?>public/assets/css/style.css?v=<?php echo time(); ?>" rel="stylesheet">
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <!-- Chart.js for data visualization -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/moment@2.29.1/moment.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-moment@1.0.0"></script>
    
    <!-- Alpine.js CDN -->
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    
    <!-- Custom Styles -->
    <style>
        .sidebar-transition {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .gradient-bg {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .card-hover {
            transition: all 0.3s ease;
        }
        .card-hover:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        
        /* Mobile menu fixes */
        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%) !important;
                position: fixed !important;
                z-index: 50 !important;
                transition: transform 0.3s ease-in-out !important;
            }
            .sidebar.open {
                transform: translateX(0) !important;
            }
            .sidebar.translate-x-0 {
                transform: translateX(0) !important;
            }
            .mobile-toggle {
                display: block !important;
                z-index: 60 !important;
                cursor: pointer !important;
                position: relative !important;
            }
            .mobile-toggle:hover {
                background-color: rgba(0, 0, 0, 0.05) !important;
            }
            .mobile-toggle:active {
                background-color: rgba(0, 0, 0, 0.1) !important;
                transform: scale(0.95) !important;
            }
        }
        
        /* Force mobile menu visibility on small screens */
        @media (max-width: 768px) {
            .mobile-toggle {
                display: block !important;
                visibility: visible !important;
                opacity: 1 !important;
            }
        }
    </style>
    
    <!-- Mobile Menu JavaScript -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Mobile menu script loaded');
        
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebar = document.getElementById('sidebar');
        const sidebarClose = document.getElementById('sidebarClose');
        const sidebarOverlay = document.getElementById('sidebarOverlay');
        
        console.log('Elements found:', {
            sidebarToggle: !!sidebarToggle,
            sidebar: !!sidebar,
            sidebarClose: !!sidebarClose,
            sidebarOverlay: !!sidebarOverlay
        });
        
        // Simple toggle function
        function toggleMobileMenu() {
            if (sidebar) {
                if (sidebar.classList.contains('-translate-x-full')) {
                    sidebar.classList.remove('-translate-x-full');
                    sidebar.classList.add('translate-x-0', 'open');
                    document.body.style.overflow = 'hidden';
                    console.log('Menu opened');
                } else {
                    sidebar.classList.add('-translate-x-full');
                    sidebar.classList.remove('translate-x-0', 'open');
                    document.body.style.overflow = '';
                    console.log('Menu closed');
                }
            }
        }
        
        // Add event listeners
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                console.log('Hamburger clicked');
                toggleMobileMenu();
            });
        }
        
        if (sidebarClose) {
            sidebarClose.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                console.log('Close button clicked');
                if (sidebar) {
                    sidebar.classList.add('-translate-x-full');
                    sidebar.classList.remove('translate-x-0', 'open');
                    document.body.style.overflow = '';
                }
            });
        }
        
        if (sidebarOverlay) {
            sidebarOverlay.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                console.log('Overlay clicked');
                if (sidebar) {
                    sidebar.classList.add('-translate-x-full');
                    sidebar.classList.remove('translate-x-0', 'open');
                    document.body.style.overflow = '';
                }
            });
        }
        
        // Close on escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && sidebar && !sidebar.classList.contains('-translate-x-full')) {
                sidebar.classList.add('-translate-x-full');
                sidebar.classList.remove('translate-x-0', 'open');
                document.body.style.overflow = '';
                console.log('Menu closed via escape');
            }
        });
    });
    </script>
</head>
<body class="bg-gray-50">
<?php
$unreadCount = 0;
$recentNotifications = [];
if (function_exists('isLoggedIn') && isLoggedIn()) {
    try {
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$_SESSION['user_id']]);
        $unreadCount = (int)($stmt->fetch()['cnt'] ?? 0);

        $stmt = $db->prepare("SELECT id, title, body, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$_SESSION['user_id']]);
        $recentNotifications = $stmt->fetchAll();
    } catch (Exception $e) {
        $unreadCount = 0;
        $recentNotifications = [];
    }
}
?>
    <!-- Modern Navigation -->
    <nav class="bg-white shadow-lg border-b border-gray-200 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <!-- Left side - Logo and Mobile Menu Button -->
                <div class="flex items-center">
                    <!-- Mobile sidebar toggle -->
                    <?php if (isLoggedIn()): ?>
                    <button class="lg:hidden mobile-toggle p-3 rounded-md text-gray-600 hover:text-gray-900 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary-500 touch-friendly" id="sidebarToggle">
                        <i class="bi bi-list text-xl"></i>
                    </button>
                    <?php endif; ?>
                    
                    <!-- Logo -->
                    <div class="flex-shrink-0 flex items-center">
                        <a href="/PMS/" class="flex items-center space-x-3">
                            <div class="w-10 h-10 bg-gradient-to-r from-primary-600 to-primary-800 rounded-lg flex items-center justify-center">
                                <i class="bi bi-building text-white text-xl"></i>
                            </div>
                            <div class="hidden sm:block">
                                <h1 class="text-xl font-bold text-gray-900">PMS</h1>
                                <p class="text-xs text-gray-500">Property Management System (eLeaseHub)</p>
                            </div>
                        </a>
                    </div>
                </div>

                <!-- Right side - User Menu and Notifications -->
                <div class="flex items-center space-x-4">
                    <?php if (isLoggedIn()): ?>
                    <!-- Notifications -->
                    <div class="relative">
                        <button class="relative p-2 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary-500" id="notificationsDropdown" data-bs-toggle="dropdown">
                            <i class="bi bi-bell text-xl"></i>
                            <?php if ($unreadCount > 0): ?>
                            <span class="absolute -top-1 -right-1 h-5 w-5 bg-red-500 text-white text-xs rounded-full flex items-center justify-center">
                                <?php echo $unreadCount; ?>
                            </span>
                            <?php endif; ?>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow-lg rounded-lg border-0 mt-2 w-80" style="min-width: 320px;">
                            <div class="px-4 py-3 border-b border-gray-200">
                                <div class="flex items-center justify-between">
                                    <h3 class="text-lg font-semibold text-gray-900">Notifications</h3>
                                    <?php if ($unreadCount > 0): ?>
                                    <div class="flex items-center space-x-2">
                                        <button class="text-sm text-primary-600 hover:text-primary-800" id="markAllNotificationsBtn">Mark all as read</button>
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                            <?php echo $unreadCount; ?> new
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="max-h-96 overflow-y-auto">
                                <?php if (empty($recentNotifications)): ?>
                                    <div class="px-4 py-8 text-center text-gray-500">
                                        <i class="bi bi-bell-slash text-3xl mb-2"></i>
                                        <p>No notifications</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($recentNotifications as $n): ?>
                                        <a href="/PMS/notifications.php" 
                                           class="block px-4 py-3 hover:bg-gray-50 border-b border-gray-100 notification-link <?php echo empty($n['is_read']) ? 'bg-blue-50' : ''; ?>"
                                           data-notification-id="<?php echo (int)($n['id'] ?? 0); ?>">
                                            <div class="flex items-start space-x-3">
                                                <div class="flex-shrink-0">
                                                    <div class="w-2 h-2 bg-primary-500 rounded-full <?php echo empty($n['is_read']) ? '' : 'opacity-0'; ?>"></div>
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p class="text-sm font-medium text-gray-900 <?php echo empty($n['is_read']) ? 'font-semibold' : ''; ?>">
                                                        <?php echo htmlspecialchars($n['title'] ?? ''); ?>
                                                    </p>
                                                    <p class="text-sm text-gray-600 mt-1">
                                                        <?php echo htmlspecialchars(truncate($n['body'] ?? '', 80)); ?>
                                                    </p>
                                                    <p class="text-xs text-gray-500 mt-1">
                                                        <?php echo formatDateTime($n['created_at'] ?? null); ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <div class="px-4 py-3 border-t border-gray-200">
                                <a href="/PMS/notifications.php" class="block text-center text-primary-600 hover:text-primary-800 font-medium">
                                    View all notifications
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- User Profile Dropdown -->
                    <div class="relative">
                        <button class="flex items-center space-x-3 p-2 text-sm rounded-lg hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500" id="userDropdown" data-bs-toggle="dropdown">
                            <div class="w-8 h-8 bg-gradient-to-r from-primary-500 to-primary-700 rounded-full flex items-center justify-center">
                                <i class="bi bi-person text-white text-sm"></i>
                            </div>
                            <div class="hidden sm:block text-left">
                                <p class="font-medium text-gray-900">
                                    <?php 
                                    $userRole = $_SESSION['user_role'] ?? 'user';
                                    $displayRole = ucfirst($userRole);
                                    if ($userRole === 'admin') {
                                        $displayRole = 'Administrator';
                                    } elseif ($userRole === 'staff') {
                                        $displayRole = 'Staff';
                                    } elseif ($userRole === 'tenant') {
                                        $displayRole = 'Tenant';
                                    }
                                    echo htmlspecialchars($displayRole);
                                    ?>
                                </p>
                                <p class="text-xs text-gray-500">
                                    <?php 
                                    $userRole = $_SESSION['user_role'] ?? 'user';
                                    if ($userRole === 'admin') {
                                        echo 'Administrator';
                                    } elseif ($userRole === 'staff') {
                                        echo 'Staff Member';
                                    } elseif ($userRole === 'tenant') {
                                        echo 'Resident';
                                    } else {
                                        echo 'User';
                                    }
                                    ?>
                                </p>
                            </div>
                            <i class="bi bi-chevron-down text-gray-400"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow-lg rounded-lg border-0 mt-2 w-48">
                            <div class="py-1">
                                <a href="<?php 
                                    $userRole = $_SESSION['user_role'] ?? 'user';
                                    if ($userRole === 'tenant') {
                                        echo '/PMS/tenant/tenant_profile.php';
                                    } else {
                                        echo '/PMS/profile.php';
                                    }
                                ?>" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="bi bi-person mr-3 text-gray-400"></i>
                                    Profile
                                </a>
                                <a href="<?php echo SITE_URL; ?>logout.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="bi bi-box-arrow-right mr-3 text-gray-400"></i>
                                    Logout
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php else: ?>
                    <!-- Login Link -->
                    <a href="/PMS/login.php" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="bi bi-box-arrow-in-right mr-2"></i>
                        Login
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Flash Messages -->
    <div id="flashMessages"></div>
    
    <!-- Main Content Layout -->
    <div class="flex h-screen bg-gray-50">
        <?php if (isLoggedIn()): ?>
        <?php include 'sidebar.php'; ?>
        <?php endif; ?>
        
        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col overflow-hidden <?php echo isLoggedIn() ? 'lg:ml-64' : ''; ?>">
            <!-- Page Content -->
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50">
                <div class="container mx-auto px-6 py-8">
                    <?php displayFlashMessage(); ?>
