<?php
/**
 * eLease - API Endpoint for Tenant Ledger Data
 * Returns comprehensive ledger information for a tenant
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

header('Content-Type: application/json');

// Require admin access
if (!function_exists('isAdmin') || !isAdmin()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized access.']);
    exit;
}

$tenantId = intval($_GET['id'] ?? 0);

if (!$tenantId) {
    echo json_encode(['success' => false, 'error' => 'Invalid tenant ID.']);
    exit;
}

try {
    $db = Database::getInstance();

    // Get tenant basic info
    $stmt = $db->prepare("
        SELECT t.*, u.name, u.email, u.phone
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ");
    $stmt->execute([$tenantId]);
    $tenant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$tenant) {
        echo json_encode(['success' => false, 'error' => 'Tenant not found.']);
        exit;
    }

    // Get financial summary
    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(i.total_due), 0) as total_invoiced,
            COALESCE(SUM(p.amount), 0) as total_paid,
            COALESCE(SUM(i.total_due), 0) - COALESCE(SUM(p.amount), 0) as outstanding_balance
        FROM invoices i
        LEFT JOIN payments p ON i.id = p.invoice_id
        JOIN leases l ON i.lease_id = l.id
        WHERE l.tenant_id = ?
    ");
    $stmt->execute([$tenantId]);
    $financialSummary = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get last payment date
    $stmt = $db->prepare("
        SELECT MAX(p.paid_at) as last_payment_date
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN leases l ON i.lease_id = l.id
        WHERE l.tenant_id = ?
    ");
    $stmt->execute([$tenantId]);
    $lastPayment = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get transaction history (combined invoices and payments) - ordered chronologically
    $stmt = $db->prepare("
        (SELECT 
            i.issue_date as transaction_date,
            'Invoice' as transaction_type,
            CONCAT('Invoice #', i.invoice_no, ' - ', i.notes) as description,
            i.total_due as amount,
            'debit' as entry_type
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        WHERE l.tenant_id = ?)
        UNION ALL
        (SELECT 
            p.paid_at as transaction_date,
            'Payment' as transaction_type,
            CONCAT('Payment for Invoice #', i.invoice_no, ' - ', p.notes) as description,
            p.amount,
            'credit' as entry_type
        FROM payments p
        JOIN invoices i ON p.invoice_id = i.id
        JOIN leases l ON i.lease_id = l.id
        WHERE l.tenant_id = ?)
        ORDER BY transaction_date ASC
        LIMIT 20
    ");
    $stmt->execute([$tenantId, $tenantId]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate running balance for transactions (chronological order)
    $runningBalance = 0;
    foreach ($transactions as &$transaction) {
        if ($transaction['entry_type'] === 'debit') {
            $runningBalance += $transaction['amount'];
        } else {
            $runningBalance -= $transaction['amount'];
        }
        $transaction['balance'] = $runningBalance;
    }

    // Reverse the array to show most recent transactions first
    $transactions = array_reverse($transactions);

    echo json_encode([
        'success' => true,
        'data' => [
            'tenant' => $tenant,
            'financialSummary' => $financialSummary,
            'lastPayment' => $lastPayment,
            'transactions' => $transactions
        ]
    ]);

} catch (Exception $e) {
    error_log('Error in get_tenant_ledger.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'An error occurred while loading ledger data.']);
}
