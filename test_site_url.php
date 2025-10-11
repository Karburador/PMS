<?php
/**
 * SITE_URL Test Script
 * This script shows the current SITE_URL configuration
 */

require_once __DIR__ . '/config/config.php';

echo "<h2>SITE_URL Configuration Test</h2>";

echo "<h3>Current Configuration:</h3>";
echo "<ul>";
echo "<li><strong>HTTP_HOST:</strong> " . ($_SERVER['HTTP_HOST'] ?? 'Not set') . "</li>";
echo "<li><strong>SCRIPT_NAME:</strong> " . ($_SERVER['SCRIPT_NAME'] ?? 'Not set') . "</li>";
echo "<li><strong>HTTPS:</strong> " . ($_SERVER['HTTPS'] ?? 'Not set') . "</li>";
echo "<li><strong>SITE_URL:</strong> " . (defined('SITE_URL') ? SITE_URL : 'Not defined') . "</li>";
echo "</ul>";

echo "<h3>Test Links:</h3>";
echo "<p>Click these links to test if they work:</p>";
echo "<ul>";
echo "<li><a href='" . SITE_URL . "logout.php' target='_blank'>Logout Link</a></li>";
echo "<li><a href='" . SITE_URL . "login.php' target='_blank'>Login Link</a></li>";
echo "<li><a href='" . SITE_URL . "index.php' target='_blank'>Index Link</a></li>";
echo "</ul>";

echo "<h3>Expected Results:</h3>";
echo "<div style='background: #d1ecf1; padding: 15px; border: 1px solid #bee5eb; border-radius: 5px;'>";
echo "<p><strong>For eleasehub.com:</strong></p>";
echo "<p>SITE_URL should be: <code>https://eleasehub.com/</code></p>";
echo "<p>Logout link should be: <code>https://eleasehub.com/logout.php</code></p>";
echo "</div>";

echo "<h3>Manual Fix (if needed):</h3>";
echo "<p>If SITE_URL is still wrong, manually set it in config.php:</p>";
echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
echo "define('SITE_URL', 'https://eleasehub.com/');";
echo "</pre>";
?>
