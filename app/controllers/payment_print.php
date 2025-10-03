<?php
/**
 * Payment Print View
 * Generates a printable acknowledgement receipt for payments
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$paymentId = intval($_GET['id'] ?? 0);

if (!$paymentId) {
    die('Invalid payment ID');
}

try {
    $db = Database::getInstance();
    
    // Get payment details with all related information
    $payment = $db->fetch("
        SELECT 
            p.*,
            i.invoice_no,
            i.total_due as invoice_total,
            i.status as invoice_status,
            i.issue_date,
            i.due_date,
            i.notes as invoice_description,
            l.id as lease_id,
            l.rent_amount,
            l.start_date as lease_start,
            l.end_date as lease_end,
            l.status as lease_status,
            l.lease_type,
            t.id as tenant_id,
            usr.name as tenant_name,
            usr.email as tenant_email,
            usr.phone as tenant_phone,
            u.unit_code,
            u.monthly_rent as unit_rent,
            u.unit_type,
            prop.name as property_name,
            prop.address as property_address,
            prop.property_type,
            r.receipt_number,
            r.created_at as receipt_created_at,
            -- Payment method specific details
            CASE 
                WHEN p.method = 'check' THEN CONCAT('Check #', COALESCE(p.check_number, 'N/A'), ' - ', COALESCE(p.bank_name, 'Bank N/A'))
                WHEN p.method = 'bank_transfer' THEN CONCAT('Bank Transfer - ', COALESCE(p.bank_name, 'Bank N/A'), ' - Ref: ', COALESCE(p.reference_no, 'N/A'))
                WHEN p.method = 'gcash_qr' THEN CONCAT('GCash QR - Ref: ', COALESCE(p.gcash_reference, 'N/A'))
                WHEN p.method = 'online' THEN CONCAT('Online Payment - Ref: ', COALESCE(p.reference_no, 'N/A'))
                ELSE CONCAT(UCASE(p.method), ' - Ref: ', COALESCE(p.reference_no, 'N/A'))
            END as payment_method_details
        FROM payments p
        LEFT JOIN invoices i ON p.invoice_id = i.id
        LEFT JOIN receipts r ON p.id = r.payment_id
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties prop ON u.property_id = prop.id
        WHERE p.id = ?
    ", [$paymentId]);
    
    if (!$payment) {
        die('Payment not found');
    }
    
    // Get invoice items for this payment
    $items = [];
    if ($payment['invoice_id']) {
        $items = $db->fetchAll("
            SELECT * FROM invoice_items 
            WHERE invoice_id = ? 
            ORDER BY id
        ", [$payment['invoice_id']]);
    }
    
} catch (Exception $e) {
    die('Error loading payment: ' . $e->getMessage());
}

// Set content type for PDF-like display
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acknowledgement Receipt - <?php echo htmlspecialchars($payment['receipt_number'] ?? 'AR-' . $payment['id']); ?></title>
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
        
        .receipt-container {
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
        
        .receipt-info {
            text-align: right;
        }
        
        .receipt-info h2 {
            color: #007bff;
            font-size: 20px;
            margin-bottom: 10px;
        }
        
        .receipt-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .bill-to, .receipt-meta {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
        }
        
        .bill-to h3, .receipt-meta h3 {
            color: #007bff;
            margin-bottom: 10px;
            font-size: 14px;
        }
        
        .bill-to p, .receipt-meta p {
            margin: 3px 0;
            color: #333;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            background: white;
        }
        
        .items-table th,
        .items-table td {
            padding: 12px 8px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .items-table th {
            background: #007bff;
            color: white;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 11px;
        }
        
        .items-table tr:nth-child(even) {
            background: #f8f9fa;
        }
        
        .items-table .text-right {
            text-align: right;
        }
        
        .items-table .text-center {
            text-align: center;
        }
        
        .total-section {
            margin-top: 20px;
            text-align: right;
        }
        
        .total-row {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 5px;
        }
        
        .total-label {
            width: 200px;
            text-align: right;
            padding-right: 10px;
            font-weight: bold;
        }
        
        .total-amount {
            width: 120px;
            text-align: right;
            font-weight: bold;
        }
        
        .grand-total {
            border-top: 2px solid #007bff;
            padding-top: 10px;
            font-size: 16px;
            color: #007bff;
        }
        
        .payment-info {
            margin-top: 30px;
            background: #e8f5e8;
            padding: 20px;
            border-radius: 5px;
            border-left: 4px solid #28a745;
        }
        
        .payment-info h3 {
            color: #28a745;
            margin-bottom: 15px;
            font-size: 16px;
        }
        
        .payment-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .payment-details p {
            margin: 5px 0;
        }
        
        .payment-details strong {
            color: #333;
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
        
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            text-align: center;
            color: #666;
            font-size: 10px;
        }
        
        .footer p {
            margin: 5px 0;
        }
        
        @media print {
            body {
                font-size: 11px;
            }
            
            .receipt-container {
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
        
        .type-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .type-rent { background: #dbeafe; color: #1e40af; }
        .type-water { background: #dbeafe; color: #2563eb; }
        .type-cusa { background: #fed7aa; color: #ea580c; }
        .type-parking { background: #e9d5ff; color: #7c3aed; }
        .type-advance { background: #dcfce7; color: #16a34a; }
        .type-deposit { background: #fef3c7; color: #d97706; }
        .type-penalty { background: #fee2e2; color: #dc2626; }
    </style>
</head>
<body>
    <button class="print-button no-print" onclick="window.print()">
        🖨️ Print Receipt
    </button>
    
    <div class="receipt-container">
        <!-- Header -->
        <div class="header">
            <div class="company-info">
                <h1>PMS(Lease)</h1>
                <p>Property Management System</p>
                <p><?php echo htmlspecialchars($payment['property_name'] ?? 'Property Name'); ?></p>
                <p><?php echo htmlspecialchars($payment['property_address'] ?? 'Property Address'); ?></p>
                <p><?php echo htmlspecialchars($payment['property_type'] ?? 'Property Type'); ?></p>
            </div>
            <div class="receipt-info">
                <h2>ACKNOWLEDGEMENT RECEIPT</h2>
                <p><strong>Receipt No:</strong> <?php echo htmlspecialchars($payment['receipt_number'] ?? 'AR-' . $payment['id']); ?></p>
                <p><strong>Date:</strong> <?php echo date('M d, Y', strtotime($payment['paid_at'])); ?></p>
                <p><strong>Time:</strong> <?php echo date('g:i A', strtotime($payment['paid_at'])); ?></p>
            </div>
        </div>
        
        <!-- Receipt Details -->
        <div class="receipt-details">
            <div class="bill-to">
                <h3>Tenant Information</h3>
                <p><strong>Name:</strong> <?php echo htmlspecialchars($payment['tenant_name']); ?></p>
                <p><strong>Unit:</strong> <?php echo htmlspecialchars($payment['unit_code']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($payment['tenant_email']); ?></p>
                <p><strong>Phone:</strong> <?php echo htmlspecialchars($payment['tenant_phone']); ?></p>
            </div>
            <div class="receipt-meta">
                <h3>Payment Information</h3>
                <p><strong>Payment Method:</strong> <?php echo ucfirst($payment['method']); ?></p>
                <p><strong>Payment Date:</strong> <?php echo date('M d, Y', strtotime($payment['paid_at'])); ?></p>
                <?php if ($payment['invoice_no']): ?>
                <p><strong>Invoice No:</strong> <?php echo htmlspecialchars($payment['invoice_no']); ?></p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Payment Items -->
        <?php if (!empty($items)): ?>
        <table class="items-table">
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Description</th>
                    <th class="text-center">Qty</th>
                    <th class="text-right">Unit Price</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td>
                        <span class="type-badge type-<?php echo $item['kind']; ?>">
                            <?php echo ucfirst($item['kind']); ?>
                        </span>
                    </td>
                    <td><?php echo htmlspecialchars($item['description']); ?></td>
                    <td class="text-center"><?php echo number_format($item['qty'], 0); ?></td>
                    <td class="text-right">₱<?php echo number_format($item['unit_price'], 2); ?></td>
                    <td class="text-right">₱<?php echo number_format($item['total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        
        <!-- Property Information -->
        <div class="receipt-details" style="margin-top: 20px;">
            <div class="bill-to">
                <h3>Property Information</h3>
                <p><strong>Property:</strong> <?php echo htmlspecialchars($payment['property_name']); ?></p>
                <p><strong>Property Type:</strong> <?php echo ucfirst($payment['property_type']); ?></p>
                <p><strong>Address:</strong> <?php echo htmlspecialchars($payment['property_address']); ?></p>
            </div>
            <div class="receipt-meta">
                <h3>Lease Information</h3>
                <p><strong>Lease Type:</strong> <?php echo ucfirst($payment['lease_type']); ?></p>
                <p><strong>Lease Status:</strong> 
                    <span class="status-badge <?php echo $payment['lease_status'] === 'active' ? 'status-paid' : ''; ?>">
                        <?php echo ucfirst($payment['lease_status']); ?>
                    </span>
                </p>
                <p><strong>Lease Period:</strong> <?php echo date('M d, Y', strtotime($payment['lease_start'])); ?> to <?php echo date('M d, Y', strtotime($payment['lease_end'])); ?></p>
            </div>
        </div>

        <!-- Payment Summary -->
        <div class="payment-info">
            <h3>Payment Summary</h3>
            <div class="payment-details">
                <div>
                    <p><strong>Total Amount Paid:</strong> ₱<?php echo number_format($payment['amount'], 2); ?></p>
                    <p><strong>Payment Method:</strong> <?php echo htmlspecialchars($payment['payment_method_details']); ?></p>
                    <?php if ($payment['reference_no']): ?>
                    <p><strong>Reference Number:</strong> <?php echo htmlspecialchars($payment['reference_no']); ?></p>
                    <?php endif; ?>
                    <?php if ($payment['or_number']): ?>
                    <p><strong>OR Number:</strong> <?php echo htmlspecialchars($payment['or_number']); ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <p><strong>Payment Date:</strong> <?php echo date('M d, Y g:i A', strtotime($payment['paid_at'])); ?></p>
                    <p><strong>Receipt Number:</strong> <?php echo htmlspecialchars($payment['receipt_number'] ?? 'AR-' . $payment['id']); ?></p>
                    <?php if ($payment['notes']): ?>
                    <p><strong>Notes:</strong> <?php echo htmlspecialchars($payment['notes']); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p><strong>Thank you for your payment!</strong></p>
            <p>This is an official acknowledgement receipt for the payment received.</p>
            <p>Generated on <?php echo date('M d, Y \a\t g:i A'); ?> by PMS(Lease) Property Management System</p>
            <p>© <?php echo date('Y'); ?> PMS(Lease). All rights reserved.</p>
        </div>
    </div>
</body>
</html>
