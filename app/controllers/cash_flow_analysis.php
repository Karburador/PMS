<?php
/**
 * Cash Flow Analysis Report
 * Incoming vs outgoing cash flow tracking
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Cash Flow Analysis';

// Get date range parameters
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');
$period = $_GET['period'] ?? 'monthly';

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    exportCashFlowCSV($startDate, $endDate);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Cash Inflows
    $inflowsQuery = "
        SELECT 
            COALESCE(SUM(p.amount), 0) as total_inflows,
            COUNT(DISTINCT p.id) as payment_count,
            DATE(p.paid_at) as payment_date
        FROM payments p
        WHERE p.paid_at BETWEEN ? AND ?
        GROUP BY DATE(p.paid_at)
        ORDER BY payment_date
    ";
    $stmt = $db->prepare($inflowsQuery);
    $stmt->execute([$startDate, $endDate]);
    $dailyInflows = $stmt->fetchAll();
    
    $totalInflows = array_sum(array_column($dailyInflows, 'total_inflows'));
    
    // Cash Outflows (placeholder - would need expense tracking)
    $outflowsQuery = "
        SELECT 
            0 as total_outflows,
            'maintenance' as category
        UNION ALL
        SELECT 
            0 as total_outflows,
            'utilities' as category
        UNION ALL
        SELECT 
            0 as total_outflows,
            'administrative' as category
    ";
    $stmt = $db->prepare($outflowsQuery);
    $stmt->execute();
    $outflows = $stmt->fetchAll();
    
    $totalOutflows = array_sum(array_column($outflows, 'total_outflows'));
    
    // Net Cash Flow
    $netCashFlow = $totalInflows - $totalOutflows;
    
    // Payment method breakdown
    $paymentMethodsQuery = "
        SELECT 
            p.method as payment_method,
            COALESCE(SUM(p.amount), 0) as amount,
            COUNT(DISTINCT p.id) as count
        FROM payments p
        WHERE p.paid_at BETWEEN ? AND ?
        GROUP BY p.method
        ORDER BY amount DESC
    ";
    $stmt = $db->prepare($paymentMethodsQuery);
    $stmt->execute([$startDate, $endDate]);
    $paymentMethods = $stmt->fetchAll();
    
    // Monthly trend (last 6 months)
    $trendQuery = "
        SELECT 
            DATE_FORMAT(p.paid_at, '%Y-%m') as month,
            COALESCE(SUM(p.amount), 0) as monthly_inflow
        FROM payments p
        WHERE p.paid_at >= DATE_SUB(?, INTERVAL 6 MONTH)
        AND p.paid_at <= ?
        GROUP BY DATE_FORMAT(p.paid_at, '%Y-%m')
        ORDER BY month
    ";
    $stmt = $db->prepare($trendQuery);
    $stmt->execute([$endDate, $endDate]);
    $monthlyTrend = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error = $e->getMessage();
    $totalInflows = $totalOutflows = $netCashFlow = 0;
    $dailyInflows = $paymentMethods = $monthlyTrend = [];
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex items-center justify-between mb-6">
  <div>
    <h1 class="text-2xl font-bold text-gray-900 flex items-center"><i class="bi bi-arrow-left-right mr-2 text-primary-600"></i>Cash Flow Analysis</h1>
    <p class="text-sm text-gray-500">Incoming vs outgoing cash flow tracking</p>
  </div>
  <div>
    <a href="<?php echo SITE_URL; ?>reports.php" class="inline-flex items-center px-3 py-2 mr-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50"><i class="bi bi-arrow-left mr-2"></i>Back to Reports</a>
    <button type="button" class="inline-flex items-center px-3 py-2 text-sm font-medium rounded-md border border-green-600 text-green-700 hover:bg-green-50" onclick="exportToCSV()"><i class="bi bi-download mr-2"></i>Export CSV</button>
  </div>
</div>

<?php displayFlashMessage(); ?>
<?php if (!empty($error)): ?>
  <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-700 border border-red-200"><i class="bi bi-exclamation-triangle mr-2"></i><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<form method="GET" class="grid grid-cols-1 lg:grid-cols-12 gap-3 mb-4">
  <div class="lg:col-span-3">
    <label for="start_date" class="block text-xs font-medium text-gray-600 mb-1">Start Date</label>
    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm py-[9px] px-3" />
  </div>
  <div class="lg:col-span-3">
    <label for="end_date" class="block text-xs font-medium text-gray-600 mb-1">End Date</label>
    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm py-[9px] px-3" />
  </div>
  <div class="lg:col-span-3">
    <label for="period" class="block text-xs font-medium text-gray-600 mb-1">Period</label>
    <select id="period" name="period" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
      <option value="monthly" <?php echo $period === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
      <option value="quarterly" <?php echo $period === 'quarterly' ? 'selected' : ''; ?>>Quarterly</option>
      <option value="yearly" <?php echo $period === 'yearly' ? 'selected' : ''; ?>>Yearly</option>
    </select>
  </div>
  <div class="lg:col-span-3 flex items-end justify-end">
    <button type="submit" class="inline-flex items-center px-4 py-2 rounded-md bg-primary-600 text-white text-xs font-medium hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-1 focus:ring-primary-500"><i class="bi bi-search mr-1"></i>Generate Report</button>
  </div>
</form>

<!-- Cash Flow Summary -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
  <div class="bg-white border border-gray-200 rounded-lg p-4 text-center">
    <p class="text-xs text-gray-500 mb-1">Total Cash Inflows</p>
    <p class="text-xl font-semibold text-green-600">₱<?php echo number_format($totalInflows, 2); ?></p>
  </div>
  <div class="bg-white border border-gray-200 rounded-lg p-4 text-center">
    <p class="text-xs text-gray-500 mb-1">Total Cash Outflows</p>
    <p class="text-xl font-semibold text-red-600">₱<?php echo number_format($totalOutflows, 2); ?></p>
  </div>
  <div class="bg-white border border-gray-200 rounded-lg p-4 text-center">
    <p class="text-xs text-gray-500 mb-1">Net Cash Flow</p>
    <p class="text-xl font-semibold <?php echo $netCashFlow >= 0 ? 'text-green-600' : 'text-red-600'; ?>">₱<?php echo number_format($netCashFlow, 2); ?></p>
  </div>
</div>

<!-- Payment Methods Breakdown -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-3 mb-4">
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <h3 class="text-sm font-medium text-gray-700 mb-2">Payment Methods</h3>
    <?php if (empty($paymentMethods)): ?>
      <p class="text-sm text-gray-500">No payment data available for the selected period.</p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead>
            <tr>
              <th class="text-left py-1 pr-4 font-medium text-gray-600">Method</th>
              <th class="text-right py-1 pr-4 font-medium text-gray-600">Amount</th>
              <th class="text-right py-1 pr-4 font-medium text-gray-600">Count</th>
              <th class="text-right py-1 font-medium text-gray-600">%</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php foreach ($paymentMethods as $method): ?>
              <tr>
                <td class="py-1"><?php echo ucfirst($method['payment_method']); ?></td>
                <td class="py-1 text-right">₱<?php echo number_format($method['amount'], 2); ?></td>
                <td class="py-1 text-right"><?php echo $method['count']; ?></td>
                <td class="py-1 text-right"><?php echo $totalInflows > 0 ? number_format(($method['amount'] / $totalInflows) * 100, 1) : 0; ?>%</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <h3 class="text-sm font-medium text-gray-700 mb-2">Monthly Trend (Last 6 Months)</h3>
    <?php if (empty($monthlyTrend)): ?>
      <p class="text-sm text-gray-500">No trend data available.</p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead>
            <tr>
              <th class="text-left py-1 pr-4 font-medium text-gray-600">Month</th>
              <th class="text-right py-1 font-medium text-gray-600">Inflow</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php foreach ($monthlyTrend as $trend): ?>
              <tr>
                <td class="py-1"><?php echo date('M Y', strtotime($trend['month'] . '-01')); ?></td>
                <td class="py-1 text-right">₱<?php echo number_format($trend['monthly_inflow'], 2); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Daily Cash Flow -->
<div class="bg-white border border-gray-200 rounded-lg">
  <div class="px-4 py-3 border-b border-gray-200">
    <h3 class="text-sm font-medium text-gray-800">Daily Cash Flow</h3>
    <p class="text-xs text-gray-500">Period: <?php echo date('M d, Y', strtotime($startDate)); ?> - <?php echo date('M d, Y', strtotime($endDate)); ?></p>
  </div>
  <div class="p-4">
    <?php if (empty($dailyInflows)): ?>
      <p class="text-sm text-gray-500">No cash flow data available for the selected period.</p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-3 py-2 text-left font-medium text-gray-600">Date</th>
              <th class="px-3 py-2 text-right font-medium text-gray-600">Cash Inflow</th>
              <th class="px-3 py-2 text-right font-medium text-gray-600">Payment Count</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php foreach ($dailyInflows as $day): ?>
              <tr>
                <td class="px-3 py-2"><?php echo date('M d, Y', strtotime($day['payment_date'])); ?></td>
                <td class="px-3 py-2 text-right">₱<?php echo number_format($day['total_inflows'], 2); ?></td>
                <td class="px-3 py-2 text-right"><?php echo $day['payment_count']; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
function exportToCSV() {
    // Redirect to server-side CSV export
    const urlParams = new URLSearchParams(window.location.search);
    urlParams.set('export', 'csv');
    window.location.href = 'cash_flow_analysis.php?' + urlParams.toString();
}
</script>

<?php
/**
 * Export Cash Flow Analysis to CSV
 */
