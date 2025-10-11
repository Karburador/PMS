<?php
/**
 * eLease Configuration File
 * Database and application settings
 */
// Add this line at the top of config.php (after the database settings)
define('SITE_URL', 'https://eleasehub.com/');
// Set timezone to Philippines
date_default_timezone_set('Asia/Manila');

// Session configuration (must be set before any session operations)
if (session_status() === PHP_SESSION_NONE) {
    define('SESSION_LIFETIME', 3600); // 1 hour
    if (php_sapi_name() !== 'cli') {
        ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
        ini_set('session.cookie_lifetime', SESSION_LIFETIME);
        ini_set('session.use_strict_mode', 1);
        ini_set('session.use_cookies', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_samesite', 'Lax');
    }
} else {
    define('SESSION_LIFETIME', 3600); // 1 hour
}

// Database settings

define('DB_HOST', 'tester.mysql.database.azure.com');
define('DB_NAME', 'elease_db');
define('DB_USER', 'Testings');
define('DB_PASS', 'Karburador@2025');
define('DB_CHARSET', 'utf8mb4');

// Application settings
// Auto-detect protocol and host
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

// Check if we're in a subdirectory (like /PMS/) - improved detection
$path = dirname($_SERVER['SCRIPT_NAME'] ?? '');
if ($path !== '/' && $path !== '\\' && $path !== '.' && $path !== '') {
    // Remove admin and api subdirectories if present
    $path = str_replace(['/admin', '/api'], '', $path);
    // For production domains, always use root path
    if ($host !== 'localhost' && strpos($host, '127.0.0.1') === false) {
        define('SITE_URL', $protocol . '://' . $host . '/');
    } else {
        // Ensure path starts with / and ends with / for localhost
        $path = '/' . trim($path, '/') . '/';
        define('SITE_URL', $protocol . '://' . $host . $path);
    }
} else {
    // Default to /PMS/ for localhost, or root for production
    if ($host === 'localhost' || strpos($host, '127.0.0.1') === 0) {
        define('SITE_URL', $protocol . '://' . $host . '/PMS/');
    } else {
        define('SITE_URL', $protocol . '://' . $host . '/');
    }
}
define('SITE_NAME', 'PMS(eLeaseHub)');
define('SITE_ADDRESS', 'Property Management System(eLeaseHub)');
define('SITE_EMAIL', 'pmslease@gmail.com');
define('SITE_PHONE', '+63 9161951432');
define('SITE_VERSION', '1.0.0');
define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('MAX_UPLOAD_SIZE', 10485760); // 10MB in bytes

// Water billing settings
define('WATER_RATE', 80.00); // PHP per unit
define('WATER_BILLING_DAY', 14); // Day of month for water readings
define('RENT_BILLING_DAY', 1); // Day of month for rent invoices

// Security settings
define('CSRF_TOKEN_NAME', 'csrf_token');
define('PASSWORD_MIN_LENGTH', 8);
define('PASSWORD_RESET_EXPIRY_MINUTES', 30); // Password reset link expires in 30 minutes

// File upload settings
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf']);
define('ALLOWED_MIME_TYPES', [
    'image/jpeg',
    'image/jpg', 
    'image/png',
    'image/gif',
    'application/pdf'
]);

// Email configuration
define('MAIL_PROVIDER', 'smtp'); // Using SMTP for reliable email delivery
define('MAIL_FROM_ADDRESS', 'pmslease@gmail.com');
define('MAIL_FROM_NAME', 'Property Management System');

// SMTP Configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'pmslease@gmail.com');
define('SMTP_PASS', 'wfatngbwheetooca');
define('SMTP_SECURE', 'tls');

// Debug mode
define('DEBUG_MODE', false);

// Performance settings
define('SKIP_WELCOME_EMAIL', false); // Set to true to skip welcome emails for faster tenant creation
define('EMAIL_TIMEOUT_SECONDS', 10); // Maximum time to wait for email sending
?>