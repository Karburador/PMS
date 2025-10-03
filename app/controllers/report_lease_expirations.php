<?php
/**
 * Lease Expiration Report
 * Upcoming lease renewals and expiration tracking
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Lease Expiration Report';

try {
    $db = Database::getInstance();
    
    // Get basic lease expiration data
    $sql = "
        SELECT 
            l.id as lease_id,
            l.start_date,
            l.end_date,
            l.rent_amount,
            l.status as lease_status,
            usr.name as tenant_name,
            usr.email as tenant_email,
            u.unit_code,
            prop.name as property_name,
            DATEDIFF(l.end_date, CURDATE()) as days_remaining
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties prop ON u.property_id = prop.id
        WHERE l.status = 'active' 
        AND l.end_date IS NOT NULL 
        AND l.end_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)
        ORDER BY l.end_date ASC
        LIMIT 50
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $leases = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load lease expiration data: ' . $e->getMessage());
    $leases = [];
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-calendar-x mr-2 text-primary-600"></i>
                    Lease Expiration Report
                </h1>
                <p class="mt-1 text-xs text-gray-600">
                    Upcoming lease renewals and expiration tracking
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
                    <i class="bi bi-calendar-x text-primary-600 mr-2"></i>
                    Lease Expirations (Next 90 Days)
                </h3>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tenant</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Unit</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Property</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">End Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Days Remaining</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Rent</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($leases)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center">
                                        <i class="bi bi-calendar-x text-4xl text-gray-400 mb-2"></i>
                                        <h3 class="text-lg font-medium text-gray-900 mb-1">No Lease Expirations</h3>
                                        <p class="text-sm text-gray-500">No leases expiring in the next 90 days.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($leases as $lease): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($lease['tenant_name']); ?></div>
                                        <div class="text-sm text-gray-500"><?php echo htmlspecialchars($lease['tenant_email']); ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        <?php echo htmlspecialchars($lease['unit_code']); ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        <?php echo htmlspecialchars($lease['property_name']); ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        <?php echo formatDate($lease['end_date']); ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php 
                                        $daysRemaining = $lease['days_remaining'];
                                        $badgeClass = '';
                                        if ($daysRemaining < 0) {
                                            $badgeClass = 'bg-red-100 text-red-800';
                                            $text = abs($daysRemaining) . ' days overdue';
                                        } elseif ($daysRemaining <= 7) {
                                            $badgeClass = 'bg-red-100 text-red-800';
                                            $text = $daysRemaining . ' days';
                                        } elseif ($daysRemaining <= 30) {
                                            $badgeClass = 'bg-yellow-100 text-yellow-800';
                                            $text = $daysRemaining . ' days';
                                        } else {
                                            $badgeClass = 'bg-green-100 text-green-800';
                                            $text = $daysRemaining . ' days';
                                        }
                                        ?>
                                        <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo $badgeClass; ?>">
                                            <?php echo $text; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        ₱<?php echo number_format($lease['rent_amount'], 0); ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <a href="lease_view.php?id=<?php echo $lease['lease_id']; ?>" class="text-indigo-600 hover:text-indigo-900 mr-3">View</a>
                                        <a href="mailto:<?php echo htmlspecialchars($lease['tenant_email']); ?>" class="text-green-600 hover:text-green-900">Contact</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>

