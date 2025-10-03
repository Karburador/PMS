<?php
/**
 * eLease - Tenant View
 * Admin page for viewing detailed tenant information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Tenant Details';
$tenantId = intval($_GET['id'] ?? 0);

if (!$tenantId) {
    setFlashMessage('error', 'Invalid tenant ID.');
    header('Location: tenants.php');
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
        header('Location: tenants.php');
        exit;
    }
    
    // Get current lease (only active ones)
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, u.monthly_rent, u.lease_contract_path AS contract_path
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        WHERE l.tenant_id = ? AND l.status = 'active'
        ORDER BY l.start_date DESC
        LIMIT 1
    ");
    $stmt->execute([$tenantId]);
    $currentLease = $stmt->fetch();
    
    // Get current transient lease (only active ones)
    $stmt = $db->prepare("
        SELECT t.*, u.unit_code, u.monthly_rent, u.unit_type,
               DATEDIFF(t.check_out_date, t.check_in_date) as duration_days,
               TIMESTAMPDIFF(HOUR, 
                   CONCAT(t.check_in_date, ' ', t.check_in_time), 
                   CONCAT(t.check_out_date, ' ', COALESCE(t.actual_check_out_time, t.check_out_time))
               ) as duration_hours
        FROM transient_occupancy t
        JOIN units u ON t.unit_id = u.id
        WHERE t.tenant_id = ? AND t.status = 'active'
        ORDER BY t.check_in_date DESC
        LIMIT 1
    ");
    $stmt->execute([$tenantId]);
    $currentTransientLease = $stmt->fetch();
    
    // DEBUG: Check if lease is found
    if (isset($_GET['debug'])) {
        echo "<!-- DEBUG: currentLease found: " . ($currentLease ? 'YES' : 'NO') . " -->";
        if ($currentLease) {
            echo "<!-- DEBUG: contract_path: " . htmlspecialchars($currentLease['contract_path'] ?? 'NULL') . " -->";
        }
    }
    
    // If no active lease but tenant has unit_id, clear it (data cleanup)
    if (!$currentLease && $tenant['unit_id']) {
        $stmt = $db->prepare("UPDATE tenants SET unit_id = NULL WHERE id = ?");
        $stmt->execute([$tenantId]);
        $tenant['unit_id'] = null;
    }
    
    // Get all leases
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, u.monthly_rent, u.lease_contract_path AS contract_path
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        WHERE l.tenant_id = ?
        ORDER BY l.start_date DESC
    ");
    $stmt->execute([$tenantId]);
    $allLeases = $stmt->fetchAll();
    
    // Get companions
    $stmt = $db->prepare("
        SELECT * FROM tenant_companions
        WHERE tenant_id = ?
        ORDER BY created_at
    ");
    $stmt->execute([$tenantId]);
    $companions = $stmt->fetchAll();
    
    // Get recent payments
    $stmt = $db->prepare("
        SELECT p.*, l.rent_amount
        FROM payments p
        JOIN leases l ON p.lease_id = l.id
        WHERE l.tenant_id = ?
        ORDER BY p.paid_at DESC
        LIMIT 10
    ");
    $stmt->execute([$tenantId]);
    $recentPayments = $stmt->fetchAll();
    
    // Get recent invoices
    $stmt = $db->prepare("
        SELECT i.*, l.rent_amount
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        WHERE l.tenant_id = ?
        ORDER BY i.issue_date DESC
        LIMIT 10
    ");
    $stmt->execute([$tenantId]);
    $recentInvoices = $stmt->fetchAll();
    
    // Get rent payments (payments for invoices with rent, advance, and deposit items)
    $stmt = $db->prepare("
        SELECT p.*, l.id as lease_id, l.start_date, l.end_date, l.rent_amount,
               u.unit_code, i.invoice_no, i.issue_date, i.due_date, i.status as invoice_status,
               ii.kind, ii.description as item_description, ii.total as item_amount
        FROM payments p
        JOIN leases l ON p.lease_id = l.id
        JOIN units u ON l.unit_id = u.id
        LEFT JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN invoice_items ii ON i.id = ii.invoice_id AND ii.kind IN ('rent', 'advance', 'deposit')
        WHERE l.tenant_id = ? AND ii.kind IN ('rent', 'advance', 'deposit')
        ORDER BY p.paid_at DESC
    ");
    $stmt->execute([$tenantId]);
    $rentPayments = $stmt->fetchAll();
    
    // Get water payments (payments for invoices with water items)
    $stmt = $db->prepare("
        SELECT p.*, l.id as lease_id, l.start_date, l.end_date, l.rent_amount,
               u.unit_code, i.invoice_no, i.issue_date, i.due_date, i.status as invoice_status,
               ii.kind, ii.description as item_description, ii.total as item_amount
        FROM payments p
        JOIN leases l ON p.lease_id = l.id
        JOIN units u ON l.unit_id = u.id
        LEFT JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN invoice_items ii ON i.id = ii.invoice_id AND ii.kind = 'water'
        WHERE l.tenant_id = ? AND ii.kind = 'water'
        ORDER BY p.paid_at DESC
    ");
    $stmt->execute([$tenantId]);
    $waterPayments = $stmt->fetchAll();
    
    // Get parking billing history
    $stmt = $db->prepare("
        SELECT i.*, l.id as lease_id, l.start_date, l.end_date,
               u.unit_code, ii.kind, ii.description as item_description, ii.total as item_amount,
               pa.parking_space_id, ps.code as parking_code, ps.type as parking_type,
               p.name as property_name
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        JOIN invoice_items ii ON i.id = ii.invoice_id AND ii.kind = 'parking'
        LEFT JOIN parking_assignments pa ON l.id = pa.lease_id AND pa.status = 'active'
        LEFT JOIN parking_spaces ps ON pa.parking_space_id = ps.id
        WHERE l.tenant_id = ? AND ii.kind = 'parking'
        ORDER BY i.issue_date DESC
    ");
    $stmt->execute([$tenantId]);
    $parkingBillingHistory = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load tenant details: ' . $e->getMessage());
    header('Location: tenants.php');
    exit;
}

/**
 * Normalize storage paths to web paths for rendering
 */
