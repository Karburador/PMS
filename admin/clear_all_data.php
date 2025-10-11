<?php
/**
 * Clear All Data - Database Reset Tool
 * WARNING: This script will permanently delete all data except Properties, Units, Admin, and Staff
 * Use with extreme caution!
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Clear All Data';
$success = false;
$error = '';
$deletedRecords = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_reset'])) {
    $confirmationCode = $_POST['confirmation_code'] ?? '';
    $expectedCode = 'RESET_ALL_DATA';
    
    if ($confirmationCode !== $expectedCode) {
        $error = 'Invalid confirmation code. Please enter "RESET_ALL_DATA" exactly.';
    } else {
        try {
            $db = Database::getInstance();
            $db->beginTransaction();
            
            // Tables to clear (in order to respect foreign key constraints)
            $tablesToClear = [
                // Archive tables first (to avoid foreign key issues)
                'invoice_items_longterm_archive',
                'invoice_items_recent_archive', 
                'invoices_longterm_archive',
                'invoices_recent_archive',
                'invoice_archive_log',
                'payment_items_longterm_archive',
                'payment_items_recent_archive',
                'payments_longterm_archive',
                'payments_recent_archive',
                'payment_archive_log',
                // Transient billing and occupancy
                'transient_billing',
                'transient_occupancy',
                // Receipts and payment submissions
                'receipts',
                'payment_submissions',
                'payment_analytics',
                // Water readings
                'water_readings',
                // Lease termination
                'lease_termination_logs',
                'lease_termination_requests',
                // Daily operations
                'daily_checklist_completions',
                'daily_notes',
                // Billing and charges
                'billing_schedule',
                'charges',
                'advance_payments',
                // Parking assignments only (preserve parking spaces)
                'parking_assignments',
                // Tenant related tables
                'tenant_occupants',
                'tenant_companions', 
                'tenant_application_details',
                // Financial tables
                'payments',
                'invoices',
                'invoice_items',
                'ledger_entries',
                // Lease and maintenance
                'leases',
                'maintenance_requests',
                'expenses',
                // System tables
                'announcements',
                'notifications',
                'contractors',
                'tenants',
                'users' // This will delete tenant users but keep admin/staff
            ];
            
            // Check which tables exist before clearing
            $existingTables = [];
            foreach ($tablesToClear as $table) {
                try {
                    $stmt = $db->prepare("SHOW TABLES LIKE '$table'");
                    $stmt->execute();
                    if ($stmt->rowCount() > 0) {
                        $existingTables[] = $table;
                    }
                } catch (Exception $e) {
                    // Table doesn't exist, skip it
                }
            }
            
            // Clear each existing table
            foreach ($existingTables as $table) {
                if ($table === 'users') {
                    // Only delete tenant users, keep admin and staff
                    $stmt = $db->prepare("DELETE FROM users WHERE role = 'tenant'");
                    $stmt->execute();
                    $deletedRecords[$table] = $stmt->rowCount();
                } else {
                    $stmt = $db->prepare("DELETE FROM $table");
                    $stmt->execute();
                    $deletedRecords[$table] = $stmt->rowCount();
                }
            }
            
            // Reset auto-increment counters for cleared tables
            foreach ($existingTables as $table) {
                try {
                    $stmt = $db->prepare("ALTER TABLE $table AUTO_INCREMENT = 1");
                    $stmt->execute();
                } catch (Exception $e) {
                    // Table might not have auto-increment, skip it
                }
            }
            
            // Reset all unit statuses to 'available' since tenants and leases are cleared
            try {
                $stmt = $db->prepare("UPDATE units SET status = 'available'");
                $stmt->execute();
                $deletedRecords['units_reset'] = $stmt->rowCount();
            } catch (Exception $e) {
                error_log('Failed to reset unit statuses: ' . $e->getMessage());
            }
            
            // Reset all parking space statuses to 'available' since assignments are cleared
            try {
                $stmt = $db->prepare("UPDATE parking_spaces SET status = 'available'");
                $stmt->execute();
                $deletedRecords['parking_spaces_reset'] = $stmt->rowCount();
            } catch (Exception $e) {
                error_log('Failed to reset parking space statuses: ' . $e->getMessage());
            }
            
            $db->commit();
            
            // Log the action
            logAction($_SESSION['user_id'], 'system', 'database', 0, 'Cleared all data except Properties, Units, Admin, and Staff');
            
            $success = true;
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            $error = 'Failed to clear data: ' . $e->getMessage();
        }
    }
}

// Get current record counts for display
try {
    $db = Database::getInstance();
    
    $recordCounts = [];
    $tablesToCheck = [
        'properties' => 'Properties',
        'units' => 'Units', 
        'parking_spaces' => 'Parking Spaces',
        'users' => 'Users (Admin/Staff)',
        'tenants' => 'Tenants',
        'leases' => 'Leases',
        'invoices' => 'Invoices',
        'invoice_items' => 'Invoice Items',
        'payments' => 'Payments',
        'ledger_entries' => 'Ledger Entries',
        'maintenance_requests' => 'Maintenance Requests',
        'expenses' => 'Expenses',
        'announcements' => 'Announcements',
        'notifications' => 'Notifications',
        'contractors' => 'Contractors',
        'tenant_occupants' => 'Tenant Occupants',
        'tenant_companions' => 'Tenant Companions',
        'tenant_application_details' => 'Application Details',
        'parking_assignments' => 'Parking Assignments',
        'water_readings' => 'Water Readings',
        'receipts' => 'Receipts',
        'payment_submissions' => 'Payment Submissions',
        'payment_analytics' => 'Payment Analytics',
        'transient_billing' => 'Transient Billing',
        'transient_occupancy' => 'Transient Occupancy',
        'lease_termination_logs' => 'Lease Termination Logs',
        'lease_termination_requests' => 'Lease Termination Requests',
        'daily_checklist_completions' => 'Daily Checklist Completions',
        'daily_notes' => 'Daily Notes',
        'billing_schedule' => 'Billing Schedule',
        'charges' => 'Charges',
        'advance_payments' => 'Advance Payments',
        'invoices_recent_archive' => 'Invoices (Recent Archive)',
        'invoices_longterm_archive' => 'Invoices (Long-term Archive)',
        'payments_recent_archive' => 'Payments (Recent Archive)',
        'payments_longterm_archive' => 'Payments (Long-term Archive)'
    ];
    
    foreach ($tablesToCheck as $table => $label) {
        try {
            $stmt = $db->prepare("SELECT COUNT(*) as count FROM $table");
            $stmt->execute();
            $recordCounts[$label] = $stmt->fetch()['count'];
        } catch (Exception $e) {
            $recordCounts[$label] = 'Error';
        }
    }
    
} catch (Exception $e) {
    $recordCounts = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-3 py-2">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-lg font-bold text-gray-900 flex items-center">
                    <i class="bi bi-exclamation-triangle mr-1 text-red-600"></i>
                    Clear All Data
                </h1>
                <p class="mt-0.5 text-xs text-gray-600">Reset database records (Properties, Units, Parking Spaces, Admin, and Staff will be preserved)</p>
            </div>
            <div class="mt-1 sm:mt-0">
                <a href="admin_dashboard.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Dashboard
                </a>
            </div>
        </div>
    </div>

    <!-- Flash Messages -->
    <div class="px-3 py-1">
        <?php if ($success): ?>
            <div class="mb-3 rounded-md p-3 bg-green-50 text-green-700 border border-green-200">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="bi bi-check-circle text-green-400"></i>
                    </div>
                    <div class="ml-2">
                        <h3 class="text-sm font-medium text-green-800">Data Cleared Successfully!</h3>
                        <div class="mt-2 text-xs text-green-700">
                            <p>The following records have been deleted:</p>
                            <ul class="mt-1 list-disc list-inside">
                                <?php foreach ($deletedRecords as $table => $count): ?>
                                    <li><?= htmlspecialchars($table) ?>: <?= $count ?> records</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="mb-3 rounded-md p-3 bg-red-50 text-red-700 border border-red-200">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="bi bi-exclamation-triangle text-red-400"></i>
                    </div>
                    <div class="ml-2">
                        <p class="text-xs text-red-800"><?= htmlspecialchars($error) ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Content -->
    <div class="px-3 pb-3">
        <!-- Current Data Overview -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-3">
            <div class="px-3 py-2 border-b border-gray-200">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-database mr-1 text-primary-600"></i>
                    Current Database Records
                </h3>
            </div>
            <div class="p-3">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                    <?php foreach ($recordCounts as $label => $count): ?>
                        <div class="bg-gray-50 rounded-md p-2">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-medium text-gray-600"><?= htmlspecialchars($label) ?></span>
                                <span class="text-sm font-bold text-gray-900"><?= $count ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Warning Section -->
        <div class="bg-red-50 border border-red-200 rounded-lg mb-3">
            <div class="px-3 py-2 border-b border-red-200 bg-red-100">
                <h3 class="text-sm font-semibold text-red-900 flex items-center">
                    <i class="bi bi-exclamation-triangle mr-1"></i>
                    ⚠️ DANGER ZONE - READ CAREFULLY
                </h3>
            </div>
            <div class="p-3">
                <div class="text-xs text-red-800 space-y-2">
                    <p><strong>This action will permanently delete ALL data except:</strong></p>
                    <ul class="list-disc list-inside ml-4 space-y-1">
                        <li>Properties (preserved)</li>
                        <li>Units (preserved)</li>
                        <li>Parking Spaces (preserved - only status reset to 'available')</li>
                        <li>Admin users (preserved)</li>
                        <li>Staff users (preserved)</li>
                    </ul>
                    
                    <p class="mt-3"><strong>The following data will be PERMANENTLY DELETED:</strong></p>
                    <ul class="list-disc list-inside ml-4 space-y-1">
                        <li>All Tenants and Tenant Users</li>
                        <li>All Leases and Ledger Entries</li>
                        <li>All Invoices, Invoice Items, and Payments</li>
                        <li>All Invoice and Payment Archives</li>
                        <li>All Water Readings and Billing Records</li>
                        <li>All Receipts and Payment Submissions</li>
                        <li>All Transient Billing and Occupancy Records</li>
                        <li>All Lease Termination Requests and Logs</li>
                        <li>All Daily Checklist Completions and Notes</li>
                        <li>All Billing Schedules and Charges</li>
                        <li>All Advance Payments</li>
                        <li>All Maintenance Requests</li>
                        <li>All Expenses</li>
                        <li>All Announcements</li>
                        <li>All Notifications</li>
                        <li>All Contractors</li>
                        <li>All Tenant Occupants and Companions</li>
                        <li>All Application Details</li>
                        <li>All Parking Assignments</li>
                        <li>All Unit Statuses (will be reset to 'available')</li>
                        <li>All Parking Space Statuses (will be reset to 'available')</li>
                    </ul>
                    
                    <div class="mt-4 p-3 bg-red-100 rounded-md border border-red-300">
                        <p class="font-semibold">⚠️ THIS ACTION CANNOT BE UNDONE!</p>
                        <p class="mt-1">Make sure you have backed up any important data before proceeding.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Reset Form -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-trash mr-1 text-red-600"></i>
                    Clear All Data
                </h3>
            </div>
            <div class="p-3">
                <form method="POST" onsubmit="return confirmReset()">
                    <div class="space-y-3">
                        <div>
                            <label for="confirmation_code" class="block text-xs font-medium text-gray-700 mb-1">
                                Confirmation Code
                            </label>
                            <p class="text-xs text-gray-500 mb-2">
                                To confirm this action, type <code class="bg-gray-100 px-1 rounded">RESET_ALL_DATA</code> exactly as shown:
                            </p>
                            <input type="text" id="confirmation_code" name="confirmation_code" required
                                   class="block w-full px-2 py-1 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-red-500 focus:border-red-500 text-xs"
                                   placeholder="Enter RESET_ALL_DATA">
                        </div>
                        
                        <div class="flex items-center">
                            <input type="checkbox" id="understand_risk" required
                                   class="h-4 w-4 text-red-600 focus:ring-red-500 border-gray-300 rounded">
                            <label for="understand_risk" class="ml-2 text-xs text-gray-700">
                                I understand that this action will permanently delete all data except Properties, Units, Parking Spaces, Admin, and Staff, and this cannot be undone.
                            </label>
                        </div>
                        
                        <div class="flex justify-end space-x-2 pt-3 border-t border-gray-200">
                            <button type="button" onclick="window.location.href='admin_dashboard.php'" 
                                    class="inline-flex items-center px-3 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                <i class="bi bi-x-circle mr-1"></i>
                                Cancel
                            </button>
                            <button type="submit" name="confirm_reset"
                                    class="inline-flex items-center px-3 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                                <i class="bi bi-trash mr-1"></i>
                                Clear All Data
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function confirmReset() {
    const confirmationCode = document.getElementById('confirmation_code').value;
    const understandRisk = document.getElementById('understand_risk').checked;
    
    if (confirmationCode !== 'RESET_ALL_DATA') {
        alert('Please enter "RESET_ALL_DATA" exactly as shown.');
        return false;
    }
    
    if (!understandRisk) {
        alert('Please confirm that you understand the risks.');
        return false;
    }
    
    return confirm('⚠️ FINAL WARNING!\n\nThis will permanently delete ALL data including:\n• All Tenants, Leases, Invoices, and Payments\n• All Invoice and Payment Archives\n• All Water Readings and Billing Records\n• All Receipts and Payment Submissions\n• All Transient Billing and Occupancy Records\n• All Lease Termination Requests and Logs\n• All Daily Checklist Completions and Notes\n• All Billing Schedules and Charges\n• All Advance Payments\n• All Parking Assignments (but preserves parking spaces)\n• All Maintenance Requests and Expenses\n• All Announcements, Notifications, and Contractors\n\nPRESERVED: Properties, Units, Parking Spaces, Admin, and Staff users\n\nThis action CANNOT be undone!\n\nAre you absolutely sure you want to proceed?');
}
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
