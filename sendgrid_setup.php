<?php
/**
 * SendGrid Setup Script
 * This script helps you configure SendGrid for reliable email delivery
 */

echo "<h2>SendGrid Email Setup</h2>";

echo "<h3>Why SendGrid?</h3>";
echo "<div style='background: #d1ecf1; padding: 15px; border: 1px solid #bee5eb; border-radius: 5px;'>";
echo "<ul>";
echo "<li><strong>Cloud-Ready:</strong> Designed specifically for cloud applications</li>";
echo "<li><strong>Reliable:</strong> 99.9% delivery rate</li>";
echo "<li><strong>Free Tier:</strong> 100 emails per day free</li>";
echo "<li><strong>No IP Blocking:</strong> Won't be blocked like Gmail</li>";
echo "<li><strong>Easy Setup:</strong> Simple API key configuration</li>";
echo "</ul>";
echo "</div>";

echo "<h3>Step-by-Step Setup:</h3>";

echo "<h4>Step 1: Create SendGrid Account</h4>";
echo "<ol>";
echo "<li>Go to <a href='https://sendgrid.com' target='_blank'>https://sendgrid.com</a></li>";
echo "<li>Click 'Start for Free'</li>";
echo "<li>Sign up with your email</li>";
echo "<li>Verify your email address</li>";
echo "</ol>";

echo "<h4>Step 2: Get API Key</h4>";
echo "<ol>";
echo "<li>Login to SendGrid dashboard</li>";
echo "<li>Go to Settings → API Keys</li>";
echo "<li>Click 'Create API Key'</li>";
echo "<li>Choose 'Restricted Access'</li>";
echo "<li>Give it a name like 'PMS System'</li>";
echo "<li>Under 'Mail Send', select 'Full Access'</li>";
echo "<li>Click 'Create & View'</li>";
echo "<li><strong>Copy the API key immediately</strong> (you won't see it again)</li>";
echo "</ol>";

echo "<h4>Step 3: Verify Sender Identity</h4>";
echo "<ol>";
echo "<li>Go to Settings → Sender Authentication</li>";
echo "<li>Click 'Verify a Single Sender'</li>";
echo "<li>Enter your email address</li>";
echo "<li>Fill in the required information</li>";
echo "<li>Check your email and click the verification link</li>";
echo "</ol>";

echo "<h4>Step 4: Update Configuration</h4>";
echo "<p>Replace your SMTP settings in <code>config/config.php</code> with:</p>";
echo "<pre style='background: #f8f9fa; padding: 15px; border-radius: 4px; border: 1px solid #dee2e6;'>";
echo "// SendGrid Configuration\n";
echo "define('SMTP_HOST', 'smtp.sendgrid.net');\n";
echo "define('SMTP_PORT', 587);\n";
echo "define('SMTP_USER', 'apikey');\n";
echo "define('SMTP_PASS', 'YOUR_SENDGRID_API_KEY_HERE');\n";
echo "define('SMTP_SECURE', 'tls');\n";
echo "\n";
echo "// Update sender information\n";
echo "define('MAIL_FROM_ADDRESS', 'your-verified-email@yourdomain.com');\n";
echo "define('MAIL_FROM_NAME', 'Property Management System');";
echo "</pre>";

echo "<h3>Quick Configuration Update:</h3>";
echo "<p>If you have your SendGrid API key, you can update the configuration automatically:</p>";

if (isset($_POST['sendgrid_api_key']) && isset($_POST['sender_email'])) {
    $apiKey = trim($_POST['sendgrid_api_key']);
    $senderEmail = trim($_POST['sender_email']);
    
    if (!empty($apiKey) && !empty($senderEmail) && filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
        $configFile = __DIR__ . '/config/config.php';
        $configContent = file_get_contents($configFile);
        
        // Replace SMTP settings
        $newConfig = $configContent;
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_HOST['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_HOST', 'smtp.sendgrid.net');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_PORT['\"]\s*,\s*[^)]*\);/", "define('SMTP_PORT', 587);", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_USER['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_USER', 'apikey');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_PASS['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_PASS', '{$apiKey}');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]SMTP_SECURE['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SMTP_SECURE', 'tls');", $newConfig);
        $newConfig = preg_replace("/define\s*\(\s*['\"]MAIL_FROM_ADDRESS['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('MAIL_FROM_ADDRESS', '{$senderEmail}');", $newConfig);
        
        if (file_put_contents($configFile, $newConfig)) {
            echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
            echo "<strong>✅ Configuration Updated Successfully!</strong><br>";
            echo "SendGrid settings have been applied to your config.php file.";
            echo "</div>";
            
            echo "<h4>Next Steps:</h4>";
            echo "<ol>";
            echo "<li>Test the email functionality</li>";
            echo "<li>Try creating a new tenant</li>";
            echo "<li>Check if welcome emails are sent successfully</li>";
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
        echo "Please provide a valid API key and email address.";
        echo "</div>";
    }
}

echo "<form method='POST' style='margin: 20px 0; padding: 20px; border: 1px solid #dee2e6; border-radius: 5px;'>";
echo "<h4>Auto-Update Configuration:</h4>";
echo "<div style='margin: 10px 0;'>";
echo "<label for='sendgrid_api_key'><strong>SendGrid API Key:</strong></label><br>";
echo "<input type='text' name='sendgrid_api_key' id='sendgrid_api_key' placeholder='SG.xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx' style='width: 100%; padding: 8px; margin: 5px 0;' required>";
echo "<small style='color: #666;'>The API key starts with 'SG.' and is about 69 characters long</small>";
echo "</div>";

echo "<div style='margin: 10px 0;'>";
echo "<label for='sender_email'><strong>Verified Sender Email:</strong></label><br>";
echo "<input type='email' name='sender_email' id='sender_email' placeholder='your-email@yourdomain.com' style='width: 100%; padding: 8px; margin: 5px 0;' required>";
echo "<small style='color: #666;'>This must be the email you verified in SendGrid</small>";
echo "</div>";

echo "<button type='submit' style='padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;'>Update Configuration</button>";
echo "</form>";

echo "<h3>Alternative: Manual Update</h3>";
echo "<p>If the automatic update doesn't work, manually edit <code>config/config.php</code>:</p>";
echo "<ol>";
echo "<li>Open <code>config/config.php</code></li>";
echo "<li>Find the SMTP configuration section</li>";
echo "<li>Replace the values with the SendGrid settings above</li>";
echo "<li>Save the file</li>";
echo "</ol>";

echo "<h3>Testing</h3>";
echo "<p>After updating the configuration:</p>";
echo "<ol>";
echo "<li>Go to <a href='email_fix.php'>Email Fix Page</a></li>";
echo "<li>Send a test email</li>";
echo "<li>Try creating a new tenant</li>";
echo "<li>Check if welcome emails work</li>";
echo "</ol>";
?>
