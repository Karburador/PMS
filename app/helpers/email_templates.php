<?php
/**
 * Email Template Functions
 * Generate professional email templates for receipts and invoices
 */

require_once __DIR__ . '/functions.php';

/**
 * Generate payment receipt HTML for email
 */
function generatePaymentReceiptEmailHtml($paymentId)
{
    $db = Database::getInstance();
    
    try {
        // Get payment details with all related information
        $payment = $db->fetch("
            SELECT 
                p.*,
                i.invoice_no,
                i.total_due as invoice_total,
                i.status as invoice_status,
                i.issue_date,
                i.due_date,
                l.id as lease_id,
                l.rent_amount,
                t.id as tenant_id,
                usr.name as tenant_name,
                usr.email as tenant_email,
                usr.phone as tenant_phone,
                u.unit_code,
                u.monthly_rent as unit_rent,
                prop.name as property_name,
                prop.address as property_address,
                prop.property_type,
                r.receipt_number,
                r.created_at as receipt_created_at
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
            return false;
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
        
        // Generate HTML
        $html = generateReceiptEmailTemplate($payment, $items);
        return $html;
        
    } catch (Exception $e) {
        error_log('Error generating payment receipt email HTML: ' . $e->getMessage());
        return false;
    }
}

/**
 * Generate invoice HTML for email
 */
function generateInvoiceEmailHtml($invoiceId)
{
    $db = Database::getInstance();
    
    try {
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
            return false;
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
        
        // Generate HTML
        $html = generateInvoiceEmailTemplate($invoice, $items, $payments);
        return $html;
        
    } catch (Exception $e) {
        error_log('Error generating invoice email HTML: ' . $e->getMessage());
        return false;
    }
}

/**
 * Generate receipt email template
 */
function generateReceiptEmailTemplate($payment, $items)
{
    $paymentMethodLabels = [
        'cash' => 'Cash',
        'online' => 'Online',
        'bank' => 'Bank Transfer',
        'check' => 'Check'
    ];
    $paymentMethod = $paymentMethodLabels[$payment['method']] ?? ucfirst($payment['method']);
    
    $html = '
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Acknowledgement Receipt - ' . htmlspecialchars($payment['receipt_number'] ?? 'AR-' . $payment['id']) . '</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: Arial, sans-serif;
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
        <div class="receipt-container">
            <!-- Header -->
            <div class="header">
                <div class="company-info">
                    <h1>PMS(Lease)</h1>
                    <p>Property Management System</p>
                    <p>' . htmlspecialchars($payment['property_name'] ?? 'Property Name') . '</p>
                    <p>' . htmlspecialchars($payment['property_address'] ?? 'Property Address') . '</p>
                    <p>' . htmlspecialchars($payment['property_type'] ?? 'Property Type') . '</p>
                </div>
                <div class="receipt-info">
                    <h2>ACKNOWLEDGEMENT RECEIPT</h2>
                    <p><strong>Receipt No:</strong> ' . htmlspecialchars($payment['receipt_number'] ?? 'AR-' . $payment['id']) . '</p>
                    <p><strong>Date:</strong> ' . date('M d, Y', strtotime($payment['paid_at'])) . '</p>
                    <p><strong>Time:</strong> ' . date('g:i A', strtotime($payment['paid_at'])) . '</p>
                </div>
            </div>
            
            <!-- Receipt Details -->
            <div class="receipt-details">
                <div class="bill-to">
                    <h3>Tenant Information</h3>
                    <p><strong>Name:</strong> ' . htmlspecialchars($payment['tenant_name']) . '</p>
                    <p><strong>Unit:</strong> ' . htmlspecialchars($payment['unit_code']) . '</p>
                    <p><strong>Email:</strong> ' . htmlspecialchars($payment['tenant_email']) . '</p>
                    <p><strong>Phone:</strong> ' . htmlspecialchars($payment['tenant_phone']) . '</p>
                </div>
                <div class="receipt-meta">
                    <h3>Payment Information</h3>
                    <p><strong>Payment Method:</strong> ' . $paymentMethod . '</p>';
    
    if ($payment['reference_no']) {
        $html .= '<p><strong>OR Number:</strong> ' . htmlspecialchars($payment['reference_no']) . '</p>';
    }
    
    $html .= '<p><strong>Payment Date:</strong> ' . date('M d, Y', strtotime($payment['paid_at'])) . '</p>';
    
    if ($payment['invoice_no']) {
        $html .= '<p><strong>Invoice No:</strong> ' . htmlspecialchars($payment['invoice_no']) . '</p>';
    }
    
    $html .= '</div>
            </div>';
    
    // Add invoice items if available
    if (!empty($items)) {
        $html .= '<table class="items-table">
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Description</th>
                    <th class="text-center">Qty</th>
                    <th class="text-right">Unit Price</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>';
        
        foreach ($items as $item) {
            $html .= '<tr>
                <td>
                    <span class="type-badge type-' . $item['kind'] . '">
                        ' . ucfirst($item['kind']) . '
                    </span>
                </td>
                <td>' . htmlspecialchars($item['description']) . '</td>
                <td class="text-center">' . number_format($item['qty'], 0) . '</td>
                <td class="text-right">₱' . number_format($item['unit_price'], 2) . '</td>
                <td class="text-right">₱' . number_format($item['total'], 2) . '</td>
            </tr>';
        }
        
        $html .= '</tbody>
        </table>';
    }
    
    $html .= '<!-- Payment Summary -->
            <div class="payment-info">
                <h3>Payment Summary</h3>
                <div class="payment-details">
                    <div>
                        <p><strong>Total Amount Paid:</strong> ₱' . number_format($payment['amount'], 2) . '</p>
                        <p><strong>Payment Method:</strong> ' . $paymentMethod . '</p>';
    
    if ($payment['reference_no']) {
        $html .= '<p><strong>OR Number:</strong> ' . htmlspecialchars($payment['reference_no']) . '</p>';
    }
    
    $html .= '</div>
                    <div>
                        <p><strong>Payment Date:</strong> ' . date('M d, Y g:i A', strtotime($payment['paid_at'])) . '</p>
                        <p><strong>Receipt Number:</strong> ' . htmlspecialchars($payment['receipt_number'] ?? 'AR-' . $payment['id']) . '</p>';
    
    if ($payment['notes']) {
        $html .= '<p><strong>Notes:</strong> ' . htmlspecialchars($payment['notes']) . '</p>';
    }
    
    $html .= '</div>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="footer">
                <p><strong>Thank you for your payment!</strong></p>
                <p>This is an official acknowledgement receipt for the payment received.</p>
                <p>Generated on ' . date('M d, Y \a\t g:i A') . ' by PMS(Lease) Property Management System</p>
                <p>© ' . date('Y') . ' PMS(Lease). All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>';
    
    return $html;
}

/**
 * Generate invoice email template
 */
function generateInvoiceEmailTemplate($invoice, $items, $payments)
{
    $html = '
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Invoice - ' . htmlspecialchars($invoice['invoice_no']) . '</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: Arial, sans-serif;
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
        <div class="invoice-container">
            <!-- Header -->
            <div class="header">
                <div class="company-info">
                    <h1>PMS(Lease)</h1>
                    <p>Property Management System</p>
                    <p>' . htmlspecialchars($invoice['property_name'] ?? 'Property Name') . '</p>
                    <p>' . htmlspecialchars($invoice['property_address'] ?? 'Property Address') . '</p>
                    <p>' . htmlspecialchars($invoice['property_type'] ?? 'Property Type') . '</p>
                </div>
                <div class="invoice-info">
                    <h2>INVOICE</h2>
                    <p><strong>Invoice No:</strong> ' . htmlspecialchars($invoice['invoice_no']) . '</p>
                    <p><strong>Issue Date:</strong> ' . date('M d, Y', strtotime($invoice['issue_date'])) . '</p>
                    <p><strong>Due Date:</strong> ' . date('M d, Y', strtotime($invoice['due_date'])) . '</p>
                </div>
            </div>
            
            <!-- Invoice Details -->
            <div class="invoice-details">
                <div class="bill-to">
                    <h3>Bill To</h3>
                    <p><strong>Name:</strong> ' . htmlspecialchars($invoice['tenant_name']) . '</p>
                    <p><strong>Unit:</strong> ' . htmlspecialchars($invoice['unit_code']) . '</p>
                    <p><strong>Email:</strong> ' . htmlspecialchars($invoice['tenant_email']) . '</p>
                    <p><strong>Phone:</strong> ' . htmlspecialchars($invoice['tenant_phone']) . '</p>
                </div>
                <div class="invoice-meta">
                    <h3>Invoice Information</h3>
                    <p><strong>Status:</strong> <span class="status-badge status-' . $invoice['status'] . '">' . ucfirst($invoice['status']) . '</span></p>
                    <p><strong>Lease Period:</strong> ' . date('M d, Y', strtotime($invoice['lease_start'])) . ' - ' . date('M d, Y', strtotime($invoice['lease_end'])) . '</p>
                    <p><strong>Total Due:</strong> ₱' . number_format($invoice['total_due'], 2) . '</p>
                </div>
            </div>
            
            <!-- Invoice Items -->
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
                <tbody>';
    
    foreach ($items as $item) {
        $html .= '<tr>
            <td>
                <span class="type-badge type-' . $item['kind'] . '">
                    ' . ucfirst($item['kind']) . '
                </span>
            </td>
            <td>' . htmlspecialchars($item['description']) . '</td>
            <td class="text-center">' . number_format($item['qty'], 0) . '</td>
            <td class="text-right">₱' . number_format($item['unit_price'], 2) . '</td>
            <td class="text-right">₱' . number_format($item['total'], 2) . '</td>
        </tr>';
    }
    
    $html .= '</tbody>
            </table>
            
            <!-- Total Section -->
            <div class="total-section">
                <div class="total-row">
                    <div class="total-label">Total Due:</div>
                    <div class="total-amount">₱' . number_format($invoice['total_due'], 2) . '</div>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="footer">
                <p><strong>Thank you for your business!</strong></p>
                <p>Please remit payment by the due date to avoid late fees.</p>
                <p>Generated on ' . date('M d, Y \a\t g:i A') . ' by PMS(Lease) Property Management System</p>
                <p>© ' . date('Y') . ' PMS(Lease). All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>';
    
    return $html;
}

/**
 * Send payment receipt email
 */
function sendPaymentReceiptEmail($paymentId, $email = null)
{
    $html = generatePaymentReceiptEmailHtml($paymentId);
    if (!$html) {
        return ['success' => false, 'error' => 'Failed to generate receipt HTML'];
    }
    
    // Get payment details for email
    $db = Database::getInstance();
    $payment = $db->fetch("
        SELECT p.*, usr.email as tenant_email, usr.name as tenant_name
        FROM payments p
        JOIN leases l ON p.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE p.id = ?
    ", [$paymentId]);
    
    if (!$payment) {
        return ['success' => false, 'error' => 'Payment not found'];
    }
    
    $recipientEmail = $email ?: $payment['tenant_email'];
    if (empty($recipientEmail)) {
        return ['success' => false, 'error' => 'No email address available'];
    }
    
    // Send email using the proper sendEmail function with SMTP support
    $subject = 'Payment Acknowledgement Receipt - ' . ($payment['receipt_number'] ?? 'AR-' . $payment['id']);
    $text = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html));
    
    if (sendEmail($recipientEmail, $subject, $html, $text)) {
        return ['success' => true, 'message' => 'Receipt email sent successfully'];
    } else {
        return ['success' => false, 'error' => 'Failed to send email'];
    }
}