function exportCashFlowCSV($startDate, $endDate) {
    try {
        $db = Database::getInstance();
        
        // Get detailed payment data with tenant and unit information
        $detailedPaymentsQuery = "
            SELECT 
                p.id as payment_id,
                p.amount,
                p.method,
                p.reference_no,
                p.paid_at,
                p.created_at,
                i.invoice_no,
                i.total_due,
                i.status as invoice_status,
                i.due_date,
                usr.name as tenant_name,
                u.unit_code,
                prop.name as property_name,
                l.start_date as lease_start,
                l.end_date as lease_end,
                r.receipt_number,
                -- Invoice items breakdown
                GROUP_CONCAT(
                    CONCAT(ii.kind, ': ', ii.description, ' (₱', ii.total, ')')
                    SEPARATOR '; '
                ) as invoice_items
            FROM payments p
            JOIN invoices i ON p.invoice_id = i.id
            LEFT JOIN receipts r ON p.id = r.payment_id
            JOIN leases l ON p.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties prop ON u.property_id = prop.id
            LEFT JOIN invoice_items ii ON i.id = ii.invoice_id
            WHERE p.paid_at BETWEEN ? AND ?
            GROUP BY p.id
            ORDER BY p.paid_at DESC
        ";
        
        $stmt = $db->prepare($detailedPaymentsQuery);
        $stmt->execute([$startDate, $endDate]);
        $detailedPayments = $stmt->fetchAll();
        
        // Get summary statistics
        $summaryQuery = "
            SELECT 
                COUNT(DISTINCT p.id) as total_payments,
                SUM(p.amount) as total_amount,
                COUNT(DISTINCT CASE WHEN p.method = 'cash' THEN p.id END) as cash_payments,
                SUM(CASE WHEN p.method = 'cash' THEN p.amount ELSE 0 END) as cash_amount,
                COUNT(DISTINCT CASE WHEN p.method = 'online' THEN p.id END) as online_payments,
                SUM(CASE WHEN p.method = 'online' THEN p.amount ELSE 0 END) as online_amount,
                COUNT(DISTINCT p.lease_id) as unique_leases,
                COUNT(DISTINCT u.id) as unique_units,
                COUNT(DISTINCT t.id) as unique_tenants
            FROM payments p
            JOIN invoices i ON p.invoice_id = i.id
            JOIN leases l ON p.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN units u ON l.unit_id = u.id
            WHERE p.paid_at BETWEEN ? AND ?
        ";
        
        $stmt = $db->prepare($summaryQuery);
        $stmt->execute([$startDate, $endDate]);
        $summary = $stmt->fetch();
        
        // Set headers for CSV download
        $filename = 'Cash_Flow_Analysis_' . date('Y-m-d', strtotime($startDate)) . '_to_' . date('Y-m-d', strtotime($endDate)) . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Expires: 0');
        
        // Create output stream
        $output = fopen('php://output', 'w');
        
        // Add BOM for UTF-8
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Report Header
        fputcsv($output, ['CASH FLOW ANALYSIS REPORT']);
        fputcsv($output, ['Generated on: ' . date('F d, Y \a\t H:i:s')]);
        fputcsv($output, ['Report Period: ' . date('F d, Y', strtotime($startDate)) . ' to ' . date('F d, Y', strtotime($endDate))]);
        fputcsv($output, ['Generated by: ' . SITE_NAME]);
        fputcsv($output, []); // Empty line
        
        // Summary Section
        fputcsv($output, ['SUMMARY STATISTICS']);
        fputcsv($output, ['Metric', 'Value']);
        fputcsv($output, ['Total Payments', $summary['total_payments']]);
        fputcsv($output, ['Total Amount Collected', '₱' . number_format($summary['total_amount'], 2)]);
        fputcsv($output, ['Cash Payments', $summary['cash_payments']]);
        fputcsv($output, ['Cash Amount', '₱' . number_format($summary['cash_amount'], 2)]);
        fputcsv($output, ['Online Payments', $summary['online_payments']]);
        fputcsv($output, ['Online Amount', '₱' . number_format($summary['online_amount'], 2)]);
        fputcsv($output, ['Unique Leases', $summary['unique_leases']]);
        fputcsv($output, ['Unique Units', $summary['unique_units']]);
        fputcsv($output, ['Unique Tenants', $summary['unique_tenants']]);
        fputcsv($output, []); // Empty line
        
        // Payment Method Breakdown
        fputcsv($output, ['PAYMENT METHOD BREAKDOWN']);
        fputcsv($output, ['Method', 'Count', 'Amount', 'Percentage']);
        if ($summary['total_amount'] > 0) {
            $cashPercentage = ($summary['cash_amount'] / $summary['total_amount']) * 100;
            $onlinePercentage = ($summary['online_amount'] / $summary['total_amount']) * 100;
            fputcsv($output, ['Cash', $summary['cash_payments'], '₱' . number_format($summary['cash_amount'], 2), number_format($cashPercentage, 1) . '%']);
            fputcsv($output, ['Online', $summary['online_payments'], '₱' . number_format($summary['online_amount'], 2), number_format($onlinePercentage, 1) . '%']);
        }
        fputcsv($output, []); // Empty line
        
        // Detailed Payment Data
        fputcsv($output, ['DETAILED PAYMENT RECORDS']);
        fputcsv($output, [
            'Payment ID',
            'Payment Date',
            'Amount',
            'Method',
            'Due Date',
            'Tenant Name',
            'Property',
            'Unit Code',
            'Invoice Number',
            'Invoice Total',
            'Invoice Status',
            'Due Date',
            'Lease Period',
            'Receipt Number',
            'Invoice Items',
            'Created At'
        ]);
        
        foreach ($detailedPayments as $payment) {
            $leasePeriod = date('M d, Y', strtotime($payment['lease_start'])) . ' - ' . date('M d, Y', strtotime($payment['lease_end']));
            $methodLabel = strtolower($payment['method']) === 'online' ? 'Online' : 'Cash';
            
            fputcsv($output, [
                $payment['payment_id'],
                date('M d, Y H:i', strtotime($payment['paid_at'])),
                '₱' . number_format($payment['amount'], 2),
                $methodLabel,
                $payment['reference_no'],
                $payment['tenant_name'],
                $payment['property_name'],
                $payment['unit_code'],
                $payment['invoice_no'],
                '₱' . number_format($payment['total_due'], 2),
                ucfirst($payment['invoice_status']),
                date('M d, Y', strtotime($payment['due_date'])),
                $leasePeriod,
                $payment['receipt_number'] ?: 'Not Generated',
                $payment['invoice_items'] ?: 'No Items',
                date('M d, Y H:i', strtotime($payment['created_at']))
            ]);
        }
        
        fclose($output);
        
    } catch (Exception $e) {
        // If there's an error, redirect back with error message
        header('Location: cash_flow_analysis.php?error=' . urlencode($e->getMessage()));
        exit;
    }
}

include __DIR__ . '/../views/footer.php'; ?>
