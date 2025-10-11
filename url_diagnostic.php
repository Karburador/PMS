<?php
/**
 * URL Configuration Diagnostic Script
 * This script helps diagnose URL and path issues on Azure VM
 */

require_once __DIR__ . '/config/config.php';

echo "<h2>URL Configuration Diagnostic</h2>";

echo "<h3>Server Information:</h3>";
echo "<ul>";
echo "<li><strong>HTTP_HOST:</strong> " . ($_SERVER['HTTP_HOST'] ?? 'Not set') . "</li>";
echo "<li><strong>SCRIPT_NAME:</strong> " . ($_SERVER['SCRIPT_NAME'] ?? 'Not set') . "</li>";
echo "<li><strong>REQUEST_URI:</strong> " . ($_SERVER['REQUEST_URI'] ?? 'Not set') . "</li>";
echo "<li><strong>SERVER_NAME:</strong> " . ($_SERVER['SERVER_NAME'] ?? 'Not set') . "</li>";
echo "<li><strong>HTTPS:</strong> " . ($_SERVER['HTTPS'] ?? 'Not set') . "</li>";
echo "<li><strong>SERVER_PORT:</strong> " . ($_SERVER['SERVER_PORT'] ?? 'Not set') . "</li>";
echo "</ul>";

echo "<h3>Configuration Values:</h3>";
echo "<ul>";
echo "<li><strong>SITE_URL:</strong> " . (defined('SITE_URL') ? SITE_URL : 'Not defined') . "</li>";
echo "<li><strong>SITE_NAME:</strong> " . (defined('SITE_NAME') ? SITE_NAME : 'Not defined') . "</li>";
echo "</ul>";

echo "<h3>Path Analysis:</h3>";
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$path = dirname($_SERVER['SCRIPT_NAME'] ?? '');

echo "<ul>";
echo "<li><strong>Detected Protocol:</strong> {$protocol}</li>";
echo "<li><strong>Detected Host:</strong> {$host}</li>";
echo "<li><strong>Detected Path:</strong> {$path}</li>";
echo "</ul>";

echo "<h3>File Existence Check:</h3>";
$files_to_check = [
    'logout.php',
    'login.php',
    'index.php',
    'admin/logout.php',
    'admin/staff_logout.php'
];

echo "<ul>";
foreach ($files_to_check as $file) {
    $full_path = __DIR__ . '/' . $file;
    $exists = file_exists($full_path);
    $status = $exists ? '✅ Exists' : '❌ Missing';
    echo "<li><strong>{$file}:</strong> {$status}</li>";
}
echo "</ul>";

echo "<h3>URL Generation Test:</h3>";
echo "<p>Testing different URL generation methods:</p>";

// Method 1: Current SITE_URL
echo "<p><strong>Method 1 (SITE_URL):</strong> " . SITE_URL . "logout.php</p>";

// Method 2: Manual construction
$manual_url = $protocol . '://' . $host . '/logout.php';
echo "<p><strong>Method 2 (Manual):</strong> {$manual_url}</p>";

// Method 3: Relative path
echo "<p><strong>Method 3 (Relative):</strong> ./logout.php</p>";

// Method 4: Absolute path from root
echo "<p><strong>Method 4 (Absolute):</strong> /logout.php</p>";

echo "<h3>Test Links:</h3>";
echo "<p>Click these links to test which one works:</p>";
echo "<ul>";
echo "<li><a href='" . SITE_URL . "logout.php' target='_blank'>SITE_URL logout</a></li>";
echo "<li><a href='{$manual_url}' target='_blank'>Manual logout</a></li>";
echo "<li><a href='./logout.php' target='_blank'>Relative logout</a></li>";
echo "<li><a href='/logout.php' target='_blank'>Absolute logout</a></li>";
echo "</ul>";

echo "<h3>Recommended Fix:</h3>";
echo "<div style='background: #d1ecf1; padding: 15px; border: 1px solid #bee5eb; border-radius: 5px;'>";

if ($host === 'eleasehub.com') {
    echo "<p><strong>For eleasehub.com:</strong></p>";
    echo "<p>Update your config.php with:</p>";
    echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
    echo "define('SITE_URL', 'https://eleasehub.com/');";
    echo "</pre>";
} else {
    echo "<p><strong>For your current domain ({$host}):</strong></p>";
    echo "<p>Update your config.php with:</p>";
    echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
    echo "define('SITE_URL', '{$protocol}://{$host}/');";
    echo "</pre>";
}

echo "</div>";

echo "<h3>Quick Fix Script:</h3>";
echo "<p>If you want to automatically fix the SITE_URL, run this:</p>";
echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
echo "<?php\n";
echo "// Quick fix for SITE_URL\n";
echo "file_put_contents('config/config.php', \n";
echo "    str_replace(\n";
echo "        \"define('SITE_URL', '\" . SITE_URL . \"');\",\n";
echo "        \"define('SITE_URL', '{$protocol}://{$host}/');\",\n";
echo "        file_get_contents('config/config.php')\n";
echo "    )\n";
echo ");\n";
echo "echo 'SITE_URL updated successfully!';\n";
echo "?>";
echo "</pre>";
?>
