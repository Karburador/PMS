<?php
/**
 * Gmail SMTP Troubleshooting for Azure VM
 * Comprehensive fix for Gmail email issues
 */

require_once __DIR__ . '/config/config.php';

echo "<h2>Gmail SMTP Troubleshooting for Azure VM</h2>";

echo "<h3>Current Gmail Configuration:</h3>";
echo "<ul>";
echo "<li><strong>SMTP Host:</strong> " . (defined('SMTP_HOST') ? SMTP_HOST : 'Not defined') . "</li>";
echo "<li><strong>SMTP Port:</strong> " . (defined('SMTP_PORT') ? SMTP_PORT : 'Not defined') . "</li>";
echo "<li><strong>SMTP User:</strong> " . (defined('SMTP_USER') ? SMTP_USER : 'Not defined') . "</li>";
echo "<li><strong>SMTP Pass:</strong> " . (defined('SMTP_PASS') ? (strlen(SMTP_PASS) > 0 ? 'Set (' . strlen(SMTP_PASS) . ' chars)' : 'Empty') : 'Not defined') . "</li>";
echo "<li><strong>SMTP Secure:</strong> " . (defined('SMTP_SECURE') ? SMTP_SECURE : 'Not defined') . "</li>";
echo "</ul>";

// Check if configuration looks correct
$issues = [];
if (!defined('SMTP_HOST') || SMTP_HOST !== 'smtp.gmail.com') {
    $issues[] = "SMTP_HOST should be 'smtp.gmail.com'";
}
if (!defined('SMTP_PORT') || SMTP_PORT != 587) {
    $issues[] = "SMTP_PORT should be 587";
}
if (!defined('SMTP_USER') || !filter_var(SMTP_USER, FILTER_VALIDATE_EMAIL)) {
    $issues[] = "SMTP_USER should be a valid Gmail address";
}
if (!defined('SMTP_PASS') || strlen(SMTP_PASS) !== 16) {
    $issues[] = "SMTP_PASS should be a 16-character App Password";
}
if (!defined('SMTP_SECURE') || SMTP_SECURE !== 'tls') {
    $issues[] = "SMTP_SECURE should be 'tls'";
}

if (!empty($issues)) {
    echo "<div style='background: #fff3cd; padding: 15px; border: 1px solid #ffeaa7; border-radius: 5px;'>";
    echo "<h4>⚠️ Configuration Issues Found:</h4>";
    echo "<ul>";
    foreach ($issues as $issue) {
        echo "<li>{$issue}</li>";
    }
    echo "</ul>";
    echo "</div>";
} else {
    echo "<div style='background: #d1ecf1; padding: 15px; border: 1px solid #bee5eb; border-radius: 5px;'>";
    echo "<h4>✅ Configuration looks correct!</h4>";
    echo "<p>Your Gmail SMTP configuration appears to be properly set up.</p>";
    echo "</div>";
}

echo "<h3>Step-by-Step Gmail Fix:</h3>";

echo "<h4>Step 1: Verify Gmail Account Settings</h4>";
echo "<div style='background: #f8f9fa; padding: 15px; border: 1px solid #dee2e6; border-radius: 5px;'>";
echo "<ol>";
echo "<li>Go to <a href='https://myaccount.google.com/security' target='_blank'>Google Account Security</a></li>";
echo "<li>Make sure <strong>2-Step Verification</strong> is enabled</li>";
echo "<li>If not enabled, click 'Get Started' and follow the setup</li>";
echo "<li>You'll need a phone number for verification</li>";
echo "</ol>";
echo "</div>";

echo "<h4>Step 2: Generate New App Password</h4>";
echo "<div style='background: #f8f9fa; padding: 15px; border: 1px solid #dee2e6; border-radius: 5px;'>";
echo "<ol>";
echo "<li>Go to <a href='https://myaccount.google.com/apppasswords' target='_blank'>App Passwords</a></li>";
echo "<li>Select 'Mail' from the dropdown</li>";
echo "<li>Select 'Other (Custom name)'</li>";
echo "<li>Enter 'PMS Azure VM' as the name</li>";
echo "<li>Click 'Generate'</li>";
echo "<li><strong>Copy the 16-character password</strong> (format: xxxx xxxx xxxx xxxx)</li>";
echo "<li>This password is only shown once!</li>";
echo "</ol>";
echo "</div>";

