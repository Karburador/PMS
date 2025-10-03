<?php
/**
 * Clear All Data - Local Access Only
 * Clears all tenant data while preserving properties, units, parking, and admin users
 * 
 * SECURITY: Only accessible from localhost (127.0.0.1)
 */

// Security check - only allow local access
$allowed_ips = ['127.0.0.1', '::1', 'localhost'];
$client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
$client_host = $_SERVER['HTTP_HOST'] ?? '';

if (!in_array($client_ip, $allowed_ips) && !in_array($client_host, $allowed_ips)) {
    http_response_code(403);
    die('Access denied. This script can only be run from localhost.');
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

// Check if this is a POST request (confirmation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_clear'])) {
    
    try {
        $db = Database::getInstance();
        $pdo = $db->getConnection();
        
        // Start transaction
        $pdo->beginTransaction();
        
        echo "<h2>🔄 Clearing All Data...</h2>";
        echo "<div style='font-family: monospace; background: #f5f5f5; padding: 20px; margin: 10px 0; border-radius: 5px;'>";
        
        // Tables to clear completely (including IDs)
        $tables_to_clear = [
            'tenant_companions',
            'maintenance_requests', 
            'lease_termination_requests',
            'lease_termination_logs',
            'notifications',
            'password_resets',
            'system_logs',
            'transient_billing',
            'transient_occupancy',
            'water_readings',
            'invoice_items',
            'invoices',
            'payments',
            'receipts',
            'ledger_entries',
            'parking_assignments',
            'payment_submissions',
            'advance_payments',
            'billing_schedule',
            'announcements',
            'tenants',
            'users' // Will be handled specially to preserve admin and staff users
        ];
        
        // Clear each table
        foreach ($tables_to_clear as $table) {
            try {
                if ($table === 'users') {
                    // Special handling for users - delete only tenant users (keep admin and staff)
                    $stmt = $pdo->prepare("DELETE FROM users WHERE role = 'tenant'");
                    $stmt->execute();
                    $deleted_users = $stmt->rowCount();
                    echo "✅ Cleared users table (kept admin and staff users): {$deleted_users} tenant users deleted<br>";
                    } else {
                    // Clear entire table
                    $stmt = $pdo->prepare("DELETE FROM {$table}");
                    $stmt->execute();
                    $deleted_count = $stmt->rowCount();
                    echo "✅ Cleared {$table}: {$deleted_count} records deleted<br>";
                }
            } catch (Exception $tableError) {
                echo "⚠️ Warning: Could not clear {$table}: " . htmlspecialchars($tableError->getMessage()) . "<br>";
                // Continue with other tables
            }
        }
        
        // Reset AUTO_INCREMENT for cleared tables
        $reset_tables = [
            'tenant_companions',
            'maintenance_requests',
            'lease_termination_requests', 
            'lease_termination_logs',
                'notifications',
            'password_resets',
            'system_logs',
            'transient_billing',
            'transient_occupancy',
            'water_readings',
                'invoice_items',
                'invoices',
            'payments',
            'receipts',
                'ledger_entries',
                'parking_assignments',
            'payment_submissions',
            'advance_payments',
            'billing_schedule',
            'announcements',
                'tenants'
            // Note: users and contractors AUTO_INCREMENT not reset to preserve existing IDs
        ];
        
        echo "<br><strong>🔄 Resetting AUTO_INCREMENT...</strong><br>";
        foreach ($reset_tables as $table) {
            try {
                $stmt = $pdo->prepare("ALTER TABLE {$table} AUTO_INCREMENT = 1");
                $stmt->execute();
                echo "✅ Reset AUTO_INCREMENT for {$table}<br>";
            } catch (Exception $resetError) {
                echo "⚠️ Warning: Could not reset AUTO_INCREMENT for {$table}: " . htmlspecialchars($resetError->getMessage()) . "<br>";
                // Continue with other tables
            }
        }
        
        // Reset parking spaces to available
        echo "<br><strong>🅿️ Resetting parking spaces...</strong><br>";
        try {
            $stmt = $pdo->prepare("UPDATE parking_spaces SET status = 'available' WHERE status = 'reserved'");
            $stmt->execute();
            $reset_parking = $stmt->rowCount();
            echo "✅ Reset {$reset_parking} reserved parking spaces to available<br>";
        } catch (Exception $parkingError) {
            echo "⚠️ Warning: Could not reset parking spaces: " . htmlspecialchars($parkingError->getMessage()) . "<br>";
        }
        
        // Reset units to available
        echo "<br><strong>🏠 Resetting units to available...</strong><br>";
        try {
            $stmt = $pdo->prepare("UPDATE units SET status = 'available' WHERE status = 'occupied'");
            $stmt->execute();
            $reset_units = $stmt->rowCount();
            echo "✅ Reset {$reset_units} occupied units to available<br>";
        } catch (Exception $unitError) {
            echo "⚠️ Warning: Could not reset units: " . htmlspecialchars($unitError->getMessage()) . "<br>";
        }
        
        // Reset leases table completely
        echo "<br><strong>📋 Resetting leases table...</strong><br>";
        try {
            // First clear all lease data
            $stmt = $pdo->prepare("DELETE FROM leases");
            $stmt->execute();
            $deleted_leases = $stmt->rowCount();
            echo "✅ Cleared {$deleted_leases} lease records<br>";
            
            // Reset AUTO_INCREMENT for leases
            $stmt = $pdo->prepare("ALTER TABLE leases AUTO_INCREMENT = 1");
            $stmt->execute();
            echo "✅ Reset leases AUTO_INCREMENT to 1<br>";
        } catch (Exception $leaseError) {
            echo "⚠️ Warning: Could not reset leases: " . htmlspecialchars($leaseError->getMessage()) . "<br>";
        }
        
        // Clear uploaded files
        echo "<br><strong>🗂️ Clearing uploaded files...</strong><br>";
        
        // Clear tenant photos
        $tenant_photos_dir = __DIR__ . '/../../uploads/tenants/';
        if (is_dir($tenant_photos_dir)) {
            $files = glob($tenant_photos_dir . '*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            echo "✅ Cleared tenant photos directory<br>";
        }
        
        // Clear payment proofs
        $payment_proofs_dir = __DIR__ . '/../../uploads/payment_proofs/';
        if (is_dir($payment_proofs_dir)) {
            $files = glob($payment_proofs_dir . '*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            echo "✅ Cleared payment proofs directory<br>";
        }
        
        // Clear receipts
        $receipts_dir = __DIR__ . '/../../uploads/receipts/';
        if (is_dir($receipts_dir)) {
            $files = glob($receipts_dir . '*');
                foreach ($files as $file) {
                if (is_file($file)) {
                        unlink($file);
                    }
            }
            echo "✅ Cleared receipts directory<br>";
        }
        
        // Clear contracts
        $contracts_dir = __DIR__ . '/../../uploads/contracts/';
        if (is_dir($contracts_dir)) {
            $files = glob($contracts_dir . '*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            echo "✅ Cleared contracts directory<br>";
        }
        
        // Commit transaction
        $pdo->commit();
        
        echo "</div>";
        echo "<div style='background: #d4edda; color: #155724; padding: 20px; border-radius: 5px; margin: 20px 0;'>";
        echo "<h3>✅ Data Cleared Successfully!</h3>";
        echo "<p><strong>What was preserved:</strong></p>";
        echo "<ul>";
        echo "<li>✅ Properties (all property data)</li>";
        echo "<li>✅ Units (all unit configurations)</li>";
        echo "<li>✅ Parking spaces (all parking data)</li>";
        echo "<li>✅ Admin users (all admin accounts)</li>";
        echo "<li>✅ Staff users (all staff accounts)</li>";
        echo "<li>✅ Contractors (all contractor data)</li>";
        echo "<li>✅ System settings</li>";
        echo "</ul>";
        echo "<p><strong>What was cleared:</strong></p>";
        echo "<ul>";
        echo "<li>🗑️ All tenant data and accounts</li>";
        echo "<li>🗑️ All leases and lease history (with ID reset)</li>";
        echo "<li>🗑️ All invoices and payments</li>";
        echo "<li>🗑️ All maintenance requests</li>";
        echo "<li>🗑️ All notifications</li>";
        echo "<li>🗑️ All uploaded files (photos, receipts, contracts)</li>";
        echo "<li>🗑️ All AUTO_INCREMENT IDs reset to 1</li>";
        echo "<li>🅿️ All reserved parking spaces reset to available</li>";
        echo "<li>🏠 All occupied units reset to available</li>";
        echo "</ul>";
        echo "<p><strong>⚠️ Important:</strong> All tenant data has been permanently deleted. This action cannot be undone.</p>";
        echo "</div>";
        
        echo "<a href='admin_dashboard.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>← Back to Dashboard</a>";
        
    } catch (Exception $e) {
        // Only rollback if there's an active transaction
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
    }
        echo "<div style='background: #f8d7da; color: #721c24; padding: 20px; border-radius: 5px; margin: 20px 0;'>";
        echo "<h3>❌ Error Clearing Data</h3>";
        echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<p>The transaction has been rolled back (if active). No data was modified.</p>";
        echo "</div>";
}
    
} else {
    // Show confirmation page
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Clear All Data - PMS</title>
    <style>
            body {
                font-family: Arial, sans-serif;
                max-width: 800px;
                margin: 50px auto;
                padding: 20px;
                background: #f8f9fa;
            }
            .container {
                background: white;
                padding: 30px;
                border-radius: 10px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            }
            .warning {
                background: #fff3cd;
                border: 1px solid #ffeaa7;
                color: #856404;
                padding: 20px;
                border-radius: 5px;
                margin: 20px 0;
            }
            .danger {
                background: #f8d7da;
                border: 1px solid #f5c6cb;
                color: #721c24;
                padding: 20px;
                border-radius: 5px;
                margin: 20px 0;
            }
            .success {
                background: #d4edda;
                border: 1px solid #c3e6cb;
                color: #155724;
                padding: 20px;
                border-radius: 5px;
                margin: 20px 0;
            }
            .btn {
                padding: 12px 24px;
                border: none;
                border-radius: 5px;
                cursor: pointer;
                text-decoration: none;
                display: inline-block;
                margin: 10px 5px;
                font-size: 16px;
            }
            .btn-danger {
                background: #dc3545;
                color: white;
            }
            .btn-secondary {
                background: #6c757d;
                color: white;
            }
            .btn-danger:hover {
                background: #c82333;
            }
            .btn-secondary:hover {
                background: #5a6268;
            }
            ul {
                margin: 10px 0;
                padding-left: 20px;
            }
            .security-notice {
                background: #e7f3ff;
                border: 1px solid #b3d9ff;
                color: #004085;
                padding: 15px;
                border-radius: 5px;
                margin: 20px 0;
            }
    </style>
</head>
<body>
    <div class="container">
            <h1>🗑️ Clear All Data</h1>
            
            <div class="security-notice">
                <strong>🔒 Security Notice:</strong> This script can only be accessed from localhost (127.0.0.1) for security reasons.
            </div>

            <div class="warning">
                <h3>⚠️ Warning: This action will permanently delete data!</h3>
                <p>This operation will clear all tenant-related data while preserving your property structure.</p>
            </div>
            
            <div class="success">
                <h3>✅ What will be PRESERVED:</h3>
                <ul>
                    <li><strong>Properties</strong> - All property information and settings</li>
                    <li><strong>Units</strong> - All unit configurations and details</li>
                    <li><strong>Parking Spaces</strong> - All parking space data</li>
                    <li><strong>Admin Users</strong> - All administrator accounts</li>
                    <li><strong>Staff Users</strong> - All staff accounts</li>
                    <li><strong>Contractors</strong> - All contractor data and information</li>
                    <li><strong>System Settings</strong> - Application configuration</li>
                </ul>
            </div>
            
            <div class="danger">
                <h3>🗑️ What will be DELETED:</h3>
                <ul>
                    <li><strong>All Tenant Data</strong> - Tenant accounts, profiles, and information</li>
                    <li><strong>All Leases</strong> - Lease agreements and history (with ID reset)</li>
                    <li><strong>All Invoices & Payments</strong> - Billing and payment records</li>
                    <li><strong>All Maintenance Requests</strong> - Service requests and history</li>
                    <li><strong>All Notifications</strong> - System notifications</li>
                    <li><strong>All Uploaded Files</strong> - Photos, receipts, contracts</li>
                    <li><strong>All AUTO_INCREMENT IDs</strong> - Reset to start from 1</li>
                    <li><strong>All Reserved Parking Spaces</strong> - Reset to available status</li>
                    <li><strong>All Occupied Units</strong> - Reset to available status</li>
                </ul>
            </div>

            <div class="warning">
                <h3>🚨 Final Warning</h3>
                <p><strong>This action cannot be undone!</strong> All tenant data will be permanently deleted. Make sure you have backups if needed.</p>
                        </div>
                        
            <form method="POST" style="text-align: center; margin: 30px 0;">
                <input type="hidden" name="confirm_clear" value="1">
                <button type="submit" class="btn btn-danger" onclick="return confirm('Are you absolutely sure you want to clear all data? This cannot be undone!')">
                    🗑️ YES, CLEAR ALL DATA
                            </button>
                <a href="admin_dashboard.php" class="btn btn-secondary">❌ Cancel</a>
                    </form>
            
            <div style="text-align: center; margin-top: 30px; color: #666; font-size: 14px;">
                <p>Current Time: <?php echo date('Y-m-d H:i:s'); ?></p>
                <p>Access IP: <?php echo htmlspecialchars($client_ip); ?></p>
        </div>
    </div>
</body>
</html>
    <?php
}
?>
