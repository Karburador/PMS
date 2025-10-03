<?php
/**
 * eLease - User Logout
 * Handles user logout and session cleanup
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Log the logout action if user is logged in
if (function_exists('isLoggedIn') && isLoggedIn()) {
    if (function_exists('logAction')) {
        logAction($_SESSION['user_id'], 'logout', 'users', $_SESSION['user_id'], 'User logged out');
    }
}

// Clear all session variables
$_SESSION = array();

// Delete the session cookie with proper parameters
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Clear any output buffer
if (ob_get_level()) {
    ob_end_clean();
}

// Redirect to login page with proper headers
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
header("Location: " . SITE_URL . "login.php");
exit;
?>
