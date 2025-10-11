<?php
/**
 * Water Billing Statement Generator
 * Creates a professional water billing statement matching the uploaded design
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

function generateWaterBillingStatement($invoiceId) {
    $db = Database::getInstance();
    
    // Get invoice details with all related information including water readings
    $stmt = $db->prepare("
        SELECT 
            i.*,
            l.*,
            u.unit_code,
            u.id as unit_id,
            prop.name as property_name,
            prop.address,
            t.id as tenant_id,
            us.name as tenant_name,
            wr.previous_reading,
            wr.current_reading,
            wr.consumption,
            wr.rate_per_unit,
            wr.reading_date
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties prop ON u.property_id = prop.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        LEFT JOIN water_readings wr ON u.id = wr.unit_id AND wr.reading_date = (
            SELECT MAX(reading_date) 
            FROM water_readings wr2 
            WHERE wr2.unit_id = u.id 
            AND wr2.reading_date <= i.issue_date
        )
        WHERE i.id = ? AND i.invoice_type = 'water'
    ");
    $stmt->execute([$invoiceId]);
    $invoice = $stmt->fetch();
    
    // Get payment summary for this invoice
    $paymentSummaryStmt = $db->prepare("
        SELECT 
            COALESCE(SUM(amount), 0) as total_paid,
            COUNT(id) as payment_count
        FROM payments 
        WHERE invoice_id = ?
    ");
    $paymentSummaryStmt->execute([$invoiceId]);
    $paymentSummary = $paymentSummaryStmt->fetch();
    
    // Add payment summary to invoice data
    if ($paymentSummary) {
        $invoice['total_paid'] = $paymentSummary['total_paid'];
        $invoice['payment_count'] = $paymentSummary['payment_count'];
    } else {
        $invoice['total_paid'] = 0;
        $invoice['payment_count'] = 0;
    }
    
    // Get payment history for this invoice
    $paymentStmt = $db->prepare("
        SELECT pay.*
        FROM payments pay
        WHERE pay.invoice_id = ?
        ORDER BY pay.paid_at DESC
    ");
    $paymentStmt->execute([$invoiceId]);
    $payments = $paymentStmt->fetchAll();
    
    if (!$invoice) {
        return "Invoice not found or not a water invoice.";
    }
    
    // Calculate dates based on water billing workflow
    $issueDate = new DateTime($invoice['issue_date']);
    $dueDate = new DateTime($invoice['due_date']);
    $today = new DateTime();
    
    // Water billing workflow: Reading on 6th, Due on 13th
    // Calculate billing period: 7th of previous month to 6th of current month
    $billingStart = clone $issueDate;
    $billingStart->modify('-1 month');
    $billingStart->setDate($billingStart->format('Y'), $billingStart->format('m'), 7);
    
    $billingEnd = clone $issueDate;
    $billingEnd->setDate($billingEnd->format('Y'), $billingEnd->format('m'), 6);
    
    // Get penalty from invoice items (if already applied)
    $penaltyStmt = $db->prepare("
        SELECT SUM(total) as penalty_amount 
        FROM invoice_items 
        WHERE invoice_id = ? AND kind = 'penalty'
    ");
    $penaltyStmt->execute([$invoiceId]);
    $penaltyData = $penaltyStmt->fetch();
    $penalty = (float)($penaltyData['penalty_amount'] ?? 0);
    
    // Calculate original water charge (without penalty)
    $originalWaterCharge = $invoice['total_due'] - $penalty;
    
    // Calculate total amount (base + penalty)
    $totalAmount = $invoice['total_due'];
    
    // Get water rate
    $waterRate = getEffectiveWaterRate();
    
    // Get preparer settings
    $preparerName = getSetting('preparer_name', 'Alice E. Frias');
    $preparerTitle = getSetting('preparer_title', 'Accounting Officer');
    
    // Generate HTML statement
    $html = '
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Water Billing Statement - ' . htmlspecialchars($invoice['invoice_no']) . '</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: "Arial", sans-serif;
                font-size: 12px;
                line-height: 1.4;
                color: #333;
                background: white;
            }
            
            .statement-container {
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
            
            .statement-info {
                text-align: right;
            }
            
            .statement-info h2 {
                color: #007bff;
                font-size: 20px;
                margin-bottom: 10px;
            }
            
            .statement-details {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 30px;
                margin-bottom: 30px;
            }
            
            .bill-to, .statement-meta {
                background: #f8f9fa;
                padding: 15px;
                border-radius: 5px;
            }
            
            .bill-to h3, .statement-meta h3 {
                color: #007bff;
                margin-bottom: 10px;
                font-size: 14px;
            }
            
            .bill-to p, .statement-meta p {
                margin: 3px 0;
                color: #333;
            }
            
            .consumption-section {
                margin-bottom: 20px;
            }
            
            .section-title {
                color: #007bff;
                font-size: 16px;
                font-weight: bold;
                margin-bottom: 15px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            
            .consumption-table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 20px;
                background: white;
            }
            
            .consumption-table th,
            .consumption-table td {
                padding: 12px 8px;
                text-align: left;
                border-bottom: 1px solid #ddd;
            }
            
            .consumption-table th {
                background: #007bff;
                color: white;
                font-weight: bold;
                text-transform: uppercase;
                font-size: 11px;
            }
            
            .consumption-table tr:nth-child(even) {
                background: #f8f9fa;
            }
            
            .consumption-table .text-right {
                text-align: right;
            }
            
            .consumption-table .text-center {
                text-align: center;
            }
            
            .billing-summary {
                margin-top: 20px;
                text-align: right;
            }
            
            .summary-table {
                width: 100%;
                max-width: 400px;
                margin-left: auto;
                border-collapse: collapse;
            }
            
            .summary-table td {
                padding: 8px 12px;
                border-bottom: 1px solid #ddd;
            }
            
            .summary-label {
                text-align: left;
                font-weight: bold;
                color: #333;
            }
            
            .summary-amount {
                text-align: right;
                font-weight: bold;
                color: #333;
            }
            
            .total-row {
                border-top: 2px solid #007bff;
                background: #f8f9fa;
                font-size: 14px;
                color: #007bff;
            }
            
            .penalty-row {
                background: #ffe6e6;
                color: #d32f2f;
                font-weight: bold;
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
            
            .signatures-section {
                margin-top: 40px;
                border-top: 1px solid #ddd;
                padding-top: 20px;
            }
            
            .signatures-title {
                color: #007bff;
                font-size: 16px;
                font-weight: bold;
                margin-bottom: 20px;
                text-align: center;
                text-transform: uppercase;
            }
            
            .signature-row {
                display: flex;
                justify-content: space-between;
                margin-bottom: 30px;
            }
            
            .signature-box {
                width: 200px;
                text-align: center;
            }
            
            .signature-line {
                border-bottom: 1px solid #333;
                margin-bottom: 5px;
                height: 30px;
            }
            
            .signature-label {
                font-size: 11px;
                font-weight: bold;
                color: #333;
                margin-bottom: 5px;
            }
            
            .signature-name {
                font-size: 10px;
                color: #666;
                margin-bottom: 2px;
            }
            
            .signature-title {
                font-size: 9px;
                color: #999;
                font-style: italic;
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
            
            .print-button {
                position: fixed;
                top: 20px;
                right: 20px;
                background: #007bff;
                color: white;
                border: none;
                padding: 12px 24px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 14px;
                font-weight: bold;
                z-index: 1000;
                box-shadow: 0 2px 10px rgba(0, 123, 255, 0.3);
                transition: all 0.3s ease;
            }
            
            .print-button:hover {
                background: #0056b3;
                transform: translateY(-2px);
                box-shadow: 0 4px 15px rgba(0, 123, 255, 0.4);
            }
            
            @media print {
                .print-button {
                    display: none;
                }
                
                body {
                    font-size: 11px;
                }
                
                .statement-container {
                    padding: 0;
                    max-width: none;
                }
                
                .header {
                    margin-bottom: 20px;
                }
                
                .statement-details {
                    gap: 20px;
                    margin-bottom: 20px;
                }
                
                .payment-info {
                    margin-top: 20px;
                }
                
                .signatures-section {
                    margin-top: 30px;
                }
            }
        </style>
    </head>
    <body>
        <button class="print-button" onclick="window.print()">🖨️ Print Statement</button>
        
        <div class="statement-container">
            <div class="header">
                <div class="company-info">
                    <h1>' . htmlspecialchars($invoice['property_name']) . '</h1>
                    <p>' . htmlspecialchars($invoice['address']) . '</p>
                    <p>Water Billing Department</p>
                </div>
                <div class="statement-info">
                    <h2>WATER BILLING STATEMENT</h2>
                    <p><strong>Statement No:</strong> ' . htmlspecialchars($invoice['invoice_no']) . '</p>
                    <p><strong>Reading Date:</strong> ' . $issueDate->format('M d, Y') . '</p>
                    <p><strong>Due Date:</strong> ' . $dueDate->format('M d, Y') . '</p>
                    <p><strong>Billing Period:</strong> ' . $billingStart->format('M j') . ' - ' . $billingEnd->format('M j, Y') . '</p>
                </div>
            </div>
            
            <div class="statement-details">
                <div class="bill-to">
                    <h3>Bill To</h3>
                    <p><strong>Account Name:</strong> ' . htmlspecialchars($invoice['tenant_name']) . '</p>
                    <p><strong>Unit Code:</strong> ' . htmlspecialchars($invoice['unit_code']) . '</p>
                    <p><strong>Property:</strong> ' . htmlspecialchars($invoice['property_name']) . '</p>
                    <p><strong>Billing Period:</strong> ' . $billingStart->format('M j') . ' - ' . $billingEnd->format('M j, Y') . '</p>
                </div>
                <div class="statement-meta">
                    <h3>Statement Information</h3>
                    <p><strong>Statement Type:</strong> Water Consumption</p>
                    <p><strong>Account Status:</strong> Active</p>
                    <p><strong>Water Rate:</strong> ₱' . number_format($invoice['rate_per_unit'] ?? $waterRate, 2) . ' per cu.m</p>
                    <p><strong>Reading Date:</strong> ' . ($invoice['reading_date'] ? date('M d, Y', strtotime($invoice['reading_date'])) : $issueDate->format('M d, Y')) . '</p>
                    <p><strong>Billing Cycle:</strong> 6th Reading, 13th Due</p>
                    <p><strong>Late Fee:</strong> 5% per month after due date</p>
                </div>
            </div>
            
            <div class="consumption-section">
                <div class="section-title">Water Consumption Details</div>
                <table class="consumption-table">
                    <thead>
                        <tr>
                            <th>Previous Reading (cu.m)</th>
                            <th>Present Reading (cu.m)</th>
                            <th>Consumption (cu.m)</th>
                            <th class="text-right">Rate per cu.m</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="text-center">' . number_format($invoice['previous_reading'] ?? 0, 2) . '</td>
                            <td class="text-center">' . number_format($invoice['current_reading'] ?? 0, 2) . '</td>
                            <td class="text-center">' . number_format($invoice['consumption'] ?? 0, 2) . '</td>
                            <td class="text-right">₱' . number_format($invoice['rate_per_unit'] ?? $waterRate, 2) . '</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <div class="billing-summary">
                <table class="summary-table">
                    <tr>
                        <td class="summary-label">Water Consumption Charge:</td>
                        <td class="summary-amount">₱' . number_format($originalWaterCharge, 2) . '</td>
                    </tr>';
    
    if ($penalty > 0) {
        $html .= '
                    <tr class="penalty-row">
                        <td class="summary-label">Late Payment Penalty (5%):</td>
                        <td class="summary-amount">₱' . number_format($penalty, 2) . '</td>
                    </tr>';
    }
    
    $html .= '
                    <tr class="total-row">
                        <td class="summary-label">TOTAL AMOUNT DUE:</td>
                        <td class="summary-amount">₱' . number_format($totalAmount, 2) . '</td>
                    </tr>
                </table>
            </div>
            
            <div class="payment-info">
                <h3>Payment Information</h3>
                
                <!-- Payment Status -->
                <div class="payment-status" style="margin-bottom: 20px; padding: 15px; border-radius: 8px; ' . ($invoice['status'] === 'paid' ? 'background-color: #d4edda; border: 1px solid #c3e6cb;' : 'background-color: #fff3cd; border: 1px solid #ffeaa7;') . '">
                    <h4 style="margin: 0 0 10px 0; color: ' . ($invoice['status'] === 'paid' ? '#155724' : '#856404') . ';">
                        ' . ($invoice['status'] === 'paid' ? '✅ PAID' : ($invoice['status'] === 'partial' ? '⚠️ PARTIALLY PAID' : '❌ UNPAID')) . '
                    </h4>
                    <p style="margin: 0; font-size: 14px;">
                        <strong>Total Due:</strong> ₱' . number_format($totalAmount, 2) . '<br>
                        <strong>Amount Paid:</strong> ₱' . number_format($invoice['total_paid'] ?? 0, 2) . '<br>
                        <strong>Balance Due:</strong> ₱' . number_format($totalAmount - ($invoice['total_paid'] ?? 0), 2) . '
                    </p>
                </div>
                
                <!-- Payment History -->
                ' . (!empty($payments) ? '
                <div class="payment-history" style="margin-bottom: 20px;">
                    <h4 style="margin-bottom: 10px; color: #333;">Payment History</h4>
                    <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                        <thead>
                            <tr style="background-color: #f8f9fa;">
                                <th style="border: 1px solid #dee2e6; padding: 8px; text-align: left;">Date</th>
                                <th style="border: 1px solid #dee2e6; padding: 8px; text-align: left;">Reference</th>
                                <th style="border: 1px solid #dee2e6; padding: 8px; text-align: left;">Method</th>
                                <th style="border: 1px solid #dee2e6; padding: 8px; text-align: right;">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            ' . implode('', array_map(function($payment) {
                                return '
                                <tr>
                                    <td style="border: 1px solid #dee2e6; padding: 8px;">' . date('M d, Y', strtotime($payment['paid_at'])) . '</td>
                                    <td style="border: 1px solid #dee2e6; padding: 8px;">' . htmlspecialchars($payment['reference_no'] ?? 'N/A') . '</td>
                                    <td style="border: 1px solid #dee2e6; padding: 8px;">' . ucfirst($payment['method']) . '</td>
                                    <td style="border: 1px solid #dee2e6; padding: 8px; text-align: right;">₱' . number_format($payment['amount'], 2) . '</td>
                                </tr>';
                            }, $payments)) . '
                        </tbody>
                    </table>
                </div>
                ' : '') . '
                
                <div class="payment-details">
                    <div>
                        <p><strong>Payment Methods Accepted:</strong></p>
                        <p>• Cash Payment</p>
                        <p>• Check Payment</p>
                        <p>• Bank Transfer</p>
                        <p>• Online Payment</p>
                    </div>
                    <div>
                        <p><strong>Important Notes:</strong></p>
                        <p>• Water meters are read on the 6th of each month</p>
                        <p>• Payment is due on the 13th (7 days after reading)</p>
                        <p>• Late payments incur 5% penalty per month</p>
                        <p>• Keep this statement for your records</p>
                        <p>• Contact office for payment inquiries</p>
                    </div>
                </div>
            </div>
            
            <div class="signatures-section">
                <div class="signatures-title">Acknowledgment</div>
                <div class="signature-row">
                    <div class="signature-box">
                        <div class="signature-line"></div>
                        <div class="signature-label">Prepared By:</div>
                        <div class="signature-name">' . htmlspecialchars($preparerName) . '</div>
                        <div class="signature-title">' . htmlspecialchars($preparerTitle) . '</div>
                    </div>
                    <div class="signature-box">
                        <div class="signature-line"></div>
                        <div class="signature-label">Received By:</div>
                        <div class="signature-name"></div>
                        <div class="signature-title">Signature over Printed Name</div>
                    </div>
                </div>
                <div class="signature-row">
                    <div class="signature-box">
                        <div class="signature-line"></div>
                        <div class="signature-label">Date Received:</div>
                    </div>
                    <div class="signature-box">
                        <div class="signature-line"></div>
                        <div class="signature-label">Payment Reference:</div>
                    </div>
                </div>
            </div>
            
            <div class="footer">
                ' . ($invoice['status'] === 'paid' ? '
                <p style="color: #155724; font-weight: bold;">✅ PAYMENT RECEIVED - Thank you for your payment!</p>
                <p>This water bill has been fully paid. Keep this statement for your records.</p>
                ' : ($invoice['status'] === 'partial' ? '
                <p style="color: #856404; font-weight: bold;">⚠️ PARTIAL PAYMENT RECEIVED</p>
                <p>Thank you for your partial payment. Please settle the remaining balance to avoid additional charges.</p>
                ' : '
                <p style="color: #721c24; font-weight: bold;">❌ PAYMENT PENDING</p>
                <p><strong>IMPORTANT:</strong> Water meters are read on the 6th of each month. Payment is due on the 13th to avoid penalty charges.</p>
                ')) . '
                <p>For inquiries, please contact our office during business hours.</p>
                <p>This is a computer-generated statement. No signature required.</p>
                <p>© ' . date('Y') . ' ' . htmlspecialchars($invoice['property_name']) . '. All rights reserved.</p>
            </div>
        </div>
        
        <script>
            // Auto-focus for printing
            window.onload = function() {
                // Optional: Auto-print when page loads
                // window.print();
            }
        </script>
    </body>
    </html>';
    
    return $html;
}

// Test function
if (isset($_GET['test'])) {
    echo generateWaterBillingStatement(1); // Replace with actual invoice ID
}
?>
