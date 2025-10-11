<?php
/**
 * eLease - Tenant View
 * Admin page for viewing detailed tenant information
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenant Details';
$tenantId = intval($_GET['id'] ?? 0);

if (!$tenantId) {
    setFlashMessage('error', 'Invalid tenant ID.');
    header('Location: ../admin/tenants_management.php');
    exit;
}

try {
    $db = Database::getInstance();
    
    // Get tenant details
    $stmt = $db->prepare("
        SELECT t.*, u.name, u.email, u.phone, u.role, u.created_at as user_created_at
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ");
    $stmt->execute([$tenantId]);
    $tenant = $stmt->fetch();
    
    if (!$tenant) {
        setFlashMessage('error', 'Tenant not found.');
        header('Location: ../admin/tenants_management.php');
        exit;
    }
    
    // Get tenant application details
    $stmt = $db->prepare("
        SELECT * FROM tenant_application_details 
        WHERE tenant_id = ?
    ");
    $stmt->execute([$tenantId]);
    $applicationDetails = $stmt->fetch();
    
    // Get current lease (only active ones)
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, u.monthly_rent, p.name as property_name
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        WHERE l.tenant_id = ? AND l.status = 'active'
        ORDER BY l.start_date DESC
        LIMIT 1
    ");
    $stmt->execute([$tenantId]);
    $currentLease = $stmt->fetch();
    
    // Get lease history
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, p.name as property_name
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        WHERE l.tenant_id = ?
        ORDER BY l.start_date DESC
        LIMIT 5
    ");
    $stmt->execute([$tenantId]);
    $leaseHistory = $stmt->fetchAll();
    
    // Get recent invoices
    $stmt = $db->prepare("
        SELECT i.*, 
               SUM(ii.total) as total_amount,
               COUNT(ii.id) as item_count
        FROM invoices i
        LEFT JOIN invoice_items ii ON i.id = ii.invoice_id
        LEFT JOIN leases l ON i.lease_id = l.id
        WHERE l.tenant_id = ?
        GROUP BY i.id
        ORDER BY i.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$tenantId]);
    $recentInvoices = $stmt->fetchAll();
    
    // Get recent payments
    $stmt = $db->prepare("
        SELECT p.*, 
               p.amount as total_amount,
               1 as item_count
        FROM payments p
        LEFT JOIN leases l ON p.lease_id = l.id
        WHERE l.tenant_id = ?
        ORDER BY p.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$tenantId]);
    $recentPayments = $stmt->fetchAll();
    
    // Get maintenance requests
    $stmt = $db->prepare("
        SELECT * FROM maintenance_requests 
        WHERE tenant_id = ?
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$tenantId]);
    $maintenanceRequests = $stmt->fetchAll();
    
    // Get financial summary
    $stmt = $db->prepare("
        SELECT 
            COUNT(DISTINCT i.id) as total_invoices,
            COALESCE(SUM(ii.total), 0) as total_invoiced,
            COUNT(DISTINCT p.id) as total_payments,
            COALESCE(SUM(p.amount), 0) as total_paid,
            COALESCE(SUM(ii.total), 0) - COALESCE(SUM(p.amount), 0) as balance
        FROM invoices i
        LEFT JOIN invoice_items ii ON i.id = ii.invoice_id
        LEFT JOIN leases l1 ON i.lease_id = l1.id
        LEFT JOIN payments p ON l1.id = p.lease_id
        WHERE l1.tenant_id = ?
    ");
    $stmt->execute([$tenantId]);
    $financialSummary = $stmt->fetch();
    
    // Get occupants
    $stmt = $db->prepare("
        SELECT * FROM tenant_occupants 
        WHERE tenant_id = ?
        ORDER BY created_at ASC
    ");
    $stmt->execute([$tenantId]);
    $occupants = $stmt->fetchAll();
    
    // Get companions
    $stmt = $db->prepare("
        SELECT * FROM tenant_companions 
        WHERE tenant_id = ?
        ORDER BY created_at ASC
    ");
    $stmt->execute([$tenantId]);
    $companions = $stmt->fetchAll();
    
    // Get parking assignments
    $stmt = $db->prepare("
        SELECT pa.*, ps.code as slot_number, ps.type as parking_type
        FROM parking_assignments pa
        JOIN parking_spaces ps ON pa.parking_space_id = ps.id
        LEFT JOIN leases l ON pa.lease_id = l.id
        WHERE l.tenant_id = ? AND pa.status = 'active'
        ORDER BY pa.created_at DESC
    ");
    $stmt->execute([$tenantId]);
    $parkingAssignments = $stmt->fetchAll();
    
    // Calculate advance payment if there's a current lease
    $advancePayment = 0;
    $coveredMonth = null;
    if ($currentLease) {
        try {
            require_once __DIR__ . '/../app/helpers/billing_functions.php';
            $advancePayment = getAdvancePaymentBalance($currentLease['id']);
            
            // Calculate which month is covered by advance payment
            if ($advancePayment > 0) {
                $moveInDate = new DateTime($currentLease['start_date']);
                $monthsCovered = floor($advancePayment / $currentLease['monthly_rent']);
                $coveredMonth = $moveInDate->add(new DateInterval('P' . $monthsCovered . 'M'))->format('Y-m');
            }
        } catch (Exception $e) {
            // Silently handle error
        }
    }
    
    // Handle ID document path
    $idDocWeb = null;
    if ($tenant['id_document_path']) {
        $idDocWeb = $tenant['id_document_path'];
    }
    
    // Handle contract document path
    $contractDocWeb = null;
    if ($tenant['contract_document_path']) {
        $contractDocWeb = $tenant['contract_document_path'];
    }
    
    // Debug info for contract path
    if (isset($_GET['debug'])) {
        echo "<!-- DEBUG: No contract_path in currentLease -->";
    }

} catch (Exception $e) {
    error_log('Error in tenant_view.php: ' . $e->getMessage());
    setFlashMessage('error', 'An error occurred while loading tenant information.');
    header('Location: ../admin/tenants_management.php');
    exit;
}

include __DIR__ . '/../app/views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-3 py-2">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-lg font-bold text-gray-900 flex items-center">
                    <i class="bi bi-person mr-1.5 text-blue-600"></i>
                    Tenant Details
                    <span class="text-sm font-normal text-gray-600 ml-1.5">- <?php echo htmlspecialchars($tenant['name']); ?></span>
                </h1>
                <p class="mt-0.5 text-xs text-gray-600">View detailed information about this tenant</p>
            </div>
            <div class="mt-1.5 sm:mt-0 flex gap-1.5">
                <a href="../admin/tenant_add.php?edit=<?php echo $tenantId; ?>" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-pencil mr-1"></i>
                    Edit Tenant
                </a>
                <a href="../admin/lease_create.php?tenant_id=<?php echo $tenantId; ?>" class="inline-flex items-center px-2 py-1 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                    <i class="bi bi-file-earmark-text mr-1"></i>
                    Create Lease
                </a>
                <a href="../admin/tenants_management.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Tenants
                </a>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <div class="px-3 py-1">
        <?php if (isset($_SESSION['flash_message'])): ?>
            <div class="mb-3 rounded-md p-2 text-xs <?= $_SESSION['flash_type'] === 'error' ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-green-50 text-green-700 border border-green-200' ?>">
                <?= $_SESSION['flash_message'] ?>
            </div>
            <?php unset($_SESSION['flash_message'], $_SESSION['flash_type']); ?>
        <?php endif; ?>
    </div>
    
    <!-- Statistics Cards -->
    <div class="px-3 pb-3">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
            <!-- Tenant Name -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-person text-sm text-blue-600"></i>
                        </div>
                    </div>
                    <div class="ml-2.5">
                        <p class="text-xs font-medium text-gray-500">Tenant Name</p>
                        <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['name']); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Current Status -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-8 h-8 <?php echo $currentLease ? 'bg-green-100' : 'bg-gray-100'; ?> rounded-lg flex items-center justify-center">
                            <i class="bi bi-<?php echo $currentLease ? 'house-check' : 'house-x'; ?> text-sm <?php echo $currentLease ? 'text-green-600' : 'text-gray-600'; ?>"></i>
                        </div>
                    </div>
                    <div class="ml-2.5">
                        <p class="text-xs font-medium text-gray-500">Status</p>
                        <p class="text-sm font-semibold <?php echo $currentLease ? 'text-green-600' : 'text-gray-600'; ?>"><?php echo $currentLease ? 'Leasing' : 'Available'; ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Current Unit -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-building text-sm text-purple-600"></i>
                        </div>
                    </div>
                    <div class="ml-2.5">
                        <p class="text-xs font-medium text-gray-500">Current Unit</p>
                        <p class="text-sm font-semibold text-gray-900"><?php echo $currentLease ? htmlspecialchars($currentLease['unit_code']) : 'N/A'; ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Monthly Rent -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-8 h-8 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-wallet2 text-sm text-green-600"></i>
                        </div>
                    </div>
                    <div class="ml-2.5">
                        <p class="text-xs font-medium text-gray-500">Monthly Rent</p>
                        <p class="text-sm font-semibold text-gray-900"><?php echo $currentLease ? formatCurrency($currentLease['monthly_rent']) : 'N/A'; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content Grid -->
    <div class="px-3 mb-3">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <!-- Tenant Details -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-3 py-2 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-person mr-1 text-blue-600"></i>
                            Personal Information
                        </h3>
                    </div>
                    <div class="p-3">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                            <div class="space-y-2">
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Name:</span>
                                    <span class="text-xs text-gray-900 font-medium"><?php echo htmlspecialchars($tenant['name']); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Email:</span>
                                    <span class="text-xs text-gray-900"><?php echo htmlspecialchars($tenant['email']); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Phone:</span>
                                    <span class="text-xs text-gray-900"><?php echo htmlspecialchars($tenant['phone']); ?></span>
                                </div>
                            </div>
                            <div class="space-y-2">
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Alias:</span>
                                    <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['alias'] ?? 'Not provided'); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Birthday:</span>
                                    <span class="text-xs text-gray-900"><?php echo $applicationDetails['birthday'] ? formatDate($applicationDetails['birthday']) : 'Not provided'; ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Birthplace:</span>
                                    <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['birthplace'] ?? 'Not provided'); ?></span>
                                </div>
                            </div>
                            <div class="space-y-2">
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Address:</span>
                                    <span class="text-xs text-gray-900">
                                        <?php 
                                        $addressParts = [];
                                        if (!empty($applicationDetails['address_city'])) $addressParts[] = $applicationDetails['address_city'];
                                        if (!empty($applicationDetails['address_province'])) $addressParts[] = $applicationDetails['address_province'];
                                        echo htmlspecialchars(implode(', ', $addressParts) ?: 'Not provided');
                                        ?>
                                    </span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Role:</span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800"><?php echo ucfirst($tenant['role']); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-xs font-medium text-gray-500 w-20">Member Since:</span>
                                    <span class="text-xs text-gray-900"><?php echo formatDate($tenant['user_created_at']); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="space-y-3">
                <!-- Current Lease Info -->
                <?php if ($currentLease): ?>
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-3 py-2 border-b border-gray-200 bg-green-50">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-house-check mr-1 text-green-600"></i>
                            Current Lease
                        </h3>
                    </div>
                    <div class="p-3">
                        <div class="space-y-2">
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">Unit:</span>
                                <span class="text-xs text-gray-900"><?php echo htmlspecialchars($currentLease['unit_code']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">Rent:</span>
                                <span class="text-xs text-gray-900"><?php echo formatCurrency($currentLease['monthly_rent']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">Start Date:</span>
                                <span class="text-xs text-gray-900"><?php echo formatDate($currentLease['start_date']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">End Date:</span>
                                <span class="text-xs text-gray-900"><?php echo formatDate($currentLease['end_date']); ?></span>
                            </div>
                            <?php if ($advancePayment > 0): ?>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">Advance:</span>
                                <span class="text-xs text-green-600"><?php echo formatCurrency($advancePayment); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Financial Summary -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-3 py-2 border-b border-gray-200">
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-graph-up mr-1 text-blue-600"></i>
                            Financial Summary
                        </h3>
                    </div>
                    <div class="p-3">
                        <div class="space-y-2">
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">Total Invoiced:</span>
                                <span class="text-xs text-gray-900"><?php echo formatCurrency($financialSummary['total_invoiced']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">Total Paid:</span>
                                <span class="text-xs text-green-600"><?php echo formatCurrency($financialSummary['total_paid']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-xs font-medium text-gray-500">Balance:</span>
                                <span class="text-xs <?php echo $financialSummary['balance'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                    <?php echo formatCurrency($financialSummary['balance']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Employment Information -->
    <div class="px-3 mb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-3 py-2 border-b border-gray-200">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-briefcase mr-1 text-blue-600"></i>
                    Employment Information
                </h3>
            </div>
            <div class="p-3">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Employer:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['company_name'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Position:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['position'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Work Phone:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['company_phone'] ?? 'Not provided'); ?></span>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Salary:</span>
                            <span class="text-xs text-gray-900"><?php echo isset($applicationDetails['salary']) && $applicationDetails['salary'] > 0 ? formatCurrency($applicationDetails['salary']) : 'Not provided'; ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Allowances:</span>
                            <span class="text-xs text-gray-900"><?php echo isset($applicationDetails['other_allowances']) && $applicationDetails['other_allowances'] > 0 ? formatCurrency($applicationDetails['other_allowances']) : 'Not provided'; ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Spouse Information -->
    <div class="px-3 mb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-3 py-2 border-b border-gray-200">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-heart mr-1 text-blue-600"></i>
                    Spouse Information
                </h3>
            </div>
            <div class="p-3">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Spouse Name:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['spouse_name'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Company:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['spouse_company'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Position:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['spouse_position'] ?? 'Not provided'); ?></span>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Phone:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['spouse_phone'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Salary:</span>
                            <span class="text-xs text-gray-900"><?php echo isset($applicationDetails['spouse_salary']) && $applicationDetails['spouse_salary'] > 0 ? formatCurrency($applicationDetails['spouse_salary']) : 'Not provided'; ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Allowances:</span>
                            <span class="text-xs text-gray-900"><?php echo isset($applicationDetails['spouse_allowances']) && $applicationDetails['spouse_allowances'] > 0 ? formatCurrency($applicationDetails['spouse_allowances']) : 'Not provided'; ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Business Information -->
    <div class="px-3 mb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-3 py-2 border-b border-gray-200">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-building mr-1 text-blue-600"></i>
                    Business Information
                </h3>
            </div>
            <div class="p-3">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Business Name:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['business_name'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Nature:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['business_nature'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Ownership:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['business_ownership'] ?? 'Not provided'); ?></span>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Address:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['business_address'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Phone:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($applicationDetails['business_phone'] ?? 'Not provided'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Emergency Contact -->
    <div class="px-3 mb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-telephone mr-1 text-blue-600"></i>
                    Emergency Contact
                </h3>
            </div>
            <div class="p-3">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Contact Name:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($tenant['emergency_contact_name'] ?? 'Not provided'); ?></span>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Contact Phone:</span>
                            <span class="text-xs text-gray-900"><?php echo htmlspecialchars($tenant['emergency_contact_phone'] ?? 'Not provided'); ?></span>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">ID Document:</span>
                            <div class="text-xs text-gray-900">
                                <?php if ($idDocWeb): ?>
                                    <a href="/PMS/<?php echo htmlspecialchars($idDocWeb); ?>" target="_blank" class="text-blue-600 hover:text-blue-800 underline">
                                        <i class="bi bi-file-earmark-text mr-1"></i>View ID
                                    </a>
                                <?php else: ?>
                                    <span class="text-gray-500">Not uploaded</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="flex items-center">
                            <span class="text-xs font-medium text-gray-500 w-20">Last Updated:</span>
                            <span class="text-xs text-gray-900"><?php echo formatDate($tenant['updated_at'] ?? $tenant['user_created_at']); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Any additional JavaScript can go here
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>