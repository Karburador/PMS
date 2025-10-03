<?php
/**
 * Transient Lease Cancellation System
 * Handles cancellation of transient transactions
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Check authentication
if (!isLoggedIn()) {
    redirect(SITE_URL . 'login.php');
}

// Check if user has permission (allow both admin and staff)
if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'staff') {
    setFlashMessage('error', 'You do not have permission to access this page.');
    redirect(SITE_URL . 'dashboard.php');
}

// Handle cancellation request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    switch ($action) {
        case 'cancel_transient':
            $occupancyId = (int)($_POST['occupancy_id'] ?? 0);
            $cancellationReason = trim($_POST['cancellation_reason'] ?? '');
            $refundAmount = floatval($_POST['refund_amount'] ?? 0);
            $adminConfirmation = $_POST['admin_confirmation'] ?? '';
            
            // Validation
            $errors = [];
            if (empty($occupancyId)) $errors[] = 'Invalid occupancy ID.';
            if (empty($cancellationReason)) $errors[] = 'Cancellation reason is required.';
            if (!in_array($adminConfirmation, ['CONFIRM_CANCEL', 'ADMIN_OVERRIDE'])) $errors[] = 'Admin confirmation required. Use CONFIRM_CANCEL or ADMIN_OVERRIDE.';
            
            if (empty($errors)) {
                try {
                    $db = Database::getInstance();
                    $db->getConnection()->beginTransaction();
                    
                    // Get occupancy details
                    $occupancy = $db->fetch("
                        SELECT to_occ.*, u.unit_code, t.id as tenant_id, usr.name as tenant_name,
                               l.id as lease_id, i.id as invoice_id, i.invoice_no, i.total_due
                        FROM transient_occupancy to_occ
                        JOIN units u ON to_occ.unit_id = u.id
                        JOIN tenants t ON to_occ.tenant_id = t.id
                        JOIN users usr ON t.user_id = usr.id
                        LEFT JOIN leases l ON l.unit_id = to_occ.unit_id AND l.tenant_id = to_occ.tenant_id AND l.lease_type = 'transient'
                        LEFT JOIN invoices i ON i.lease_id = l.id AND i.invoice_type = 'transient'
                        WHERE to_occ.id = ? AND to_occ.status = 'active'
                    ", [$occupancyId]);
                    
                    if (!$occupancy) {
                        throw new Exception('Transient occupancy not found or already cancelled.');
                    }
                    
                    // Check if cancellation is allowed
                    $checkInDateTime = new DateTime($occupancy['check_in_date'] . ' ' . $occupancy['check_in_time']);
                    $now = new DateTime();
                    $creationTime = new DateTime($occupancy['created_at']);
                    $minutesSinceCreation = $now->diff($creationTime)->i + ($now->diff($creationTime)->h * 60) + ($now->diff($creationTime)->days * 24 * 60);
                    
                    // Enhanced cancellation policy - Allow cancellation if ANY of these conditions are met:
                    // 1. Check-in is in the future (regardless of when booked)
                    // 2. Within 1 hour of booking creation (immediate cancellation window)
                    // 3. Same day but before check-in time
                    // 4. Admin override with confirmation
                    $canCancel = false;
                    $cancellationReason = '';
                    
                    if ($checkInDateTime > $now) {
                        $canCancel = true;
                        $cancellationReason = 'Future check-in';
                    } elseif ($minutesSinceCreation <= 60) {
                        $canCancel = true;
                        $cancellationReason = 'Within 1 hour of booking';
                    } elseif ($checkInDateTime->format('Y-m-d') === $now->format('Y-m-d') && $checkInDateTime > $now) {
                        $canCancel = true;
                        $cancellationReason = 'Same day, before check-in time';
                    } elseif ($_SESSION['user_role'] === 'admin' && $adminConfirmation === 'ADMIN_OVERRIDE') {
                        $canCancel = true;
                        $cancellationReason = 'Admin override';
                    }
                    
                    if (!$canCancel) {
                        // Log failed cancellation attempt
                        logAction($_SESSION['user_id'], 'cancel_failed', 'transient_occupancy', $occupancyId, 
                            "Failed cancellation attempt for {$occupancy['tenant_name']} in unit {$occupancy['unit_code']} - Cancellation not allowed per policy");
                        throw new Exception('Cancellation not allowed. You can only cancel if: (1) Check-in is in the future, (2) Within 1 hour of booking, (3) Same day before check-in time, or (4) Admin override.');
                    }
                    
                    // Check if any payments have been made
                    $payments = $db->fetchAll("
                        SELECT p.* FROM payments p
                        JOIN invoices i ON p.invoice_id = i.id
                        WHERE i.lease_id = ? AND p.amount > 0
                    ", [$occupancy['lease_id']]);
                    
                    $totalPaid = array_sum(array_column($payments, 'amount'));
                    $refundableAmount = $totalPaid - $refundAmount;
                    
                    // Update transient occupancy status
                    $db->query("
                        UPDATE transient_occupancy 
                        SET status = 'cancelled', 
                            notes = CONCAT(COALESCE(notes, ''), '\n\nCANCELLED: ', ?),
                            updated_at = NOW()
                        WHERE id = ?
                    ", [$cancellationReason, $occupancyId]);
                    
                    // Log transient occupancy cancellation
                    logAction($_SESSION['user_id'], 'cancel', 'transient_occupancy', $occupancyId, 
                        "Cancelled transient occupancy for {$occupancy['tenant_name']} in unit {$occupancy['unit_code']} - Reason: {$cancellationReason} | Type: {$cancellationReason}");
                    
                    // Update lease status
                    if ($occupancy['lease_id']) {
                        $db->query("
                            UPDATE leases 
                            SET status = 'ended', 
                                end_date = CURDATE(),
                                updated_at = NOW()
                            WHERE id = ?
                        ", [$occupancy['lease_id']]);
                        
                        // Log lease termination
                        logAction($_SESSION['user_id'], 'end', 'leases', $occupancy['lease_id'], 
                            "Terminated transient lease due to cancellation - Unit: {$occupancy['unit_code']}");
                    }
                    
                    // Update invoice status
                    if ($occupancy['invoice_id']) {
                        $db->query("
                            UPDATE invoices 
                            SET status = 'void', 
                                notes = CONCAT(COALESCE(notes, ''), '\n\nCANCELLED: ', ?)
                            WHERE id = ?
                        ", [$cancellationReason, $occupancy['invoice_id']]);
                        
                        // Update parking assignments if this was a parking invoice
                        updateParkingOnInvoiceCancellation($occupancy['lease_id'], 'parking');
                        
                        // Log invoice voiding
                        logAction($_SESSION['user_id'], 'void', 'invoices', $occupancy['invoice_id'], 
                            "Voided invoice {$occupancy['invoice_no']} due to transient stay cancellation - Reason: {$cancellationReason}");
                    }
                    
                    // Update transient billing status
                    $db->query("
                        UPDATE transient_billing 
                        SET status = 'cancelled'
                        WHERE occupancy_id = ?
                    ", [$occupancyId]);
                    
                    // Log transient billing cancellation
                    logAction($_SESSION['user_id'], 'cancel', 'transient_billing', $occupancyId, 
                        "Cancelled all billing records for transient occupancy {$occupancyId}");
                    
                    // Update unit status to available
                    $db->query("UPDATE units SET status = 'available' WHERE id = ?", [$occupancy['unit_id']]);
                    
                    // Log unit status change
                    logAction($_SESSION['user_id'], 'update', 'units', $occupancy['unit_id'], 
                        "Unit {$occupancy['unit_code']} made available after transient stay cancellation");
                    
                    // Create refund payment if applicable
                    if ($refundableAmount > 0) {
                        $refundInvoiceNo = generateInvoiceNumber('refund');
                        $refundInvoiceId = $db->lastInsertId("
                            INSERT INTO invoices 
                            (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes, invoice_type)
                            VALUES (?, ?, CURDATE(), CURDATE(), 'paid', ?, ?, ?, 'refund')
                        ", [
                            $occupancy['lease_id'], 
                            $refundInvoiceNo, 
                            -$refundableAmount, 
                            -$refundableAmount, 
                            "Refund for cancelled transient stay - {$cancellationReason}"
                        ]);
                        
                        // Create refund payment record
                        $refundPaymentId = $db->lastInsertId("
                            INSERT INTO payments 
                            (invoice_id, lease_id, amount, method, payment_method, reference_no, paid_at, notes)
                            VALUES (?, ?, ?, 'refund', 'refund', ?, NOW(), ?)
                        ", [
                            $refundInvoiceId, 
                            $occupancy['lease_id'], 
                            -$refundableAmount, 
                            "REFUND-{$occupancy['invoice_no']}",
                            "Refund for cancelled transient stay"
                        ]);
                        
                        // Create ledger entry for refund payment
                        require_once __DIR__ . '/../helpers/billing_functions.php';
                        createLedgerEntry(
                            $occupancy['lease_id'], 
                            'credit', 
                            'payment', 
                            "Refund payment - REFUND-{$occupancy['invoice_no']}", 
                            -$refundableAmount, 
                            $refundInvoiceId, 
                            'invoice', 
                            date('Y-m-d')
                        );
                        
                        // Log refund processing
                        logAction($_SESSION['user_id'], 'create', 'payments', $refundPaymentId, 
                            "Processed refund of ₱" . number_format($refundableAmount, 2) . " for cancelled transient stay - Invoice: {$refundInvoiceNo}");
                    }
                    
                    // Create ledger entries
                    createLedgerEntry($occupancy['tenant_id'], 'credit', 'cancellation', 
                        "Transient stay cancelled - {$cancellationReason}", 
                        $occupancy['total_amount'], 
                        $occupancy['invoice_id'], 
                        'cancellation', 
                        date('Y-m-d'));
                    
                    if ($refundableAmount > 0) {
                        createLedgerEntry($occupancy['tenant_id'], 'credit', 'refund', 
                            "Refund for cancelled transient stay", 
                            $refundableAmount, 
                            $refundInvoiceId, 
                            'refund', 
                            date('Y-m-d'));
                    }
                    
                    $db->getConnection()->commit();
                    
                    // Log the cancellation with detailed information
                    $cancellationDetails = [
                        'unit_code' => $occupancy['unit_code'],
                        'tenant_name' => $occupancy['tenant_name'],
                        'check_in_date' => $occupancy['check_in_date'],
                        'check_out_date' => $occupancy['check_out_date'],
                        'total_amount' => $occupancy['total_amount'],
                        'total_paid' => $totalPaid,
                        'refund_amount' => $refundableAmount,
                        'cancellation_reason' => $cancellationReason,
                        'invoice_no' => $occupancy['invoice_no']
                    ];
                    
                    logAction($_SESSION['user_id'], 'cancel', 'transient_occupancy', $occupancyId, 
                        "Cancelled transient stay for {$occupancy['tenant_name']} in unit {$occupancy['unit_code']} - Reason: {$cancellationReason} | Refund: ₱" . number_format($refundableAmount, 2));
                    
                    $refundMessage = $refundableAmount > 0 ? 
                        " Refund of ₱" . number_format($refundableAmount, 2) . " processed." : "";
                    
                    setFlashMessage('success', "Transient stay cancelled successfully.{$refundMessage}");
                    header('Location: transient_lease_process.php');
                    exit;
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->getConnection()->rollBack();
                    }
                    setFlashMessage('error', 'Failed to cancel transient stay: ' . $e->getMessage());
                }
            } else {
                setFlashMessage('error', implode('<br>', $errors));
            }
            break;
    }
}

// Get active transient occupancies for display
try {
    $db = Database::getInstance();
    
    $occupancies = $db->fetchAll("
        SELECT to_occ.*, u.unit_code, usr.name as tenant_name, usr.email,
               l.id as lease_id, i.id as invoice_id, i.invoice_no, i.total_due, i.status as invoice_status,
               (SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = i.id) as total_paid
        FROM transient_occupancy to_occ
        JOIN units u ON to_occ.unit_id = u.id
        JOIN tenants t ON to_occ.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        LEFT JOIN leases l ON l.unit_id = to_occ.unit_id AND l.tenant_id = to_occ.tenant_id AND l.lease_type = 'transient'
        LEFT JOIN invoices i ON i.lease_id = l.id AND i.invoice_type = 'transient'
        WHERE to_occ.status = 'active'
        ORDER BY to_occ.check_in_date DESC, to_occ.created_at DESC
    ");
    
} catch (Exception $e) {
    $error = 'Failed to load data: ' . $e->getMessage();
    $occupancies = [];
}

include __DIR__ . '/../views/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <!-- Header -->
    <div class="bg-white shadow">
        <div class="px-4 sm:px-6 lg:px-8">
            <div class="py-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                            <i class="bi bi-x-circle mr-3 text-red-600"></i>
                            Transient Cancellation Management
                        </h1>
                        <p class="mt-1 text-sm text-gray-600">
                            Cancel transient stays and process refunds
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <!-- Flash Messages -->
            <div class="mb-6">
                <?php displayFlashMessage(); ?>
            </div>

            <!-- Active Transient Stays -->
            <div class="bg-white shadow rounded-lg">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="bi bi-house-door mr-2 text-blue-600"></i>
                        Active Transient Stays
                    </h3>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Guest & Unit</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stay Details</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Financial</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($occupancies as $occupancy): ?>
                                <?php
                                $checkInDateTime = new DateTime($occupancy['check_in_date'] . ' ' . $occupancy['check_in_time']);
                                $now = new DateTime();
                                $creationTime = new DateTime($occupancy['created_at']);
                                $minutesSinceCreation = $now->diff($creationTime)->i + ($now->diff($creationTime)->h * 60) + ($now->diff($creationTime)->days * 24 * 60);
                                
                                $canCancel = false;
                                $cancellationReason = '';
                                
                                if ($checkInDateTime > $now) {
                                    $canCancel = true;
                                    $cancellationReason = 'Future check-in';
                                } elseif ($minutesSinceCreation <= 60) {
                                    $canCancel = true;
                                    $cancellationReason = 'Within 1 hour of booking';
                                } elseif ($checkInDateTime->format('Y-m-d') === $now->format('Y-m-d') && $checkInDateTime > $now) {
                                    $canCancel = true;
                                    $cancellationReason = 'Same day, before check-in time';
                                } elseif ($_SESSION['user_role'] === 'admin') {
                                    $canCancel = true;
                                    $cancellationReason = 'Admin override available';
                                }
                                
                                $totalPaid = (float)($occupancy['total_paid'] ?? 0);
                                $refundableAmount = $totalPaid;
                                ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="flex-shrink-0 h-10 w-10">
                                                <div class="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center">
                                                    <i class="bi bi-person text-blue-600"></i>
                                                </div>
                                            </div>
                                            <div class="ml-4">
                                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($occupancy['tenant_name']); ?></div>
                                                <div class="text-sm text-gray-500"><?php echo htmlspecialchars($occupancy['unit_code']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900">
                                            <div>Check-in: <?php echo date('M d, Y', strtotime($occupancy['check_in_date'])); ?></div>
                                            <div>Time: <?php echo $occupancy['check_in_time']; ?></div>
                                            <?php if ($occupancy['check_out_date']): ?>
                                                <div>Check-out: <?php echo date('M d, Y', strtotime($occupancy['check_out_date'])); ?></div>
                                            <?php else: ?>
                                                <div class="text-orange-600">Open-ended stay</div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900">
                                            <div>Total: ₱<?php echo number_format($occupancy['total_amount'], 2); ?></div>
                                            <div>Paid: ₱<?php echo number_format($totalPaid, 2); ?></div>
                                            <?php if ($refundableAmount > 0): ?>
                                                <div class="text-green-600">Refundable: ₱<?php echo number_format($refundableAmount, 2); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                            <i class="bi bi-check-circle mr-1"></i>
                                            Active
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <?php if ($canCancel): ?>
                                            <div class="flex flex-col space-y-1">
                                                <button onclick="openCancelModal(<?php echo $occupancy['id']; ?>, '<?php echo htmlspecialchars($occupancy['tenant_name']); ?>', '<?php echo htmlspecialchars($occupancy['unit_code']); ?>', <?php echo $refundableAmount; ?>)"
                                                        class="text-red-600 hover:text-red-900">
                                                    <i class="bi bi-x-circle mr-1"></i>Cancel
                                                </button>
                                                <span class="text-xs text-green-600">
                                                    <i class="bi bi-check-circle mr-1"></i><?php echo $cancellationReason; ?>
                                                </span>
                                            </div>
                                        <?php else: ?>
                                            <div class="flex flex-col space-y-1">
                                                <span class="text-gray-400">
                                                    <i class="bi bi-lock mr-1"></i>Cannot Cancel
                                                </span>
                                                <span class="text-xs text-gray-500">
                                                    Check-in time passed or booking too old
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Cancellation Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-red-600 text-white">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle mr-2"></i>
                    Cancel Transient Stay
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="cancelForm">
                <input type="hidden" name="action" value="cancel_transient">
                <input type="hidden" name="occupancy_id" id="cancel_occupancy_id">
                
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle mr-2"></i>
                        <strong>Warning:</strong> This action cannot be undone. The transient stay will be cancelled and the unit will be made available again.
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Guest & Unit</label>
                        <p class="form-control-plaintext" id="cancel_guest_info"></p>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Refund Amount</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" class="form-control" id="refund_amount" name="refund_amount" 
                                   step="0.01" min="0" readonly>
                        </div>
                        <div class="form-text">Amount to be refunded to the guest</div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="cancellation_reason" class="form-label">Cancellation Reason *</label>
                        <textarea class="form-control" id="cancellation_reason" name="cancellation_reason" 
                                  rows="3" placeholder="Enter reason for cancellation..." required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label for="admin_confirmation" class="form-label">Admin Confirmation *</label>
                        <input type="text" class="form-control" id="admin_confirmation" name="admin_confirmation" 
                               placeholder="Type 'CONFIRM_CANCEL' to proceed (or 'ADMIN_OVERRIDE' for special cases)" required>
                        <div class="form-text">
                            <strong>Standard:</strong> CONFIRM_CANCEL<br>
                            <strong>Admin Override:</strong> ADMIN_OVERRIDE (for special circumstances)
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-x-circle mr-1"></i>Confirm Cancellation
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openCancelModal(occupancyId, guestName, unitCode, refundAmount) {
    document.getElementById('cancel_occupancy_id').value = occupancyId;
    document.getElementById('cancel_guest_info').textContent = `${guestName} - ${unitCode}`;
    document.getElementById('refund_amount').value = refundAmount;
    document.getElementById('cancellation_reason').value = '';
    document.getElementById('admin_confirmation').value = '';
    
    new bootstrap.Modal(document.getElementById('cancelModal')).show();
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
