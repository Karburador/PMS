<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Accounts Receivable Aging';

// Filters
$q = trim($_GET['q'] ?? ''); // tenant/unit search
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$bucket = $_GET['bucket'] ?? 'all'; // all,current,30,60,90,90p

// Normalize dates
$fromDate = $from !== '' ? date('Y-m-d', strtotime($from)) : '';
$toDate = $to !== '' ? date('Y-m-d', strtotime($to)) : '';

// Build conditions
$conds = [];
$params = [];

if ($fromDate !== '') {
    $conds[] = "i.due_date >= ?";
    $params[] = $fromDate;
}
if ($toDate !== '') {
    $conds[] = "i.due_date <= ?";
    $params[] = $toDate;
}
if ($q !== '') {
    $conds[] = "(u.unit_code LIKE ? OR usr.name LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}

$whereCore = count($conds) ? ('AND ' . implode(' AND ', $conds)) : '';

try {
    $db = Database::getInstance();

    // Detailed open invoices with balances and bucket
    $sql = "
        SELECT
            inv.invoice_id,
            inv.invoice_no,
            i.issue_date,
            i.due_date,
            inv.balance,
            l.id AS lease_id,
            u.unit_code,
            usr.name AS tenant_name,
            -- Composition of invoice (totals per kind)
            (SELECT COALESCE(SUM(ii1.total),0) FROM invoice_items ii1 WHERE ii1.invoice_id = inv.invoice_id AND ii1.kind = 'rent')    AS rent_total,
            (SELECT COALESCE(SUM(ii2.total),0) FROM invoice_items ii2 WHERE ii2.invoice_id = inv.invoice_id AND ii2.kind = 'water')   AS water_total,
            (SELECT COALESCE(SUM(ii3.total),0) FROM invoice_items ii3 WHERE ii3.invoice_id = inv.invoice_id AND ii3.kind = 'penalty') AS penalty_total,
            GREATEST(DATEDIFF(CURDATE(), i.due_date), 0) AS days_overdue
        FROM (
            SELECT
                i.id AS invoice_id,
                i.invoice_no,
                i.lease_id,
                GREATEST(i.total_due - COALESCE(paid.total_paid, 0), 0) AS balance
            FROM invoices i
            LEFT JOIN (
                SELECT invoice_id, SUM(amount) AS total_paid
                FROM payments
                GROUP BY invoice_id
            ) paid ON paid.invoice_id = i.id
            WHERE i.status IN ('unpaid', 'partial')
        ) inv
        JOIN invoices i ON i.id = inv.invoice_id
        JOIN leases l ON l.id = i.lease_id
        JOIN tenants t ON t.id = l.tenant_id
        JOIN users usr ON usr.id = t.user_id
        JOIN units u ON u.id = l.unit_id
        WHERE inv.balance > 0
        $whereCore
        ORDER BY i.due_date ASC, inv.invoice_id ASC
    ";
    $rows = $db->fetchAll($sql, $params);

    // Compute buckets and optionally filter by selected bucket
    $buckets = [
        'current' => 0.0, // due today or future
        'd30' => 0.0,     // 1-30
        'd60' => 0.0,     // 31-60
        'd90' => 0.0,     // 61-90
        'd90p' => 0.0,    // 90+
        'total' => 0.0,
        'count_overdue' => 0
    ];
    // Totals by kind (for filtered set)
    $sumRent = 0.0; $sumWater = 0.0; $sumPenalty = 0.0;
    
    $filtered = [];
    foreach ($rows as $r) {
        $balance = (float)$r['balance'];
        $daysOver = (int)$r['days_overdue'];
        $bucketKey = 'current';
        if ($daysOver >= 1 && $daysOver <= 30) $bucketKey = 'd30';
        elseif ($daysOver >= 31 && $daysOver <= 60) $bucketKey = 'd60';
        elseif ($daysOver >= 61 && $daysOver <= 90) $bucketKey = 'd90';
        elseif ($daysOver > 90) $bucketKey = 'd90p';
    
        $buckets[$bucketKey] += $balance;
        $buckets['total'] += $balance;
        if ($daysOver > 0) $buckets['count_overdue']++;
    
        // Apply bucket filter for table
        if ($bucket === 'all' || $bucket === $bucketKey) {
            $r['bucket'] = $bucketKey;
            $filtered[] = $r;
            $sumRent += (float)($r['rent_total'] ?? 0);
            $sumWater += (float)($r['water_total'] ?? 0);
            $sumPenalty += (float)($r['penalty_total'] ?? 0);
        }
    }

    // CSV export
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'ar_aging_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel
        fprintf($out, "\xEF\xBB\xBF");

        fputcsv($out, [
            'Invoice No',
            'Tenant',
            'Unit',
            'Issue Date',
            'Due Date',
            'Days Overdue',
            'Bucket',
            'Rent (Inv)',
            'Water (Inv)',
            'Penalty (Inv)',
            'Balance'
        ]);
        
        foreach ($filtered as $r) {
            fputcsv($out, [
                $r['invoice_no'],
                $r['tenant_name'],
                $r['unit_code'],
                $r['issue_date'],
                $r['due_date'],
                (int)$r['days_overdue'],
                strtoupper($r['bucket']),
                number_format((float)($r['rent_total'] ?? 0), 2, '.', ''),
                number_format((float)($r['water_total'] ?? 0), 2, '.', ''),
                number_format((float)($r['penalty_total'] ?? 0), 2, '.', ''),
                number_format((float)$r['balance'], 2, '.', ''),
            ]);
        }
        
        // Summary rows
        fputcsv($out, []);
        fputcsv($out, ['Summary']);
        fputcsv($out, ['Current', number_format($buckets['current'], 2, '.', '')]);
        fputcsv($out, ['1-30', number_format($buckets['d30'], 2, '.', '')]);
        fputcsv($out, ['31-60', number_format($buckets['d60'], 2, '.', '')]);
        fputcsv($out, ['61-90', number_format($buckets['d90'], 2, '.', '')]);
        fputcsv($out, ['90+', number_format($buckets['d90p'], 2, '.', '')]);
        fputcsv($out, ['TOTAL', number_format($buckets['total'], 2, '.', '')]);
        fputcsv($out, []);
        fputcsv($out, ['Compositions (Filtered Set)']);
        fputcsv($out, ['Rent (Inv)', number_format($sumRent, 2, '.', '')]);
        fputcsv($out, ['Water (Inv)', number_format($sumWater, 2, '.', '')]);
        fputcsv($out, ['Penalty (Inv)', number_format($sumPenalty, 2, '.', '')]);
        
        fclose($out);
        exit;
    }

} catch (Exception $e) {
    $error = 'Failed to load A/R Aging: ' . $e->getMessage();
    $rows = [];
    $filtered = [];
    $buckets = [
        'current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90p' => 0.0, 'total' => 0.0, 'count_overdue' => 0
    ];
}

