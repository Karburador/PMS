<?php
/**
 * Receipt Generation Functions
 * Generate Acknowledgement Receipts (AR) in PDF and HTML formats
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/billing_functions.php';


/**
 * Generate HTML Receipt
 */
function generateHtmlReceipt($receiptId)
{
    $db = Database::getInstance();
    
    try {
        // Get receipt details with property information
        $receipt = $db->fetch("
            SELECT r.*, p.paid_at as payment_date, p.method, p.reference_no, p.notes,
                   l.tenant_id, t.user_id, usr.email as tenant_email, usr.phone as tenant_phone,
                   u.unit_code, prop.name as property_name, prop.property_type
            FROM receipts r
            JOIN payments p ON r.payment_id = p.id
            JOIN leases l ON r.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties prop ON u.property_id = prop.id
            WHERE r.id = ?
        ", [$receiptId]);
        
        if (!$receipt) {
            return ['success' => false, 'error' => 'Receipt not found'];
        }
        
        $html = generateReceiptHtml($receipt);
        
        return [
            'success' => true,
            'html' => $html
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Generate Receipt HTML Content
 */
function generateReceiptHtml($receipt)
{
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'PMS(lease)';
    $siteAddress = defined('SITE_ADDRESS') ? SITE_ADDRESS : 'Property Management System';
    $sitePhone = defined('SITE_PHONE') ? SITE_PHONE : '+63 123 456 7890';
    $siteEmail = defined('SITE_EMAIL') ? SITE_EMAIL : 'info@pmslease.com';
    
    $paymentMethodLabels = [
        'cash' => 'Cash',
        'online' => 'Online',
        'bank' => 'Bank Transfer'
    ];
    
    $paymentMethod = $paymentMethodLabels[$receipt['method']] ?? ucfirst($receipt['method']);
    
    $html = '
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Acknowledgement Receipt - ' . htmlspecialchars($receipt['receipt_number']) . '</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: \'Arial\', sans-serif;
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
                    <h1>PMS(lease)</h1>
                    <p>Property Management System</p>
                    <p>' . htmlspecialchars($siteAddress) . '</p>
                    <p>Email: ' . htmlspecialchars($siteEmail) . '</p>
                    <p>Phone: ' . htmlspecialchars($sitePhone) . '</p>
                </div>
                
                <div class="receipt-info">
                    <h2>ACKNOWLEDGEMENT RECEIPT</h2>
                    <p><strong>Receipt #:</strong> ' . htmlspecialchars($receipt['receipt_number']) . '</p>
                    <p><strong>Payment Date:</strong> ' . date('M d, Y', strtotime($receipt['payment_date'])) . '</p>
                    <p><strong>Payment Time:</strong> ' . date('H:i A', strtotime($receipt['payment_date'])) . '</p>
                    <p><strong>Status:</strong> 
                        <span class="status-badge status-paid">PAID</span>
                    </p>
                </div>
            </div>
            
            <!-- Receipt Details -->
            <div class="receipt-details">
                <div class="bill-to">
                    <h3>Bill To:</h3>
                    <p><strong>' . htmlspecialchars($receipt['tenant_name']) . '</strong></p>
                    <p>' . htmlspecialchars($receipt['tenant_email'] ?? '') . '</p>
                    <p>' . htmlspecialchars($receipt['tenant_phone'] ?? '') . '</p>
                </div>
                
                <div class="receipt-meta">
                    <h3>Property Details:</h3>
                    <p><strong>Property:</strong> ' . htmlspecialchars($receipt['property_name'] ?? 'Property') . '</p>
                    <p><strong>Unit:</strong> ' . htmlspecialchars($receipt['unit_code']) . '</p>
                    <p><strong>Type:</strong> ' . ucfirst($receipt['property_type'] ?? 'Residential') . '</p>
                    <p><strong>Payment Method:</strong> ' . htmlspecialchars($paymentMethod) . '</p>';
                    
    if ($receipt['reference_number']) {
        $html .= '<p><strong>Reference:</strong> ' . htmlspecialchars($receipt['reference_number']) . '</p>';
    }
    
    $html .= '
                </div>
            </div>
            
            <!-- Payment Items -->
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
                <tbody>';
                
    // Add payment items
    if ($receipt['rent_amount'] > 0) {
        $html .= '
                    <tr>
                        <td>Monthly Rent Payment</td>
                        <td class="text-center">Rent</td>
                        <td class="text-center">1</td>
                        <td class="text-right">₱' . number_format($receipt['rent_amount'], 2) . '</td>
                        <td class="text-right">₱' . number_format($receipt['rent_amount'], 2) . '</td>
                    </tr>';
    }
    
    if ($receipt['water_amount'] > 0) {
        $html .= '
                    <tr>
                        <td>Water Bill Payment</td>
                        <td class="text-center">Water</td>
                        <td class="text-center">1</td>
                        <td class="text-right">₱' . number_format($receipt['water_amount'], 2) . '</td>
                        <td class="text-right">₱' . number_format($receipt['water_amount'], 2) . '</td>
                    </tr>';
    }
    
    if ($receipt['penalty_amount'] > 0) {
        $html .= '
                    <tr>
                        <td>Overdue Penalty</td>
                        <td class="text-center">Penalty</td>
                        <td class="text-center">1</td>
                        <td class="text-right">₱' . number_format($receipt['penalty_amount'], 2) . '</td>
                        <td class="text-right">₱' . number_format($receipt['penalty_amount'], 2) . '</td>
                    </tr>';
    }
    
    if ($receipt['advance_amount'] > 0) {
        $html .= '
                    <tr>
                        <td>Advance Rent Payment</td>
                        <td class="text-center">Advance</td>
                        <td class="text-center">1</td>
                        <td class="text-right">₱' . number_format($receipt['advance_amount'], 2) . '</td>
                        <td class="text-right">₱' . number_format($receipt['advance_amount'], 2) . '</td>
                    </tr>';
    }
    
    if ($receipt['deposit_amount'] > 0) {
        $html .= '
                    <tr>
                        <td>Security Deposit</td>
                        <td class="text-center">Deposit</td>
                        <td class="text-center">1</td>
                        <td class="text-right">₱' . number_format($receipt['deposit_amount'], 2) . '</td>
                        <td class="text-right">₱' . number_format($receipt['deposit_amount'], 2) . '</td>
                    </tr>';
    }
    
    $html .= '
                </tbody>
            </table>
            
            <!-- Totals -->
            <div class="totals">
                <table>
                    <tr>
                        <td><strong>Subtotal:</strong></td>
                        <td class="text-right">₱' . number_format($receipt['total_amount'], 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Amount Paid:</strong></td>
                        <td class="text-right">₱' . number_format($receipt['total_amount'], 2) . '</td>
                    </tr>
                    <tr class="total-row">
                        <td><strong>Total Amount:</strong></td>
                        <td class="text-right">₱' . number_format($receipt['total_amount'], 2) . '</td>
                    </tr>
                </table>
            </div>';
            
    // Add notes if available
    if ($receipt['notes']) {
        $html .= '
            <div style="margin-top: 30px;">
                <h3>Notes:</h3>
                <p>' . nl2br(htmlspecialchars($receipt['notes'])) . '</p>
            </div>';
    }
    
    $html .= '
            <!-- Footer -->
            <div class="footer">
                <p>Thank you for your payment!</p>
                <p>This receipt was generated on ' . date('M d, Y \a\t H:i') . ' by PMS(lease) Property Management System</p>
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
    </html>';
    
    return $html;
}

/**
 * Send receipt via email
 */
function sendReceiptEmail($receiptId, $email = null)
{
    $db = Database::getInstance();
    
    try {
        // Get receipt details with property information
        $receipt = $db->fetch("
            SELECT r.*, p.paid_at as payment_date, p.method, p.reference_no, p.notes,
                   l.tenant_id, t.user_id, usr.email as tenant_email, usr.phone as tenant_phone,
                   u.unit_code, prop.name as property_name, prop.property_type
            FROM receipts r
            JOIN payments p ON r.payment_id = p.id
            JOIN leases l ON r.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties prop ON u.property_id = prop.id
            WHERE r.id = ?
        ", [$receiptId]);
        
        if (!$receipt) {
            return ['success' => false, 'error' => 'Receipt not found'];
        }
        
        $recipientEmail = $email ?: $receipt['tenant_email'];
        if (empty($recipientEmail)) {
            return ['success' => false, 'error' => 'No email address available'];
        }
        
        // Create email-friendly HTML receipt
        $paymentMethodLabels = [
            'cash' => 'Cash',
            'online' => 'Online',
            'bank' => 'Bank Transfer'
        ];
        $paymentMethod = $paymentMethodLabels[$receipt['method']] ?? ucfirst($receipt['method']);
        
        $htmlReceipt = '
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Payment Receipt - ' . htmlspecialchars($receipt['receipt_number']) . '</title>
                <style>
                    @media only screen and (max-width: 600px) {
                        .container { width: 100% !important; }
                        .mobile-padding { padding: 20px !important; }
                        .mobile-text { font-size: 14px !important; }
                    }
                </style>
            </head>
            <body style="margin:0;padding:0;background-color:#f1f5f9;font-family:\'Inter\',\'Segoe UI\',Tahoma,Geneva,Verdana,sans-serif;line-height:1.6;">
                <div style="max-width:650px;margin:0 auto;background-color:#ffffff;box-shadow:0 10px 25px rgba(0,0,0,0.1);border-radius:12px;overflow:hidden;">
                    <!-- Header -->
                    <div style="background:linear-gradient(135deg,#1e40af 0%,#3b82f6 50%,#06b6d4 100%);color:white;padding:50px 40px;text-align:center;position:relative;">
                        <div style="position:absolute;top:0;left:0;right:0;bottom:0;background:url(\'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="25" cy="25" r="1" fill="white" opacity="0.1"/><circle cx="75" cy="75" r="1" fill="white" opacity="0.1"/><circle cx="50" cy="10" r="0.5" fill="white" opacity="0.1"/><circle cx="10" cy="60" r="0.5" fill="white" opacity="0.1"/><circle cx="90" cy="40" r="0.5" fill="white" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>\') repeat;opacity:0.3;"></div>
                        <div style="position:relative;z-index:1;">
                            <div style="background:rgba(255,255,255,0.15);width:100px;height:100px;border-radius:50%;margin:0 auto 25px;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(10px);border:2px solid rgba(255,255,255,0.2);">
                                <span style="font-size:40px;">✅</span>
                            </div>
                            <h1 style="margin:0;font-size:32px;font-weight:700;letter-spacing:-0.5px;">Payment Confirmed</h1>
                            <p style="margin:15px 0 0 0;font-size:18px;opacity:0.95;font-weight:400;">PMS(lease) Property Management System</p>
                            <div style="margin-top:20px;padding:12px 24px;background:rgba(255,255,255,0.15);border-radius:25px;display:inline-block;backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,0.2);">
                                <span style="font-size:16px;font-weight:600;">Receipt #' . htmlspecialchars($receipt['receipt_number']) . '</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Main Content -->
                    <div class="mobile-padding" style="padding:50px 40px;">
                        <div style="text-align:center;margin-bottom:40px;">
                            <h2 style="color:#1e293b;font-size:28px;margin:0 0 15px 0;font-weight:700;letter-spacing:-0.5px;">Thank you for your payment!</h2>
                            <p style="color:#64748b;font-size:18px;line-height:1.6;margin:0;max-width:500px;margin:0 auto;">
                                We have successfully received your payment. Please find the detailed receipt information below.
                            </p>
                        </div>
                        
                        <!-- Receipt Info Card -->
                        <div style="background:linear-gradient(135deg,#f8fafc 0%,#f1f5f9 100%);border:1px solid #e2e8f0;border-radius:16px;padding:35px;margin:30px 0;position:relative;box-shadow:0 4px 6px rgba(0,0,0,0.05);">
                            <div style="position:absolute;top:-15px;left:30px;background:linear-gradient(135deg,#10b981 0%,#059669 100%);color:white;padding:8px 20px;border-radius:25px;font-size:14px;font-weight:600;box-shadow:0 4px 12px rgba(16,185,129,0.3);">
                                📄 Receipt Details
                            </div>
                            <div style="margin-top:15px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin:20px 0;padding:15px 0;border-bottom:1px solid #e2e8f0;">
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Receipt Number</span>
                                    <span style="color:#1e293b;font-size:16px;font-weight:700;font-family:\'Monaco\',\'Consolas\',monospace;">' . htmlspecialchars($receipt['receipt_number']) . '</span>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;margin:20px 0;padding:15px 0;border-bottom:1px solid #e2e8f0;">
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Payment Date</span>
                                    <span style="color:#1e293b;font-size:16px;font-weight:700;">' . date('M d, Y', strtotime($receipt['payment_date'])) . '</span>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;margin:20px 0;padding:15px 0;">
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Payment Method</span>
                                    <span style="background:linear-gradient(135deg,#3b82f6 0%,#1d4ed8 100%);color:white;padding:6px 16px;border-radius:20px;font-size:14px;font-weight:600;">' . htmlspecialchars($paymentMethod) . '</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Tenant Info -->
                        <div style="background:linear-gradient(135deg,#dbeafe 0%,#bfdbfe 100%);border:1px solid #93c5fd;border-radius:12px;padding:25px;margin:30px 0;box-shadow:0 2px 4px rgba(59,130,246,0.1);">
                            <h3 style="color:#1e40af;margin:0 0 20px 0;font-size:20px;font-weight:700;display:flex;align-items:center;">
                                <span style="background:#3b82f6;color:white;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:16px;">👤</span>
                                Tenant Information
                            </h3>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                                <div>
                                    <div style="color:#64748b;font-size:14px;margin-bottom:8px;font-weight:500;text-transform:uppercase;letter-spacing:0.5px;">Name</div>
                                    <div style="color:#1e293b;font-size:18px;font-weight:700;">' . htmlspecialchars($receipt['tenant_name']) . '</div>
                                </div>
                                <div>
                                    <div style="color:#64748b;font-size:14px;margin-bottom:8px;font-weight:500;text-transform:uppercase;letter-spacing:0.5px;">Unit</div>
                                    <div style="color:#1e293b;font-size:18px;font-weight:700;font-family:\'Monaco\',\'Consolas\',monospace;">' . htmlspecialchars($receipt['unit_code']) . '</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Payment Breakdown -->
                        <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:30px;margin:30px 0;box-shadow:0 4px 6px rgba(0,0,0,0.05);">
                            <h3 style="color:#1e293b;margin:0 0 25px 0;font-size:20px;font-weight:700;display:flex;align-items:center;">
                                <span style="background:linear-gradient(135deg,#10b981 0%,#059669 100%);color:white;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:16px;">💳</span>
                                Payment Breakdown
                            </h3>';
        
        // Add payment items
        if ($receipt['rent_amount'] > 0) {
            $htmlReceipt .= '
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 0;border-bottom:1px solid #f1f5f9;">
                                <div style="display:flex;align-items:center;">
                                    <span style="background:#fef3c7;color:#d97706;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:14px;">🏠</span>
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Monthly Rent</span>
                                </div>
                                <span style="color:#1e293b;font-size:16px;font-weight:700;font-family:\'Monaco\',\'Consolas\',monospace;">₱' . number_format($receipt['rent_amount'], 2) . '</span>
                            </div>';
        }
        
        if ($receipt['water_amount'] > 0) {
            $htmlReceipt .= '
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 0;border-bottom:1px solid #f1f5f9;">
                                <div style="display:flex;align-items:center;">
                                    <span style="background:#dbeafe;color:#2563eb;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:14px;">💧</span>
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Water Bill</span>
                                </div>
                                <span style="color:#1e293b;font-size:16px;font-weight:700;font-family:\'Monaco\',\'Consolas\',monospace;">₱' . number_format($receipt['water_amount'], 2) . '</span>
                            </div>';
        }
        
        if ($receipt['penalty_amount'] > 0) {
            $htmlReceipt .= '
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 0;border-bottom:1px solid #f1f5f9;">
                                <div style="display:flex;align-items:center;">
                                    <span style="background:#fee2e2;color:#dc2626;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:14px;">⚠️</span>
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Overdue Penalty</span>
                                </div>
                                <span style="color:#dc2626;font-size:16px;font-weight:700;font-family:\'Monaco\',\'Consolas\',monospace;">₱' . number_format($receipt['penalty_amount'], 2) . '</span>
                            </div>';
        }
        
        if ($receipt['advance_amount'] > 0) {
            $htmlReceipt .= '
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 0;border-bottom:1px solid #f1f5f9;">
                                <div style="display:flex;align-items:center;">
                                    <span style="background:#d1fae5;color:#059669;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:14px;">📅</span>
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Advance Rent</span>
                                </div>
                                <span style="color:#1e293b;font-size:16px;font-weight:700;font-family:\'Monaco\',\'Consolas\',monospace;">₱' . number_format($receipt['advance_amount'], 2) . '</span>
                            </div>';
        }
        
        if ($receipt['deposit_amount'] > 0) {
            $htmlReceipt .= '
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 0;border-bottom:1px solid #f1f5f9;">
                                <div style="display:flex;align-items:center;">
                                    <span style="background:#e0e7ff;color:#7c3aed;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:14px;">🔒</span>
                                    <span style="color:#64748b;font-size:15px;font-weight:500;">Security Deposit</span>
                                </div>
                                <span style="color:#1e293b;font-size:16px;font-weight:700;font-family:\'Monaco\',\'Consolas\',monospace;">₱' . number_format($receipt['deposit_amount'], 2) . '</span>
                            </div>';
        }
        
        $htmlReceipt .= '
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:25px 20px;margin-top:20px;background:linear-gradient(135deg,#f0fdf4 0%,#dcfce7 100%);border:2px solid #bbf7d0;border-radius:12px;box-shadow:0 4px 12px rgba(16,185,129,0.15);">
                                <span style="color:#1e293b;font-size:20px;font-weight:700;display:flex;align-items:center;">
                                    <span style="background:linear-gradient(135deg,#10b981 0%,#059669 100%);color:white;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:12px;font-size:16px;">💰</span>
                                    Total Amount Paid
                                </span>
                                <span style="color:#059669;font-size:24px;font-weight:800;font-family:\'Monaco\',\'Consolas\',monospace;">₱' . number_format($receipt['total_amount'], 2) . '</span>
                            </div>
                        </div>';
        
        if ($receipt['reference_number']) {
            $htmlReceipt .= '
                        <div style="background:linear-gradient(135deg,#fef3c7 0%,#fde68a 100%);border:1px solid #f59e0b;border-radius:12px;padding:25px;margin:30px 0;box-shadow:0 2px 4px rgba(245,158,11,0.1);">
                            <h4 style="color:#92400e;margin:0 0 15px 0;font-size:18px;font-weight:700;display:flex;align-items:center;">
                                <span style="background:#f59e0b;color:white;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:10px;font-size:14px;">📋</span>
                                Reference Information
                            </h4>
                            <p style="color:#92400e;font-size:15px;margin:0;font-weight:500;"><strong>Reference Number:</strong> <span style="font-family:\'Monaco\',\'Consolas\',monospace;background:#fef3c7;padding:4px 8px;border-radius:4px;">' . htmlspecialchars($receipt['reference_number']) . '</span></p>
                        </div>';
        }
        
        if ($receipt['notes']) {
            $htmlReceipt .= '
                        <div style="background:linear-gradient(135deg,#fef3c7 0%,#fde68a 100%);border:1px solid #f59e0b;border-radius:12px;padding:25px;margin:30px 0;box-shadow:0 2px 4px rgba(245,158,11,0.1);">
                            <h4 style="color:#92400e;margin:0 0 15px 0;font-size:18px;font-weight:700;display:flex;align-items:center;">
                                <span style="background:#f59e0b;color:white;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-right:10px;font-size:14px;">📝</span>
                                Additional Notes
                            </h4>
                            <p style="color:#92400e;font-size:15px;margin:0;line-height:1.6;">' . htmlspecialchars($receipt['notes']) . '</p>
                        </div>';
        }
        
        $htmlReceipt .= '
                        <div style="text-align:center;margin:40px 0;">
                            <div style="background:linear-gradient(135deg,#d1fae5 0%,#a7f3d0 100%);border:2px solid #10b981;border-radius:16px;padding:30px;box-shadow:0 8px 25px rgba(16,185,129,0.2);">
                                <div style="background:#10b981;color:white;width:60px;height:60px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:24px;">✅</div>
                                <span style="color:#065f46;font-size:22px;font-weight:700;display:block;margin-bottom:10px;">Payment Confirmed</span>
                                <p style="color:#065f46;font-size:16px;margin:0;line-height:1.5;">Your payment has been successfully processed and recorded in our system.</p>
                            </div>
                        </div>
                        
                        <div style="border-top:2px solid #e2e8f0;padding-top:30px;margin-top:40px;">
                            <p style="color:#64748b;font-size:16px;margin:0 0 15px 0;line-height:1.6;">
                                Best regards,<br>
                                <strong style="color:#1e293b;font-size:18px;">' . htmlspecialchars(MAIL_FROM_NAME) . '</strong><br>
                                <span style="color:#3b82f6;font-weight:600;">Finance Team - PMS(lease)</span>
                            </p>
                        </div>
                    </div>
                    
                    <!-- Footer -->
                    <div style="background:linear-gradient(135deg,#f8fafc 0%,#f1f5f9 100%);padding:35px 40px;text-align:center;border-top:1px solid #e2e8f0;">
                        <div style="margin-bottom:20px;">
                            <div style="background:#3b82f6;color:white;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 15px;font-size:18px;font-weight:700;">P</div>
                            <p style="color:#64748b;font-size:16px;margin:0 0 8px 0;font-weight:600;">
                                © ' . date('Y') . ' PMS(lease). All rights reserved.
                            </p>
                        </div>
                        <p style="color:#94a3b8;font-size:13px;margin:0;line-height:1.4;">
                            This receipt was generated on ' . date('M d, Y \a\t g:i A') . ' by PMS(lease) Property Management System.<br>
                            For any questions or concerns, please contact our support team.
                        </p>
                    </div>
                </div>
            </body>
            </html>';
        
        // Create text version
        $textReceipt = "💰 PAYMENT RECEIPT - " . $receipt['receipt_number'] . "\n" .
                       "=====================================\n\n" .
                       "Thank you for your payment! We have successfully received your payment.\n\n" .
                       "📄 RECEIPT DETAILS:\n" .
                       "Receipt Number: " . $receipt['receipt_number'] . "\n" .
                       "Payment Date: " . date('M d, Y', strtotime($receipt['payment_date'])) . "\n" .
                       "Payment Method: " . $paymentMethod . "\n\n" .
                       "👤 TENANT INFORMATION:\n" .
                       "Name: " . $receipt['tenant_name'] . "\n" .
                       "Unit: " . $receipt['unit_code'] . "\n\n" .
                       "💳 PAYMENT BREAKDOWN:\n";
        
        if ($receipt['rent_amount'] > 0) {
            $textReceipt .= "Monthly Rent: ₱" . number_format($receipt['rent_amount'], 2) . "\n";
        }
        if ($receipt['water_amount'] > 0) {
            $textReceipt .= "Water Bill: ₱" . number_format($receipt['water_amount'], 2) . "\n";
        }
        if ($receipt['penalty_amount'] > 0) {
            $textReceipt .= "Overdue Penalty: ₱" . number_format($receipt['penalty_amount'], 2) . "\n";
        }
        if ($receipt['advance_amount'] > 0) {
            $textReceipt .= "Advance Rent: ₱" . number_format($receipt['advance_amount'], 2) . "\n";
        }
        if ($receipt['deposit_amount'] > 0) {
            $textReceipt .= "Security Deposit: ₱" . number_format($receipt['deposit_amount'], 2) . "\n";
        }
        
        $textReceipt .= "Total Amount Paid: ₱" . number_format($receipt['total_amount'], 2) . "\n\n";
        
        if ($receipt['reference_number']) {
            $textReceipt .= "📋 REFERENCE INFORMATION:\n";
            $textReceipt .= "Reference Number: " . $receipt['reference_number'] . "\n\n";
        }
        
        if ($receipt['notes']) {
            $textReceipt .= "📝 NOTES:\n";
            $textReceipt .= $receipt['notes'] . "\n\n";
        }
        
        $textReceipt .= "✅ PAYMENT CONFIRMED\n";
        $textReceipt .= "Your payment has been successfully processed and recorded.\n\n";
        $textReceipt .= "Best regards,\n" . MAIL_FROM_NAME . "\nFinance Team - PMS(lease)\n\n";
        $textReceipt .= "© " . date('Y') . " PMS(lease). All rights reserved.\n";
        $textReceipt .= "This receipt was generated on " . date('M d, Y \a\t g:i A') . " by PMS(lease) Property Management System.";
        
        // Email sending disabled - only tenant creation emails are allowed
        return ['success' => false, 'error' => 'Email sending is disabled except for tenant creation'];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}
?>


