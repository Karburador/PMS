<?php
/**
 * Gmail SMTP Connection Test
 * Tests the current Gmail SMTP configuration
 */

require_once __DIR__ . '/config/config.php';

echo "<h2>Gmail SMTP Connection Test</h2>";

echo "<h3>Current Configuration:</h3>";
echo "<ul>";
echo "<li><strong>SMTP Host:</strong> " . (defined('SMTP_HOST') ? SMTP_HOST : 'Not defined') . "</li>";
echo "<li><strong>SMTP Port:</strong> " . (defined('SMTP_PORT') ? SMTP_PORT : 'Not defined') . "</li>";
echo "<li><strong>SMTP User:</strong> " . (defined('SMTP_USER') ? SMTP_USER : 'Not defined') . "</li>";
echo "<li><strong>SMTP Pass:</strong> " . (defined('SMTP_PASS') ? (strlen(SMTP_PASS) > 0 ? 'Set (' . strlen(SMTP_PASS) . ' chars)' : 'Empty') : 'Not defined') . "</li>";
echo "<li><strong>SMTP Secure:</strong> " . (defined('SMTP_SECURE') ? SMTP_SECURE : 'Not defined') . "</li>";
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
    
    // Try to read initial response
    $response = fgets($fp, 515);
    echo "Server response: " . trim($response) . "<br>";
    
    fclose($fp);
    echo "</div>";
}

// Test email sending
echo "<h3>Email Sending Test:</h3>";

if (isset($_POST['test_email'])) {
    $testEmail = $_POST['test_email'];
    
    if (filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
        echo "<p>Sending test email to <strong>{$testEmail}</strong>...</p>";
        
        require_once __DIR__ . '/app/helpers/functions.php';
        
        $subject = "Gmail SMTP Test from PMS";
        $html = "
        <html>
        <body>
            <h2>Gmail SMTP Test</h2>
            <p>This is a test email from your Property Management System.</p>
            <p><strong>Server:</strong> " . ($_SERVER['HTTP_HOST'] ?? 'Unknown') . "</p>
            <p><strong>Time:</strong> " . date('Y-m-d H:i:s') . "</p>
            <p><strong>SMTP:</strong> Gmail (smtp.gmail.com:587)</p>
            <p>If you receive this email, your Gmail SMTP is working!</p>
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
            echo "The SMTP connection works, but authentication or sending failed.<br>";
            echo "This usually means:<br>";
            echo "• App Password is incorrect or expired<br>";
            echo "• Gmail account security settings<br>";
            echo "• Gmail is blocking your Azure VM IP<br>";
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
echo "<label for='test_email'>Enter your email to test:</label><br>";
echo "<input type='email' name='test_email' id='test_email' placeholder='your-email@example.com' style='padding: 8px; width: 300px; margin: 5px 0;' required>";
echo "<br>";
echo "<button type='submit' style='padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer;'>Send Test Email</button>";
echo "</form>";

echo "<h3>Next Steps:</h3>";
echo "<div style='background: #d1ecf1; padding: 15px; border: 1px solid #bee5eb; border-radius: 5px;'>";
echo "<p><strong>If connection fails:</strong></p>";
echo "<ul>";
echo "<li>Check if port 587 is open on your Azure VM</li>";
echo "<li>Verify firewall settings</li>";
echo "<li>Check network connectivity</li>";
echo "</ul>";

echo "<p><strong>If connection works but email fails:</strong></p>";
echo "<ul>";
echo "<li>Generate a new Gmail App Password</li>";
echo "<li>Make sure 2-Factor Authentication is enabled</li>";
echo "<li>Try a different Gmail account</li>";
echo "<li>Contact Gmail support for IP whitelisting</li>";
echo "</ul>";
echo "</div>";

echo "<h3>Quick Fix Tools:</h3>";
echo "<ul>";
echo "<li><a href='gmail_troubleshoot.php' target='_blank'>Complete Gmail Troubleshooting</a></li>";
echo "<li><a href='gmail_fix.php' target='_blank'>Quick Gmail Fix</a></li>";
echo "<li><a href='sendgrid_setup.php' target='_blank'>SendGrid Alternative</a></li>";
echo "</ul>";
?>