echo "<h4>Step 3: Update Configuration</h4>";
if (isset($_POST['update_gmail_config'])) {
    $appPassword = trim($_POST['app_password']);
    $gmailAddress = trim($_POST['gmail_address']);
    
    if (!empty($appPassword) && !empty($gmailAddress) && filter_var($gmailAddress, FILTER_VALIDATE_EMAIL)) {
        $configFile = __DIR__ . '/config/config.php';
        $configContent = file_get_contents($configFile);
        
        // Update Gmail configuration
        $newConfig = $configContent;
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_HOST['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_HOST', 'smtp.gmail.com');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_PORT['\"]\s*,\s*[^)]*\);/", "define('SMTP_PORT', 587);", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_USER['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_USER', '{$gmailAddress}');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_PASS['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_PASS', '{$appPassword}');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_SECURE['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_SECURE', 'tls');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]MAIL_FROM_ADDRESS['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('MAIL_FROM_ADDRESS', '{$gmailAddress}');", $newConfig);
        
        if (file_put_contents($configFile, $newConfig)) {
            echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
            echo "<strong>✅ Gmail Configuration Updated Successfully!</strong><br>";
            echo "Your Gmail SMTP settings have been updated.";
            echo "</div>";
            
            echo "<h4>Next Steps:</h4>";
            echo "<ol>";
            echo "<li>Test the email functionality below</li>";
            echo "<li>Try creating a new tenant</li>";
            echo "<li>Check if welcome emails are sent</li>";
            echo "</ol>";
        } else {
            echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
            echo "<strong>❌ Failed to Update Configuration</strong><br>";
            echo "Please check file permissions or update config.php manually.";
            echo "</div>";
        }
    } else {
        echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
        echo "<strong>❌ Invalid Input</strong><br>";
        echo "Please provide a valid Gmail address and 16-character App Password.";
        echo "</div>";
    }
}

echo "<form method='POST' style='margin: 20px 0; padding: 20px; border: 1px solid #dee2e6; border-radius: 5px;'>";
echo "<h4>Update Gmail Configuration:</h4>";

echo "<div style='margin: 10px 0;'>";
echo "<label for='gmail_address'><strong>Gmail Address:</strong></label><br>";
echo "<input type='email' name='gmail_address' id='gmail_address' placeholder='your-email@gmail.com' style='width: 100%; padding: 8px; margin: 5px 0;' required>";
echo "<small style='color: #666;'>The Gmail address you want to send emails from</small>";
echo "</div>";

echo "<div style='margin: 10px 0;'>";
echo "<label for='app_password'><strong>App Password:</strong></label><br>";
echo "<input type='text' name='app_password' id='app_password' placeholder='xxxx xxxx xxxx xxxx' style='width: 100%; padding: 8px; margin: 5px 0;' required>";
echo "<small style='color: #666;'>The 16-character App Password from Google (with or without spaces)</small>";
echo "</div>";

echo "<button type='submit' name='update_gmail_config' style='padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer;'>Update Gmail Configuration</button>";
echo "</form>";

echo "<h3>Test Email Functionality:</h3>";
if (isset($_POST['test_email'])) {
    $testEmail = $_POST['test_email'];
    
    if (filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
        echo "<p>Sending test email to <strong>{$testEmail}</strong>...</p>";
        
        require_once __DIR__ . '/app/helpers/functions.php';
        
        $subject = "Test Email from PMS System (Gmail SMTP)";
        $html = "
        <html>
        <body>
            <h2>Gmail SMTP Test</h2>
            <p>This is a test email from your Property Management System using Gmail SMTP.</p>
            <p><strong>Server:</strong> " . ($_SERVER['HTTP_HOST'] ?? 'Unknown') . "</p>
            <p><strong>Time:</strong> " . date('Y-m-d H:i:s') . "</p>
            <p><strong>SMTP:</strong> Gmail (smtp.gmail.com:587)</p>
            <p>If you receive this email, your Gmail SMTP configuration is working correctly!</p>
        </body>
        </html>
        ";
        
        $result = sendEmail($testEmail, $subject, $html);
        
        if ($result) {
            echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
            echo "<strong>✅ Email Sent Successfully!</strong><br>";
            echo "Test email has been sent to {$testEmail} using Gmail SMTP.";
            echo "</div>";
        } else {
            echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
            echo "<strong>❌ Email Sending Failed!</strong><br>";
            echo "Gmail SMTP is still not working. Check the error logs or try the troubleshooting steps below.";
            echo "</div>";
        }
    } else {
        echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
        echo "<strong>❌ Invalid Email Address!</strong><br>";
        echo "Please enter a valid email address.";
        echo "</div>";
    }
}

echo "<form method='POST' style='margin: 20px 0;'>";
echo "<label for='test_email'>Test Gmail SMTP:</label><br>";
echo "<input type='email' name='test_email' id='test_email' placeholder='your-email@example.com' style='padding: 8px; width: 300px; margin: 5px 0;' required>";
echo "<br>";
echo "<button type='submit' style='padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;'>Send Test Email</button>";
echo "</form>";

echo "<h3>Common Gmail Issues on Azure VM:</h3>";
echo "<div style='background: #fff3cd; padding: 15px; border: 1px solid #ffeaa7; border-radius: 5px;'>";
echo "<h4>Issue 1: IP Blocking</h4>";
echo "<p>Gmail may block Azure VM IPs. Solutions:</p>";
echo "<ul>";
echo "<li>Try using a different Gmail account</li>";
echo "<li>Contact Gmail support to whitelist your IP</li>";
echo "<li>Use a VPN service</li>";
echo "</ul>";

echo "<h4>Issue 2: App Password Format</h4>";
echo "<p>Make sure your App Password is exactly 16 characters:</p>";
echo "<ul>";
echo "<li>Format: xxxx xxxx xxxx xxxx (with spaces)</li>";
echo "<li>Or: xxxxxxxxxxxxxxxx (without spaces)</li>";
echo "<li>No special characters or extra characters</li>";
echo "</ul>";

echo "<h4>Issue 3: 2FA Not Enabled</h4>";
echo "<p>Two-Factor Authentication must be enabled:</p>";
echo "<ul>";
echo "<li>Go to Google Account Security</li>";
echo "<li>Enable 2-Step Verification</li>";
echo "<li>Then generate App Password</li>";
echo "</ul>";
echo "</div>";

echo "<h3>Manual Configuration (if automatic update fails):</h3>";
echo "<p>If the automatic update doesn't work, manually edit <code>config/config.php</code>:</p>";
echo "<pre style='background: #f8f9fa; padding: 15px; border-radius: 4px; border: 1px solid #dee2e6;'>";
echo "// Gmail SMTP Configuration\n";
echo "define('SMTP_HOST', 'smtp.gmail.com');\n";
echo "define('SMTP_PORT', 587);\n";
echo "define('SMTP_USER', 'your-email@gmail.com');\n";
echo "define('SMTP_PASS', 'your-16-char-app-password');\n";
echo "define('SMTP_SECURE', 'tls');\n";
echo "\n";
echo "// Update sender information\n";
echo "define('MAIL_FROM_ADDRESS', 'your-email@gmail.com');\n";
echo "define('MAIL_FROM_NAME', 'Property Management System');";
echo "</pre>";

echo "<h3>If Gmail Still Doesn't Work:</h3>";
echo "<div style='background: #f8d7da; padding: 15px; border: 1px solid #f5c6cb; border-radius: 5px;'>";
echo "<p><strong>Gmail has strict security policies for cloud servers.</strong></p>";
echo "<p>If you continue having issues after trying all the above steps:</p>";
echo "<ul>";
echo "<li>Consider using SendGrid as a backup solution</li>";
echo "<li>Contact Gmail support for IP whitelisting</li>";
echo "<li>Use a different email service provider</li>";
echo "</ul>";
echo "</div>";
?>