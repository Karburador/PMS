<?php
/**
 * PMS Configuration Template for Ubuntu Server
 * Copy this to config/config.php and update the values
 */

// Database Configuration for Ubuntu Server
define('DB_HOST', 'localhost');
define('DB_NAME', 'pms_elease');
define('DB_USER', 'pms_user');
define('DB_PASS', 'your_secure_password_here'); // Change this!

// Site Configuration
define('SITE_URL', 'https://your-domain.com/'); // Update with your domain
define('SITE_NAME', 'PMS - Property Management System');

// File Upload Configuration
define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB

// Email Configuration (for notifications)
define('SMTP_HOST', 'your-smtp-server.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-email@domain.com');
define('SMTP_PASSWORD', 'your-email-password');
define('SMTP_FROM_EMAIL', 'noreply@your-domain.com');
define('SMTP_FROM_NAME', 'PMS System');

// Security Configuration
define('SESSION_TIMEOUT', 3600); // 1 hour
define('PASSWORD_MIN_LENGTH', 8);
define('ENABLE_2FA', false); // Set to true to enable two-factor authentication

// Billing Configuration
define('WATER_RATE_PER_CUBIC_METER', 25.00); // PHP 25 per cubic meter
define('WATER_BILLING_DAY', 6); // 6th of every month
define('LATE_PAYMENT_PENALTY_RATE', 0.02); // 2% per month
define('GRACE_PERIOD_DAYS', 5); // 5 days grace period

// Transient Configuration
define('TRANSIENT_HOURLY_RATE', 100.00); // PHP 100 per hour for overdue stays
define('TRANSIENT_DEFAULT_CHECKIN_TIME', '14:00'); // 2:00 PM
define('TRANSIENT_DEFAULT_CHECKOUT_TIME', '11:00'); // 11:00 AM

// Parking Configuration
define('PARKING_CAR_MONTHLY_RATE', 2500.00); // PHP 2,500 per month
define('PARKING_MOTORCYCLE_MONTHLY_RATE', 800.00); // PHP 800 per month

// System Configuration
define('TIMEZONE', 'Asia/Manila');
define('DATE_FORMAT', 'Y-m-d');
define('DATETIME_FORMAT', 'Y-m-d H:i:s');
define('CURRENCY_SYMBOL', '₱');
define('CURRENCY_CODE', 'PHP');

// Logging Configuration
define('ENABLE_LOGGING', true);
define('LOG_LEVEL', 'INFO'); // DEBUG, INFO, WARNING, ERROR
define('LOG_PATH', '/var/log/pms/application.log');

// Cron Job Configuration
define('CRON_LOG_PATH', '/var/log/pms/');
define('CRON_ENABLED', true);

// Development/Production Mode
define('ENVIRONMENT', 'production'); // 'development' or 'production'
define('DEBUG_MODE', false); // Set to false in production

// Error Reporting (for production)
if (ENVIRONMENT === 'production') {
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', '/var/log/apache2/php_errors.log');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
}

// Set timezone
date_default_timezone_set(TIMEZONE);

// Session Configuration
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 1); // Only if using HTTPS
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Strict');

// Security Headers (if not set in Apache)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// Auto-start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once __DIR__ . '/database.php';

// Include helper functions
require_once __DIR__ . '/../app/helpers/functions.php';
?>
