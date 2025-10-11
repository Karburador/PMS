<?php
/**
 * Email Configuration Fix for Azure VM
 * This script will help diagnose and fix email issues
 */

require_once __DIR__ . '/config/config.php';

echo "<h2>Email Configuration Fix for Azure VM</h2>";

echo "<h3>Current SMTP Configuration:</h3>";
echo "<ul>";
echo "<li><strong>SMTP Host:</strong> " . (defined('SMTP_HOST') ? SMTP_HOST : 'Not defined') . "</li>";
echo "<li><strong>SMTP Port:</strong> " . (defined('SMTP_PORT') ? SMTP_PORT : 'Not defined') . "</li>";
echo "<li><strong>SMTP User:</strong> " . (defined('SMTP_USER') ? SMTP_USER : 'Not defined') . "</li>";
echo "<li><strong>SMTP Pass:</strong> " . (defined('SMTP_PASS') ? (strlen(SMTP_PASS) > 0 ? 'Set (' . strlen(SMTP_PASS) . ' chars)' : 'Empty') : 'Not defined') . "</li>";
echo "<li><strong>SMTP Secure:</strong> " . (defined('SMTP_SECURE') ? SMTP_SECURE : 'Not defined') . "</li>";
echo "</ul>";

echo "<h3>Gmail Issues on Azure VM:</h3>";
echo "<div style='background: #fff3cd; padding: 15px; border: 1px solid #ffeaa7; border-radius: 5px;'>";
echo "<h4>Common Problems:</h4>";
echo "<ul>";
echo "<li><strong>Gmail Security:</strong> Gmail blocks many cloud server IPs</li>";
echo "<li><strong>App Password:</strong> May be expired or incorrect</li>";
echo "<li><strong>2FA Required:</strong> Must have 2-Factor Authentication enabled</li>";
echo "<li><strong>Less Secure Apps:</strong> Gmail disabled this feature</li>";
echo "</ul>";
echo "</div>";

echo "<h3>Quick Solutions:</h3>";

echo "<h4>Option 1: Use SendGrid (Recommended)</h4>";
echo "<div style='background: #d1ecf1; padding: 15px; border: 1px solid #bee5eb; border-radius: 5px;'>";
echo "<p><strong>Why SendGrid:</strong></p>";
echo "<ul>";
echo "<li>Designed for cloud applications</li>";
echo "<li>100 free emails per day</li>";
echo "<li>Reliable delivery</li>";
echo "<li>No IP blocking issues</li>";
echo "</ul>";

echo "<p><strong>Setup Steps:</strong></p>";
echo "<ol>";
echo "<li>Go to <a href='https://sendgrid.com' target='_blank'>sendgrid.com</a></li>";
echo "<li>Sign up for free account</li>";
echo "<li>Get API key from Settings > API Keys</li>";
echo "<li>Verify sender identity</li>";
echo "<li>Update config.php with SendGrid settings</li>";
echo "</ol>";
echo "</div>";

echo "<h4>Option 2: Fix Gmail App Password</h4>";
echo "<div style='background: #f8f9fa; padding: 15px; border: 1px solid #dee2e6; border-radius: 5px;'>";
echo "<p><strong>Steps:</strong></p>";
echo "<ol>";
echo "<li>Go to <a href='https://myaccount.google.com/security' target='_blank'>Google Account Security</a></li>";
echo "<li>Enable 2-Factor Authentication</li>";
echo "<li>Go to <a href='https://myaccount.google.com/apppasswords' target='_blank'>App Passwords</a></li>";
echo "<li>Generate new App Password for 'Mail'</li>";
echo "<li>Update SMTP_PASS in config.php</li>";
echo "</ol>";
echo "</div>";

echo "<h4>Option 3: Use Office 365 SMTP</h4>";
echo "<div style='background: #e6f3ff; padding: 15px; border: 1px solid #b3d9ff; border-radius: 5px;'>";
echo "<p><strong>If you have Office 365:</strong></p>";
echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px;'>";
echo "define('SMTP_HOST', 'smtp.office365.com');\n";
echo "define('SMTP_PORT', 587);\n";
echo "define('SMTP_USER', 'your-office365-email');\n";
echo "define('SMTP_PASS', 'your-office365-password');\n";
echo "define('SMTP_SECURE', 'tls');";
echo "</pre>";
echo "</div>";

// Test current configuration
echo "<h3>Test Current Configuration:</h3>";
if (isset($_POST['test_email'])) {
    $testEmail = $_POST['test_email'];
    
    if (filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
        echo "<p>Sending test email to <strong>{$testEmail}</strong>...</p>";
        
        require_once __DIR__ . '/app/helpers/functions.php';
        
        $subject = "Test Email from PMS System";
        $html = "
        <html>
        <body>
            <h2>Test Email</h2>
            <p>This is a test email from your Property Management System.</p>
            <p><strong>Server:</strong> " . ($_SERVER['HTTP_HOST'] ?? 'Unknown') . "</p>
            <p><strong>Time:</strong> " . date('Y-m-d H:i:s') . "</p>
            <p>If you receive this email, your email configuration is working correctly!</p>
        </body>
        </html>
        ";
        
        $result = sendEmail($testEmail, $subject, $html);
        
        if ($result) {
            echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
            echo "<strong>✅ Email Sent Successfully!</strong><br>";
            echo "Test email has been sent to {$testEmail}";
            echo "</div>";
        } else {
            echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
            echo "<strong>❌ Email Sending Failed!</strong><br>";
            echo "Check the error logs for more details.";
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
echo "<label for='test_email'>Test email sending:</label><br>";
echo "<input type='email' name='test_email' id='test_email' placeholder='your-email@example.com' style='padding: 8px; width: 300px; margin: 5px 0;' required>";
echo "<br>";
echo "<button type='submit' style='padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer;'>Send Test Email</button>";
echo "</form>";

echo "<h3>Quick Fix Scripts:</h3>";
echo "<p>Choose your preferred solution:</p>";
echo "<ul>";
echo "<li><a href='sendgrid_setup.php' target='_blank'>SendGrid Setup Guide</a></li>";
echo "<li><a href='gmail_fix.php' target='_blank'>Gmail App Password Fix</a></li>";
echo "<li><a href='office365_setup.php' target='_blank'>Office 365 Setup</a></li>";
echo "</ul>";
?>
