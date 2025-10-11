<?php
/**
 * Email Test Script for Azure VM
 * This script will test the email functionality and provide detailed diagnostics
 */

// Include configuration
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/helpers/functions.php';

echo "<h2>Email Configuration Test</h2>";

// Display current configuration
echo "<h3>Current SMTP Configuration:</h3>";
echo "<ul>";
echo "<li><strong>SMTP Host:</strong> " . (defined('SMTP_HOST') ? SMTP_HOST : 'Not defined') . "</li>";
echo "<li><strong>SMTP Port:</strong> " . (defined('SMTP_PORT') ? SMTP_PORT : 'Not defined') . "</li>";
echo "<li><strong>SMTP User:</strong> " . (defined('SMTP_USER') ? SMTP_USER : 'Not defined') . "</li>";
echo "<li><strong>SMTP Pass:</strong> " . (defined('SMTP_PASS') ? (strlen(SMTP_PASS) > 0 ? 'Set (' . strlen(SMTP_PASS) . ' chars)' : 'Empty') : 'Not defined') . "</li>";
echo "<li><strong>SMTP Secure:</strong> " . (defined('SMTP_SECURE') ? SMTP_SECURE : 'Not defined') . "</li>";
echo "<li><strong>From Email:</strong> " . (defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : 'Not defined') . "</li>";
echo "<li><strong>From Name:</strong> " . (defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Not defined') . "</li>";
echo "</ul>";

// Test SMTP connection
echo "<h3>SMTP Connection Test:</h3>";

$host = defined('SMTP_HOST') ? SMTP_HOST : '';
$port = defined('SMTP_PORT') ? (int)SMTP_PORT : 587;
$secure = defined('SMTP_SECURE') ? strtolower(SMTP_SECURE) : 'tls';

echo "<p>Testing connection to <strong>{$host}:{$port}</strong> using <strong>{$secure}</strong>...</p>";

// Test basic socket connection
$remote = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;

$context = stream_context_create([
    'ssl' => [
        'verify_peer' => false,
        'verify_peer_name' => false,
        'allow_self_signed' => true
    ]
]);

$fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);

if (!$fp) {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
    echo "<strong>❌ Connection Failed:</strong><br>";
    echo "Error: {$errstr} (Code: {$errno})<br>";
    echo "This usually means:<br>";
    echo "• Firewall is blocking port {$port}<br>";
    echo "• SMTP server is down<br>";
    echo "• Network connectivity issues<br>";
    echo "</div>";
} else {
    echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
    echo "<strong>✅ Connection Successful!</strong><br>";
    echo "Connected to {$host}:{$port}<br>";
    fclose($fp);
    echo "</div>";
}

// Test email sending
echo "<h3>Email Sending Test:</h3>";

if (isset($_POST['test_email'])) {
    $testEmail = $_POST['test_email'];
    
    if (filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
        echo "<p>Sending test email to <strong>{$testEmail}</strong>...</p>";
        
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

// Show test form
echo "<form method='POST' style='margin: 20px 0;'>";
echo "<label for='test_email'>Enter your email address to test:</label><br>";
echo "<input type='email' name='test_email' id='test_email' placeholder='your-email@example.com' style='padding: 8px; width: 300px; margin: 5px 0;' required>";
echo "<br>";
echo "<button type='submit' style='padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer;'>Send Test Email</button>";
echo "</form>";

// Show Azure VM specific recommendations
echo "<h3>Azure VM Email Setup Recommendations:</h3>";
echo "<div style='background: #f8f9fa; padding: 15px; border-left: 4px solid #007bff;'>";
echo "<h4>Option 1: Use Azure SendGrid (Recommended)</h4>";
echo "<ol>";
echo "<li>Create a SendGrid account at <a href='https://sendgrid.com' target='_blank'>sendgrid.com</a></li>";
echo "<li>Get your API key from SendGrid dashboard</li>";
echo "<li>Update your config.php with SendGrid settings</li>";
echo "</ol>";

echo "<h4>Option 2: Use Gmail with App Password</h4>";
echo "<ol>";
echo "<li>Enable 2-Factor Authentication on your Gmail account</li>";
echo "<li>Generate an App Password: <a href='https://myaccount.google.com/apppasswords' target='_blank'>Google App Passwords</a></li>";
echo "<li>Update SMTP_PASS in config.php with the new App Password</li>";
echo "</ol>";

echo "<h4>Option 3: Use Office 365 SMTP</h4>";
echo "<ol>";
echo "<li>Use your Office 365 email account</li>";
echo "<li>SMTP Host: smtp.office365.com</li>";
echo "<li>Port: 587, Security: TLS</li>";
echo "</ol>";
echo "</div>";

// Show current PHP configuration
echo "<h3>PHP Configuration:</h3>";
echo "<ul>";
echo "<li><strong>PHP Version:</strong> " . PHP_VERSION . "</li>";
echo "<li><strong>OpenSSL:</strong> " . (extension_loaded('openssl') ? 'Enabled' : 'Disabled') . "</li>";
echo "<li><strong>Socket Support:</strong> " . (function_exists('stream_socket_client') ? 'Enabled' : 'Disabled') . "</li>";
echo "<li><strong>Error Reporting:</strong> " . (ini_get('error_reporting') ? 'Enabled' : 'Disabled') . "</li>";
echo "</ul>";

// Show error log location
echo "<h3>Error Logs:</h3>";
echo "<p>Check these locations for error details:</p>";
echo "<ul>";
echo "<li><strong>PHP Error Log:</strong> " . ini_get('error_log') . "</li>";
echo "<li><strong>Apache Error Log:</strong> Usually in /var/log/apache2/error.log (Linux) or Apache logs folder (Windows)</li>";
echo "</ul>";
?>