/**
 * Send invoice email
 */
function sendInvoiceEmail($invoiceId, $email = null)
{
    $html = generateInvoiceEmailHtml($invoiceId);
    if (!$html) {
        return ['success' => false, 'error' => 'Failed to generate invoice HTML'];
    }
    
    // Get invoice details for email
    $db = Database::getInstance();
    $invoice = $db->fetch("
        SELECT i.*, usr.email as tenant_email, usr.name as tenant_name
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE i.id = ?
    ", [$invoiceId]);
    
    if (!$invoice) {
        return ['success' => false, 'error' => 'Invoice not found'];
    }
    
    $recipientEmail = $email ?: $invoice['tenant_email'];
    if (empty($recipientEmail)) {
        return ['success' => false, 'error' => 'No email address available'];
    }
    
    // Send email using the proper sendEmail function with SMTP support
    $subject = 'Invoice - ' . $invoice['invoice_no'];
    $text = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html));
    
    if (sendEmail($recipientEmail, $subject, $html, $text)) {
        return ['success' => true, 'message' => 'Invoice email sent successfully'];
    } else {
        return ['success' => false, 'error' => 'Failed to send email'];
    }
}

/**
 * Generate tenant welcome email HTML
 */
function generateTenantWelcomeEmailHtml($tenantId, $password = null)
{
    $db = Database::getInstance();
    
    // Get tenant details
    $tenant = $db->fetch("
        SELECT 
            t.*,
            u.name,
            u.email,
            u.phone,
            u.created_at as account_created_at
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ", [$tenantId]);
    
    if (!$tenant) {
        return false;
    }
    
    // Build URLs that work in any environment (localhost, web server, subdomain, etc.)
    $baseUrl = rtrim(SITE_URL, '/');
    $loginUrl = $baseUrl . '/login.php';
    // Dashboard URL should also go to login first, not directly to dashboard
    $dashboardUrl = $baseUrl . '/login.php';
    
    // Debug: Log the URLs being generated
    error_log('SITE_URL: ' . SITE_URL);
    error_log('Base URL: ' . $baseUrl);
    error_log('Login URL: ' . $loginUrl);
    error_log('Dashboard URL: ' . $dashboardUrl);
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Welcome to ' . htmlspecialchars(SITE_NAME) . '</title>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f4f4f4; }
            .container { max-width: 600px; margin: 0 auto; background-color: #ffffff; padding: 20px; }
            .header { background-color: #2e59d9; color: white; padding: 20px; text-align: center; }
            .content { padding: 20px; }
            .credentials { background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 5px; padding: 15px; margin: 20px 0; }
            .button { display: inline-block; background-color: white; color: #2e59d9; padding: 12px 24px; text-decoration: none; border-radius: 5px; margin: 10px 5px; border: 2px solid #2e59d9; }
            .footer { background-color: #f8f9fa; padding: 15px; text-align: center; font-size: 12px; color: #666; }
            .highlight { background-color: #fff3cd; border: 1px solid #ffeaa7; border-radius: 3px; padding: 10px; margin: 15px 0; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>Welcome to ' . htmlspecialchars(SITE_NAME) . '</h1>
                <p>Your tenant account has been successfully created!</p>
            </div>
            
            <div class="content">
                <h2>Dear ' . htmlspecialchars($tenant['name']) . ',</h2>
                
                <p>Welcome to our property management system! Your tenant account has been successfully created and you can now access your personal dashboard.</p>
                
                <div class="credentials">
                    <h3>Your Account Information</h3>
                    <p><strong>Email:</strong> ' . htmlspecialchars($tenant['email']) . '</p>
                    <p><strong>Phone:</strong> ' . htmlspecialchars($tenant['phone']) . '</p>
                    <p><strong>Account Created:</strong> ' . date('F j, Y \a\t g:i A', strtotime($tenant['account_created_at'])) . '</p>';
    
    if ($password) {
        $html .= '
                    <div class="highlight">
                        <p><strong>Temporary Password:</strong> ' . htmlspecialchars($password) . '</p>
                        <p><em>Please change this password after your first login for security purposes.</em></p>
                    </div>';
    }
    
    $html .= '
                </div>
                
                <h3>What You Can Do:</h3>
                <ul>
                    <li>View your lease information</li>
                    <li>Check your payment history</li>
                    <li>Submit maintenance requests</li>
                    <li>View invoices and receipts</li>
                    <li>Update your profile information</li>
                </ul>
                
                <div style="text-align: center; margin: 30px 0;">
                    <a href="' . $loginUrl . '" class="button">Login to Your Account</a>
                    <a href="' . $dashboardUrl . '" class="button">Access Your Dashboard</a>
                </div>
                
                <!-- Debug URLs (remove in production) -->
                <div style="background: #f0f0f0; padding: 10px; margin: 20px 0; font-size: 12px;">
                    <strong>Debug URLs:</strong><br>
                    SITE_URL: ' . htmlspecialchars(SITE_URL) . '<br>
                    Base URL: ' . htmlspecialchars($baseUrl) . '<br>
                    Login URL: ' . htmlspecialchars($loginUrl) . '<br>
                    Dashboard URL: ' . htmlspecialchars($dashboardUrl) . '<br>
                    Server: ' . htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'unknown') . '<br>
                    Protocol: ' . htmlspecialchars((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '
                </div>
                
                <div class="highlight">
                    <h4>Important Security Notes:</h4>
                    <ul>
                        <li>Keep your login credentials secure and confidential</li>
                        <li>Change your password regularly</li>
                        <li>Log out from shared or public computers</li>
                        <li>Contact us immediately if you notice any suspicious activity</li>
                    </ul>
                </div>
                
                <p>If you have any questions or need assistance, please don\'t hesitate to contact our property management team.</p>
                
                <p>Thank you for choosing us as your property management provider!</p>
                
                <p>Best regards,<br>
                <strong>' . htmlspecialchars(SITE_NAME) . ' Team</strong></p>
            </div>
            
            <div class="footer">
                <p>This is an automated message. Please do not reply to this email.</p>
                <p>© ' . date('Y') . ' ' . htmlspecialchars(SITE_NAME) . '. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>';
    
    return $html;
}

/**
 * Send tenant welcome email
 */
function sendTenantWelcomeEmail($tenantId, $password = null)
{
    $html = generateTenantWelcomeEmailHtml($tenantId, $password);
    if (!$html) {
        return ['success' => false, 'error' => 'Failed to generate welcome email HTML'];
    }
    
    // Get tenant details
    $db = Database::getInstance();
    $tenant = $db->fetch("
        SELECT u.email, u.name
        FROM tenants t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ", [$tenantId]);
    
    if (!$tenant) {
        return ['success' => false, 'error' => 'Tenant not found'];
    }
    
    $recipientEmail = $tenant['email'];
    if (empty($recipientEmail)) {
        return ['success' => false, 'error' => 'No email address available'];
    }
    
    // Send email using the proper sendEmail function with SMTP support
    $subject = 'Welcome to ' . SITE_NAME . ' - Your Account is Ready!';
    $text = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html));
    
    if (sendEmail($recipientEmail, $subject, $html, $text)) {
        return ['success' => true, 'message' => 'Welcome email sent successfully'];
    } else {
        return ['success' => false, 'error' => 'Failed to send email'];
    }
}
?>
