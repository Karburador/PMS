<?php
/**
 * eLease - View Lease
 * Admin page for viewing lease details
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Lease Details';
$leaseId = intval($_GET['id'] ?? 0);

if (!$leaseId) {
    setFlashMessage('error', 'Invalid lease ID.');
    header('Location: leases.php');
    exit;
}

/**
 * Handle Initial Water Reading Update
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_initial_reading') {
    try {
        // CSRF validation if available
        if (function_exists('validateCsrfToken')) {
            $tokenField = defined('CSRF_TOKEN_NAME') ? (CSRF_TOKEN_NAME) : 'csrf_token';
            if (!validateCsrfToken($_POST[$tokenField] ?? '')) {
                throw new Exception('Invalid CSRF token.');
            }
        }

        $db = Database::getInstance();
        $newInitial = (float)($_POST['new_initial_reading'] ?? -1);

        if ($newInitial < 0) {
            throw new Exception('Initial water reading cannot be negative.');
        }

        // Check if there are any water readings already recorded
        $countRow = $db->fetch("
            SELECT COUNT(*) AS cnt
            FROM ledger_entries
            WHERE lease_id = ? AND type = 'water'
        ", [$leaseId]);
        $hasAnyWaterReadings = ((int)($countRow['cnt'] ?? 0)) > 0;

        $db->getConnection()->beginTransaction();

        if ($hasAnyWaterReadings) {
            // Only update initial; keep last_water_reading intact to preserve historical billing
            $stmt = $db->prepare("
                UPDATE leases
                SET initial_water_reading = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$newInitial, $leaseId]);
        } else {
            // No readings yet; sync both initial and last so first consumption starts from newInitial
            $stmt = $db->prepare("
                UPDATE leases
                SET initial_water_reading = ?, last_water_reading = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$newInitial, $newInitial, $leaseId]);
        }

        $db->getConnection()->commit();

        logAction($_SESSION['user_id'] ?? null, 'update', 'leases', $leaseId, "Updated initial water reading to {$newInitial}" . ($hasAnyWaterReadings ? '' : ' (synced last reading)'));
        setFlashMessage('success', 'Initial water reading updated successfully.');
        
        // Check if user came from water billing page
        $redirectUrl = 'lease_view.php?id=' . $leaseId;
        if (isset($_GET['edit_initial']) && $_GET['edit_initial'] == '1') {
            $redirectUrl = 'billing_water.php';
        }
        
        header('Location: ' . $redirectUrl);
        exit;
    } catch (Exception $e) {
        if (isset($db) && $db->getConnection()->inTransaction()) {
            $db->getConnection()->rollBack();
        }
        setFlashMessage('error', 'Failed to update initial water reading: ' . $e->getMessage());
        
        // Check if user came from water billing page
        $redirectUrl = 'lease_view.php?id=' . $leaseId;
        if (isset($_GET['edit_initial']) && $_GET['edit_initial'] == '1') {
            $redirectUrl = 'billing_water.php';
        }
        
        header('Location: ' . $redirectUrl);
        exit;
    }
}

try {
    $db = Database::getInstance();
    
    // Get lease details with tenant and unit information
    $stmt = $db->prepare("
        SELECT l.*,
               t.id as tenant_id,
               u.name as tenant_name,
               u.email as tenant_email,
               u.phone as tenant_phone,
               unit.unit_code,
               unit.monthly_rent as unit_rent,
               unit.lease_contract_path as contract_path
        FROM leases l
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users u ON t.user_id = u.id
        JOIN units unit ON l.unit_id = unit.id
        WHERE l.id = ?
    ");
    $stmt->execute([$leaseId]);
    $lease = $stmt->fetch();
    
    if (!$lease) {
        setFlashMessage('error', 'Lease not found.');
        header('Location: leases.php');
        exit;
    }
    
    // Get parking assignment
    $stmt = $db->prepare("
        SELECT pa.*, ps.code, ps.type, ps.status as slot_status
        FROM parking_assignments pa
        JOIN parking_spaces ps ON pa.parking_space_id = ps.id
        WHERE pa.lease_id = ? AND pa.status = 'active'
    ");
    $stmt->execute([$leaseId]);
    $parkingAssignment = $stmt->fetch();
    
    // Pagination parameters for ledger entries
    $page = max(1, intval($_GET['page'] ?? 1));
    $perPage = 10;
    $offset = ($page - 1) * $perPage;
    
    // Get total count for pagination
    $countStmt = $db->prepare("
        SELECT COUNT(*) as total
        FROM ledger_entries
        WHERE lease_id = ?
    ");
    $countStmt->execute([$leaseId]);
    $totalEntries = $countStmt->fetch()['total'] ?? 0;
    $totalPages = max(1, ceil($totalEntries / $perPage));
    
    // Get paginated ledger entries
    $stmt = $db->prepare("
        SELECT * FROM ledger_entries
        WHERE lease_id = ?
        ORDER BY created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$leaseId, $perPage, $offset]);
    $ledgerEntries = $stmt->fetchAll();
    
    // Get invoices
    $stmt = $db->prepare("
        SELECT i.*, ii.kind, ii.description, ii.total
        FROM invoices i
        JOIN invoice_items ii ON i.id = ii.invoice_id
        WHERE i.lease_id = ?
        ORDER BY i.issue_date DESC
    ");
    $stmt->execute([$leaseId]);
    $invoices = $stmt->fetchAll();
    
    // Get payments
    $stmt = $db->prepare("
        SELECT p.*, i.invoice_no
        FROM payments p
        LEFT JOIN invoices i ON p.invoice_id = i.id
        WHERE p.lease_id = ?
        ORDER BY p.paid_at DESC
    ");
    $stmt->execute([$leaseId]);
    $payments = $stmt->fetchAll();
    
    // Get companions
    $stmt = $db->prepare("
        SELECT * FROM tenant_companions
        WHERE tenant_id = ?
        ORDER BY created_at ASC
    ");
    $stmt->execute([$lease['tenant_id']]);
    $companions = $stmt->fetchAll();
    
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load lease data: ' . $e->getMessage());
    header('Location: leases.php');
    exit;
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-file-earmark-text mr-3 text-primary-600"></i>
                        Lease Details
                    </h1>
                    <p class="mt-1 text-sm text-gray-600">View detailed information for lease #<?php echo $leaseId; ?></p>
                </div>
                <div class="mt-3 lg:mt-0 flex flex-col sm:flex-row gap-2">
                    <a href="leases.php" class="inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-arrow-left mr-1.5"></i>Back to Leases
                    </a>
                    <?php if ($lease['status'] === 'active'): ?>
                        <button type="button" class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg text-sm font-medium text-white bg-yellow-600 hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors" onclick="terminateLease(<?php echo $leaseId; ?>, '<?php echo htmlspecialchars($lease['tenant_name']); ?>')">
                            <i class="bi bi-x-circle mr-1.5"></i>End Lease
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
            
        <!-- Lease Summary -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Main Lease Information -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-4 py-3 border-b border-gray-200 bg-white">
                            <div class="flex items-center">
                                <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center mr-3">
                                    <i class="bi bi-file-earmark-text text-primary-600 text-sm"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-gray-900">Lease Summary</h3>
                                    <p class="text-gray-600 text-xs">Complete lease information and tenant details</p>
                                </div>
                            </div>
                        </div>
                        <div class="p-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- Tenant Information -->
                                <div class="space-y-2">
                                    <h4 class="text-sm font-semibold text-gray-900 flex items-center">
                                        <i class="bi bi-person text-blue-600 mr-2"></i>Tenant Information
                                    </h4>
                                    <div class="space-y-2">
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-person text-blue-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Name</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($lease['tenant_name']); ?></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-envelope text-blue-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Email</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($lease['tenant_email']); ?></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-telephone text-blue-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Phone</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($lease['tenant_phone']); ?></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-building text-blue-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Unit</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($lease['unit_code']); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php if (!empty($lease['contract_path'])): ?>
                                        <div class="mt-2">
                                            <a target="_blank" href="/PMS/<?php echo htmlspecialchars($lease['contract_path']); ?>" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                                                <i class="bi bi-file-earmark-pdf mr-1.5"></i>View Contract
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Lease Details -->
                                <div class="space-y-2">
                                    <h4 class="text-sm font-semibold text-gray-900 flex items-center">
                                        <i class="bi bi-calendar text-green-600 mr-2"></i>Lease Details
                                    </h4>
                                    <div class="space-y-2">
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-circle-fill text-green-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Status</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo getStatusBadge($lease['status']); ?></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-calendar-event text-green-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Start Date</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo formatDate($lease['start_date']); ?></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-calendar-check text-green-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">End Date</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo formatDate($lease['end_date']); ?></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-currency-peso text-green-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Monthly Rent</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($lease['rent_amount']); ?></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center p-2 bg-gray-50 rounded">
                                            <i class="bi bi-shield-check text-green-500 mr-2 text-sm"></i>
                                            <div>
                                                <div class="text-xs font-medium text-gray-500">Security Deposit</div>
                                                <div class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($lease['deposit_amount']); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Parking Information -->
                                <div class="space-y-2">
                                    <h4 class="text-sm font-semibold text-gray-900 flex items-center">
                                        <i class="bi bi-car-front text-purple-600 mr-2"></i>Parking Information
                                    </h4>
                                    <?php if ($parkingAssignment): ?>
                                        <div class="space-y-2">
                                            <div class="flex items-center p-2 bg-gray-50 rounded">
                                                <i class="bi bi-geo-alt text-purple-500 mr-2 text-sm"></i>
                                                <div>
                                                    <div class="text-xs font-medium text-gray-500">Parking Slot</div>
                                                    <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($parkingAssignment['code']); ?> (<?php echo ucfirst($parkingAssignment['type']); ?>)</div>
                                                </div>
                                            </div>
                                            <div class="flex items-center p-2 bg-gray-50 rounded">
                                                <i class="bi bi-currency-peso text-purple-500 mr-2 text-sm"></i>
                                                <div>
                                                    <div class="text-xs font-medium text-gray-500">Monthly Fee</div>
                                                    <div class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($parkingAssignment['monthly_fee']); ?></div>
                                                </div>
                                            </div>
                                            <div class="flex items-center p-2 bg-gray-50 rounded">
                                                <i class="bi bi-calendar-event text-purple-500 mr-2 text-sm"></i>
                                                <div>
                                                    <div class="text-xs font-medium text-gray-500">Assigned Date</div>
                                                    <div class="text-sm font-semibold text-gray-900"><?php echo formatDate($parkingAssignment['start_date']); ?></div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="p-4 bg-gray-50 rounded-lg border border-gray-200">
                                            <div class="text-center">
                                                <i class="bi bi-car-front text-gray-400 text-2xl mb-2"></i>
                                                <p class="text-sm text-gray-600 mb-3">No parking space assigned</p>
                                                <?php if ($lease['status'] === 'active'): ?>
                                                    <a href="add_parking.php?lease_id=<?php echo $leaseId; ?>" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-lg text-xs font-medium text-white bg-purple-600 hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-purple-500 transition-colors">
                                                        <i class="bi bi-plus-circle mr-1.5"></i>Add Parking Space
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Financial Summary -->
                <div class="lg:col-span-1">
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-4 py-3 border-b border-gray-200 bg-white">
                            <div class="flex items-center">
                                <div class="w-6 h-6 bg-yellow-100 rounded flex items-center justify-center mr-2">
                                    <i class="bi bi-bank text-yellow-600 text-xs"></i>
                                </div>
                                <h3 class="text-sm font-semibold text-gray-900">Financial Summary</h3>
                            </div>
                        </div>
                        <div class="p-3 space-y-2">
                            <div class="flex items-center p-2 bg-gray-50 rounded">
                                <i class="bi bi-arrow-up-circle text-yellow-500 mr-2 text-sm"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-500">Advance Payment</div>
                                    <div class="text-sm font-semibold text-gray-900"><?php echo formatCurrency($lease['advance_amount']); ?></div>
                                </div>
                            </div>
                            
                            <div class="p-2 bg-gray-50 rounded">
                                <div class="flex items-center justify-between mb-1">
                                    <div class="flex items-center">
                                        <i class="bi bi-droplet text-blue-500 mr-2 text-sm"></i>
                                        <div>
                                            <div class="text-xs font-medium text-gray-500">Water Reading</div>
                                            <div class="text-sm font-semibold text-gray-900"><?php echo number_format((float)$lease['initial_water_reading'], 2); ?> <span class="text-gray-500">(Initial)</span></div>
                                        </div>
                                    </div>
                                    <button type="button" class="inline-flex items-center px-1.5 py-0.5 text-xs font-medium text-yellow-700 bg-yellow-100 border border-yellow-300 rounded hover:bg-yellow-200 focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:ring-offset-1 transition-colors" data-bs-toggle="modal" data-bs-target="#editInitialModal">
                                        <i class="bi bi-pencil mr-1"></i>Edit
                                    </button>
                                </div>
                                <div class="text-xs text-gray-600">Current: <?php echo number_format((float)$lease['last_water_reading'], 2); ?></div>
                            </div>
                            
                            <div class="p-2 bg-gray-50 rounded">
                                <div class="flex items-center">
                                    <i class="bi bi-calendar-event text-purple-500 mr-2 text-sm"></i>
                                    <div>
                                        <div class="text-xs font-medium text-gray-500">Payment Anniversary</div>
                                        <div class="text-sm font-semibold text-gray-900">
                                            <?php
                                            if (!is_null($lease['payment_anniversary_day'])) {
                                                echo $lease['payment_anniversary_day'] . date('S', mktime(0, 0, 0, 1, $lease['payment_anniversary_day'], 2000)) . ' of each month';
                                            } else {
                                                echo 'Not set (will be set on first payment)';
                                            }
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="border-t border-gray-200 pt-2 space-y-1">
                                <div class="flex justify-between items-center">
                                    <span class="text-xs text-gray-500">Total Invoices:</span>
                                    <span class="text-xs font-semibold text-gray-900"><?php echo count($invoices); ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-xs text-gray-500">Total Payments:</span>
                                    <span class="text-xs font-semibold text-gray-900"><?php echo count($payments); ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-xs text-gray-500">Ledger Entries:</span>
                                    <span class="text-xs font-semibold text-gray-900"><?php echo count($ledgerEntries); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
            
        <!-- Financial Details -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Ledger Entries -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200 bg-white">
                        <div class="flex items-center">
                            <div class="w-6 h-6 bg-green-100 rounded flex items-center justify-center mr-2">
                                <i class="bi bi-journal-text text-green-600 text-xs"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Ledger Entries</h3>
                                <p class="text-gray-600 text-xs">Financial transaction history</p>
                            </div>
                        </div>
                    </div>
                    <div class="p-0">
                        <?php if (!empty($ledgerEntries)): ?>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($ledgerEntries as $entry): ?>
                                            <tr class="hover:bg-gray-50 transition-colors duration-200">
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                        <?php echo ucfirst($entry['type']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-3 py-2">
                                                    <div class="text-xs text-gray-900"><?php 
                                                    // Remove invoice reference from description
                                                    $cleanDescription = preg_replace('/\s*\[Invoice: [^\]]+\]/', '', $entry['description']);
                                                    echo htmlspecialchars($cleanDescription); 
                                                    ?></div>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs font-semibold text-gray-900"><?php echo formatCurrency($entry['amount']); ?></div>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs text-gray-500"><?php echo formatDate($entry['created_at']); ?></div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-6">
                                <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <i class="bi bi-journal-text text-lg text-gray-400"></i>
                                </div>
                                <h5 class="text-sm font-medium text-gray-900 mb-1">No Ledger Entries</h5>
                                <p class="text-xs text-gray-500">No financial transactions recorded yet.</p>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Pagination Controls -->
                        <?php if ($totalPages > 1): ?>
                        <div class="px-4 py-3 border-t border-gray-200 bg-gray-50">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center text-sm text-gray-700">
                                    <span>Showing <?php echo min(($page - 1) * $perPage + 1, $totalEntries); ?> to <?php echo min($page * $perPage, $totalEntries); ?> of <?php echo $totalEntries; ?> entries</span>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <!-- Previous Button -->
                                    <?php if ($page > 1): ?>
                                        <a href="?id=<?php echo $leaseId; ?>&page=<?php echo $page - 1; ?>" 
                                           class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                            <i class="bi bi-chevron-left mr-1"></i>Previous
                                        </a>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                            <i class="bi bi-chevron-left mr-1"></i>Previous
                                        </span>
                                    <?php endif; ?>
                                    
                                    <!-- Page Numbers -->
                                    <div class="flex items-center space-x-1">
                                        <?php
                                        $startPage = max(1, $page - 2);
                                        $endPage = min($totalPages, $page + 2);
                                        
                                        if ($startPage > 1): ?>
                                            <a href="?id=<?php echo $leaseId; ?>&page=1" 
                                               class="inline-flex items-center px-2 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">1</a>
                                            <?php if ($startPage > 2): ?>
                                                <span class="px-2 text-gray-500">...</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        
                                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                            <?php if ($i == $page): ?>
                                                <span class="inline-flex items-center px-2 py-1.5 border border-primary-500 rounded-md text-xs font-medium text-white bg-primary-600">
                                                    <?php echo $i; ?>
                                                </span>
                                            <?php else: ?>
                                                <a href="?id=<?php echo $leaseId; ?>&page=<?php echo $i; ?>" 
                                                   class="inline-flex items-center px-2 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                                    <?php echo $i; ?>
                                                </a>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                        
                                        <?php if ($endPage < $totalPages): ?>
                                            <?php if ($endPage < $totalPages - 1): ?>
                                                <span class="px-2 text-gray-500">...</span>
                                            <?php endif; ?>
                                            <a href="?id=<?php echo $leaseId; ?>&page=<?php echo $totalPages; ?>" 
                                               class="inline-flex items-center px-2 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                                <?php echo $totalPages; ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Next Button -->
                                    <?php if ($page < $totalPages): ?>
                                        <a href="?id=<?php echo $leaseId; ?>&page=<?php echo $page + 1; ?>" 
                                           class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                            Next<i class="bi bi-chevron-right ml-1"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed">
                                            Next<i class="bi bi-chevron-right ml-1"></i>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Household Companions -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200 bg-white">
                        <div class="flex items-center">
                            <div class="w-6 h-6 bg-purple-100 rounded flex items-center justify-center mr-2">
                                <i class="bi bi-people text-purple-600 text-xs"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Household Companions</h3>
                                <p class="text-gray-600 text-xs">Registered family members and companions</p>
                            </div>
                        </div>
                    </div>
                    <div class="p-0">
                        <?php if (!empty($companions)): ?>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Relationship</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID Number</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($companions as $companion): ?>
                                            <tr class="hover:bg-gray-50 transition-colors duration-200">
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div class="w-6 h-6 bg-purple-100 rounded-full flex items-center justify-center mr-2">
                                                            <i class="bi bi-person text-purple-600 text-xs"></i>
                                                        </div>
                                                        <div class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($companion['full_name']); ?></div>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800">
                                                        <?php echo htmlspecialchars($companion['relationship']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs text-gray-900"><?php echo htmlspecialchars($companion['government_id_no']); ?></div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-6">
                                <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <i class="bi bi-people text-lg text-gray-400"></i>
                                </div>
                                <h5 class="text-sm font-medium text-gray-900 mb-1">No Companions</h5>
                                <p class="text-xs text-gray-500">No household companions registered.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
            
        <!-- Invoices and Payments -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Invoices -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200 bg-white">
                        <div class="flex items-center">
                            <div class="w-6 h-6 bg-blue-100 rounded flex items-center justify-center mr-2">
                                <i class="bi bi-receipt text-blue-600 text-xs"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Invoices</h3>
                                <p class="text-gray-600 text-xs">Billing history and invoice records</p>
                            </div>
                        </div>
                    </div>
                    <div class="p-0">
                        <?php if (!empty($invoices)): ?>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice #</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($invoices as $invoice): ?>
                                            <tr class="hover:bg-gray-50 transition-colors duration-200">
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs font-medium text-gray-900"><?php echo htmlspecialchars($invoice['invoice_no']); ?></div>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <?php
                                                    // Check for new invoice_type first, then fall back to kind
                                                    $invoiceType = $invoice['invoice_type'] ?? '';
                                                    $kind = $invoice['kind'] ?? '';
                                                    
                                                    if (!empty($invoiceType)) {
                                                        $displayType = ucwords(str_replace('_', ' ', $invoiceType));
                                                    } elseif (!empty($kind)) {
                                                        $displayType = ucfirst($kind);
                                                    } else {
                                                        $displayType = 'Unknown';
                                                    }
                                                    
                                                    // Set color based on type
                                                    $typeColor = 'blue';
                                                    switch(strtolower($invoiceType ?: $kind)) {
                                                        case 'advance':
                                                            $typeColor = 'green';
                                                            break;
                                                        case 'deposit':
                                                            $typeColor = 'purple';
                                                            break;
                                                        case 'cusa':
                                                            $typeColor = 'orange';
                                                            break;
                                                        case 'parking':
                                                            $typeColor = 'indigo';
                                                            break;
                                                        case 'rent':
                                                            $typeColor = 'blue';
                                                            break;
                                                        case 'water':
                                                            $typeColor = 'cyan';
                                                            break;
                                                        default:
                                                            $typeColor = 'blue';
                                                            break;
                                                    }
                                                    ?>
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-<?php echo $typeColor; ?>-100 text-<?php echo $typeColor; ?>-800">
                                                        <?php echo htmlspecialchars($displayType); ?>
                                                    </span>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs font-semibold text-gray-900"><?php echo formatCurrency($invoice['total']); ?></div>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <?php echo getStatusBadge($invoice['status']); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-6">
                                <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <i class="bi bi-receipt text-lg text-gray-400"></i>
                                </div>
                                <h5 class="text-sm font-medium text-gray-900 mb-1">No Invoices</h5>
                                <p class="text-xs text-gray-500">No invoices generated yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Payments -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200 bg-white">
                        <div class="flex items-center">
                            <div class="w-6 h-6 bg-green-100 rounded flex items-center justify-center mr-2">
                                <i class="bi bi-credit-card text-green-600 text-xs"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Payments</h3>
                                <p class="text-gray-600 text-xs">Payment history and transaction records</p>
                            </div>
                        </div>
                    </div>
                    <div class="p-0">
                        <?php if (!empty($payments)): ?>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($payments as $payment): ?>
                                            <tr class="hover:bg-gray-50 transition-colors duration-200">
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs text-gray-900"><?php echo formatDate($payment['paid_at']); ?></div>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs font-semibold text-gray-900"><?php echo formatCurrency($payment['amount']); ?></div>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                        <?php 
                                                        $methodRaw = (string)$payment['method'];
                                                        $methodLabel = ($methodRaw === 'online') ? 'Online' : ucfirst(htmlspecialchars($methodRaw));
                                                        echo $methodLabel;
                                                        ?>
                                                    </span>
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <div class="text-xs text-gray-900"><?php echo htmlspecialchars($payment['invoice_no'] ?? 'N/A'); ?></div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-6">
                                <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <i class="bi bi-credit-card text-lg text-gray-400"></i>
                                </div>
                                <h5 class="text-sm font-medium text-gray-900 mb-1">No Payments</h5>
                                <p class="text-xs text-gray-500">No payments recorded yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Edit Initial Water Reading Modal -->
<div class="modal fade" id="editInitialModal" tabindex="-1" aria-labelledby="editInitialModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl overflow-hidden">
            <form method="POST">
                <input type="hidden" name="action" value="update_initial_reading">
                <?php echo getCsrfTokenField(); ?>
                <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-800 text-white border-0">
                    <h5 class="modal-title text-xl font-semibold" id="editInitialModalLabel">
                        <i class="bi bi-droplet mr-3"></i>Edit Initial Water Reading
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="bg-blue-50 border border-blue-200 rounded p-3 mb-4">
                        <div class="flex items-start">
                            <i class="bi bi-info-circle text-blue-600 mr-2 mt-0.5 flex-shrink-0 text-sm"></i>
                            <div class="text-xs text-blue-800">
                                If no water readings have been recorded yet for this lease, the current reading will also be updated to this value so the first consumption starts from your corrected initial value.
                            </div>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Current Initial Reading</label>
                            <input type="text" class="w-full px-3 py-2 border border-gray-300 rounded bg-gray-50 text-gray-500 text-sm" value="<?php echo number_format((float)$lease['initial_water_reading'], 2); ?>" disabled>
                        </div>
                        <div>
                            <label for="new_initial_reading" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-speedometer mr-1 text-gray-500 text-sm"></i>New Initial Reading
                            </label>
                            <input type="number" id="new_initial_reading" name="new_initial_reading" class="w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors text-sm" step="0.01" min="0" required>
                            <p class="mt-1 text-xs text-gray-500">Enter the corrected starting meter reading for this lease.</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer px-4 py-3 bg-gray-50 border-t border-gray-200">
                    <div class="flex items-center justify-end space-x-2">
                        <button type="button" class="px-4 py-2 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" data-bs-dismiss="modal">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 border border-transparent rounded text-xs font-medium text-white bg-yellow-600 hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors">
                            <i class="bi bi-check-circle mr-1"></i>Save Changes
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Terminate Lease Modal -->
<div class="modal fade" id="terminateLeaseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-xl overflow-hidden">
            <form method="POST" action="leases.php">
                <input type="hidden" name="action" value="terminate">
                <input type="hidden" name="id" id="terminate_lease_id">
                <?php echo getCsrfTokenField(); ?>
                
                <div class="modal-header bg-gradient-to-r from-red-600 to-red-800 text-white border-0">
                    <h5 class="modal-title text-xl font-semibold">
                        <i class="bi bi-x-circle mr-3"></i>End Lease
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="text-center mb-4">
                        <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-2">
                            <i class="bi bi-exclamation-triangle text-red-600 text-lg"></i>
                        </div>
                        <h3 class="text-sm font-medium text-gray-900 mb-1">Confirm Lease Termination</h3>
                        <p class="text-xs text-gray-600">This action will end the lease and mark the unit as available.</p>
                    </div>
                    
                    <div class="bg-red-50 border border-red-200 rounded p-3 mb-4">
                        <div class="flex items-start">
                            <i class="bi bi-info-circle text-red-600 mr-2 mt-0.5 flex-shrink-0 text-sm"></i>
                            <div>
                                <div class="text-xs font-medium text-red-800 mb-1">What happens next?</div>
                                <ul class="text-xs text-red-700 space-y-0.5">
                                    <li>• The lease status will be changed to "Ended"</li>
                                    <li>• The unit will be marked as available</li>
                                    <li>• Any remaining invoices will remain for record keeping</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer px-4 py-3 bg-gray-50 border-t border-gray-200">
                    <div class="flex items-center justify-end space-x-2">
                        <button type="button" class="px-4 py-2 border border-gray-300 rounded text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors" data-bs-dismiss="modal">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 border border-transparent rounded text-xs font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors">
                            <i class="bi bi-x-circle mr-1"></i>End Lease
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function terminateLease(id, tenantName) {
    document.getElementById('terminate_lease_id').value = id;
    
    const modal = new bootstrap.Modal(document.getElementById('terminateLeaseModal'));
    modal.show();
}

// Auto-open Edit Initial modal when coming from links with ?edit_initial=1
document.addEventListener('DOMContentLoaded', function () {
    try {
        const params = new URLSearchParams(window.location.search);
        if (params.get('edit_initial') === '1') {
            const m = new bootstrap.Modal(document.getElementById('editInitialModal'));
            m.show();
        }
    } catch (e) {}
});
</script>

<style>
.card {
    border: none;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15) !important;
}

.card-header {
    color: white !important;
    background: linear-gradient(135deg, #4e73df 0%, #2e59d9 100%) !important;
}

.card-header h6 {
    color: white !important;
}

.table th {
    background-color: #f8f9fc;
    border-top: none;
    font-weight: 600;
    color: #5a5c69;
}
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>