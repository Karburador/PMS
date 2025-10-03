<?php
/**
 * eLease - Unit View
 * Admin page for viewing detailed unit information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Unit Details';
$unitId = intval($_GET['id'] ?? 0);

if (!$unitId) {
    setFlashMessage('error', 'Invalid unit ID.');
    header('Location: units.php');
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get unit details with property information
    $stmt = $db->prepare("
        SELECT u.*, p.name as property_name, p.property_type, p.address as property_address
        FROM units u
        LEFT JOIN properties p ON u.property_id = p.id
        WHERE u.id = ?
    ");
    $stmt->execute([$unitId]);
    $unit = $stmt->fetch();
    
    if (!$unit) {
        setFlashMessage('error', 'Unit not found.');
        header('Location: units.php');
        exit;
    }
    
    // Get current lease if unit is occupied
    $stmt = $db->prepare("
        SELECT l.*, t.id as tenant_id, usr.name as tenant_name, usr.email as tenant_email
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.unit_id = ? AND l.status = 'active'
        ORDER BY l.start_date DESC
        LIMIT 1
    ");
    $stmt->execute([$unitId]);
    $currentLease = $stmt->fetch();
    
    // Get all leases for this unit
    $stmt = $db->prepare("
        SELECT l.*, usr.name as tenant_name
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.unit_id = ?
        ORDER BY l.start_date DESC
    ");
    $stmt->execute([$unitId]);
    $allLeases = $stmt->fetchAll();
    
    // Get recent payments for this unit
    $stmt = $db->prepare("
        SELECT p.*, i.invoice_no, usr.name as tenant_name
        FROM payments p
        JOIN leases l ON p.lease_id = l.id
        JOIN invoices i ON p.invoice_id = i.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.unit_id = ?
        ORDER BY p.paid_at DESC
        LIMIT 10
    ");
    $stmt->execute([$unitId]);
    $recentPayments = $stmt->fetchAll();
    
    // Get recent invoices for this unit
    $stmt = $db->prepare("
        SELECT i.*, usr.name as tenant_name
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.unit_id = ?
        ORDER BY i.issue_date DESC
        LIMIT 10
    ");
    $stmt->execute([$unitId]);
    $recentInvoices = $stmt->fetchAll();
    
    // Get rent payments (payments for invoices with rent items)
    $stmt = $db->prepare("
        SELECT p.*, l.id as lease_id, l.start_date, l.end_date, l.rent_amount,
               usr.name as tenant_name, i.invoice_no, i.issue_date, i.due_date, i.status as invoice_status,
               ii.kind, ii.description as item_description, ii.total as item_amount
        FROM payments p
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        LEFT JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN invoice_items ii ON i.id = ii.invoice_id AND ii.kind = 'rent'
        WHERE l.unit_id = ? AND ii.kind = 'rent'
        ORDER BY p.paid_at DESC
    ");
    $stmt->execute([$unitId]);
    $rentPayments = $stmt->fetchAll();
    
    // Get water payments (payments for invoices with water items)
    $stmt = $db->prepare("
        SELECT p.*, l.id as lease_id, l.start_date, l.end_date, l.rent_amount,
               usr.name as tenant_name, i.invoice_no, i.issue_date, i.due_date, i.status as invoice_status,
               ii.kind, ii.description as item_description, ii.total as item_amount
        FROM payments p
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        LEFT JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN invoice_items ii ON i.id = ii.invoice_id AND ii.kind = 'water'
        WHERE l.unit_id = ? AND ii.kind = 'water'
        ORDER BY p.paid_at DESC
    ");
    $stmt->execute([$unitId]);
    $waterPayments = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load unit details: ' . $e->getMessage());
    header('Location: units.php');
    exit;
}

include __DIR__ . '/../views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-house mr-2 text-primary-600"></i>
                    Unit Details
                    <span class="text-base font-normal text-gray-600 ml-2">- <?php echo htmlspecialchars($unit['unit_code']); ?></span>
                </h1>
                <p class="mt-1 text-xs text-gray-600">View detailed information about this rental unit</p>
            </div>
            <div class="mt-2 sm:mt-0 flex gap-2">
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" onclick="editUnit(<?php echo htmlspecialchars(json_encode($unit)); ?>)">
                    <i class="bi bi-pencil mr-1"></i>
                    Edit Unit
                </button>
                <a href="units.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Units
                </a>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-4 py-2">
        <?php displayFlashMessage(); ?>
    </div>
    
    <!-- Statistics Cards -->
    <div class="px-4 pb-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            
            <!-- Billing Information -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-house-heart text-lg text-green-600"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <?php 
                        $rate = 0;
                        $period = '';
                        if ($unit['unit_type'] === 'transient' || $unit['billing_frequency'] === 'daily') {
                            $rate = $unit['daily_rate'] ?? 0;
                            $period = 'Daily Rate';
                        } elseif ($unit['billing_frequency'] === 'weekly') {
                            $rate = $unit['weekly_rate'] ?? 0;
                            $period = 'Weekly Rate';
                        } else {
                            $rate = $unit['monthly_rent'] ?? 0;
                            $period = 'Monthly Rent';
                        }
                        ?>
                        <p class="text-xs font-medium text-gray-500"><?php echo $period; ?></p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo formatCurrency($rate); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Current Status -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 <?php echo $currentLease ? 'bg-green-100' : 'bg-gray-100'; ?> rounded-lg flex items-center justify-center">
                            <i class="bi bi-<?php echo $currentLease ? 'person-check' : 'house-door'; ?> text-lg <?php echo $currentLease ? 'text-green-600' : 'text-gray-600'; ?>"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <p class="text-xs font-medium text-gray-500">Status</p>
                        <p class="text-2xl font-semibold <?php echo $currentLease ? 'text-green-600' : 'text-gray-600'; ?>"><?php echo $currentLease ? 'Occupied' : 'Available'; ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Unit Type -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 <?php 
                            $unitType = $unit['unit_type'] ?? 'residential_2br';
                            switch($unitType) {
                                case 'transient':
                                    echo 'bg-purple-100';
                                    break;
                                case 'commercial':
                                    echo 'bg-orange-100';
                                    break;
                                case 'studio_type':
                                    echo 'bg-green-100';
                                    break;
                                case 'residential_2br':
                                default:
                                    echo 'bg-blue-100';
                                    break;
                            }
                        ?> rounded-lg flex items-center justify-center">
                            <i class="bi bi-<?php 
                                switch($unitType) {
                                    case 'transient':
                                        echo 'clock';
                                        break;
                                    case 'commercial':
                                        echo 'briefcase';
                                        break;
                                    case 'studio_type':
                                        echo 'building';
                                        break;
                                    case 'residential_2br':
                                    default:
                                        echo 'house';
                                        break;
                                }
                            ?> text-lg <?php 
                                switch($unitType) {
                                    case 'transient':
                                        echo 'text-purple-600';
                                        break;
                                    case 'commercial':
                                        echo 'text-orange-600';
                                        break;
                                    case 'studio_type':
                                        echo 'text-green-600';
                                        break;
                                    case 'residential_2br':
                                    default:
                                        echo 'text-blue-600';
                                        break;
                                }
                            ?>"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <p class="text-xs font-medium text-gray-500">Unit Type</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php 
                            $unitType = $unit['unit_type'] ?? 'residential_2br';
                            switch($unitType) {
                                case 'residential_2br':
                                    echo 'Residential 2BR';
                                    break;
                                case 'commercial':
                                    echo 'Commercial';
                                    break;
                                case 'studio_type':
                                    echo 'Studio Type';
                                    break;
                                case 'transient':
                                    echo 'Transient (Daily)';
                                    break;
                                default:
                                    echo 'Residential 2BR';
                                    break;
                            }
                        ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Property -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-building text-lg text-purple-600"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <p class="text-xs font-medium text-gray-500">Property</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo htmlspecialchars($unit['property_name'] ?? 'N/A'); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content Grid -->
    <div class="px-4 mb-4">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Unit Details -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-info-circle mr-2 text-primary-600"></i>
                            Unit Information
                        </h3>
                    </div>
                    <div class="p-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-3">
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Property:</span>
                                    <div class="flex items-center">
                                        <?php if ($unit['property_name']): ?>
                                            <span class="text-sm text-gray-900"><?php echo htmlspecialchars($unit['property_name']); ?></span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800 ml-2"><?php echo ucfirst($unit['property_type']); ?></span>
                                        <?php else: ?>
                                            <span class="text-sm text-gray-500">No Property Assigned</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Unit Code:</span>
                                    <span class="text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($unit['unit_code']); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Unit Type:</span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php 
                                        $unitType = $unit['unit_type'] ?? 'residential_2br';
                                        switch($unitType) {
                                            case 'transient':
                                                echo 'bg-purple-100 text-purple-800';
                                                break;
                                            case 'commercial':
                                                echo 'bg-orange-100 text-orange-800';
                                                break;
                                            case 'studio_type':
                                                echo 'bg-green-100 text-green-800';
                                                break;
                                            case 'residential_2br':
                                            default:
                                                echo 'bg-blue-100 text-blue-800';
                                                break;
                                        }
                                    ?>">
                                        <i class="bi bi-<?php 
                                            switch($unitType) {
                                                case 'transient':
                                                    echo 'clock';
                                                    break;
                                                case 'commercial':
                                                    echo 'briefcase';
                                                    break;
                                                case 'studio_type':
                                                    echo 'building';
                                                    break;
                                                case 'residential_2br':
                                                default:
                                                    echo 'house';
                                                    break;
                                            }
                                        ?> mr-1"></i>
                                        <?php 
                                            switch($unitType) {
                                                case 'residential_2br':
                                                    echo 'Residential 2BR';
                                                    break;
                                                case 'commercial':
                                                    echo 'Commercial';
                                                    break;
                                                case 'studio_type':
                                                    echo 'Studio Type';
                                                    break;
                                                case 'transient':
                                                    echo 'Transient (Daily)';
                                                    break;
                                                default:
                                                    echo 'Residential 2BR';
                                                    break;
                                            }
                                        ?>
                                    </span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Billing:</span>
                                    <span class="text-sm font-semibold text-green-600">
                                        <?php 
                                        $rate = 0;
                                        $period = '';
                                        if ($unit['unit_type'] === 'transient' || $unit['billing_frequency'] === 'daily') {
                                            $rate = $unit['daily_rate'] ?? 0;
                                            $period = 'Daily';
                                        } elseif ($unit['billing_frequency'] === 'weekly') {
                                            $rate = $unit['weekly_rate'] ?? 0;
                                            $period = 'Weekly';
                                        } else {
                                            $rate = $unit['monthly_rent'] ?? 0;
                                            $period = 'Monthly';
                                        }
                                        echo formatCurrency($rate) . ' (' . $period . ')';
                                        ?>
                                    </span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Status:</span>
                                    <?php echo getStatusBadge($unit['status']); ?>
                                </div>
                            </div>
                            <div class="space-y-3">
                                <?php if ($unit['property_address']): ?>
                                    <div>
                                        <span class="text-sm font-medium text-gray-500">Property Address:</span>
                                        <div class="text-sm text-gray-900 mt-1"><?php echo nl2br(htmlspecialchars($unit['property_address'])); ?></div>
                                    </div>
                                <?php endif; ?>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Created:</span>
                                    <span class="text-sm text-gray-900"><?php echo formatDate($unit['created_at']); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Current Tenant Info -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-person mr-2 text-primary-600"></i>
                            Current Tenant
                        </h3>
                    </div>
                    <div class="p-4">
                        <?php if ($currentLease): ?>
                            <div class="text-center">
                                <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="bi bi-person-check text-2xl text-green-600"></i>
                                </div>
                                <h4 class="text-lg font-semibold text-gray-900 mb-2"><?php echo htmlspecialchars($currentLease['tenant_name']); ?></h4>
                                <div class="space-y-2">
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-500">Email:</span>
                                        <span class="text-sm text-gray-900"><?php echo htmlspecialchars($currentLease['tenant_email']); ?></span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-500">Phone:</span>
                                        <span class="text-sm text-gray-900"><?php echo htmlspecialchars($currentLease['tenant_phone'] ?? 'N/A'); ?></span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-500">Since:</span>
                                        <span class="text-sm text-gray-900"><?php echo formatDate($currentLease['start_date']); ?></span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-500">Lease Ends:</span>
                                        <span class="text-sm text-gray-900"><?php echo formatDate($currentLease['end_date']); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="text-center">
                                <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="bi bi-house-door text-2xl text-gray-400"></i>
                                </div>
                                <h4 class="text-lg font-semibold text-gray-500 mb-2">Available</h4>
                                <p class="text-sm text-gray-500">This unit is currently available for leasing.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
            
    <!-- Lease History -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900">Lease History</h3>
            </div>
            <div class="p-4">
                <?php if (empty($allLeases)): ?>
                    <p class="text-xs text-gray-500 text-center">No lease history found for this unit.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Start Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">End Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Duration</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rent Amount</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($allLeases as $lease): ?>
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900"><?php echo htmlspecialchars($lease['tenant_name']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900"><?php echo formatDate($lease['start_date']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($lease['end_date']): ?>
                                                <?php echo formatDate($lease['end_date']); ?>
                                            <?php else: ?>
                                                <span class="text-gray-500">Ongoing</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php 
                                            if ($lease['end_date']) {
                                                $start = new DateTime($lease['start_date']);
                                                $end = new DateTime($lease['end_date']);
                                                $diff = $start->diff($end);
                                                $months = ($diff->y * 12) + $diff->m;
                                                $days = $diff->d;
                                                
                                                if ($months > 0) {
                                                    echo $months . ' month' . ($months > 1 ? 's' : '');
                                                    if ($days > 0) {
                                                        echo ' ' . $days . ' day' . ($days > 1 ? 's' : '');
                                                    }
                                                } else {
                                                    echo $days . ' day' . ($days > 1 ? 's' : '');
                                                }
                                            } else {
                                                $start = new DateTime($lease['start_date']);
                                                $now = new DateTime();
                                                $diff = $start->diff($now);
                                                $months = ($diff->y * 12) + $diff->m;
                                                $days = $diff->d;
                                                
                                                if ($months > 0) {
                                                    echo $months . ' month' . ($months > 1 ? 's' : '') . ' (ongoing)';
                                                } else {
                                                    echo $days . ' day' . ($days > 1 ? 's' : '') . ' (ongoing)';
                                                }
                                            }
                                            ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900"><?php echo formatCurrency($lease['rent_amount']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($lease['status'] === 'active'): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Active</span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">Ended</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <a href="lease_view.php?id=<?php echo $lease['id']; ?>" class="inline-flex items-center px-2 py-1 border border-blue-300 rounded text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                                                <i class="bi bi-eye mr-1"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
            
    <!-- Rent Billing History -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 bg-primary-600 text-white">
                <h3 class="text-base font-semibold text-white flex items-center">
                    <i class="bi bi-house-door mr-2"></i>Rent Billing History
                </h3>
            </div>
            <div class="p-4">
                <?php if (empty($rentPayments)): ?>
                    <p class="text-xs text-gray-500 text-center">No rent payment history found for this unit.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Lease Period</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rent Amount</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($rentPayments as $payment): ?>
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="font-semibold"><?php echo formatDate($payment['paid_at']); ?></div>
                                            <div class="text-gray-500"><?php echo date('H:i', strtotime($payment['paid_at'])); ?></div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <span class="font-semibold text-primary-600"><?php echo htmlspecialchars($payment['tenant_name']); ?></span>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="text-xs">
                                                <?php echo formatDate($payment['start_date']); ?> - 
                                                <?php echo $payment['end_date'] ? formatDate($payment['end_date']) : 'Ongoing'; ?>
                                            </div>
                                            <div class="text-gray-500">
                                                <?php echo getCoveredMonth($payment['start_date'], $payment['end_date']); ?>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($payment['invoice_no']): ?>
                                                <span class="font-semibold text-blue-600"><?php echo htmlspecialchars($payment['invoice_no']); ?></span>
                                                <div class="text-gray-500">
                                                    Due: <?php echo formatDate($payment['due_date']); ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-500">Direct Payment</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="font-semibold text-green-600">₱<?php echo number_format($payment['item_amount'], 2); ?></div>
                                            <div class="text-gray-500"><?php echo htmlspecialchars($payment['item_description']); ?></div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php 
                                            $method = $payment['method'];
                                            $methodClass = $method === 'cash' ? 'bg-green-100 text-green-800' : ($method === 'gcash' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800');
                                            $methodLabel = $method === 'online' ? 'Online' : ucfirst($method);
                                            ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $methodClass; ?>">
                                                <i class="bi bi-<?php echo $method === 'cash' ? 'cash' : 'phone'; ?> mr-1"></i>
                                                <?php echo $methodLabel; ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($payment['reference_no']): ?>
                                                <code class="text-xs bg-gray-100 px-1 py-0.5 rounded"><?php echo htmlspecialchars($payment['reference_no']); ?></code>
                                            <?php else: ?>
                                                <span class="text-gray-500">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($payment['invoice_status']): ?>
                                                <?php 
                                                $statusClass = $payment['invoice_status'] === 'paid' ? 'bg-green-100 text-green-800' : 
                                                             ($payment['invoice_status'] === 'partial' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800');
                                                ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                    <?php echo ucfirst($payment['invoice_status']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Paid</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="flex space-x-1">
                                                <a href="payment_view.php?id=<?php echo $payment['id']; ?>" 
                                                   class="inline-flex items-center px-2 py-1 border border-blue-300 rounded text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" title="View Payment">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <?php if ($payment['invoice_no']): ?>
                                                    <a href="invoice_view.php?id=<?php echo $payment['invoice_id']; ?>" 
                                                       class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-gray-50 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" title="View Invoice">
                                                        <i class="bi bi-receipt"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Rent Summary -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-green-600 mb-1">₱<?php echo number_format(array_sum(array_column($rentPayments, 'item_amount')), 2); ?></div>
                            <div class="text-xs text-gray-500">Total Rent Collected</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1"><?php echo count($rentPayments); ?></div>
                            <div class="text-xs text-gray-500">Rent Payments</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-primary-600 mb-1"><?php echo count(array_unique(array_column($rentPayments, 'tenant_name'))); ?></div>
                            <div class="text-xs text-gray-500">Unique Tenants</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
            
    <!-- Water Billing History -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 bg-blue-600 text-white">
                <h3 class="text-base font-semibold text-white flex items-center">
                    <i class="bi bi-droplet mr-2"></i>Water Billing History
                </h3>
            </div>
            <div class="p-4">
                <?php if (empty($waterPayments)): ?>
                    <p class="text-xs text-gray-500 text-center">No water payment history found for this unit.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Lease Period</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Water Amount</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($waterPayments as $payment): ?>
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="font-semibold"><?php echo formatDate($payment['paid_at']); ?></div>
                                            <div class="text-gray-500"><?php echo date('H:i', strtotime($payment['paid_at'])); ?></div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <span class="font-semibold text-blue-600"><?php echo htmlspecialchars($payment['tenant_name']); ?></span>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="text-xs">
                                                <?php echo formatDate($payment['start_date']); ?> - 
                                                <?php echo $payment['end_date'] ? formatDate($payment['end_date']) : 'Ongoing'; ?>
                                            </div>
                                            <div class="text-gray-500">
                                                <?php echo getCoveredMonth($payment['start_date'], $payment['end_date']); ?>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($payment['invoice_no']): ?>
                                                <span class="font-semibold text-blue-600"><?php echo htmlspecialchars($payment['invoice_no']); ?></span>
                                                <div class="text-gray-500">
                                                    Due: <?php echo formatDate($payment['due_date']); ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-500">Direct Payment</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="font-semibold text-blue-600">₱<?php echo number_format($payment['item_amount'], 2); ?></div>
                                            <div class="text-gray-500"><?php echo htmlspecialchars($payment['item_description']); ?></div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php 
                                            $method = $payment['method'];
                                            $methodClass = $method === 'cash' ? 'bg-green-100 text-green-800' : ($method === 'gcash' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800');
                                            $methodLabel = $method === 'online' ? 'Online' : ucfirst($method);
                                            ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $methodClass; ?>">
                                                <i class="bi bi-<?php echo $method === 'cash' ? 'cash' : 'phone'; ?> mr-1"></i>
                                                <?php echo $methodLabel; ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($payment['reference_no']): ?>
                                                <code class="text-xs bg-gray-100 px-1 py-0.5 rounded"><?php echo htmlspecialchars($payment['reference_no']); ?></code>
                                            <?php else: ?>
                                                <span class="text-gray-500">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($payment['invoice_status']): ?>
                                                <?php 
                                                $statusClass = $payment['invoice_status'] === 'paid' ? 'bg-green-100 text-green-800' : 
                                                             ($payment['invoice_status'] === 'partial' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800');
                                                ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                    <?php echo ucfirst($payment['invoice_status']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Paid</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="flex space-x-1">
                                                <a href="payment_view.php?id=<?php echo $payment['id']; ?>" 
                                                   class="inline-flex items-center px-2 py-1 border border-blue-300 rounded text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" title="View Payment">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <?php if ($payment['invoice_no']): ?>
                                                    <a href="invoice_view.php?id=<?php echo $payment['invoice_id']; ?>" 
                                                       class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-gray-50 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" title="View Invoice">
                                                        <i class="bi bi-receipt"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Water Summary -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1">₱<?php echo number_format(array_sum(array_column($waterPayments, 'item_amount')), 2); ?></div>
                            <div class="text-xs text-gray-500">Total Water Collected</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1"><?php echo count($waterPayments); ?></div>
                            <div class="text-xs text-gray-500">Water Payments</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-primary-600 mb-1"><?php echo count(array_unique(array_column($waterPayments, 'tenant_name'))); ?></div>
                            <div class="text-xs text-gray-500">Tenants with Water</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Edit Unit Modal -->
<div class="modal fade" id="editUnitModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="units.php">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="modal-header">
                    <h5 class="modal-title">Edit Unit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php
                    // Get properties for dropdown
                    $stmt = $db->prepare("SELECT id, name, property_type FROM properties ORDER BY name");
                    $stmt->execute();
                    $properties = $stmt->fetchAll();
                    ?>
                    <div class="mb-3">
                        <label for="edit_property_id" class="form-label">Property *</label>
                        <select class="form-select" id="edit_property_id" name="property_id" required>
                            <option value="">Select Property</option>
                            <?php foreach ($properties as $property): ?>
                                <option value="<?php echo $property['id']; ?>">
                                    <?php echo htmlspecialchars($property['name'] . ' (' . ucfirst($property['property_type']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="edit_unit_code" class="form-label">Unit Code *</label>
                        <input type="text" class="form-control" id="edit_unit_code" name="unit_code" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_unit_type" class="form-label">Unit Type *</label>
                        <select class="form-select" id="edit_unit_type" name="unit_type" onchange="toggleEditBillingFields()" required>
                            <option value="residential_2br">Residential 2BR</option>
                            <option value="commercial">Commercial</option>
                            <option value="studio_type">Studio Type</option>
                            <option value="transient">Transient (Daily)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="edit_billing_frequency" class="form-label">Billing Frequency *</label>
                        <select class="form-select" id="edit_billing_frequency" name="billing_frequency" onchange="toggleEditBillingFields()" required>
                            <option value="monthly">Monthly</option>
                            <option value="weekly">Weekly</option>
                            <option value="daily">Daily</option>
                        </select>
                    </div>
                    
                    <!-- Monthly Rent Field -->
                    <div class="mb-3" id="edit_monthly_rent_field">
                        <label for="edit_monthly_rent" class="form-label">Monthly Rent *</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" class="form-control" id="edit_monthly_rent" name="monthly_rent" 
                                   step="0.01" min="0">
                        </div>
                    </div>
                    
                    <!-- Weekly Rate Field -->
                    <div class="mb-3 hidden" id="edit_weekly_rate_field">
                        <label for="edit_weekly_rate" class="form-label">Weekly Rate *</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" class="form-control" id="edit_weekly_rate" name="weekly_rate" 
                                   step="0.01" min="0">
                        </div>
                    </div>
                    
                    <!-- Daily Rate Field -->
                    <div class="mb-3 hidden" id="edit_daily_rate_field">
                        <label for="edit_daily_rate" class="form-label">Daily Rate *</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" class="form-control" id="edit_daily_rate" name="daily_rate" 
                                   step="0.01" min="0">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="edit_status" class="form-label">Status</label>
                        <select class="form-select" id="edit_status" name="status">
                            <option value="available">Available</option>
                            <option value="occupied">Occupied</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Unit</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editUnit(unit) {
    document.getElementById('edit_id').value = unit.id;
    document.getElementById('edit_property_id').value = unit.property_id;
    document.getElementById('edit_unit_code').value = unit.unit_code;
    document.getElementById('edit_unit_type').value = unit.unit_type || 'residential_2br';
    document.getElementById('edit_billing_frequency').value = unit.billing_frequency || 'monthly';
    document.getElementById('edit_monthly_rent').value = unit.monthly_rent || 0;
    document.getElementById('edit_weekly_rate').value = unit.weekly_rate || 0;
    document.getElementById('edit_daily_rate').value = unit.daily_rate || 0;
    document.getElementById('edit_status').value = unit.status;
    
    // Toggle billing fields based on unit type and billing frequency
    toggleEditBillingFields();
    
    new bootstrap.Modal(document.getElementById('editUnitModal')).show();
}

function toggleEditBillingFields() {
    const unitType = document.getElementById('edit_unit_type').value;
    const billingFrequency = document.getElementById('edit_billing_frequency').value;
    
    // Hide all billing fields first
    document.getElementById('edit_monthly_rent_field').classList.add('hidden');
    document.getElementById('edit_weekly_rate_field').classList.add('hidden');
    document.getElementById('edit_daily_rate_field').classList.add('hidden');
    
    // Remove required attributes
    document.getElementById('edit_monthly_rent').removeAttribute('required');
    document.getElementById('edit_weekly_rate').removeAttribute('required');
    document.getElementById('edit_daily_rate').removeAttribute('required');
    
    // Show appropriate field based on unit type and billing frequency
    if (unitType === 'transient' || billingFrequency === 'daily') {
        document.getElementById('edit_daily_rate_field').classList.remove('hidden');
        document.getElementById('edit_daily_rate').setAttribute('required', 'required');
        // Auto-set billing frequency to daily for transient units
        if (unitType === 'transient') {
            document.getElementById('edit_billing_frequency').value = 'daily';
        }
    } else if (billingFrequency === 'weekly') {
        document.getElementById('edit_weekly_rate_field').classList.remove('hidden');
        document.getElementById('edit_weekly_rate').setAttribute('required', 'required');
    } else {
        document.getElementById('edit_monthly_rent_field').classList.remove('hidden');
        document.getElementById('edit_monthly_rent').setAttribute('required', 'required');
    }
}
</script>

<style>
.card {
    border: none;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15) !important;
}

.card-header {
    color: white;
}

.table th {
    background-color: #f8f9fc;
    border-top: none;
    font-weight: 600;
    color: #5a5c69;
}
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>