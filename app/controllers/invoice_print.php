<?php
/**
 * Invoice Print View
 * Generates a printable PDF-style invoice
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$invoiceId = intval($_GET['id'] ?? 0);

if (!$invoiceId) {
    die('Invalid invoice ID');
}

try {
    $db = Database::getInstance();
    
    // Get invoice details with all related information
    $invoice = $db->fetch("
        SELECT 
            i.*,
            usr.name as tenant_name,
            usr.email as tenant_email,
            usr.phone as tenant_phone,
            u.unit_code,
            p.name as property_name,
            p.address as property_address,
            p.property_type,
            l.start_date as lease_start,
            l.end_date as lease_end,
            l.rent_amount
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        WHERE i.id = ?
    ", [$invoiceId]);
    
    if (!$invoice) {
        die('Invoice not found');
    }
    
    // Get invoice items
    $items = $db->fetchAll("
        SELECT * FROM invoice_items 
        WHERE invoice_id = ? 
        ORDER BY id
    ", [$invoiceId]);
    
    // Get payments for this invoice
    $payments = $db->fetchAll("
        SELECT p.*, 'System' as user_name
        FROM payments p
        WHERE p.invoice_id = ?
        ORDER BY p.paid_at DESC
    ", [$invoiceId]);
    
} catch (Exception $e) {
    die('Error loading invoice: ' . $e->getMessage());
}

// Set content type for PDF-like display
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?php echo htmlspecialchars($invoice['invoice_no']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Arial', sans-serif;
            font-size: 12px;
            line-height: 1.4;
            color: #333;
            background: white;
        }
        
        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
            background: white;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            border-bottom: 2px solid #007bff;
            padding-bottom: 20px;
        }
        
        .company-info h1 {
            color: #007bff;
            font-size: 24px;
            margin-bottom: 5px;
        }
        
        .company-info p {
            color: #666;
            margin: 2px 0;
        }
        
        .invoice-info {
            text-align: right;
        }
        
        .invoice-info h2 {
            color: #007bff;
            font-size: 20px;
            margin-bottom: 10px;
        }
        
        .invoice-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .bill-to, .invoice-meta {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
        }
        
        .bill-to h3, .invoice-meta h3 {
            color: #007bff;
            margin-bottom: 10px;
            font-size: 14px;
        }
        
        .bill-to p, .invoice-meta p {
            margin: 3px 0;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        .items-table th,
        .items-table td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .items-table th {
            background: #007bff;
            color: white;
            font-weight: bold;
        }
        
        .items-table tr:nth-child(even) {
            background: #f8f9fa;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .totals {
            margin-left: auto;
            width: 300px;
        }
        
        .totals table {
            width: 100%;
        }
        
        .totals td {
            padding: 5px 10px;
        }
        
        .totals .total-row {
            font-weight: bold;
            border-top: 2px solid #007bff;
            background: #f8f9fa;
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        
        .status-unpaid {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-partial {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .payments-section {
            margin-top: 30px;
            page-break-inside: avoid;
        }
        
        .payments-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        
        .payments-table th,
        .payments-table td {
            padding: 8px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .payments-table th {
            background: #6c757d;
            color: white;
        }
        
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            text-align: center;
            color: #666;
            font-size: 10px;
        }
        
        @media print {
            body {
                font-size: 11px;
            }
            
            .invoice-container {
                padding: 0;
                max-width: none;
            }
            
            .no-print {
                display: none;
            }
        }
        
        .print-button {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #007bff;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .print-button:hover {
            background: #0056b3;
        }
    </style>
</head>
<body>
    <button class="print-button no-print" onclick="window.print()">
        🖨️ Print Invoice
    </button>
    
    <div class="invoice-container">
        <!-- Header -->
        <div class="header">
            <div class="company-info">
                <h1><?php echo SITE_NAME; ?></h1>
                <p>Property Management System</p>
                <p><?php echo htmlspecialchars($invoice['property_address']); ?></p>
                <p>Email: <?php echo SITE_EMAIL; ?></p>
                <p>Phone: <?php echo SITE_PHONE; ?></p>
            </div>
            
            <div class="invoice-info">
                <h2>INVOICE</h2>
                <p><strong>Invoice #:</strong> <?php echo htmlspecialchars($invoice['invoice_no']); ?></p>
                <p><strong>Issue Date:</strong> <?php echo date('M d, Y', strtotime($invoice['issue_date'])); ?></p>
                <p><strong>Due Date:</strong> <?php echo date('M d, Y', strtotime($invoice['due_date'])); ?></p>
                <p><strong>Status:</strong> 
                    <span class="status-badge status-<?php echo $invoice['status']; ?>">
                        <?php echo ucfirst($invoice['status']); ?>
                    </span>
                </p>
            </div>
        </div>
        
        <!-- Invoice Details -->
        <div class="invoice-details">
            <div class="bill-to">
                <h3>Bill To:</h3>
                <p><strong><?php echo htmlspecialchars($invoice['tenant_name']); ?></strong></p>
                <p><?php echo htmlspecialchars($invoice['tenant_email']); ?></p>
                <?php if ($invoice['tenant_phone']): ?>
                    <p><?php echo htmlspecialchars($invoice['tenant_phone']); ?></p>
                <?php endif; ?>
            </div>
            
            <div class="invoice-meta">
                <h3>Property Details:</h3>
                <p><strong>Property:</strong> <?php echo htmlspecialchars($invoice['property_name']); ?></p>
                <p><strong>Unit:</strong> <?php echo htmlspecialchars($invoice['unit_code']); ?></p>
                <p><strong>Type:</strong> <?php echo ucfirst($invoice['property_type']); ?></p>
                <p><strong>Lease Period:</strong> <?php echo date('M d, Y', strtotime($invoice['lease_start'])); ?> - <?php echo date('M d, Y', strtotime($invoice['lease_end'])); ?></p>
            </div>
        </div>
        
        <!-- Invoice Items -->
        <table class="items-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th class="text-center">Type</th>
                    <th class="text-center">Qty</th>
                    <th class="text-right">Unit Price</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['description']); ?></td>
                    <td class="text-center"><?php echo ucfirst($item['kind']); ?></td>
                    <td class="text-center"><?php echo number_format($item['qty'], 0); ?></td>
                    <td class="text-right">₱<?php echo number_format($item['unit_price'], 2); ?></td>
                    <td class="text-right">₱<?php echo number_format($item['total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <!-- Totals -->
        <div class="totals">
            <table>
                <tr>
                    <td><strong>Subtotal:</strong></td>
                    <td class="text-right">₱<?php echo number_format($invoice['total_due'], 2); ?></td>
                </tr>
                <tr>
                    <td><strong>Balance Due:</strong></td>
                    <td class="text-right">₱<?php echo number_format($invoice['balance_due'], 2); ?></td>
                </tr>
                <tr class="total-row">
                    <td><strong>Total Amount:</strong></td>
                    <td class="text-right">₱<?php echo number_format($invoice['total_due'], 2); ?></td>
                </tr>
            </table>
        </div>
        
        <!-- Payments Section -->
        <?php if (!empty($payments)): ?>
        <div class="payments-section">
            <h3>Payment History</h3>
            <table class="payments-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Reference</th>
                        <th>Processed By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td><?php echo date('M d, Y', strtotime($payment['paid_at'])); ?></td>
                        <td class="text-right">₱<?php echo number_format($payment['amount'], 2); ?></td>
                        <td><?php echo ucfirst($payment['payment_method']); ?></td>
                        <td><?php echo htmlspecialchars($payment['reference_no'] ?: 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($payment['user_name']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        
        <!-- Notes -->
        <?php if ($invoice['notes']): ?>
        <div style="margin-top: 30px;">
            <h3>Notes:</h3>
            <p><?php echo nl2br(htmlspecialchars($invoice['notes'])); ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Footer -->
        <div class="footer">
            <p>Thank you for your business!</p>
            <p>This invoice was generated on <?php echo date('M d, Y \a\t H:i'); ?> by <?php echo SITE_NAME; ?> Property Management System</p>
        </div>
    </div>
    
    <script>
        // Auto-print when opened in new window
        if (window.opener) {
            setTimeout(() => {
                window.print();
            }, 500);
        }
    </script>
</body>
</html>
