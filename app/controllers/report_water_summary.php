<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Water Billing Summary';

// Filters
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$q = trim($_GET['q'] ?? ''); // search unit or tenant
$group = $_GET['group'] ?? 'month'; // month|unit|tenant

if (!in_array($group, ['month','unit','tenant'], true)) {
    $group = 'month';
}

// Normalize dates
$fromDate = $from !== '' ? date('Y-m-d', strtotime($from)) : '';
$toDate = $to !== '' ? date('Y-m-d', strtotime($to)) : '';

// Build WHERE for invoice items (authoritative for water billing)
$conds = ["ii.kind = 'water'"];
$params = [];

if ($fromDate !== '') { $conds[] = "DATE(i.issue_date) >= ?"; $params[] = $fromDate; }
if ($toDate !== '')   { $conds[] = "DATE(i.issue_date) <= ?"; $params[] = $toDate; }
if ($q !== '') {
    $conds[] = "(u.unit_code LIKE ? OR usr.name LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}

$whereSql = 'WHERE ' . implode(' AND ', $conds);

try {
    $db = Database::getInstance();

    // Summary totals
    $summary = $db->fetch("
        SELECT
            COALESCE(SUM(ii.qty), 0) AS total_consumption,
            COALESCE(SUM(ii.total), 0) AS total_charge,
            COUNT(DISTINCT i.id) AS invoice_count
        FROM invoice_items ii
        JOIN invoices i ON i.id = ii.invoice_id
        JOIN leases l ON l.id = i.lease_id
        JOIN units u ON u.id = l.unit_id
        JOIN tenants t ON t.id = l.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
    ", $params);
    $totalConsumption = (float)($summary['total_consumption'] ?? 0);
    $totalCharge = (float)($summary['total_charge'] ?? 0);
    $invoiceCount = (int)($summary['invoice_count'] ?? 0);

    // Monthly trend baseline (last 12 months) unless filters provided
    $trendLabels = [];
    $trendConsumption = [];
    $trendCharges = [];

    if ($fromDate === '' && $toDate === '') {
        // Build 12-month keys
        $keys = [];
        $labelsDisp = [];
        $cursor = new DateTime('first day of this month');
        for ($i = 11; $i >= 0; $i--) {
            $ym = (clone $cursor)->modify("-{$i} month")->format('Y-m');
            $keys[] = $ym;
            $labelsDisp[] = DateTime::createFromFormat('Y-m', $ym)->format('M Y');
        }

        $rows = $db->fetchAll("
            SELECT DATE_FORMAT(i.issue_date, '%Y-%m') AS ym,
                   SUM(ii.qty) AS cons,
                   SUM(ii.total) AS amt
            FROM invoice_items ii
            JOIN invoices i ON i.id = ii.invoice_id
            JOIN leases l ON l.id = i.lease_id
            JOIN units u ON u.id = l.unit_id
            JOIN tenants t ON t.id = l.tenant_id
            JOIN users usr ON usr.id = t.user_id
            WHERE ii.kind = 'water' AND i.issue_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            GROUP BY ym
            ORDER BY ym
        ");

        $mapC = array_fill_keys($keys, 0.0);
        $mapA = array_fill_keys($keys, 0.0);
        foreach ($rows as $r) {
            $ym = $r['ym'];
            if (isset($mapC[$ym])) {
                $mapC[$ym] = (float)($r['cons'] ?? 0);
                $mapA[$ym] = (float)($r['amt'] ?? 0);
            }
        }
        $trendLabels = $labelsDisp;
        $trendConsumption = array_values($mapC);
        $trendCharges = array_values($mapA);
    } else {
        // Respect date filters and group by month in range
        $rows = $db->fetchAll("
            SELECT DATE_FORMAT(i.issue_date, '%Y-%m') AS ym,
                   SUM(ii.qty) AS cons,
                   SUM(ii.total) AS amt
            FROM invoice_items ii
            JOIN invoices i ON i.id = ii.invoice_id
            JOIN leases l ON l.id = i.lease_id
            JOIN units u ON u.id = l.unit_id
            JOIN tenants t ON t.id = l.tenant_id
            JOIN users usr ON usr.id = t.user_id
            $whereSql
            GROUP BY ym
            ORDER BY ym
        ", $params);
        foreach ($rows as $r) {
            $trendLabels[] = $r['ym'];
            $trendConsumption[] = (float)($r['cons'] ?? 0);
            $trendCharges[] = (float)($r['amt'] ?? 0);
        }
    }

    // Breakdown table based on selected grouping
    if ($group === 'unit') {
        $breakdown = $db->fetchAll("
            SELECT u.unit_code AS label, 
                   SUM(ii.qty) AS total_consumption, 
                   SUM(ii.total) AS total_charge,
                   COUNT(DISTINCT i.id) AS invoices
            FROM invoice_items ii
            JOIN invoices i ON i.id = ii.invoice_id
            JOIN leases l ON l.id = i.lease_id
            JOIN units u ON u.id = l.unit_id
            JOIN tenants t ON t.id = l.tenant_id
            JOIN users usr ON usr.id = t.user_id
            $whereSql
            GROUP BY u.unit_code
            ORDER BY total_charge DESC, u.unit_code
        ", $params);
        $breakdownTitle = 'By Unit';
    } elseif ($group === 'tenant') {
        $breakdown = $db->fetchAll("
            SELECT usr.name AS label, 
                   SUM(ii.qty) AS total_consumption, 
                   SUM(ii.total) AS total_charge,
                   COUNT(DISTINCT i.id) AS invoices
            FROM invoice_items ii
            JOIN invoices i ON i.id = ii.invoice_id
            JOIN leases l ON l.id = i.lease_id
            JOIN units u ON u.id = l.unit_id
            JOIN tenants t ON t.id = l.tenant_id
            JOIN users usr ON usr.id = t.user_id
            $whereSql
            GROUP BY usr.id
            ORDER BY total_charge DESC, usr.name
        ", $params);
        $breakdownTitle = 'By Tenant';
    } else {
        // month
        $breakdown = $db->fetchAll("
            SELECT DATE_FORMAT(i.issue_date, '%Y-%m') AS label, 
                   SUM(ii.qty) AS total_consumption, 
                   SUM(ii.total) AS total_charge,
                   COUNT(DISTINCT i.id) AS invoices
            FROM invoice_items ii
            JOIN invoices i ON i.id = ii.invoice_id
            JOIN leases l ON l.id = i.lease_id
            JOIN units u ON u.id = l.unit_id
            JOIN tenants t ON t.id = l.tenant_id
            JOIN users usr ON usr.id = t.user_id
            $whereSql
            GROUP BY label
            ORDER BY label
        ", $params);
        $breakdownTitle = 'By Month';
    }

    // Detailed recent water charges (last 100 within filter)
    $details = $db->fetchAll("
        SELECT 
            i.invoice_no,
            i.status AS invoice_status,
            i.issue_date,
            u.unit_code,
            usr.name AS tenant_name,
            ii.qty AS consumption,
            ii.unit_price,
            ii.total AS charge
        FROM invoice_items ii
        JOIN invoices i ON i.id = ii.invoice_id
        JOIN leases l ON l.id = i.lease_id
        JOIN units u ON u.id = l.unit_id
        JOIN tenants t ON t.id = l.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
        ORDER BY i.issue_date DESC, i.id DESC
        LIMIT 100
    ", $params);

    // CSV export
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'water_summary_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        $out = fopen('php://output', 'w');
        // UTF-8 BOM
        fprintf($out, "\xEF\xBB\xBF");

        // Summary
        fputcsv($out, ['Summary']);
        fputcsv($out, ['Total Consumption (units)', number_format($totalConsumption, 2, '.', '')]);
        fputcsv($out, ['Total Charge', number_format($totalCharge, 2, '.', '')]);
        fputcsv($out, ['Invoice Count', (int)$invoiceCount]);

        // Breakdown
        fputcsv($out, []);
        fputcsv($out, [$breakdownTitle]);
        fputcsv($out, ['Label', 'Consumption (units)', 'Charge', 'Invoices']);
        foreach ($breakdown as $b) {
            fputcsv($out, [
                $b['label'],
                number_format((float)$b['total_consumption'], 2, '.', ''),
                number_format((float)$b['total_charge'], 2, '.', ''),
                (int)$b['invoices'],
            ]);
        }

        // Details
        fputcsv($out, []);
        fputcsv($out, ['Details']);
        fputcsv($out, ['Issue Date', 'Invoice No', 'Status', 'Unit', 'Tenant', 'Consumption (units)', 'Unit Price', 'Charge']);
        foreach ($details as $d) {
            fputcsv($out, [
                $d['issue_date'],
                $d['invoice_no'],
                ucfirst($d['invoice_status']),
                $d['unit_code'],
                $d['tenant_name'],
                number_format((float)$d['consumption'], 2, '.', ''),
                number_format((float)$d['unit_price'], 2, '.', ''),
                number_format((float)$d['charge'], 2, '.', ''),
            ]);
        }

        fclose($out);
        exit;
    }

} catch (Exception $e) {
    $error = 'Failed to load water summary: ' . $e->getMessage();
    $totalConsumption = 0.0;
    $totalCharge = 0.0;
    $invoiceCount = 0;
    $trendLabels = [];
    $trendConsumption = [];
    $trendCharges = [];
    $breakdown = [];
    $breakdownTitle = 'By Month';
    $details = [];
}

include __DIR__ . '/../views/header.php';
?>
<div class="container-fluid">
  <div class="row">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>

    <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
      <div class="d-flex justify-content-between align-items-center pt-3 pb-2 mb-4">
        <div>
          <h1 class="h2 mb-1">
            <i class="bi bi-droplet me-2 text-primary"></i>Water Billing Summary
          </h1>
          <p class="text-muted mb-0">Consumption and charges across units and tenants.</p>
        </div>
        <div class="btn-group">
          <a class="btn btn-sm btn-outline-success"
             href="?<?php
                $qs = $_GET;
                $qs['export'] = 'csv';
                echo htmlspecialchars(http_build_query($qs));
             ?>">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
          </a>
        </div>
      </div>

      <?php displayFlashMessage(); ?>
      <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <form class="row g-2 mb-3" method="get" action="">
        <div class="col-md-3">
          <input type="date" class="form-control" name="from" value="<?php echo htmlspecialchars($fromDate); ?>" placeholder="From date">
        </div>
        <div class="col-md-3">
          <input type="date" class="form-control" name="to" value="<?php echo htmlspecialchars($toDate); ?>" placeholder="To date">
        </div>
        <div class="col-md-3">
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search unit or tenant">
          </div>
        </div>
        <div class="col-md-2">
          <select class="form-select" name="group">
            <option value="month" <?php echo $group==='month'?'selected':''; ?>>Group: Month</option>
            <option value="unit" <?php echo $group==='unit'?'selected':''; ?>>Group: Unit</option>
            <option value="tenant" <?php echo $group==='tenant'?'selected':''; ?>>Group: Tenant</option>
          </select>
        </div>
        <div class="col-md-1 d-grid">
          <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
        </div>
      </form>

      <!-- KPI Cards -->
      <div class="row mb-4">
        <div class="col-xl-4 col-md-6 mb-4">
          <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Consumption</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo number_format((float)$totalConsumption, 2); ?> units</div>
                <small class="text-muted">Within filters</small>
              </div>
              <i class="bi bi-speedometer2 fa-2x text-primary"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-4 col-md-6 mb-4">
          <div class="card border-left-success shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Charges</div>
                <div class="h5 mb-0 font-weight-bold">₱<?php echo number_format((float)$totalCharge, 2); ?></div>
                <small class="text-muted">Billed water charges</small>
              </div>
              <i class="bi bi-wallet2 fa-2x text-success"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-4 col-md-6 mb-4">
          <div class="card border-left-info shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Invoices</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo (int)$invoiceCount; ?></div>
                <small class="text-muted">Water invoice count</small>
              </div>
              <i class="bi bi-receipt fa-2x text-info"></i>
            </div>
          </div>
        </div>
      </div>

      <!-- Charts -->
      <div class="row mb-4">
        <div class="col-lg-8">
          <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Water Trend</h6></div>
            <div class="card-body">
              <div style="height:300px">
                <canvas id="waterTrend"></canvas>
              </div>
            </div>
          </div>
        </div>
        <div class="col-lg-4">
          <div class="alert alert-info h-100">
            <i class="bi bi-info-circle me-1"></i>
            Consumption uses invoice items (kind = water). Charges are qty × rate at invoice time.
          </div>
        </div>
      </div>

      <!-- Breakdown -->
      <div class="card shadow mb-4">
        <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Breakdown — <?php echo htmlspecialchars($breakdownTitle); ?></h6></div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-sm table-striped mb-0">
              <thead class="table-light">
                <tr>
                  <th>Label</th>
                  <th class="text-end">Consumption (units)</th>
                  <th class="text-end">Charge</th>
                  <th class="text-end">Invoices</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($breakdown)): ?>
                  <tr><td colspan="4" class="text-center text-muted py-3">No data</td></tr>
                <?php else: ?>
                  <?php foreach ($breakdown as $b): ?>
                    <tr>
                      <td><?php echo htmlspecialchars($b['label']); ?></td>
                      <td class="text-end"><?php echo number_format((float)$b['total_consumption'], 2); ?></td>
                      <td class="text-end">₱<?php echo number_format((float)$b['total_charge'], 2); ?></td>
                      <td class="text-end"><?php echo (int)$b['invoices']; ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Details -->
      <div class="card shadow">
        <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Recent Water Charges (max 100)</h6></div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-striped table-hover mb-0 align-middle">
              <thead class="table-light">
                <tr>
                  <th>Issue Date</th>
                  <th>Invoice No</th>
                  <th>Status</th>
                  <th>Unit</th>
                  <th>Tenant</th>
                  <th class="text-end">Consumption</th>
                  <th class="text-end">Unit Price</th>
                  <th class="text-end">Charge</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($details)): ?>
                  <tr><td colspan="8" class="text-center text-muted py-4">No records found</td></tr>
                <?php else: ?>
                  <?php foreach ($details as $d): ?>
                    <tr>
                      <td><?php echo htmlspecialchars(formatDate($d['issue_date'])); ?></td>
                      <td><span class="badge bg-secondary"><?php echo htmlspecialchars($d['invoice_no']); ?></span></td>
                      <td><?php echo getStatusBadge($d['invoice_status']); ?></td>
                      <td><?php echo htmlspecialchars($d['unit_code']); ?></td>
                      <td><?php echo htmlspecialchars($d['tenant_name']); ?></td>
                      <td class="text-end"><?php echo number_format((float)$d['consumption'], 2); ?> u</td>
                      <td class="text-end">₱<?php echo number_format((float)$d['unit_price'], 2); ?></td>
                      <td class="text-end fw-bold">₱<?php echo number_format((float)$d['charge'], 2); ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="mt-3">
        <a href="<?php echo SITE_URL; ?>reports.php" class="btn btn-outline-secondary btn-sm">
          <i class="bi bi-arrow-left me-1"></i>Back to Reports
        </a>
      </div>
    </main>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function(){
  const labels = <?php echo json_encode($trendLabels); ?>;
  const cons = <?php echo json_encode(array_map('floatval', $trendConsumption)); ?>;
  const charges = <?php echo json_encode(array_map('floatval', $trendCharges)); ?>;

  const ctx = document.getElementById('waterTrend') ? document.getElementById('waterTrend').getContext('2d') : null;
  if (ctx) {
    new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          type: 'bar',
          label: 'Consumption (units)',
          data: cons,
          backgroundColor: 'rgba(54, 162, 235, 0.8)',
          borderColor: 'rgba(54, 162, 235, 1)',
          borderWidth: 1,
          yAxisID: 'y'
        },{
          type: 'line',
          label: 'Charges',
          data: charges,
          borderColor: '#1cc88a',
          backgroundColor: 'rgba(28, 200, 138, 0.1)',
          tension: 0.3,
          fill: true,
          yAxisID: 'y1'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } },
        scales: {
          y: { beginAtZero: true, position: 'left', title: { display: true, text: 'Units' } },
          y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: '₱' } }
        }
      }
    });
  }
})();
</script>

<style>
.table thead th { text-transform: uppercase; font-size: 0.85rem; }
.border-left-primary { border-left: 4px solid #4e73df !important; }
.border-left-success { border-left: 4px solid #1cc88a !important; }
.border-left-info { border-left: 4px solid #36b9cc !important; }
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>