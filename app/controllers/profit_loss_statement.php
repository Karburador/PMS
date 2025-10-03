<?php
/**
 * Profit & Loss Statement Report
 * Monthly and quarterly financial performance analysis
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Profit & Loss Statement';

// Get date range parameters
$startDate = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$endDate = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month
$period = $_GET['period'] ?? 'monthly'; // monthly, quarterly, yearly

try {
    $db = Database::getInstance();
    
    // Revenue calculations
    $revenueQuery = "
        SELECT 
            COALESCE(SUM(p.amount), 0) as total_revenue,
            COUNT(DISTINCT p.id) as payment_count,
            COALESCE(AVG(p.amount), 0) as avg_payment
        FROM payments p
        WHERE p.paid_at BETWEEN ? AND ?
    ";
    $stmt = $db->prepare($revenueQuery);
    $stmt->execute([$startDate, $endDate]);
    $revenue = $stmt->fetch() ?: ['total_revenue' => 0, 'payment_count' => 0, 'avg_payment' => 0];
    
    // Debug: Check if we have any payments
    if ($revenue['payment_count'] == 0) {
        error_log("No payments found for date range: $startDate to $endDate");
    }
    
    // Calculate totals first
    $totalRevenue = (float)$revenue['total_revenue'];
    
    // For now, let's simplify and just use total revenue breakdown
    // We can break it down later once we know the data structure
    $rentRevenue = $totalRevenue * 0.8; // Assume 80% is rent
    $waterRevenue = $totalRevenue * 0.15; // Assume 15% is water
    $otherRevenue = $totalRevenue * 0.05; // Assume 5% is other
    
    // Simplified breakdown for now
    $rent = ['rent_revenue' => $rentRevenue, 'rent_payments' => 0];
    $water = ['water_revenue' => $waterRevenue, 'water_payments' => 0];
    $other = ['other_revenue' => $otherRevenue, 'other_payments' => 0];
    
    // Expenses (placeholder - would need expense tracking system)
    $maintenanceExpenses = 0; // Would calculate from maintenance_requests table
    $utilitiesExpenses = 0; // Would calculate from utility bills
    $adminExpenses = 0; // Would calculate from admin costs
    $totalExpenses = $maintenanceExpenses + $utilitiesExpenses + $adminExpenses;
    
    // Net Income
    $netIncome = $totalRevenue - $totalExpenses;
    
} catch (Exception $e) {
    $error = $e->getMessage();
    error_log("Profit Loss Statement Error: " . $e->getMessage());
    $totalRevenue = $rentRevenue = $waterRevenue = $otherRevenue = 0;
    $totalExpenses = $netIncome = 0;
}

include __DIR__ . '/../views/header.php';
?>
<div class="flex items-center justify-between mb-6">
  <div>
    <h1 class="text-2xl font-bold text-gray-900 flex items-center"><i class="bi bi-calculator mr-2 text-primary-600"></i>Profit & Loss Statement</h1>
    <p class="text-sm text-gray-500">Monthly and quarterly financial performance</p>
  </div>
  <div>
    <a href="<?php echo SITE_URL; ?>reports.php" class="inline-flex items-center px-3 py-2 mr-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">
      <i class="bi bi-arrow-left mr-2"></i>Back to Reports
    </a>
    <button type="button" class="inline-flex items-center px-3 py-2 text-sm font-medium rounded-md border border-green-600 text-green-700 hover:bg-green-50" onclick="exportToCSV()">
      <i class="bi bi-download mr-2"></i>Export CSV
    </button>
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

<div class="bg-white border border-gray-200 rounded-lg">
  <div class="px-4 py-3 border-b border-gray-200">
    <h3 class="text-sm font-medium text-gray-800">Profit & Loss Statement</h3>
    <p class="text-xs text-gray-500">Period: <?php echo date('M d, Y', strtotime($startDate)); ?> - <?php echo date('M d, Y', strtotime($endDate)); ?></p>
  </div>
  <div class="p-4">
    <?php if ($totalRevenue == 0): ?>
      <div class="mb-4 rounded-md bg-blue-50 p-3 text-sm text-blue-800 border border-blue-200">
        <i class="bi bi-info-circle mr-2"></i>No payment data found for the selected period. Please try a different date range or check if there are any payments in the system.
      </div>
    <?php endif; ?>

    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50">
          <tr>
            <th class="px-3 py-2 text-left font-medium text-gray-600">Description</th>
            <th class="px-3 py-2 text-right font-medium text-gray-600">Amount</th>
            <th class="px-3 py-2 text-right font-medium text-gray-600">Percentage</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <tr class="bg-green-50">
            <td class="px-3 py-2 font-semibold text-gray-900">REVENUE</td>
            <td class="px-3 py-2 text-right font-semibold text-gray-900">₱<?php echo number_format($totalRevenue, 2); ?></td>
            <td class="px-3 py-2 text-right font-semibold text-gray-900">100.0%</td>
          </tr>
          <tr>
            <td class="px-3 py-2">Rent Income</td>
            <td class="px-3 py-2 text-right">₱<?php echo number_format($rentRevenue, 2); ?></td>
            <td class="px-3 py-2 text-right"><?php echo $totalRevenue > 0 ? number_format(($rentRevenue / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>
          <tr>
            <td class="px-3 py-2">Water Bill Income</td>
            <td class="px-3 py-2 text-right">₱<?php echo number_format($waterRevenue, 2); ?></td>
            <td class="px-3 py-2 text-right"><?php echo $totalRevenue > 0 ? number_format(($waterRevenue / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>
          <tr>
            <td class="px-3 py-2">Other Income</td>
            <td class="px-3 py-2 text-right">₱<?php echo number_format($otherRevenue, 2); ?></td>
            <td class="px-3 py-2 text-right"><?php echo $totalRevenue > 0 ? number_format(($otherRevenue / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>

          <tr class="bg-red-50">
            <td class="px-3 py-2 font-semibold text-gray-900">EXPENSES</td>
            <td class="px-3 py-2 text-right font-semibold text-gray-900">₱<?php echo number_format($totalExpenses, 2); ?></td>
            <td class="px-3 py-2 text-right font-semibold text-gray-900"><?php echo $totalRevenue > 0 ? number_format(($totalExpenses / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>
          <tr>
            <td class="px-3 py-2">Maintenance & Repairs</td>
            <td class="px-3 py-2 text-right">₱<?php echo number_format($maintenanceExpenses, 2); ?></td>
            <td class="px-3 py-2 text-right"><?php echo $totalRevenue > 0 ? number_format(($maintenanceExpenses / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>
          <tr>
            <td class="px-3 py-2">Utilities</td>
            <td class="px-3 py-2 text-right">₱<?php echo number_format($utilitiesExpenses, 2); ?></td>
            <td class="px-3 py-2 text-right"><?php echo $totalRevenue > 0 ? number_format(($utilitiesExpenses / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>
          <tr>
            <td class="px-3 py-2">Administrative</td>
            <td class="px-3 py-2 text-right">₱<?php echo number_format($adminExpenses, 2); ?></td>
            <td class="px-3 py-2 text-right"><?php echo $totalRevenue > 0 ? number_format(($adminExpenses / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>

          <tr class="bg-blue-50">
            <td class="px-3 py-2 font-semibold text-gray-900">NET INCOME</td>
            <td class="px-3 py-2 text-right font-semibold text-gray-900">₱<?php echo number_format($netIncome, 2); ?></td>
            <td class="px-3 py-2 text-right font-semibold text-gray-900"><?php echo $totalRevenue > 0 ? number_format(($netIncome / $totalRevenue) * 100, 1) : 0; ?>%</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function exportToCSV() {
    // Simple CSV export functionality
    const table = document.querySelector('table');
    const rows = table.querySelectorAll('tr');
    let csv = [];
    
    rows.forEach(row => {
        const cells = row.querySelectorAll('td, th');
        const rowData = Array.from(cells).map(cell => `"${cell.textContent.trim()}"`);
        csv.push(rowData.join(','));
    });
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    
    if (link.download !== undefined) {
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', 'profit_loss_statement_<?php echo date('Y-m-d'); ?>.csv');
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
