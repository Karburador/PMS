<?php
/**
 * Logout from Staff Dashboard
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Start session
session_start();

// Log the logout action if user is logged in
if (function_exists('isLoggedIn') && isLoggedIn()) {
    if (function_exists('logAction')) {
        logAction($_SESSION['user_id'], 'logout', 'users', $_SESSION['user_id'], 'Staff user logged out');
    }
}

// Clear all session variables
$_SESSION = array();

// Delete the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Redirect to login
header("Location: " . SITE_URL . "login.php");
exit;
?>