include __DIR__ . '/../views/header.php';
?>
<div class="flex items-center justify-between mb-6">
        <div>
    <h1 class="text-2xl font-bold text-gray-900 flex items-center">
      <i class="bi bi-hourglass-split mr-2 text-primary-600"></i>
      A/R Aging
          </h1>
    <p class="text-sm text-gray-500">Outstanding invoice balances grouped by aging buckets.</p>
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

<form class="grid grid-cols-1 lg:grid-cols-12 gap-2 mb-4" method="get" action="" id="agingFilters">
  <div class="lg:col-span-5">
    <div class="flex rounded-md shadow-sm bg-white">
      <span class="inline-flex items-center px-3 rounded-l-md border border-r-0 border-gray-300 bg-gray-50 text-gray-500 text-sm">
        <i class="bi bi-search"></i>
      </span>
      <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search tenant or unit" class="flex-1 block w-full rounded-none rounded-r-md text-sm border-gray-300 focus:ring-primary-500 focus:border-primary-500 py-[9px] px-3" />
          </div>
        </div>
  <div class="lg:col-span-2">
    <input type="date" name="from" value="<?php echo htmlspecialchars($fromDate); ?>" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm py-[9px] px-3" placeholder="Due from" />
        </div>
  <div class="lg:col-span-2">
    <input type="date" name="to" value="<?php echo htmlspecialchars($toDate); ?>" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm py-[9px] px-3" placeholder="Due to" />
        </div>
  <div class="lg:col-span-2 flex items-stretch gap-2 flex-wrap">
    <select name="bucket" class="block w-full rounded-md border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
            <option value="all" <?php echo $bucket === 'all' ? 'selected' : ''; ?>>All Buckets</option>
            <option value="current" <?php echo $bucket === 'current' ? 'selected' : ''; ?>>Current</option>
            <option value="d30" <?php echo $bucket === 'd30' ? 'selected' : ''; ?>>1–30</option>
            <option value="d60" <?php echo $bucket === 'd60' ? 'selected' : ''; ?>>31–60</option>
            <option value="d90" <?php echo $bucket === 'd90' ? 'selected' : ''; ?>>61–90</option>
            <option value="d90p" <?php echo $bucket === 'd90p' ? 'selected' : ''; ?>>90+</option>
          </select>
        </div>
  <div class="lg:col-span-1 flex items-center justify-end">
    <button type="submit" class="inline-flex items-center px-4 py-2 rounded-md bg-primary-600 text-white text-xs font-medium hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-1 focus:ring-primary-500 whitespace-nowrap flex-none shadow-sm">
      <i class="bi bi-funnel mr-1"></i>Apply
    </button>
        </div>
      </form>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-3 mb-4">
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <div class="overflow-x-auto">
      <table class="min-w-full text-sm">
        <tbody class="divide-y divide-gray-100">
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">Current</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($buckets['current'], 2); ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">1–30</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($buckets['d30'], 2); ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">31–60</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($buckets['d60'], 2); ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">61–90</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($buckets['d90'], 2); ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">90+</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($buckets['d90p'], 2); ?></td></tr>
          <tr class="bg-gray-50"><th class="text-left py-2 pr-4 font-semibold text-gray-700">Total</th><td class="text-right py-2 font-bold text-gray-900">₱<?php echo number_format($buckets['total'], 2); ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">Overdue Invoices</th><td class="text-right py-2 font-semibold text-gray-900"><?php echo (int)$buckets['count_overdue']; ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">Rent (Inv)</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($sumRent, 2); ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">Water (Inv)</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($sumWater, 2); ?></td></tr>
          <tr><th class="text-left py-2 pr-4 font-medium text-gray-600">Penalty (Inv)</th><td class="text-right py-2 font-semibold text-gray-900">₱<?php echo number_format($sumPenalty, 2); ?></td></tr>
                  </tbody>
                </table>
              </div>
    <div class="mt-3 h-40">
      <canvas id="agingChart"></canvas>
              </div>
            </div>
  <div class="bg-blue-50 border border-blue-200 text-blue-800 rounded-lg p-4">
    <div class="flex items-start">
      <i class="bi bi-info-circle mr-2 mt-0.5"></i>
      <p class="text-sm">Current = due today or in the future. Overdue buckets are based on days past due date.</p>
          </div>
        </div>
      </div>

