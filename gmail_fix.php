<?php
/**
 * Gmail SMTP Fix Script
 * This script helps fix Gmail SMTP issues on Azure VM
 */

echo "<h2>Gmail SMTP Fix for Azure VM</h2>";

echo "<h3>Why Gmail Fails on Azure VM:</h3>";
echo "<div style='background: #fff3cd; padding: 15px; border: 1px solid #ffeaa7; border-radius: 5px;'>";
echo "<ul>";
echo "<li><strong>IP Blocking:</strong> Gmail blocks many cloud server IPs</li>";
echo "<li><strong>Security Policies:</strong> Gmail has strict security for third-party apps</li>";
echo "<li><strong>App Passwords:</strong> Must use App Passwords, not regular passwords</li>";
echo "<li><strong>2FA Required:</strong> Two-Factor Authentication must be enabled</li>";
echo "</ul>";
echo "</div>";

echo "<h3>Step-by-Step Gmail Fix:</h3>";

echo "<h4>Step 1: Enable 2-Factor Authentication</h4>";
echo "<ol>";
echo "<li>Go to <a href='https://myaccount.google.com/security' target='_blank'>Google Account Security</a></li>";
echo "<li>Find '2-Step Verification'</li>";
echo "<li>Click 'Get Started' if not already enabled</li>";
echo "<li>Follow the setup process</li>";
echo "</ol>";

echo "<h4>Step 2: Generate App Password</h4>";
echo "<ol>";
echo "<li>Go to <a href='https://myaccount.google.com/apppasswords' target='_blank'>App Passwords</a></li>";
echo "<li>Select 'Mail' from the dropdown</li>";
echo "<li>Select 'Other (Custom name)'</li>";
echo "<li>Enter 'PMS System' as the name</li>";
echo "<li>Click 'Generate'</li>";
echo "<li><strong>Copy the 16-character password</strong> (it looks like: xxxx xxxx xxxx xxxx)</li>";
echo "</ol>";

echo "<h4>Step 3: Update Configuration</h4>";
echo "<p>Replace your SMTP_PASS in <code>config/config.php</code> with the new App Password:</p>";

if (isset($_POST['gmail_app_password'])) {
    $appPassword = trim($_POST['gmail_app_password']);
    
    if (!empty($appPassword) && strlen($appPassword) >= 16) {
        $configFile = __DIR__ . '/config/config.php';
        $configContent = file_get_contents($configFile);
        
        // Replace SMTP_PASS
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_PASS['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_PASS', '{$appPassword}');", $configContent);
        
        if (file_put_contents($configFile, $newConfig)) {
            echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
            echo "<strong>✅ Gmail App Password Updated!</strong><br>";
            echo "The SMTP_PASS has been updated in your config.php file.";
            echo "</div>";
            
            echo "<h4>Next Steps:</h4>";
            echo "<ol>";
            echo "<li>Test the email functionality</li>";
            echo "<li>Try creating a new tenant</li>";
            echo "<li>If it still fails, consider using SendGrid instead</li>";
            echo "</ol>";
        } else {
            echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
            echo "<strong>❌ Failed to Update Configuration</strong><br>";
            echo "Please update config.php manually.";
            echo "</div>";
        }
    } else {
        echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
        echo "<strong>❌ Invalid App Password</strong><br>";
        echo "App Password should be 16 characters long (like: xxxx xxxx xxxx xxxx)";
        echo "</div>";
    }
}

echo "<form method='POST' style='margin: 20px 0; padding: 20px; border: 1px solid #dee2e6; border-radius: 5px;'>";
echo "<h4>Update Gmail App Password:</h4>";
echo "<div style='margin: 10px 0;'>";
echo "<label for='gmail_app_password'><strong>Gmail App Password:</strong></label><br>";
echo "<input type='text' name='gmail_app_password' id='gmail_app_password' placeholder='xxxx xxxx xxxx xxxx' style='width: 100%; padding: 8px; margin: 5px 0;' required>";
echo "<small style='color: #666;'>The 16-character App Password from Google (with or without spaces)</small>";
echo "</div>";

echo "<button type='submit' style='padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer;'>Update App Password</button>";
echo "</form>";

echo "<h3>Current Gmail Configuration:</h3>";
require_once __DIR__ . '/config/config.php';

echo "<ul>";
echo "<li><strong>SMTP Host:</strong> " . (defined('SMTP_HOST') ? SMTP_HOST : 'Not defined') . "</li>";
echo "<li><strong>SMTP Port:</strong> " . (defined('SMTP_PORT') ? SMTP_PORT : 'Not defined') . "</li>";
echo "<li><strong>SMTP User:</strong> " . (defined('SMTP_USER') ? SMTP_USER : 'Not defined') . "</li>";
echo "<li><strong>SMTP Pass Length:</strong> " . (defined('SMTP_PASS') ? strlen(SMTP_PASS) . ' characters' : 'Not defined') . "</li>";
echo "<li><strong>SMTP Secure:</strong> " . (defined('SMTP_SECURE') ? SMTP_SECURE : 'Not defined') . "</li>";
echo "</ul>";

if (defined('SMTP_PASS') && strlen(SMTP_PASS) === 16) {
    echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
    echo "<strong>✅ Password length looks correct for Gmail App Password (16 characters)</strong>";
    echo "</div>";
} else {
    echo "<div style='color: orange; padding: 10px; border: 1px solid orange; background: #fff3cd;'>";
    echo "<strong>⚠️ Password length doesn't match Gmail App Password format (should be 16 characters)</strong>";
    echo "</div>";
}

echo "<h3>If Gmail Still Doesn't Work:</h3>";
echo "<div style='background: #f8d7da; padding: 15px; border: 1px solid #f5c6cb; border-radius: 5px;'>";
echo "<p><strong>Gmail often blocks cloud servers even with correct App Passwords.</strong></p>";
echo "<p>If you continue having issues, we recommend switching to SendGrid:</p>";
echo "<ul>";
echo "<li><a href='sendgrid_setup.php' target='_blank'>SendGrid Setup Guide</a></li>";
echo "<li>More reliable for cloud applications</li>";
echo "<li>100 free emails per day</li>";
echo "<li>No IP blocking issues</li>";
echo "</ul>";
echo "</div>";

echo "<h3>Testing:</h3>";
echo "<p>After updating the App Password:</p>";
echo "<ol>";
echo "<li>Go to <a href='email_fix.php'>Email Fix Page</a></li>";
echo "<li>Send a test email</li>";
echo "<li>Try creating a new tenant</li>";
echo "<li>Check if welcome emails work</li>";
echo "</ol>";
?>