$idDocWeb = null;
if (!empty($tenant['id_document_path'])) {
    $p = $tenant['id_document_path'];
    if (strpos($p, 'uploads/') !== false) {
        $idDocWeb = $p;
    } elseif (strpos($p, UPLOAD_PATH) === 0) {
        $idDocWeb = 'uploads/' . ltrim(substr($p, strlen(UPLOAD_PATH)), "/\\");
    } else {
        $idDocWeb = ltrim($p, "/\\");
    }
}

$contractWeb = null;
if (!empty($currentLease['contract_path'] ?? '')) {
    $cp = $currentLease['contract_path'];
    if (strpos($cp, 'uploads/') === 0) {
        // Path already starts with uploads/
        $contractWeb = $cp;
    } elseif (strpos($cp, UPLOAD_PATH) === 0) {
        // Path starts with full UPLOAD_PATH, convert to relative
        $contractWeb = 'uploads/' . ltrim(substr($cp, strlen(UPLOAD_PATH)), "/\\");
    } else {
        // Other paths, ensure they start with uploads/
        $contractWeb = 'uploads/' . ltrim($cp, "/\\");
    }
    
    // DEBUG: Contract path processing
    if (isset($_GET['debug'])) {
        echo "<!-- DEBUG: Original contract_path: " . htmlspecialchars($cp) . " -->";
        echo "<!-- DEBUG: Processed contractWeb: " . htmlspecialchars($contractWeb) . " -->";
    }
} else {
    // DEBUG: No contract path
    if (isset($_GET['debug'])) {
        echo "<!-- DEBUG: No contract_path in currentLease -->";
    }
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
                    <i class="bi bi-person mr-2 text-primary-600"></i>
                    Tenant Details
                    <span class="text-base font-normal text-gray-600 ml-2">- <?php echo htmlspecialchars($tenant['name']); ?></span>
                </h1>
                <p class="mt-1 text-xs text-gray-600">View detailed information about this tenant</p>
            </div>
            <div class="mt-2 sm:mt-0 flex gap-2">
                <a href="tenant_create.php?edit=<?php echo $tenantId; ?>" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-pencil mr-1"></i>
                    Edit Tenant
                </a>
                <a href="lease_create.php?tenant_id=<?php echo $tenantId; ?>" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                    <i class="bi bi-file-earmark-text mr-1"></i>
                    Create Lease
                </a>
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-blue-300 rounded-md shadow-sm text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" onclick="openUploadIdModal(<?php echo $tenantId; ?>)">
                    <i class="bi bi-file-earmark-arrow-up mr-1"></i>
                    Upload ID
                </button>
                <?php if ($currentLease): ?>
                    <button type="button" class="inline-flex items-center px-3 py-1.5 border border-yellow-300 rounded-md shadow-sm text-xs font-medium text-yellow-700 bg-yellow-50 hover:bg-yellow-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500" onclick="openUploadContractModal(<?php echo $tenantId; ?>)">
                        <i class="bi bi-file-earmark-pdf mr-1"></i>
                        Upload Contract
                    </button>
                <?php endif; ?>
                <a href="tenants.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Tenants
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
            <!-- Tenant Name -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-person text-lg text-blue-600"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <p class="text-xs font-medium text-gray-500">Tenant Name</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['name']); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Current Status -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 <?php echo $currentLease ? 'bg-green-100' : 'bg-gray-100'; ?> rounded-lg flex items-center justify-center">
                            <i class="bi bi-<?php echo $currentLease ? 'house-check' : 'house-x'; ?> text-lg <?php echo $currentLease ? 'text-green-600' : 'text-gray-600'; ?>"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <p class="text-xs font-medium text-gray-500">Status</p>
                        <p class="text-2xl font-semibold <?php echo $currentLease ? 'text-green-600' : 'text-gray-600'; ?>"><?php echo $currentLease ? 'Leasing' : 'Available'; ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Current Unit -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-building text-lg text-purple-600"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <p class="text-xs font-medium text-gray-500">Current Unit</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo $currentLease ? htmlspecialchars($currentLease['unit_code']) : 'N/A'; ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Monthly Rent -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 card-hover">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="bi bi-wallet2 text-lg text-green-600"></i>
                        </div>
                    </div>
                    <div class="ml-3">
                        <p class="text-xs font-medium text-gray-500">Monthly Rent</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo $currentLease ? formatCurrency($currentLease['monthly_rent']) : 'N/A'; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content Grid -->
    <div class="px-4 mb-4">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Tenant Details -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-info-circle mr-2 text-primary-600"></i>
                            Basic Information
                        </h3>
                    </div>
                    <div class="p-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-3">
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Name:</span>
                                    <span class="text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($tenant['name']); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Email:</span>
                                    <span class="text-sm text-gray-900"><?php echo htmlspecialchars($tenant['email']); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Phone:</span>
                                    <span class="text-sm text-gray-900"><?php echo htmlspecialchars($tenant['phone']); ?></span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Role:</span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800"><?php echo ucfirst($tenant['role']); ?></span>
                                </div>
                            </div>
                            <div class="space-y-3">
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Emergency:</span>
                                    <div>
                                        <div class="text-sm text-gray-900"><?php echo htmlspecialchars($tenant['emergency_contact_name']); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars($tenant['emergency_contact_phone']); ?></div>
                                    </div>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">ID Document:</span>
                                    <div class="flex items-center gap-2">
                                        <?php if ($idDocWeb): ?>
                                            <a target="_blank" href="/PMS/<?php echo htmlspecialchars($idDocWeb); ?>" class="inline-flex items-center px-2 py-1 border border-green-300 rounded text-xs font-medium text-green-700 bg-green-50 hover:bg-green-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                                <i class="bi bi-file-earmark-check mr-1"></i>View ID
                                            </a>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-500">Not uploaded</span>
                                        <?php endif; ?>
                                        <button type="button" class="inline-flex items-center px-2 py-1 border border-blue-300 rounded text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" onclick="openUploadIdModal(<?php echo $tenantId; ?>)">
                                            <i class="bi bi-upload mr-1"></i>Upload
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-gray-500 w-24">Member Since:</span>
                                    <span class="text-sm text-gray-900"><?php echo formatDate($tenant['user_created_at']); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Current Lease Info -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-900 flex items-center">
                            <i class="bi bi-house mr-2 text-primary-600"></i>
                            Current Lease
                        </h3>
                    </div>
                    <div class="p-4">
                        <?php if ($currentLease || $currentTransientLease): ?>
                            <?php if ($currentTransientLease): ?>
                                <!-- Transient Lease Display -->
                                <div class="text-center">
                                    <div class="w-16 h-16 bg-orange-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                        <i class="bi bi-calendar-event text-2xl text-orange-600"></i>
                                    </div>
                                    <h4 class="text-lg font-semibold text-gray-900 mb-2">Transient Stay</h4>
                                    <div class="space-y-2">
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Unit:</span>
                                            <span class="text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($currentTransientLease['unit_code']); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Duration:</span>
                                            <span class="text-sm font-semibold text-orange-600">
                                                <?php 
                                                $hours = $currentTransientLease['duration_hours'];
                                                $days = $currentTransientLease['duration_days'];
                                                
                                                // If less than 24 hours, show hours
                                                if ($hours < 24) {
                                                    echo $hours . ' hour' . ($hours > 1 ? 's' : '') . ' stay';
                                                } 
                                                // If exactly 24 hours or more, show days
                                                else {
                                                    echo $days . ' day' . ($days > 1 ? 's' : '') . ' stay';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Check-in:</span>
                                            <span class="text-sm text-gray-900">
                                                <?php echo formatDate($currentTransientLease['check_in_date']); ?>
                                                <?php if ($currentTransientLease['check_in_time']): ?>
                                                    at <?php echo date('g:i A', strtotime($currentTransientLease['check_in_time'])); ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Check-out:</span>
                                            <span class="text-sm text-gray-900">
                                                <?php echo formatDate($currentTransientLease['check_out_date']); ?>
                                                <?php if ($currentTransientLease['actual_check_out_time'] || $currentTransientLease['check_out_time']): ?>
                                                    at <?php echo date('g:i A', strtotime($currentTransientLease['actual_check_out_time'] ?: $currentTransientLease['check_out_time'])); ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                        <?php if ($currentTransientLease['daily_rate'] > 0): ?>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Daily Rate:</span>
                                            <span class="text-sm font-semibold text-green-600">₱<?php echo number_format($currentTransientLease['daily_rate'], 2); ?>/day</span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if ($hours < 24): ?>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Hourly Rate:</span>
                                            <span class="text-sm font-semibold text-blue-600">₱100.00/hour</span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php elseif ($currentLease): ?>
                                <!-- Regular Lease Display -->
                                <div class="text-center">
                                    <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                        <i class="bi bi-house-check text-2xl text-green-600"></i>
                                    </div>
                                    <h4 class="text-lg font-semibold text-gray-900 mb-2">Currently Leasing</h4>
                                    <div class="space-y-2">
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Unit:</span>
                                            <span class="text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($currentLease['unit_code']); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Rent:</span>
                                            <span class="text-sm font-semibold text-green-600">₱<?php echo number_format($currentLease['monthly_rent'], 2); ?>/month</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-gray-500">Since:</span>
                                            <span class="text-sm text-gray-900"><?php echo formatDate($currentLease['start_date']); ?></span>
                                        </div>
                                    </div>
                                    
                                    <?php 
                                    // Get security deposit information (only for regular leases)
                                    $securityDeposit = null;
                                    try {
                                        $depositStmt = $db->prepare("SELECT * FROM ledger_entries WHERE lease_id = ? AND type = 'deposit' ORDER BY created_at DESC LIMIT 1");
                                        $depositStmt->execute([$currentLease['id']]);
                                        $securityDeposit = $depositStmt->fetch();
                                    } catch (Exception $e) {
                                        // Silently handle error
                                    }
                                    
                                    // Get advance payment information using ledger entries
                                    $advancePayment = 0;
                                    $coveredMonth = null;
                                    try {
                                        require_once __DIR__ . '/../helpers/billing_functions.php';
                                        $advancePayment = getAdvancePaymentBalance($currentLease['id']);
                                        
                                        // Calculate which month is covered by advance payment
                                        if ($advancePayment > 0) {
                                            $moveInDate = new DateTime($currentLease['start_date']);
                                            $firstMonthAfterMoveIn = clone $moveInDate;
                                            $firstMonthAfterMoveIn->modify('+1 month');
                                            $coveredMonth = $firstMonthAfterMoveIn->format('F Y');
                                        }
                                    } catch (Exception $e) {
                                        // Silently handle error
                                    }
                                    ?>
                                
                                <?php if ($securityDeposit): ?>
                                <div class="mt-3 p-2 bg-blue-50 rounded-lg">
                                    <p class="text-xs font-medium text-blue-900 mb-1">Security Deposit: ₱<?php echo number_format($securityDeposit['amount'], 2); ?></p>
                                    <p class="text-xs text-blue-700">Status: 
                                        <?php if (isset($securityDeposit['status']) && $securityDeposit['status'] == 'applied'): ?>
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-yellow-100 text-yellow-800">Applied</span>
                                        <?php elseif (isset($securityDeposit['status']) && $securityDeposit['status'] == 'forfeited'): ?>
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">Forfeited</span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Refundable</span>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <?php endif; ?>
                                
                                
                                <div class="mt-3 flex justify-center gap-2">
                                    <?php if ($contractWeb): ?>
                                        <a target="_blank" href="/PMS/<?php echo htmlspecialchars($contractWeb); ?>" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-gray-50 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors">
                                            <i class="bi bi-file-earmark-pdf mr-1"></i>View Contract
                                        </a>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-500">No contract available</span>
                                    <?php endif; ?>
                                    <button type="button" class="inline-flex items-center px-2 py-1 border border-yellow-300 rounded text-xs font-medium text-yellow-700 bg-yellow-50 hover:bg-yellow-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors" onclick="openUploadContractModal(<?php echo $tenantId; ?>)">
                                        <i class="bi bi-upload mr-1"></i>Upload
                                    </button>
                                </div>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="text-center">
                                <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="bi bi-house-x text-2xl text-gray-400"></i>
                                </div>
                                <h4 class="text-lg font-semibold text-gray-500 mb-2">No Active Lease</h4>
                                <p class="text-sm text-gray-500">This tenant is not currently leasing any unit.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
            
    <!-- Companions -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-people mr-2 text-primary-600"></i>
                    Household Companions
                </h3>
                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-toggle="modal" data-bs-target="#addCompanionModal">
                    <i class="bi bi-plus-circle mr-1"></i>
                    Add Companion
                </button>
            </div>
            <div class="p-4">
                <?php if (empty($companions)): ?>
                    <p class="text-xs text-gray-500 text-center">No companions registered yet.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Relationship</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Government ID</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Added</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($companions as $companion): ?>
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900"><?php echo htmlspecialchars($companion['full_name']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900"><?php echo htmlspecialchars($companion['relationship']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($companion['government_id_no']): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800"><?php echo htmlspecialchars($companion['government_id_no']); ?></span>
                                            <?php else: ?>
                                                <span class="text-gray-500">Not provided</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900"><?php echo formatDate($companion['created_at']); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <button type="button" class="inline-flex items-center px-2 py-1 border border-red-300 rounded text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors" 
                                                    onclick="deleteCompanion(<?php echo $companion['id']; ?>, '<?php echo htmlspecialchars($companion['full_name']); ?>')">
                                                <i class="bi bi-trash"></i>
                                            </button>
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
            
    <!-- Lease History -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900">Lease History</h3>
            </div>
            <div class="p-4">
                <?php if (empty($allLeases)): ?>
                    <p class="text-xs text-gray-500 text-center">No lease history found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Start Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">End Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Lease Duration</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rent Amount</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($allLeases as $lease): ?>
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="font-semibold"><?php echo htmlspecialchars($lease['unit_code']); ?></div>
                                            <div class="text-gray-500">₱<?php echo number_format($lease['monthly_rent'], 2); ?>/month</div>
                                        </td>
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
                                            $startDate = new DateTime($lease['start_date']);
                                            $endDate = $lease['end_date'] ? new DateTime($lease['end_date']) : new DateTime();
                                            $duration = $startDate->diff($endDate);
                                            
                                            if ($duration->y > 0) {
                                                $durationText = $duration->y . ' year' . ($duration->y > 1 ? 's' : '');
                                                if ($duration->m > 0) {
                                                    $durationText .= ', ' . $duration->m . ' month' . ($duration->m > 1 ? 's' : '');
                                                }
                                            } elseif ($duration->m > 0) {
                                                $durationText = $duration->m . ' month' . ($duration->m > 1 ? 's' : '');
                                                if ($duration->d > 0) {
                                                    $durationText .= ', ' . $duration->d . ' day' . ($duration->d > 1 ? 's' : '');
                                                }
                                            } else {
                                                $durationText = $duration->d . ' day' . ($duration->d > 1 ? 's' : '');
                                            }
                                            
                                            if ($lease['status'] === 'active') {
                                                $durationText .= ' (ongoing)';
                                            }
                                            ?>
                                            <div class="font-medium text-gray-900"><?php echo $durationText; ?></div>
                                            <?php if ($lease['status'] === 'active'): ?>
                                                <div class="text-xs text-green-600">Since <?php echo $startDate->format('M Y'); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">₱<?php echo number_format($lease['rent_amount'], 2); ?></td>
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
                    <i class="bi bi-house-door mr-2"></i>Rental Billing History
                </h3>
            </div>
            <div class="p-4">
                <?php if (empty($rentPayments)): ?>
                    <p class="text-xs text-gray-500 text-center">No rental payment history found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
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
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-primary-100 text-primary-800"><?php echo htmlspecialchars($payment['unit_code']); ?></span>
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
                                            <?php 
                                            $amountColor = 'text-green-600';
                                            if ($payment['kind'] === 'advance') {
                                                $amountColor = 'text-blue-600';
                                            } elseif ($payment['kind'] === 'deposit') {
                                                $amountColor = 'text-purple-600';
                                            }
                                            ?>
                                            <div class="font-semibold <?php echo $amountColor; ?>">₱<?php echo number_format($payment['item_amount'], 2); ?></div>
                                            <div class="text-gray-500"><?php echo htmlspecialchars($payment['item_description']); ?></div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php 
                                            $method = $payment['method'];
                                            $methodClass = $method === 'cash' ? 'bg-green-100 text-green-800' : ($method === 'check' ? 'bg-yellow-100 text-yellow-800' : ($method === 'gcash' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800'));
                                            $methodLabel = $method === 'online' ? 'Online' : ucfirst($method);
                                            $methodIcon = $method === 'cash' ? 'cash' : ($method === 'check' ? 'check-square' : 'phone');
                                            ?>
                                            <div class="flex flex-col">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $methodClass; ?>">
                                                    <i class="bi bi-<?php echo $methodIcon; ?> mr-1"></i>
                                                    <?php echo $methodLabel; ?>
                                                </span>
                                                <?php if ($method === 'check' && (!empty($payment['check_number']) || !empty($payment['bank_name']))): ?>
                                                    <div class="text-xs text-gray-500 mt-1">
                                                        <?php if (!empty($payment['check_number'])): ?>
                                                            #<?php echo htmlspecialchars($payment['check_number']); ?>
                                                        <?php endif; ?>
                                                        <?php if (!empty($payment['bank_name'])): ?>
                                                            (<?php echo htmlspecialchars($payment['bank_name']); ?>)
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($payment['due_date']): ?>
                                                <?php 
                                                $dueDate = $payment['due_date'];
                                                $isOverdue = isOverdue($dueDate);
                                                $dueClass = $isOverdue ? 'text-red-600' : 'text-gray-900';
                                                ?>
                                                <span class="text-sm <?php echo $dueClass; ?>">
                                                    <?php echo formatDate($dueDate); ?>
                                                    <?php if ($isOverdue): ?>
                                                        <i class="bi bi-exclamation-triangle ml-1"></i>
                                                    <?php endif; ?>
                                                </span>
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
                            <div class="text-xs text-gray-500">Total Rental Payments</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1"><?php echo count($rentPayments); ?></div>
                            <div class="text-xs text-gray-500">Rental Payments</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-primary-600 mb-1"><?php echo count(array_unique(array_column($rentPayments, 'unit_code'))); ?></div>
                            <div class="text-xs text-gray-500">Units Rented</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
            
    <!-- Parking Billing History -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 bg-blue-600 text-white">
                <h3 class="text-base font-semibold text-white flex items-center">
                    <i class="bi bi-car-front mr-2"></i>Parking Billing History
                </h3>
            </div>
            <div class="p-4">
                <?php if (empty($parkingBillingHistory)): ?>
                    <p class="text-xs text-gray-500 text-center">No parking billing history found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Parking Space</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($parkingBillingHistory as $parking): ?>
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php echo formatDate($parking['issue_date']); ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="font-semibold"><?php echo htmlspecialchars($parking['unit_code']); ?></div>
                                            <div class="text-gray-500"><?php echo htmlspecialchars($parking['property_name']); ?></div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php if ($parking['parking_code']): ?>
                                                <div class="flex items-center">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $parking['parking_type'] === 'car' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800'; ?>">
                                                        <?php echo htmlspecialchars($parking['parking_code']); ?>
                                                    </span>
                                                    <span class="ml-2 text-xs text-gray-500"><?php echo ucfirst($parking['parking_type']); ?></span>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-500">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php echo htmlspecialchars($parking['item_description']); ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <span class="font-semibold text-green-600">₱<?php echo number_format($parking['item_amount'], 2); ?></span>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php echo formatDate($parking['due_date']); ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <?php 
                                            $statusClass = $parking['status'] === 'paid' ? 'bg-green-100 text-green-800' : 
                                                         ($parking['status'] === 'partial' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800');
                                            ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                <?php echo ucfirst($parking['status']); ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-xs text-gray-900">
                                            <div class="flex space-x-1">
                                                <a href="invoice_view.php?id=<?php echo $parking['id']; ?>" 
                                                   class="inline-flex items-center px-2 py-1 border border-blue-300 rounded text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors" title="View Invoice">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <?php if ($parking['status'] !== 'paid'): ?>
                                                    <a href="payments.php?invoice_id=<?php echo $parking['id']; ?>" 
                                                       class="inline-flex items-center px-2 py-1 border border-green-300 rounded text-xs font-medium text-green-700 bg-green-50 hover:bg-green-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors" title="Make Payment">
                                                        <i class="bi bi-credit-card"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Parking Summary -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1">₱<?php echo number_format(array_sum(array_column($parkingBillingHistory, 'item_amount')), 2); ?></div>
                            <div class="text-xs text-gray-500">Total Parking Billing</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1"><?php echo count($parkingBillingHistory); ?></div>
                            <div class="text-xs text-gray-500">Parking Invoices</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1"><?php echo count(array_filter($parkingBillingHistory, function($p) { return $p['status'] === 'paid'; })); ?></div>
                            <div class="text-xs text-gray-500">Paid Invoices</div>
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
                    <p class="text-xs text-gray-500 text-center">No water payment history found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Date</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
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
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800"><?php echo htmlspecialchars($payment['unit_code']); ?></span>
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
                            <div class="text-xs text-gray-500">Total Water Paid</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-blue-600 mb-1"><?php echo count($waterPayments); ?></div>
                            <div class="text-xs text-gray-500">Water Payments</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <div class="text-lg font-semibold text-primary-600 mb-1"><?php echo count(array_unique(array_column($waterPayments, 'unit_code'))); ?></div>
                            <div class="text-xs text-gray-500">Units with Water</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Add Companion Modal -->
<div class="modal fade" id="addCompanionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl overflow-hidden">
            <form method="POST" action="add_companion.php">
                <input type="hidden" name="tenant_id" value="<?php echo $tenantId; ?>">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-800 text-white border-0">
                    <h5 class="modal-title text-xl font-semibold">
                        <i class="bi bi-person-plus mr-3"></i>Add Household Companion
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-6">
                    <div class="space-y-4">
                        <div>
                            <label for="full_name" class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="bi bi-person text-gray-500 mr-1"></i>Full Name *
                            </label>
                            <input type="text" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors text-sm" 
                                   id="full_name" 
                                   name="full_name" 
                                   placeholder="Enter full name"
                                   required>
                        </div>
                        <div>
                            <label for="relationship" class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="bi bi-people text-gray-500 mr-1"></i>Relationship *
                            </label>
                            <input type="text" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors text-sm" 
                                   id="relationship" 
                                   name="relationship" 
                                   placeholder="e.g., Spouse, Child, Parent"
                                   required>
                        </div>
                        <div>
                            <label for="government_id_no" class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="bi bi-card-text text-gray-500 mr-1"></i>Government ID Number
                            </label>
                            <input type="text" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors text-sm" 
                                   id="government_id_no" 
                                   name="government_id_no" 
                                   placeholder="Enter government ID number (optional)">
                            <p class="mt-1 text-xs text-gray-500">Optional: Driver's license, passport, or other government-issued ID</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer px-6 py-4 bg-gray-50 border-t border-gray-200">
                    <div class="flex items-center justify-end space-x-3">
                        <button type="button" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" 
                                data-bs-dismiss="modal">
                            <i class="bi bi-x-circle mr-1"></i>Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                            <i class="bi bi-person-plus mr-1"></i>Add Companion
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteCompanion(id, name) {
    if (confirm(`Are you sure you want to remove "${name}" from the household companions?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'delete_companion.php';
        form.innerHTML = `
            <input type="hidden" name="companion_id" value="${id}">
            <input type="hidden" name="tenant_id" value="<?php echo $tenantId; ?>">
            <?php echo getCsrfTokenField(); ?>
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Handle file selection display for upload modals
document.addEventListener('DOMContentLoaded', function() {
    // ID Document upload
    const fileInput = document.getElementById('id_document');
    const fileNameDisplay = document.getElementById('file-name-display');
    const selectedFileName = document.getElementById('selected-file-name');
    
    if (fileInput && fileNameDisplay && selectedFileName) {
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                selectedFileName.textContent = file.name;
                fileNameDisplay.classList.remove('hidden');
            } else {
                fileNameDisplay.classList.add('hidden');
            }
        });
    }
    
    // Contract file upload
    const contractFileInput = document.getElementById('contract_file');
    const contractFileNameDisplay = document.getElementById('contract-file-name-display');
    const selectedContractFileName = document.getElementById('selected-contract-file-name');
    
    if (contractFileInput && contractFileNameDisplay && selectedContractFileName) {
        contractFileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                selectedContractFileName.textContent = file.name;
                contractFileNameDisplay.classList.remove('hidden');
            } else {
                contractFileNameDisplay.classList.add('hidden');
            }
        });
    }
});
</script>

<!-- Upload ID Modal -->
<div class="modal fade" id="uploadIdModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl overflow-hidden">
            <form method="POST" action="tenants.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_id">
                <input type="hidden" name="tenant_id" id="upload_id_tenant_id">
                <input type="hidden" name="redirect_to" value="tenant_view.php?id=<?php echo (int)$tenantId; ?>">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-800 text-white border-0">
                    <h5 class="modal-title text-xl font-semibold">
                        <i class="bi bi-card-text mr-3"></i>Upload Tenant ID
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-6">
                    <div class="space-y-4">
                        <div>
                            <label for="id_document" class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="bi bi-file-earmark-arrow-up text-gray-500 mr-1"></i>ID Document (image/PDF)
                            </label>
                            <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 border-dashed rounded-lg hover:border-gray-400 transition-colors">
                                <div class="space-y-1 text-center">
                                    <i class="bi bi-cloud-upload text-3xl text-gray-400"></i>
                                    <div class="flex text-sm text-gray-600">
                                        <label for="id_document" class="relative cursor-pointer bg-white rounded-md font-medium text-blue-600 hover:text-blue-500 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-blue-500">
                                            <span>Choose a file</span>
                                            <input type="file" 
                                                   class="sr-only" 
                                                   id="id_document" 
                                                   name="id_document" 
                                                   accept=".jpg,.jpeg,.png,.gif,.pdf" 
                                                   required>
                                        </label>
                                        <p class="pl-1">or drag and drop</p>
                                    </div>
                                    <p class="text-xs text-gray-500">PNG, JPG, GIF, PDF up to 10MB</p>
                                </div>
                            </div>
                            <div id="file-name-display" class="mt-2 text-sm text-gray-600 hidden">
                                <i class="bi bi-file-earmark mr-1"></i>
                                <span id="selected-file-name"></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer px-6 py-4 bg-gray-50 border-t border-gray-200">
                    <div class="flex items-center justify-end space-x-3">
                        <button type="button" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" 
                                data-bs-dismiss="modal">
                            <i class="bi bi-x-circle mr-1"></i>Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                            <i class="bi bi-upload mr-1"></i>Upload
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Upload Contract Modal -->
<div class="modal fade" id="uploadContractModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl overflow-hidden">
            <form method="POST" action="tenants.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_contract">
                <input type="hidden" name="tenant_id" id="upload_contract_tenant_id">
                <input type="hidden" name="redirect_to" value="tenant_view.php?id=<?php echo (int)$tenantId; ?>">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-800 text-white border-0">
                    <h5 class="modal-title text-xl font-semibold">
                        <i class="bi bi-file-earmark-text mr-3"></i>Upload Lease Contract
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-6">
                    <div class="space-y-4">
                        <div>
                            <label for="contract_file" class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="bi bi-file-earmark-arrow-up text-gray-500 mr-1"></i>Contract File (PDF/Image)
                            </label>
                            <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 border-dashed rounded-lg hover:border-gray-400 transition-colors">
                                <div class="space-y-1 text-center">
                                    <i class="bi bi-cloud-upload text-3xl text-gray-400"></i>
                                    <div class="flex text-sm text-gray-600">
                                        <label for="contract_file" class="relative cursor-pointer bg-white rounded-md font-medium text-blue-600 hover:text-blue-500 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-blue-500">
                                            <span>Choose a file</span>
                                            <input type="file" 
                                                   class="sr-only" 
                                                   id="contract_file" 
                                                   name="contract_file" 
                                                   accept=".pdf,.jpg,.jpeg,.png,.gif" 
                                                   required>
                                        </label>
                                        <p class="pl-1">or drag and drop</p>
                                    </div>
                                    <p class="text-xs text-gray-500">PDF, JPG, PNG, GIF up to 10MB</p>
                                </div>
                            </div>
                            <div id="contract-file-name-display" class="mt-2 text-sm text-gray-600 hidden">
                                <i class="bi bi-file-earmark mr-1"></i>
                                <span id="selected-contract-file-name"></span>
                            </div>
                        </div>
                        
                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                            <div class="flex items-start">
                                <i class="bi bi-info-circle text-blue-600 mr-2 mt-0.5 flex-shrink-0 text-sm"></i>
                                <div class="text-sm text-blue-800">
                                    <p class="font-medium mb-1">Contract Linking</p>
                                    <p class="text-xs">The contract will be linked to the tenant's current active lease and unit.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer px-6 py-4 bg-gray-50 border-t border-gray-200">
                    <div class="flex items-center justify-end space-x-3">
                        <button type="button" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" 
                                data-bs-dismiss="modal">
                            <i class="bi bi-x-circle mr-1"></i>Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 border border-transparent rounded-lg text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                            <i class="bi bi-upload mr-1"></i>Upload
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openUploadIdModal(tenantId) {
    document.getElementById('upload_id_tenant_id').value = tenantId;
    new bootstrap.Modal(document.getElementById('uploadIdModal')).show();
}
function openUploadContractModal(tenantId) {
    document.getElementById('upload_contract_tenant_id').value = tenantId;
    new bootstrap.Modal(document.getElementById('uploadContractModal')).show();
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
