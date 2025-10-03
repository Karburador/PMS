<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Payments Summary by Month';

// Filters
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$method = $_GET['method'] ?? 'all'; // all|cash|online|check

// Normalize dates
$fromDate = $from !== '' ? date('Y-m-d', strtotime($from)) : '';
$toDate = $to !== '' ? date('Y-m-d', strtotime($to)) : '';

// Build WHERE
$conds = [];
$params = [];

if ($fromDate !== '') { $conds[] = "DATE(p.paid_at) >= ?"; $params[] = $fromDate; }
if ($toDate !== '')   { $conds[] = "DATE(p.paid_at) <= ?"; $params[] = $toDate; }
if (in_array($method, ['cash','online','check'], true)) { $conds[] = "p.method = ?"; $params[] = $method; }

$whereSql = count($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

try {
    $db = Database::getInstance();

    // Last 12 months baseline (labels)
    $monthKeys = [];
    $monthLabelsDisplay = [];
    $cursor = new DateTime('first day of this month');
    for ($i = 11; $i >= 0; $i--) {
        $ym = (clone $cursor)->modify("-{$i} month")->format('Y-m');
        $monthKeys[] = $ym;
        $monthLabelsDisplay[] = DateTime::createFromFormat('Y-m', $ym)->format('M Y');
    }

    // Monthly totals
    $rows = $db->fetchAll("
        SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS total, COUNT(*) AS cnt
        FROM payments p
        $whereSql
        GROUP BY ym
        ORDER BY ym
    ", $params);

    // Map to baseline
    $monthly = array_fill_keys($monthKeys, 0.0);
    $monthlyCount = array_fill_keys($monthKeys, 0);
    foreach ($rows as $r) {
        $ym = $r['ym'] ?? null;
        if ($ym !== null && array_key_exists($ym, $monthly)) {
            $monthly[$ym] = (float)($r['total'] ?? 0.0);
            $monthlyCount[$ym] = (int)($r['cnt'] ?? 0);
        }
    }
    $monthlyData = array_values($monthly);
    $monthlyCountData = array_values($monthlyCount);

    // Summary by method
    $methodWhere = $whereSql;
    $methodParams = $params;
    // If a specific method is selected, summary by method still should show all methods in range; so rebuild conds without method filter:
    if (in_array($method, ['cash','online','check'], true)) {
        $condsNoMethod = [];
        $paramsNoMethod = [];
        if ($fromDate !== '') { $condsNoMethod[] = "DATE(p.paid_at) >= ?"; $paramsNoMethod[] = $fromDate; }
        if ($toDate !== '')   { $condsNoMethod[] = "DATE(p.paid_at) <= ?"; $paramsNoMethod[] = $toDate; }
        $methodWhere = count($condsNoMethod) ? ('WHERE ' . implode(' AND ', $condsNoMethod)) : '';
        $methodParams = $paramsNoMethod;
    }

    $byMethodRows = $db->fetchAll("
        SELECT
            CASE
                WHEN p.method = 'cash' THEN 'cash'
                WHEN p.method IN ('online', 'gcash_qr', 'bank_transfer') THEN 'online'
                WHEN p.method = 'check' THEN 'check'
                ELSE 'other'
            END AS method,
            SUM(p.amount) AS total,
            COUNT(*) AS cnt
        FROM payments p
        $methodWhere
        GROUP BY method
    ", $methodParams);

    $byMethod = ['cash' => 0.0, 'online' => 0.0, 'check' => 0.0];
    $byMethodCnt = ['cash' => 0, 'online' => 0, 'check' => 0];
    foreach ($byMethodRows as $r) {
        $m = $r['method'];
        if (isset($byMethod[$m])) {
            $byMethod[$m] = (float)$r['total'];
            $byMethodCnt[$m] = (int)$r['cnt'];
        }
    }

    // Top tenants by payments in range (top 10)
    $topTenants = $db->fetchAll("
        SELECT u.name AS tenant_name, SUM(p.amount) AS total_paid, COUNT(*) AS payments_count
        FROM payments p
        JOIN leases l ON l.id = p.lease_id
        JOIN tenants t ON t.id = l.tenant_id
        JOIN users u ON u.id = t.user_id
        $whereSql
        GROUP BY u.id
        ORDER BY total_paid DESC
        LIMIT 10
    ", $params);

    // CSV export (monthly summary)
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'payments_summary_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel
        fprintf($out, "\xEF\xBB\xBF");

        fputcsv($out, ['Month', 'Total Amount', 'Payments Count']);
        for ($i = 0; $i < count($monthKeys); $i++) {
            fputcsv($out, [
                $monthLabelsDisplay[$i],
                number_format((float)$monthlyData[$i], 2, '.', ''),
                (int)$monthlyCountData[$i]
            ]);
        }

        fputcsv($out, []);
        fputcsv($out, ['Summary by Method']);
        fputcsv($out, ['Method', 'Total Amount', 'Count']);
        foreach (['cash','online','check'] as $m) {
            fputcsv($out, [
                ucfirst($m),
                number_format($byMethod[$m], 2, '.', ''),
                (int)$byMethodCnt[$m]
            ]);
        }

        fclose($out);
        exit;
    }

} catch (Exception $e) {
    $error = 'Failed to load payments summary: ' . $e->getMessage();
    // Safe defaults
    $monthKeys = $monthLabelsDisplay = [];
    $monthlyData = $monthlyCountData = [];
    $byMethod = ['cash' => 0.0, 'online' => 0.0, 'check' => 0.0];
    $byMethodCnt = ['cash' => 0, 'online' => 0, 'check' => 0];
    $topTenants = [];
}

include __DIR__ . '/../views/header.php';
?>
<div class="flex items-center justify-between mb-6">
  <div>
    <h1 class="text-2xl font-bold text-gray-900 flex items-center">
      <i class="bi bi-wallet2 mr-2 text-primary-600"></i>
      Payments Summary by Month
    </h1>
    <p class="text-sm text-gray-500">Collections trend, method breakdown, and top tenants within the selected period.</p>
  </div>
  <div>
    <a class="inline-flex items-center px-3 py-2 mr-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50" href="<?php echo SITE_URL; ?>reports.php">
      <i class="bi bi-arrow-left mr-2"></i>Back to Reports
    </a>
    <a class="inline-flex items-center px-3 py-2 text-sm font-medium rounded-md border border-green-600 text-green-700 hover:bg-green-50" href="?<?php $qs = $_GET; $qs['export'] = 'csv'; echo htmlspecialchars(http_build_query($qs)); ?>">
      <i class="bi bi-file-earmark-spreadsheet mr-2"></i>Export CSV
    </a>
  </div>
</div>

<?php displayFlashMessage(); ?>
<?php if (!empty($error)): ?>
  <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-700 border border-red-200"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<form class="grid grid-cols-1 lg:grid-cols-12 gap-2 mb-4" method="get" action="">
  <div class="lg:col-span-3">
    <input type="date" name="from" value="<?php echo htmlspecialchars($fromDate); ?>" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm py-[9px] px-3" placeholder="From date" />
  </div>
  <div class="lg:col-span-3">
    <input type="date" name="to" value="<?php echo htmlspecialchars($toDate); ?>" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm py-[9px] px-3" placeholder="To date" />
  </div>
  <div class="lg:col-span-3">
    <select name="method" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
      <option value="all" <?php echo $method === 'all' ? 'selected' : ''; ?>>All Methods</option>
      <option value="cash" <?php echo $method === 'cash' ? 'selected' : ''; ?>>Cash</option>
      <option value="online" <?php echo $method === 'online' ? 'selected' : ''; ?>>Online</option>
      <option value="check" <?php echo $method === 'check' ? 'selected' : ''; ?>>Check</option>
    </select>
  </div>
  <div class="lg:col-span-3 flex items-center justify-end">
    <button type="submit" class="inline-flex items-center px-4 py-2 rounded-md bg-primary-600 text-white text-xs font-medium hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-1 focus:ring-primary-500 whitespace-nowrap flex-none shadow-sm">
      <i class="bi bi-funnel mr-1"></i>Apply
    </button>
  </div>
</form>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-3 mb-4">
  <div class="lg:col-span-2 bg-white border border-gray-200 rounded-lg p-4">
    <h3 class="text-sm font-medium text-gray-700 mb-2">Collections Trend (Last 12 Months)</h3>
    <div class="h-72">
      <canvas id="collectionsTrend"></canvas>
    </div>
  </div>
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <h3 class="text-sm font-medium text-gray-700 mb-2">By Payment Method</h3>
    <div class="h-72">
      <canvas id="byMethodChart"></canvas>
    </div>
    <div class="overflow-x-auto mt-3">
      <table class="min-w-full text-sm">
        <thead>
          <tr><th class="text-left py-1 pr-4 font-medium text-gray-600">Method</th><th class="text-right py-1 pr-4 font-medium text-gray-600">Amount</th><th class="text-right py-1 font-medium text-gray-600">Count</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <tr><td class="py-1">Cash</td><td class="py-1 text-right">₱<?php echo number_format($byMethod['cash'] ?? 0, 2); ?></td><td class="py-1 text-right"><?php echo (int)($byMethodCnt['cash'] ?? 0); ?></td></tr>
          <tr><td class="py-1">Online</td><td class="py-1 text-right">₱<?php echo number_format($byMethod['online'] ?? 0, 2); ?></td><td class="py-1 text-right"><?php echo (int)($byMethodCnt['online'] ?? 0); ?></td></tr>
          <tr><td class="py-1">Check</td><td class="py-1 text-right">₱<?php echo number_format($byMethod['check'] ?? 0, 2); ?></td><td class="py-1 text-right"><?php echo (int)($byMethodCnt['check'] ?? 0); ?></td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="bg-white shadow rounded-lg overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 text-xs">
      <thead class="bg-gray-50">
        <tr>
          <th class="px-2 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Tenant</th>
          <th class="px-2 py-2 text-right text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Total Paid</th>
          <th class="px-2 py-2 text-right text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Payments Count</th>
        </tr>
      </thead>
      <tbody class="bg-white divide-y divide-gray-100">
        <?php if (empty($topTenants)): ?>
          <tr>
            <td colspan="3" class="px-2 py-8 text-center text-xs text-gray-500">No records found</td>
          </tr>
        <?php else: ?>
          <?php foreach ($topTenants as $t): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-2 py-1 text-xs leading-tight text-gray-700 whitespace-nowrap"><?php echo htmlspecialchars($t['tenant_name']); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-right text-gray-900 whitespace-nowrap">₱<?php echo number_format((float)$t['total_paid'], 2); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-right text-gray-900 whitespace-nowrap"><?php echo (int)$t['payments_count']; ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function(){
  var labels = <?php echo json_encode($monthLabelsDisplay ?? []); ?>;
  var data = <?php echo json_encode(array_map('floatval', $monthlyData ?? [])); ?>;
  var counts = <?php echo json_encode(array_map('intval', $monthlyCountData ?? [])); ?>;

  var ctx1El = document.getElementById('collectionsTrend');
  if (ctx1El && window.Chart) {
    var ctx1 = ctx1El.getContext('2d');
    new Chart(ctx1, {
      type: 'line',
      data: { labels: labels, datasets: [
        { label: 'Amount', data: data, borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,0.15)', tension: 0.3, fill: true, yAxisID: 'y' },
        { label: 'Count', data: counts, borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.08)', borderDash: [6,3], tension: 0.3, fill: false, yAxisID: 'y1' }
      ]},
      options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, position: 'left' }, y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } } } }
    });
  }

  var byMethodData = [
    <?php echo json_encode((float)($byMethod['cash'] ?? 0)); ?>,
    <?php echo json_encode((float)($byMethod['online'] ?? 0)); ?>,
    <?php echo json_encode((float)($byMethod['check'] ?? 0)); ?>
  ];
  var ctx2El = document.getElementById('byMethodChart');
  if (ctx2El && window.Chart) {
    var ctx2 = ctx2El.getContext('2d');
    new Chart(ctx2, { type: 'doughnut', data: { labels: ['Cash','Online','Check'], datasets: [{ data: byMethodData, backgroundColor: ['#6b7280','#2563eb','#10b981'], borderWidth: 0 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } } });
  }
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>