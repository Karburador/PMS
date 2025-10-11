<?php
/**
 * SendGrid Email Configuration Template
 * Copy these settings to your config.php file
 */

// SendGrid Configuration (Recommended for Azure VM)
define('SMTP_HOST', 'smtp.sendgrid.net');
define('SMTP_PORT', 587);
define('SMTP_USER', 'apikey'); // Always use 'apikey' for SendGrid
define('SMTP_PASS', 'YOUR_SENDGRID_API_KEY_HERE'); // Replace with your actual SendGrid API key
define('SMTP_SECURE', 'tls');

// Alternative: SendGrid with SSL
// define('SMTP_HOST', 'smtp.sendgrid.net');
// define('SMTP_PORT', 465);
// define('SMTP_USER', 'apikey');
// define('SMTP_PASS', 'YOUR_SENDGRID_API_KEY_HERE');
// define('SMTP_SECURE', 'ssl');

// Update these as well
define('MAIL_FROM_ADDRESS', 'your-email@yourdomain.com'); // Use your verified sender email
define('MAIL_FROM_NAME', 'Your Property Management System');

/*
SETUP INSTRUCTIONS:

1. Create SendGrid Account:
   - Go to https://sendgrid.com
   - Sign up for a free account (100 emails/day free)

2. Get API Key:
   - Go to Settings > API Keys
   - Create API Key with "Mail Send" permissions
   - Copy the API key

3. Verify Sender Identity:
   - Go to Settings > Sender Authentication
   - Verify Single Sender (for testing) or Domain Authentication (for production)
   - Use the verified email as MAIL_FROM_ADDRESS

4. Update config.php:
   - Replace the SMTP settings above with these SendGrid settings
   - Replace YOUR_SENDGRID_API_KEY_HERE with your actual API key
   - Replace your-email@yourdomain.com with your verified sender email

5. Test:
   - Run test_email.php to verify the configuration works
*/
?>
