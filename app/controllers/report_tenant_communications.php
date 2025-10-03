<?php
/**
 * Tenant Communication Log Report
 * Track all communications and interactions with tenants
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenant Communication Log';

try {
    $db = Database::getInstance();
    
    // Get communication data (using a simplified approach since we don't have a communications table)
    // We'll show recent activities and tenant contact information
    $sql = "
        SELECT 
            t.id as tenant_id,
            usr.name as tenant_name,
            usr.email as tenant_email,
            usr.phone as tenant_phone,
            u.unit_code,
            prop.name as property_name,
            l.start_date as lease_start,
            l.end_date as lease_end,
            l.status as lease_status,
            -- Recent invoice activity
            (SELECT COUNT(*) FROM invoices i WHERE i.lease_id = l.id AND i.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as recent_invoices,
            (SELECT MAX(i.created_at) FROM invoices i WHERE i.lease_id = l.id) as last_invoice_date,
            -- Recent payment activity
            (SELECT COUNT(*) FROM payments p JOIN invoices i ON p.invoice_id = i.id WHERE i.lease_id = l.id AND p.paid_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as recent_payments,
            (SELECT MAX(p.paid_at) FROM payments p JOIN invoices i ON p.invoice_id = i.id WHERE i.lease_id = l.id) as last_payment_date
        FROM tenants t
        JOIN users usr ON t.user_id = usr.id
        JOIN leases l ON t.id = l.tenant_id
        JOIN units u ON l.unit_id = u.id
        JOIN properties prop ON u.property_id = prop.id
        WHERE l.status = 'active'
        ORDER BY usr.name ASC
        LIMIT 50
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $tenants = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load tenant communication data: ' . $e->getMessage());
    $tenants = [];
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-chat-dots mr-2 text-primary-600"></i>
                    Tenant Communication Log
                </h1>
                <p class="mt-1 text-xs text-gray-600">
                    Track all communications and interactions with tenants
                </p>
            </div>
            <div class="mt-2 sm:mt-0 flex space-x-2">
                <a href="reports.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Reports
                </a>
            </div>
        </div>
    </div>
    
    <div class="px-4 py-2">
        <?php displayFlashMessage(); ?>
    </div>
    
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-chat-dots text-primary-600 mr-2"></i>
                    Tenant Contact Information & Activity
                </h3>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tenant</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Contact Info</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Property</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Lease Period</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Recent Activity</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($tenants)): ?>
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center">
                                        <i class="bi bi-chat-dots text-4xl text-gray-400 mb-2"></i>
                                        <h3 class="text-lg font-medium text-gray-900 mb-1">No Tenant Data</h3>
                                        <p class="text-sm text-gray-500">No active tenants found.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($tenants as $tenant): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($tenant['tenant_name']); ?></div>
                                        <div class="text-sm text-gray-500">ID: <?php echo $tenant['tenant_id']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900">
                                            <i class="bi bi-envelope mr-1 text-xs"></i>
                                            <?php echo htmlspecialchars($tenant['tenant_email']); ?>
                                        </div>
                                        <?php if (!empty($tenant['tenant_phone'])): ?>
                                            <div class="text-sm text-gray-500">
                                                <i class="bi bi-telephone mr-1 text-xs"></i>
                                                <?php echo htmlspecialchars($tenant['tenant_phone']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($tenant['unit_code']); ?></div>
                                        <div class="text-sm text-gray-500"><?php echo htmlspecialchars($tenant['property_name']); ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900"><?php echo formatDate($tenant['lease_start']); ?></div>
                                        <div class="text-sm text-gray-500">to <?php echo $tenant['lease_end'] ? formatDate($tenant['lease_end']) : 'Open-ended'; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                                <i class="bi bi-file-text mr-1 text-xs"></i>
                                                <?php echo $tenant['recent_invoices']; ?> invoices (30d)
                                            </span>
                                        </div>
                                        <div class="text-sm text-gray-500 mt-1">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="bi bi-credit-card mr-1 text-xs"></i>
                                                <?php echo $tenant['recent_payments']; ?> payments (30d)
                                            </span>
                                        </div>
                                        <?php if ($tenant['last_payment_date']): ?>
                                            <div class="text-xs text-gray-500 mt-1">
                                                Last payment: <?php echo formatDate($tenant['last_payment_date']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <div class="flex flex-col space-y-1">
                                            <a href="mailto:<?php echo htmlspecialchars($tenant['tenant_email']); ?>" class="text-indigo-600 hover:text-indigo-900">
                                                <i class="bi bi-envelope mr-1"></i>Email
                                            </a>
                                            <?php if (!empty($tenant['tenant_phone'])): ?>
                                                <a href="tel:<?php echo htmlspecialchars($tenant['tenant_phone']); ?>" class="text-green-600 hover:text-green-900">
                                                    <i class="bi bi-telephone mr-1"></i>Call
                                                </a>
                                            <?php endif; ?>
                                            <a href="tenant_view.php?id=<?php echo $tenant['tenant_id']; ?>" class="text-blue-600 hover:text-blue-900">
                                                <i class="bi bi-eye mr-1"></i>View
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Communication Tips Section -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-lightbulb text-primary-600 mr-2"></i>
                    Communication Tips
                </h3>
            </div>
            <div class="p-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-blue-50 rounded-lg p-4">
                        <h4 class="text-sm font-semibold text-blue-900 mb-2">
                            <i class="bi bi-envelope mr-1"></i>
                            Email Communication
                        </h4>
                        <ul class="text-xs text-blue-800 space-y-1">
                            <li>• Use professional, clear subject lines</li>
                            <li>• Include lease details and unit information</li>
                            <li>• Keep records of all email communications</li>
                            <li>• Respond promptly to tenant inquiries</li>
                        </ul>
                    </div>
                    <div class="bg-green-50 rounded-lg p-4">
                        <h4 class="text-sm font-semibold text-green-900 mb-2">
                            <i class="bi bi-telephone mr-1"></i>
                            Phone Communication
                        </h4>
                        <ul class="text-xs text-green-800 space-y-1">
                            <li>• Document all phone conversations</li>
                            <li>• Follow up important calls with email</li>
                            <li>• Be available during business hours</li>
                            <li>• Maintain professional tone</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>

