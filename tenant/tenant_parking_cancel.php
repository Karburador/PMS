<?php
/**
 * Tenant Parking Cancellation
 * Allows tenants to cancel their parking assignments
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Cancel Parking';

try {
    $db = Database::getInstance();
    
    // Get tenant's lease information
    $tenant = $db->fetch("
        SELECT t.*, l.id as lease_id, l.unit_id, u.unit_code, usr.name as tenant_name
        FROM tenants t
        JOIN leases l ON t.id = l.tenant_id
        JOIN units u ON l.unit_id = u.id
        JOIN users usr ON t.user_id = usr.id
        WHERE t.user_id = ? AND l.status = 'active'
        ORDER BY l.created_at DESC
        LIMIT 1
    ", [$_SESSION['user_id']]);
    
    if (!$tenant) {
        setFlashMessage('error', 'No active lease found.');
        header('Location: tenant_dashboard.php');
        exit;
    }
    
    // Get current parking assignments
    $parkingAssignments = $db->fetchAll("
        SELECT pa.*, ps.code as parking_code, ps.type as parking_type, ps.status as space_status
        FROM parking_assignments pa
        JOIN parking_spaces ps ON pa.parking_space_id = ps.id
        WHERE pa.lease_id = ? AND pa.status = 'active'
    ", [$tenant['lease_id']]);
    
    // Handle parking cancellation
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_parking'])) {
        $reason = trim($_POST['reason'] ?? '');
        $effectiveDate = $_POST['effective_date'] ?? date('Y-m-d');
        
        if (empty($reason)) {
            $errors[] = 'Please provide a reason for cancellation.';
        }
        
        if (empty($parkingAssignments)) {
            $errors[] = 'No active parking assignments found.';
        }
        
        if (empty($errors)) {
            $result = cancelParkingAssignment($tenant['lease_id'], $reason, $effectiveDate);
            
            if ($result['success']) {
                $cancelledCount = count($result['cancelled_assignments']);
                $totalCredit = array_sum(array_column($result['cancelled_assignments'], 'cancellation_amount'));
                
                setFlashMessage('success', 
                    "Parking cancelled successfully! {$cancelledCount} parking space(s) cancelled. " .
                    ($totalCredit > 0 ? "Credit of ₱" . number_format($totalCredit, 2) . " will be applied to your account." : "")
                );
                
                // Redirect to refresh the page
                header('Location: ' . $_SERVER['PHP_SELF']);
                exit;
            } else {
                setFlashMessage('error', 'Failed to cancel parking: ' . $result['error']);
            }
        }
    }
    
} catch (Exception $e) {
    error_log('Tenant parking cancellation error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading parking information.');
    $parkingAssignments = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="container mx-auto px-6 py-8">
    <!-- Header -->
    <div class="mb-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-car-front mr-2 text-red-600"></i>Cancel Parking
                </h1>
                <p class="mt-1 text-sm text-gray-600">
                    Cancel your parking assignment and receive credit for unused portion
                </p>
            </div>
            <a href="tenant_dashboard.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-left mr-2"></i>Back to Dashboard
            </a>
        </div>
    </div>
    
    <?php displayFlashMessage(); ?>
    
    <?php if (empty($parkingAssignments)): ?>
        <!-- No Parking Assignments -->
        <div class="bg-white shadow rounded-lg p-6">
            <div class="text-center">
                <i class="bi bi-car-front text-gray-400 text-4xl mb-4"></i>
                <h3 class="text-lg font-medium text-gray-900 mb-2">No Active Parking Assignments</h3>
                <p class="text-gray-600 mb-4">You don't have any active parking assignments to cancel.</p>
                <a href="tenant_dashboard.php" class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-house mr-2"></i>Return to Dashboard
                </a>
            </div>
        </div>
    <?php else: ?>
        <!-- Current Parking Assignments -->
        <div class="bg-white shadow rounded-lg mb-6">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Current Parking Assignments</h3>
                <p class="text-sm text-gray-600">Review your current parking assignments before cancellation</p>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach ($parkingAssignments as $assignment): ?>
                    <div class="border border-gray-200 rounded-lg p-4">
                        <div class="flex items-center justify-between mb-2">
                            <h4 class="font-medium text-gray-900"><?php echo htmlspecialchars($assignment['parking_code']); ?></h4>
                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                <?php echo ucfirst($assignment['parking_type']); ?>
                            </span>
                        </div>
                        <div class="text-sm text-gray-600 space-y-1">
                            <p><strong>Monthly Fee:</strong> ₱<?php echo number_format($assignment['monthly_fee'], 2); ?></p>
                            <p><strong>Start Date:</strong> <?php echo date('M d, Y', strtotime($assignment['start_date'])); ?></p>
                            <p><strong>Status:</strong> <span class="text-green-600">Active</span></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        
        <!-- Cancellation Form -->
        <div class="bg-white shadow rounded-lg">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Cancel Parking Assignment</h3>
                <p class="text-sm text-gray-600">Please provide the reason for cancellation and effective date</p>
            </div>
            <form method="POST" class="p-6">
                <div class="space-y-6">
                    <!-- Reason -->
                    <div>
                        <label for="reason" class="block text-sm font-medium text-gray-700 mb-2">
                            Reason for Cancellation <span class="text-red-500">*</span>
                        </label>
                        <textarea 
                            id="reason" 
                            name="reason" 
                            rows="3" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500"
                            placeholder="Please explain why you want to cancel your parking assignment..."
                            required
                        ><?php echo htmlspecialchars($_POST['reason'] ?? ''); ?></textarea>
                    </div>
                    
                    <!-- Effective Date -->
                    <div>
                        <label for="effective_date" class="block text-sm font-medium text-gray-700 mb-2">
                            Effective Date <span class="text-red-500">*</span>
                        </label>
                        <input 
                            type="date" 
                            id="effective_date" 
                            name="effective_date" 
                            value="<?php echo htmlspecialchars($_POST['effective_date'] ?? date('Y-m-d')); ?>"
                            min="<?php echo date('Y-m-d'); ?>"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500"
                            required
                        >
                        <p class="mt-1 text-xs text-gray-500">Cancellation will be effective from this date. You may receive credit for unused portion.</p>
                    </div>
                    
                    <!-- Credit Information -->
                    <div class="bg-blue-50 border border-blue-200 rounded-md p-4">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="bi bi-info-circle text-blue-400"></i>
                            </div>
                            <div class="ml-3">
                                <h4 class="text-sm font-medium text-blue-800">Credit Information</h4>
                                <div class="mt-2 text-sm text-blue-700">
                                    <ul class="list-disc list-inside space-y-1">
                                        <li>You will receive credit for the unused portion of your monthly parking fee</li>
                                        <li>Credit will be calculated based on the effective date you choose</li>
                                        <li>Credit will be applied to your account and can be used for future payments</li>
                                        <li>Parking space will be made available for other tenants</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Confirmation -->
                    <div class="bg-yellow-50 border border-yellow-200 rounded-md p-4">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="bi bi-exclamation-triangle text-yellow-400"></i>
                            </div>
                            <div class="ml-3">
                                <h4 class="text-sm font-medium text-yellow-800">Important Notice</h4>
                                <div class="mt-2 text-sm text-yellow-700">
                                    <p>Once cancelled, you will need to reapply for parking if you want to park again in the future. 
                                    Parking spaces are subject to availability.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex items-center justify-end space-x-3 pt-4 border-t border-gray-200">
                        <a href="tenant_dashboard.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                            Cancel
                        </a>
                        <button 
                            type="submit" 
                            name="cancel_parking"
                            class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500"
                            onclick="return confirm('Are you sure you want to cancel your parking assignment? This action cannot be undone.')"
                        >
                            <i class="bi bi-car-front mr-2"></i>Cancel Parking Assignment
                        </button>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