<div class="bg-white shadow rounded-lg overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 text-xs">
      <thead class="bg-gray-50">
        <tr>
          <th class="px-2 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Invoice No</th>
          <th class="px-2 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Tenant</th>
          <th class="px-2 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Unit</th>
          <th class="px-2 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Issue Date</th>
          <th class="px-2 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Due Date</th>
          <th class="px-2 py-2 text-right text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Days Overdue</th>
          <th class="px-2 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Bucket</th>
          <th class="px-2 py-2 text-right text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Rent (Inv)</th>
          <th class="px-2 py-2 text-right text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Water (Inv)</th>
          <th class="px-2 py-2 text-right text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Penalty (Inv)</th>
          <th class="px-2 py-2 text-right text-[11px] font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">Balance</th>
                </tr>
              </thead>
      <tbody class="bg-white divide-y divide-gray-100">
                <?php if (empty($filtered)): ?>
          <tr>
            <td colspan="11" class="px-2 py-8 text-center text-xs text-gray-500">No records found</td>
          </tr>
                <?php else: ?>
                  <?php foreach ($filtered as $r): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-2 py-1 text-xs leading-tight font-medium text-gray-900 whitespace-nowrap"><?php echo htmlspecialchars($r['invoice_no']); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-gray-700 whitespace-nowrap"><?php echo htmlspecialchars($r['tenant_name']); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-gray-700 whitespace-nowrap"><?php echo htmlspecialchars($r['unit_code']); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-gray-700 whitespace-nowrap"><?php echo htmlspecialchars(formatDate($r['issue_date'])); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-gray-700 whitespace-nowrap"><?php echo htmlspecialchars(formatDate($r['due_date'])); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-right text-gray-900 whitespace-nowrap"><?php echo (int)$r['days_overdue']; ?></td>
              <td class="px-2 py-1 text-xs leading-tight whitespace-nowrap">
                <?php $labels = ['current' => 'Current', 'd30' => '1–30', 'd60' => '31–60', 'd90' => '61–90', 'd90p' => '90+'];
                $colors = [
                  'current' => 'bg-green-100 text-green-800',
                  'd30' => 'bg-yellow-100 text-yellow-800',
                  'd60' => 'bg-yellow-100 text-yellow-800',
                  'd90' => 'bg-red-100 text-red-800',
                  'd90p' => 'bg-gray-200 text-gray-800'
                ];
                $cls = $colors[$r['bucket']] ?? 'bg-gray-100 text-gray-800'; ?>
                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium <?php echo $cls; ?>"><?php echo $labels[$r['bucket']]; ?></span>
              </td>
              <td class="px-2 py-1 text-xs leading-tight text-right text-gray-900 whitespace-nowrap">₱<?php echo number_format((float)($r['rent_total'] ?? 0), 2); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-right text-gray-900 whitespace-nowrap">₱<?php echo number_format((float)($r['water_total'] ?? 0), 2); ?></td>
              <td class="px-2 py-1 text-xs leading-tight text-right text-gray-900 whitespace-nowrap">₱<?php echo number_format((float)($r['penalty_total'] ?? 0), 2); ?></td>
              <td class="px-2 py-1 text-xs leading-tight font-semibold text-right whitespace-nowrap text-gray-900">₱<?php echo number_format((float)$r['balance'], 2); ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function(){
  var ctxEl = document.getElementById('agingChart');
  if (ctxEl && window.Chart) {
    var ctx = ctxEl.getContext('2d');
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: ['Current', '1–30', '31–60', '61–90', '90+'],
      datasets: [{
        data: [
          <?php echo json_encode((float)$buckets['current']); ?>,
          <?php echo json_encode((float)$buckets['d30']); ?>,
          <?php echo json_encode((float)$buckets['d60']); ?>,
          <?php echo json_encode((float)$buckets['d90']); ?>,
          <?php echo json_encode((float)$buckets['d90p']); ?>
        ],
          backgroundColor: ['#16a34a','#f59e0b','#f59e0b','#dc2626','#6b7280'],
        borderWidth: 0
      }]
    },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });
  }
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>