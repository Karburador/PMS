<?php
/**
 * PMS(lease) Property Management System - Installation Script
 * This script sets up the database and initial configuration
 */

// Prevent direct access if already installed
if (file_exists('config.php')) {
    $config_exists = true;
} else {
    $config_exists = false;
}

$error = '';
$success = '';
$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;

// Store form data in session for multi-step process
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Handle form submissions
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get step from POST data or URL
    $current_step = isset($_POST['step']) ? (int)$_POST['step'] : $step;
    
    if ($current_step === 1) {
        // Database configuration
        $db_host = trim($_POST['db_host'] ?? '');
        $db_name = trim($_POST['db_name'] ?? '');
        $db_user = trim($_POST['db_user'] ?? '');
        $db_pass = trim($_POST['db_pass'] ?? '');
        $site_url = trim($_POST['site_url'] ?? '');
        $admin_email = trim($_POST['admin_email'] ?? '');
        $admin_password = trim($_POST['admin_password'] ?? '');
        
        // Validate required fields
        $required_fields = [
            'Database Host' => $db_host,
            'Database Name' => $db_name,
            'Database Username' => $db_user,
            'Site URL' => $site_url,
            'Admin Email' => $admin_email,
            'Admin Password' => $admin_password
        ];
        
        $missing_fields = [];
        foreach ($required_fields as $field_name => $field_value) {
            if (empty($field_value)) {
                $missing_fields[] = $field_name;
            }
        }
        
        if (!empty($missing_fields)) {
            $error = 'Missing required fields: ' . implode(', ', $missing_fields);
        } else {
            // Store database config in session
            $_SESSION['install_data'] = [
                'db_host' => $db_host,
                'db_name' => $db_name,
                'db_user' => $db_user,
                'db_pass' => $db_pass,
                'site_url' => $site_url,
                'admin_email' => $admin_email,
                'admin_password' => $admin_password
            ];
            $step = 2; // Move to email configuration step
        }
    } elseif ($current_step === 2) {
        // Email configuration
        $mail_from_address = trim($_POST['mail_from_address'] ?? '');
        $mail_from_name = trim($_POST['mail_from_name'] ?? '');
        $smtp_host = trim($_POST['smtp_host'] ?? '');
        $smtp_port = trim($_POST['smtp_port'] ?? '');
        $smtp_user = trim($_POST['smtp_user'] ?? '');
        $smtp_pass = trim($_POST['smtp_pass'] ?? '');
        $smtp_secure = trim($_POST['smtp_secure'] ?? '');
        
        // Validate email configuration fields
        $email_required_fields = [
            'From Email Address' => $mail_from_address,
            'From Name' => $mail_from_name,
            'SMTP Host' => $smtp_host,
            'SMTP Port' => $smtp_port,
            'SMTP Username' => $smtp_user,
            'SMTP Password' => $smtp_pass
        ];
        
        $missing_email_fields = [];
        foreach ($email_required_fields as $field_name => $field_value) {
            if (empty($field_value)) {
                $missing_email_fields[] = $field_name;
            }
        }
        
        if (!empty($missing_email_fields)) {
            $error = 'Missing email configuration fields: ' . implode(', ', $missing_email_fields);
        } else {
            // Store email config in session
            $_SESSION['install_data']['email'] = [
                'mail_from_address' => $mail_from_address,
                'mail_from_name' => $mail_from_name,
                'smtp_host' => $smtp_host,
                'smtp_port' => $smtp_port,
                'smtp_user' => $smtp_user,
                'smtp_pass' => $smtp_pass,
                'smtp_secure' => $smtp_secure
            ];
            
            // Proceed with installation
            $install_data = $_SESSION['install_data'];
            $db_host = $install_data['db_host'];
            $db_name = $install_data['db_name'];
            $db_user = $install_data['db_user'];
            $db_pass = $install_data['db_pass'];
            $site_url = $install_data['site_url'];
            $admin_email = $install_data['admin_email'];
            $admin_password = $install_data['admin_password'];
            
            // Test database connection
            try {
                $pdo = new PDO("mysql:host=$db_host;charset=utf8mb4", $db_user, $db_pass);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                
                // Create database if it doesn't exist
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo->exec("USE `$db_name`");
                
                // Read and execute schema
                $schema = file_get_contents('schema.sql');
                if ($schema === false) {
                    throw new Exception('Could not read schema.sql file');
                }
                
                // Clean up schema content
                $schema = preg_replace('/--.*$/m', '', $schema); // Remove comments
                $schema = preg_replace('/\/\*.*?\*\//s', '', $schema); // Remove block comments
                
                // Split schema into individual statements
                $statements = array_filter(array_map('trim', explode(';', $schema)));
                
                foreach ($statements as $statement) {
                    if (!empty($statement) && !preg_match('/^\s*$/', $statement)) {
                        try {
                            $pdo->exec($statement);
                        } catch (PDOException $e) {
                            // Skip duplicate key errors and other non-critical errors
                            if (strpos($e->getMessage(), 'Duplicate key') === false && 
                                strpos($e->getMessage(), 'already exists') === false) {
                                throw $e;
                            }
                        }
                    }
                }
                
                // Create default admin users
                $admin_password_hash = password_hash($admin_password, PASSWORD_DEFAULT);
                
                // Create primary admin user
                try {
                    $stmt = $pdo->prepare("INSERT INTO users (role, name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute(['admin', 'Administrator', $admin_email, '+639000000000', $admin_password_hash]);
                } catch (PDOException $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') === false) {
                        throw $e;
                    }
                }
                
                // Create additional admin user (Patrick Toledo)
                try {
                    $stmt = $pdo->prepare("INSERT INTO users (role, name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute(['admin', 'Patrick Toledo', 'admin@pms.jpe001.com', '09161951432', $admin_password_hash]);
                } catch (PDOException $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') === false) {
                        throw $e;
                    }
                }
                
                // Create sample properties
                $sample_properties = [
                    ['Sunset Apartments', 'residential', '123 Main Street, City Center', 'Modern apartment complex with 24/7 security', 'Sample residential building'],
                    ['Downtown Plaza', 'commercial', '456 Business District, Downtown', 'Commercial building with retail and office spaces', 'Sample commercial property'],
                    ['Garden Mixed-Use', 'mix-use', '789 Residential Area, Suburbs', 'Mixed-use complex with residential and commercial spaces', 'Sample mixed-use building']
                ];
                
                $stmt = $pdo->prepare("INSERT INTO properties (name, property_type, address, description, notes) VALUES (?, ?, ?, ?, ?)");
                foreach ($sample_properties as $property) {
                    try {
                        $stmt->execute($property);
                    } catch (PDOException $e) {
                        if (strpos($e->getMessage(), 'Duplicate entry') === false) {
                            throw $e;
                        }
                    }
                }
                
                // Create sample units for each property
                $property_ids = $pdo->query("SELECT id FROM properties ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
                
                if (!empty($property_ids)) {
                    $sample_units = [
                        ['A101', 15000.00],
                        ['A102', 15000.00],
                        ['A201', 16000.00],
                        ['A202', 16000.00],
                        ['B101', 12000.00],
                        ['B102', 12000.00],
                        ['C101', 18000.00],
                        ['C102', 18000.00]
                    ];
                    
                    $stmt = $pdo->prepare("INSERT INTO units (property_id, unit_code, monthly_rent, status) VALUES (?, ?, ?, 'available')");
                    foreach ($sample_units as $index => $unit) {
                        try {
                            $property_id = $property_ids[$index % count($property_ids)]; // Distribute units across properties
                            $stmt->execute([$property_id, $unit[0], $unit[1]]);
                        } catch (PDOException $e) {
                            if (strpos($e->getMessage(), 'Duplicate entry') === false) {
                                throw $e;
                            }
                        }
                    }
                }
                
                // Create config.php
                $email_config = $install_data['email'];
                $config_content = "<?php
/**
 * PMS(lease) Configuration File
 * Database and application settings
 */

// Session configuration (must be set before any session operations)
if (session_status() === PHP_SESSION_NONE) {
    define('SESSION_LIFETIME', 3600); // 1 hour
    if (php_sapi_name() !== 'cli') {
        ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
        ini_set('session.cookie_lifetime', SESSION_LIFETIME);
        ini_set('session.use_strict_mode', 1);
        ini_set('session.use_cookies', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_samesite', 'Lax');
    }
} else {
    define('SESSION_LIFETIME', 3600); // 1 hour
}

// Database settings
define('DB_HOST', '$db_host');
define('DB_NAME', '$db_name');
define('DB_USER', '$db_user');
define('DB_PASS', '$db_pass');
define('DB_CHARSET', 'utf8mb4');

// Application settings
define('SITE_URL', '$site_url');
define('SITE_NAME', 'PMS(lease)');
define('SITE_ADDRESS', 'Property Management System');
define('SITE_EMAIL', 'info@pmslease.com');
define('SITE_PHONE', '+63 123 456 7890');
define('SITE_VERSION', '1.0.0');
define('UPLOAD_PATH', __DIR__ . '/uploads/');
define('MAX_UPLOAD_SIZE', 10485760); // 10MB in bytes

// Water billing settings
define('WATER_RATE', 80.00); // PHP per unit
define('WATER_BILLING_DAY', 14); // Day of month for water readings
define('RENT_BILLING_DAY', 1); // Day of month for rent invoices

// Security settings
define('CSRF_TOKEN_NAME', 'csrf_token');
define('PASSWORD_MIN_LENGTH', 8);

// File upload settings
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf']);
define('ALLOWED_MIME_TYPES', [
    'image/jpeg',
    'image/jpg', 
    'image/png',
    'image/gif',
    'application/pdf'
]);

// Email configuration
define('MAIL_PROVIDER', 'smtp');
define('MAIL_FROM_ADDRESS', '{$email_config['mail_from_address']}');
define('MAIL_FROM_NAME', '{$email_config['mail_from_name']}');

// SMTP Configuration
define('SMTP_HOST', '{$email_config['smtp_host']}');
define('SMTP_PORT', {$email_config['smtp_port']});
define('SMTP_USER', '{$email_config['smtp_user']}');
define('SMTP_PASS', '{$email_config['smtp_pass']}');
define('SMTP_SECURE', '{$email_config['smtp_secure']}');

// Debug mode
define('DEBUG_MODE', false);
?>";
                
                file_put_contents('config.php', $config_content);
                
                // Create uploads directory structure
                $uploads_dirs = [
                    'uploads', 
                    'uploads/contracts', 
                    'uploads/tenants', 
                    'uploads/receipts', 
                    'uploads/payment_proofs'
                ];
                foreach ($uploads_dirs as $dir) {
                    if (!file_exists($dir)) {
                        if (!mkdir($dir, 0755, true)) {
                            throw new Exception("Could not create directory: $dir");
                        }
                    }
                }
                
                // Create .htaccess for uploads protection
                $htaccess_content = "Order Deny,Allow\nDeny from all";
                if (!file_put_contents('uploads/.htaccess', $htaccess_content)) {
                    throw new Exception("Could not create .htaccess file");
                }
                
                // Verify installation
                $verification_queries = [
                    "SELECT COUNT(*) FROM users WHERE role = 'admin'" => "Admin users",
                    "SELECT COUNT(*) FROM properties" => "Properties",
                    "SELECT COUNT(*) FROM units" => "Units"
                ];
                
                $verification_results = [];
                foreach ($verification_queries as $query => $description) {
                    $result = $pdo->query($query)->fetchColumn();
                    $verification_results[] = "$description: $result";
                }
                
                $success = 'Installation completed successfully! ' . implode(', ', $verification_results);
                $step = 4;
                
            } catch (Exception $e) {
                $error = 'Database error: ' . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PMS(lease) - Installation</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .install-container { max-width: 600px; margin: 50px auto; }
        .step-indicator { margin-bottom: 30px; }
        .step { display: inline-block; width: 30px; height: 30px; border-radius: 50%; text-align: center; line-height: 30px; margin-right: 10px; }
        .step.active { background-color: #007bff; color: white; }
        .step.completed { background-color: #28a745; color: white; }
        .step.pending { background-color: #e9ecef; color: #6c757d; }
    </style>
</head>
<body>
    <div class="container">
        <div class="install-container">
            <div class="text-center mb-4">
                <h1><i class="bi bi-house-door"></i> PMS(lease) Installation</h1>
                <p class="text-muted">Property Management System Setup</p>
            </div>

            <?php if ($config_exists && $step < 4): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle"></i>
                <strong>Warning:</strong> Configuration file already exists. Please delete config.php to reinstall.
            </div>
            <?php endif; ?>

            <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
            <?php endif; ?>

            <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            </div>
            <?php endif; ?>

            <!-- Step Indicator -->
            <div class="step-indicator text-center">
                <span class="step <?php echo $step >= 1 ? ($step > 1 ? 'completed' : 'active') : 'pending'; ?>">1</span>
                <span class="step <?php echo $step >= 2 ? ($step > 2 ? 'completed' : 'active') : 'pending'; ?>">2</span>
                <span class="step <?php echo $step >= 3 ? ($step > 3 ? 'completed' : 'active') : 'pending'; ?>">3</span>
                <span class="step <?php echo $step >= 4 ? 'active' : 'pending'; ?>">4</span>
            </div>

            <?php if ($step === 1): ?>
            <!-- Step 1: Database Configuration -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-database"></i> Database Configuration</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="step" value="1">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="db_host" class="form-label">Database Host</label>
                                <input type="text" class="form-control" id="db_host" name="db_host" value="<?php echo htmlspecialchars($_POST['db_host'] ?? 'localhost'); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="db_name" class="form-label">Database Name</label>
                                <input type="text" class="form-control" id="db_name" name="db_name" value="<?php echo htmlspecialchars($_POST['db_name'] ?? 'pms_db'); ?>" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="db_user" class="form-label">Database Username</label>
                                <input type="text" class="form-control" id="db_user" name="db_user" value="<?php echo htmlspecialchars($_POST['db_user'] ?? 'root'); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="db_pass" class="form-label">Database Password</label>
                                <input type="password" class="form-control" id="db_pass" name="db_pass" value="<?php echo htmlspecialchars($_POST['db_pass'] ?? ''); ?>">
                                <div class="form-text">Leave empty if no password is set</div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="site_url" class="form-label">Site URL</label>
                            <input type="url" class="form-control" id="site_url" name="site_url" value="<?php echo htmlspecialchars($_POST['site_url'] ?? 'http://localhost/PMS/'); ?>" required>
                            <div class="form-text">Include trailing slash (/)</div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="admin_email" class="form-label">Admin Email</label>
                                <input type="email" class="form-control" id="admin_email" name="admin_email" value="<?php echo htmlspecialchars($_POST['admin_email'] ?? 'admin@pmslease.com'); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="admin_password" class="form-label">Admin Password</label>
                                <input type="password" class="form-control" id="admin_password" name="admin_password" minlength="8" value="<?php echo htmlspecialchars($_POST['admin_password'] ?? ''); ?>" required>
                            </div>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-arrow-right"></i> Continue to Email Setup
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php elseif ($step === 2): ?>
            <!-- Step 2: Email Configuration -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-envelope"></i> Email Configuration</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="step" value="2">
                        <div class="mb-3">
                            <label for="mail_from_address" class="form-label">From Email Address</label>
                            <input type="email" class="form-control" id="mail_from_address" name="mail_from_address" value="<?php echo htmlspecialchars($_POST['mail_from_address'] ?? 'pms.jpe001@gmail.com'); ?>" required>
                            <div class="form-text">Email address that will appear as sender</div>
                        </div>
                        <div class="mb-3">
                            <label for="mail_from_name" class="form-label">From Name</label>
                            <input type="text" class="form-control" id="mail_from_name" name="mail_from_name" value="<?php echo htmlspecialchars($_POST['mail_from_name'] ?? 'Property Management System'); ?>" required>
                            <div class="form-text">Name that will appear as sender</div>
                        </div>
                        <div class="row">
                            <div class="col-md-8 mb-3">
                                <label for="smtp_host" class="form-label">SMTP Host</label>
                                <input type="text" class="form-control" id="smtp_host" name="smtp_host" value="<?php echo htmlspecialchars($_POST['smtp_host'] ?? 'smtp.gmail.com'); ?>" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="smtp_port" class="form-label">SMTP Port</label>
                                <input type="number" class="form-control" id="smtp_port" name="smtp_port" value="<?php echo htmlspecialchars($_POST['smtp_port'] ?? '587'); ?>" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_user" class="form-label">SMTP Username</label>
                            <input type="email" class="form-control" id="smtp_user" name="smtp_user" value="<?php echo htmlspecialchars($_POST['smtp_user'] ?? ''); ?>" placeholder="your-email@gmail.com" required>
                            <div class="form-text">Your email address for SMTP authentication</div>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_pass" class="form-label">App Password</label>
                            <input type="password" class="form-control" id="smtp_pass" name="smtp_pass" value="<?php echo htmlspecialchars($_POST['smtp_pass'] ?? ''); ?>" placeholder="Your Gmail App Password" required>
                            <div class="form-text">
                                <strong>For Gmail:</strong> Use App Password instead of your regular password. 
                                <a href="https://support.google.com/accounts/answer/185833" target="_blank">Learn how to create App Password</a>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_secure" class="form-label">Encryption</label>
                            <select class="form-select" id="smtp_secure" name="smtp_secure" required>
                                <option value="tls" <?php echo ($_POST['smtp_secure'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                <option value="ssl" <?php echo ($_POST['smtp_secure'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                <option value="" <?php echo ($_POST['smtp_secure'] ?? '') === '' ? 'selected' : ''; ?>>None</option>
                            </select>
                        </div>
                        <div class="d-grid gap-2 d-md-flex justify-content-md-between">
                            <a href="?step=1" class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left"></i> Back
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-arrow-right"></i> Complete Installation
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php elseif ($step === 4): ?>
            <!-- Step 4: Installation Complete -->
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-check-circle"></i> Installation Complete</h5>
                </div>
                <div class="card-body">
                    <div class="text-center mb-4">
                        <i class="bi bi-check-circle-fill text-success" style="font-size: 3rem;"></i>
                    </div>
                    <h6>Installation Summary:</h6>
                    <ul class="list-unstyled">
                        <li><i class="bi bi-check text-success"></i> Database created and configured</li>
                        <li><i class="bi bi-check text-success"></i> Email configuration completed</li>
                        <li><i class="bi bi-check text-success"></i> All tables created successfully</li>
                        <li><i class="bi bi-check text-success"></i> Admin users created (Administrator & Patrick Toledo)</li>
                        <li><i class="bi bi-check text-success"></i> Sample properties created (3 properties)</li>
                        <li><i class="bi bi-check text-success"></i> Sample units created (8 units)</li>
                        <li><i class="bi bi-check text-success"></i> Configuration file generated</li>
                        <li><i class="bi bi-check text-success"></i> Upload directories created</li>
                    </ul>
                    <div class="alert alert-warning">
                        <h6><i class="bi bi-key"></i> Admin Login Credentials:</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <strong>Administrator:</strong><br>
                                Email: <?php echo htmlspecialchars($install_data['admin_email']); ?><br>
                                Password: [Your chosen password]
                            </div>
                            <div class="col-md-6">
                                <strong>Patrick Toledo:</strong><br>
                                Email: admin@pms.jpe001.com<br>
                                Password: [Your chosen password]
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info">
                        <strong>Important:</strong> Please delete this install.php file for security reasons.
                    </div>
                    <div class="d-grid gap-2">
                        <a href="index.php" class="btn btn-primary">
                            <i class="bi bi-house-door"></i> Go to Dashboard
                        </a>
                        <a href="login.php" class="btn btn-outline-primary">
                            <i class="bi bi-box-arrow-in-right"></i> Login Page
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>