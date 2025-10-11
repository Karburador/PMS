<?php
/**
 * eLease - System Settings
 * Admin page to manage billing-related settings (overdue penalty, water rate, receipts)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

requireAdmin();

$pageTitle = 'System Settings';

// Load current settings with defaults
$settings = [
    'overdue_penalty_enabled' => (string)getSetting('overdue_penalty_enabled', '1'),
    'overdue_penalty_rate'    => (string)getSetting('overdue_penalty_rate', '5'),
    'penalty_grace_period'    => (string)getSetting('penalty_grace_period', '0'),
    'water_rate'              => (string)getSetting('water_rate', (string)(defined('WATER_RATE') ? WATER_RATE : 80)),
    'auto_generate_receipts'  => (string)getSetting('auto_generate_receipts', '1'),
    'receipt_prefix'          => (string)getSetting('receipt_prefix', 'AR'),
    'preparer_name'           => (string)getSetting('preparer_name', 'Alice E. Frias'),
    'preparer_title'          => (string)getSetting('preparer_title', 'Accounting Officer'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // CSRF basic (optional, uses existing helper if form includes token via header include)
        // Normalize toggles to '1'/'0'
        $overdueEnabled = isset($_POST['overdue_penalty_enabled']) ? '1' : '0';
        $autoReceipts   = isset($_POST['auto_generate_receipts']) ? '1' : '0';

        $overdueRate    = isset($_POST['overdue_penalty_rate']) ? (float)$_POST['overdue_penalty_rate'] : 5.0;
        $graceDays      = isset($_POST['penalty_grace_period']) ? (int)$_POST['penalty_grace_period'] : 0;
        $waterRate      = isset($_POST['water_rate']) ? (float)$_POST['water_rate'] : 80.0;
        $receiptPrefix  = trim($_POST['receipt_prefix'] ?? 'AR');
        $preparerName   = trim($_POST['preparer_name'] ?? 'Alice E. Frias');
        $preparerTitle  = trim($_POST['preparer_title'] ?? 'Accounting Officer');

        // Basic validation
        if ($overdueRate < 0 || $overdueRate > 100) {
            throw new Exception('Overdue penalty rate must be between 0 and 100.');
        }
        if ($graceDays < 0 || $graceDays > 365) {
            throw new Exception('Grace period must be between 0 and 365 days.');
        }
        if ($waterRate <= 0) {
            throw new Exception('Water rate must be greater than 0.');
        }
        if ($receiptPrefix === '') {
            throw new Exception('Receipt prefix cannot be empty.');
        }
        if ($preparerName === '') {
            throw new Exception('Preparer name cannot be empty.');
        }
        if ($preparerTitle === '') {
            throw new Exception('Preparer title cannot be empty.');
        }

        // Persist settings
        setSetting('overdue_penalty_enabled', $overdueEnabled, 'Enable/disable overdue penalty (1=enabled, 0=disabled)');
        setSetting('overdue_penalty_rate', (string)$overdueRate, 'Overdue penalty rate as percentage of base rent');
        setSetting('penalty_grace_period', (string)$graceDays, 'Grace period in days before penalty applies');
        setSetting('water_rate', (string)$waterRate, 'Water billing rate per unit');
        setSetting('auto_generate_receipts', $autoReceipts, 'Automatically generate receipts for payments');
        setSetting('receipt_prefix', $receiptPrefix, 'Official receipt number prefix');
        setSetting('preparer_name', $preparerName, 'Name of the person who prepares documents');
        setSetting('preparer_title', $preparerTitle, 'Title/position of the document preparer');

        // Reload settings for display
        $settings = [
            'overdue_penalty_enabled' => $overdueEnabled,
            'overdue_penalty_rate'    => (string)$overdueRate,
            'penalty_grace_period'    => (string)$graceDays,
            'water_rate'              => (string)$waterRate,
            'auto_generate_receipts'  => $autoReceipts,
            'receipt_prefix'          => $receiptPrefix,
            'preparer_name'           => $preparerName,
            'preparer_title'          => $preparerTitle,
        ];

        setFlashMessage('success', 'Settings have been updated successfully.');
        // Redirect to avoid form resubmission
        header('Location: ' . SITE_URL . 'settings.php');
        exit;
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to update settings: ' . $e->getMessage());
    }
}

include __DIR__ . '/../app/views/header.php';
?>
<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>

    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-3 py-2">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-sliders mr-1" style="color: var(--primary-color);"></i>
                        System Settings
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Manage billing workflow options and receipt settings</p>
                </div>
            </div>
        </div>

        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>

        <!-- Main Content -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Settings Form -->
                <div class="lg:col-span-2">
                    <form method="POST" class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-3 py-2 border-b border-gray-200 bg-white">
                            <div class="flex items-center mb-2 lg:mb-0">
                                <div class="w-8 h-8 rounded-lg flex items-center justify-center mr-3" style="background-color: rgba(13, 110, 253, 0.1);">
                                    <i class="bi bi-gear text-sm" style="color: var(--primary-color);"></i>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-gray-900">Billing Options</h3>
                                    <p class="text-gray-600 text-xs">Configure billing workflow and penalty settings</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-4 space-y-4">
                            <!-- Overdue Penalty Section -->
                            <div class="border-l-4 border-l-red-500 pl-4">
                                <div class="flex items-center mb-2">
                                    <i class="bi bi-exclamation-triangle text-red-600 mr-1"></i>
                                    <h4 class="text-sm font-semibold text-gray-900">Overdue Penalty Settings</h4>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="flex items-center">
                                        <input type="checkbox" id="overdue_penalty_enabled" name="overdue_penalty_enabled" 
                                               class="h-4 w-4 border-gray-300 rounded border-gray-300 rounded" 
                                               <?php echo ($settings['overdue_penalty_enabled'] === '1') ? 'checked' : ''; ?>>
                                        <span class="ml-2 text-xs font-medium text-gray-700">Enable Overdue Penalty</span>
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label for="overdue_penalty_rate" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-percent mr-1 text-gray-500"></i>Overdue Penalty Rate (%)
                                        </label>
                                        <input type="number" step="0.01" min="0" max="100" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors" 
                                               id="overdue_penalty_rate" name="overdue_penalty_rate" 
                                               value="<?php echo htmlspecialchars($settings['overdue_penalty_rate']); ?>">
                                        <p class="mt-1 text-xs text-gray-500">Applied on base rent when overdue is enabled.</p>
                                    </div>
                                    <div>
                                        <label for="penalty_grace_period" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-calendar mr-1 text-gray-500"></i>Penalty Grace Period (days)
                                        </label>
                                        <input type="number" step="1" min="0" max="365" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors" 
                                               id="penalty_grace_period" name="penalty_grace_period" 
                                               value="<?php echo htmlspecialchars($settings['penalty_grace_period']); ?>">
                                        <p class="mt-1 text-xs text-gray-500">Days after due date before penalty applies.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Water Rate Section -->
                            <div class="border-l-4 border-l-blue-500 pl-4">
                                <div class="flex items-center mb-2">
                                    <i class="bi bi-droplet text-blue-600 mr-2"></i>
                                    <h4 class="text-sm font-semibold text-gray-900">Water Billing Settings</h4>
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label for="water_rate" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-currency-peso mr-1 text-gray-500"></i>Water Rate (₱/unit)
                                        </label>
                                        <input type="number" step="0.01" min="0.01" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors" 
                                               id="water_rate" name="water_rate" 
                                               value="<?php echo htmlspecialchars($settings['water_rate']); ?>">
                                        <p class="mt-1 text-xs text-gray-500">Used for water billing and validation displays.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Receipt Settings Section -->
                            <div class="border-l-4 border-l-green-500 pl-4">
                                <div class="flex items-center mb-2">
                                    <i class="bi bi-receipt text-green-600 mr-2"></i>
                                    <h4 class="text-sm font-semibold text-gray-900">Receipt Settings</h4>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="flex items-center">
                                        <input type="checkbox" id="auto_generate_receipts" name="auto_generate_receipts" 
                                               class="h-4 w-4 border-gray-300 rounded border-gray-300 rounded" 
                                               <?php echo ($settings['auto_generate_receipts'] === '1') ? 'checked' : ''; ?>>
                                        <span class="ml-2 text-xs font-medium text-gray-700">Auto-generate Acknowledgement Receipts</span>
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label for="receipt_prefix" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-tag mr-1 text-gray-500"></i>Receipt Prefix
                                        </label>
                                        <input type="text" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors" 
                                               id="receipt_prefix" name="receipt_prefix" 
                                               value="<?php echo htmlspecialchars($settings['receipt_prefix']); ?>">
                                        <p class="mt-1 text-xs text-gray-500">Prefix used when generating AR numbers (e.g., AR, ARJPE).</p>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-eye mr-1 text-gray-500"></i>Next AR Preview
                                        </label>
                                        <div class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">Previewed on next payment</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Document Settings Section -->
                            <div class="border-l-4 border-l-purple-500 pl-4">
                                <div class="flex items-center mb-2">
                                    <i class="bi bi-person-badge text-purple-600 mr-2"></i>
                                    <h4 class="text-sm font-semibold text-gray-900">Document Preparer Settings</h4>
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label for="preparer_name" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-person mr-1 text-gray-500"></i>Preparer Name
                                        </label>
                                        <input type="text" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors" 
                                               id="preparer_name" name="preparer_name" 
                                               value="<?php echo htmlspecialchars($settings['preparer_name']); ?>"
                                               placeholder="e.g., Alice E. Frias">
                                        <p class="mt-1 text-xs text-gray-500">Name that appears on "Prepared By" in documents.</p>
                                    </div>
                                    <div>
                                        <label for="preparer_title" class="block text-xs font-medium text-gray-700 mb-1">
                                            <i class="bi bi-briefcase mr-1 text-gray-500"></i>Preparer Title
                                        </label>
                                        <input type="text" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors" 
                                               id="preparer_title" name="preparer_title" 
                                               value="<?php echo htmlspecialchars($settings['preparer_title']); ?>"
                                               placeholder="e.g., Accounting Officer">
                                        <p class="mt-1 text-xs text-gray-500">Title/position that appears below the name.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="px-4 py-4 bg-gray-50 border-t border-gray-200">
                            <div class="flex items-center justify-end space-x-3">
                                <button type="button" onclick="window.location.href='settings.php'" class="inline-flex items-center justify-center px-4 py-2 border border-gray-300 rounded-lg shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                                    <i class="bi bi-arrow-left mr-2"></i>Cancel
                                </button>
                                <button type="submit" class="inline-flex items-center justify-center px-6 py-2 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors bg-blue-600 hover:bg-blue-700">
                                    <i class="bi bi-check-circle mr-2"></i>Save Settings
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Sidebar -->
                <div class="lg:col-span-1">
                    <div class="space-y-3">
                        <!-- Important Notes -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-4 py-3 border-b border-gray-200 bg-white">
                                <div class="flex items-center">
                                    <div class="w-6 h-6 bg-blue-100 rounded-lg flex items-center justify-center mr-2">
                                        <i class="bi bi-info-circle text-blue-600 text-sm"></i>
                                    </div>
                                    <h3 class="text-sm font-semibold text-gray-900">Important Notes</h3>
                                </div>
                            </div>
                            <div class="p-4">
                                <ul class="space-y-2">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <span class="text-xs text-gray-600">Overdue penalty applies only when enabled and will be evaluated by the monthly cron and billing logic.</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <span class="text-xs text-gray-600">Water rate is used in water billing and UI previews.</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <span class="text-xs text-gray-600">Receipts are auto-generated when recording payments in the Payments module.</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <span class="text-xs text-gray-600">Receipt prefix affects future AR numbers; sequential counter is maintained automatically.</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-4 py-3 border-b border-gray-200 bg-white">
                                <div class="flex items-center">
                                    <div class="w-6 h-6 rounded-lg flex items-center justify-center mr-2" style="background-color: rgba(13, 110, 253, 0.1);">
                                        <i class="bi bi-lightning text-sm" style="color: var(--primary-color);"></i>
                                    </div>
                                    <h3 class="text-sm font-semibold text-gray-900">Quick Actions</h3>
                                </div>
                            </div>
                            <div class="p-4">
                                <div class="space-y-2">
                                    <a href="invoices.php" class="w-full inline-flex items-center justify-center px-3 py-1.5 border rounded-lg text-xs font-medium focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors hover:opacity-80" style="border-color: rgba(13, 110, 253, 0.3); color: var(--primary-color); background-color: rgba(13, 110, 253, 0.05);">
                                        <i class="bi bi-receipt mr-1"></i>Manage Invoices
                                    </a>
                                    <a href="payments.php" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-green-300 rounded-lg text-xs font-medium text-green-700 bg-green-50 hover:bg-green-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                        <i class="bi bi-credit-card mr-1"></i>Manage Payments
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include __DIR__ . '/../app/views/footer.php'; ?>