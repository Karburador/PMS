<?php
/**
 * Quick Fix for SITE_URL Configuration
 * This script automatically fixes the SITE_URL for your Azure VM deployment
 */

echo "<h2>SITE_URL Auto-Fix</h2>";

// Detect the correct URL
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

// Determine the correct SITE_URL
if ($host === 'eleasehub.com') {
    $new_site_url = 'https://eleasehub.com/';
} else {
    $new_site_url = $protocol . '://' . $host . '/';
}

echo "<p><strong>Detected Host:</strong> {$host}</p>";
echo "<p><strong>New SITE_URL:</strong> {$new_site_url}</p>";

// Read current config
$config_file = __DIR__ . '/config/config.php';
$config_content = file_get_contents($config_file);

if ($config_content === false) {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
    echo "<strong>❌ Error:</strong> Could not read config.php file";
    echo "</div>";
    exit;
}

// Find and replace SITE_URL definition
$pattern = "/define\s*\(\s*['\"]SITE_URL['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/";
$replacement = "define('SITE_URL', '{$new_site_url}');";

$new_config_content = preg_replace($pattern, $replacement, $config_content);

if ($new_config_content === $config_content) {
    echo "<div style='color: orange; padding: 10px; border: 1px solid orange; background: #fff3cd;'>";
    echo "<strong>⚠️ Warning:</strong> SITE_URL definition not found or already correct";
    echo "</div>";
} else {
    // Write the updated config
    if (file_put_contents($config_file, $new_config_content)) {
        echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
        echo "<strong>✅ Success!</strong> SITE_URL has been updated to: {$new_site_url}";
        echo "</div>";
        
        echo "<h3>Next Steps:</h3>";
        echo "<ol>";
        echo "<li>Test the logout functionality</li>";
        echo "<li>Clear your browser cache if needed</li>";
        echo "<li>Try logging out again</li>";
        echo "</ol>";
        
        echo "<h3>Test Logout:</h3>";
        echo "<p><a href='{$new_site_url}logout.php' target='_blank' style='padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 4px;'>Test Logout Link</a></p>";
        
    } else {
        echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
        echo "<strong>❌ Error:</strong> Could not write to config.php file. Check file permissions.";
        echo "</div>";
    }
}

echo "<h3>Current Configuration:</h3>";
echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
echo "Protocol: {$protocol}\n";
echo "Host: {$host}\n";
echo "SITE_URL: {$new_site_url}";
echo "</pre>";

echo "<h3>Manual Fix (if automatic fix failed):</h3>";
echo "<p>Open <code>config/config.php</code> and find this line:</p>";
echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
echo "define('SITE_URL', '...');";
echo "</pre>";
echo "<p>Replace it with:</p>";
echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
echo "define('SITE_URL', '{$new_site_url}');";
echo "</pre>";
?>
