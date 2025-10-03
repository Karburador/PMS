<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Maintenance Summary';

// Filters
$status = $_GET['status'] ?? 'all'; // all|open|in_progress|resolved|closed
$priority = $_GET['priority'] ?? 'all'; // all|low|normal|high
$q = trim($_GET['q'] ?? '');
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$validStatuses = ['open','in_progress','resolved','closed','all'];
$validPriorities = ['low','normal','high','all'];
if (!in_array($status, $validStatuses, true)) $status = 'all';
if (!in_array($priority, $validPriorities, true)) $priority = 'all';

// Normalize dates
$fromDate = $from !== '' ? date('Y-m-d', strtotime($from)) : '';
$toDate = $to !== '' ? date('Y-m-d', strtotime($to)) : '';

// Build conditions
$conds = [];
$params = [];

if ($status !== 'all') { $conds[] = "mr.status = ?"; $params[] = $status; }
if ($priority !== 'all') { $conds[] = "mr.priority = ?"; $params[] = $priority; }
if ($fromDate !== '') { $conds[] = "DATE(mr.created_at) >= ?"; $params[] = $fromDate; }
if ($toDate !== '') { $conds[] = "DATE(mr.created_at) <= ?"; $params[] = $toDate; }
if ($q !== '') {
    $conds[] = "(mr.title LIKE ? OR mr.category LIKE ? OR u.unit_code LIKE ? OR usr.name LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = count($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

try {
    $db = Database::getInstance();

    // Status distribution (ignore filters for headline? Use filters to reflect current view)
    $statusRows = $db->fetchAll("
        SELECT mr.status, COUNT(*) AS cnt
        FROM maintenance_requests mr
        JOIN units u ON u.id = mr.unit_id
        JOIN tenants t ON t.id = mr.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
        GROUP BY mr.status
    ", $params);
    $statusCounts = ['open' => 0, 'in_progress' => 0, 'resolved' => 0, 'closed' => 0];
    foreach ($statusRows as $r) {
        $k = $r['status'];
        if (isset($statusCounts[$k])) $statusCounts[$k] = (int)$r['cnt'];
    }
    $totalTickets = array_sum($statusCounts);

    // Priority distribution
    $priorityRows = $db->fetchAll("
        SELECT mr.priority, COUNT(*) AS cnt
        FROM maintenance_requests mr
        JOIN units u ON u.id = mr.unit_id
        JOIN tenants t ON t.id = mr.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
        GROUP BY mr.priority
    ", $params);
    $priorityCounts = ['low' => 0, 'normal' => 0, 'high' => 0];
    foreach ($priorityRows as $r) {
        $k = $r['priority'];
        if (isset($priorityCounts[$k])) $priorityCounts[$k] = (int)$r['cnt'];
    }

    // Top categories
    $topCategories = $db->fetchAll("
        SELECT mr.category, COUNT(*) AS cnt
        FROM maintenance_requests mr
        JOIN units u ON u.id = mr.unit_id
        JOIN tenants t ON t.id = mr.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
        GROUP BY mr.category
        ORDER BY cnt DESC
        LIMIT 10
    ", $params);

    // Average resolution time (in days) for resolved/closed within filters
    $avgResRow = $db->fetch("
        SELECT AVG(TIMESTAMPDIFF(DAY, mr.created_at, mr.updated_at)) AS avg_days
        FROM maintenance_requests mr
        JOIN units u ON u.id = mr.unit_id
        JOIN tenants t ON t.id = mr.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
        " . (count($conds) ? " AND " : "WHERE ") . " mr.status IN ('resolved','closed')
    ", $params);
    $avgResolutionDays = (float)($avgResRow['avg_days'] ?? 0);

    // Detailed list with aging
    $rows = $db->fetchAll("
        SELECT
            mr.id,
            mr.title,
            mr.category,
            mr.priority,
            mr.status,
            mr.created_at,
            mr.updated_at,
            u.unit_code,
            usr.name AS tenant_name,
            CASE
                WHEN mr.status IN ('resolved','closed') THEN TIMESTAMPDIFF(DAY, mr.created_at, mr.updated_at)
                ELSE TIMESTAMPDIFF(DAY, mr.created_at, NOW())
            END AS age_days
        FROM maintenance_requests mr
        JOIN units u ON u.id = mr.unit_id
        JOIN tenants t ON t.id = mr.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
        ORDER BY 
            FIELD(mr.status,'open','in_progress','resolved','closed'), 
            mr.priority DESC,
            mr.created_at ASC
    ", $params);

    // CSV export
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'maintenance_summary_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel
        fprintf($out, "\xEF\xBB\xBF");

        // Summary section
        fputcsv($out, ['Summary']);
        fputcsv($out, ['Total Tickets', $totalTickets]);
        fputcsv($out, ['Open', $statusCounts['open']]);
        fputcsv($out, ['In Progress', $statusCounts['in_progress']]);
        fputcsv($out, ['Resolved', $statusCounts['resolved']]);
        fputcsv($out, ['Closed', $statusCounts['closed']]);
        fputcsv($out, ['Average Resolution Days (Resolved/Closed)', number_format($avgResolutionDays, 2, '.', '')]);

        fputcsv($out, []);
        fputcsv($out, ['Top Categories']);
        fputcsv($out, ['Category','Count']);
        foreach ($topCategories as $c) {
            fputcsv($out, [$c['category'], (int)$c['cnt']]);
        }

        fputcsv($out, []);
        fputcsv($out, ['Details']);
        fputcsv($out, ['ID','Title','Category','Priority','Status','Unit','Tenant','Created At','Updated At','Age Days']);
        foreach ($rows as $r) {
            fputcsv($out, [
                (int)$r['id'],
                $r['title'],
                $r['category'],
                ucfirst($r['priority']),
                ucfirst(str_replace('_',' ',$r['status'])),
                $r['unit_code'],
                $r['tenant_name'],
                $r['created_at'],
                $r['updated_at'],
                (int)$r['age_days']
            ]);
        }

        fclose($out);
        exit;
    }

} catch (Exception $e) {
    $error = 'Failed to load maintenance summary: ' . $e->getMessage();
    $statusCounts = ['open'=>0,'in_progress'=>0,'resolved'=>0,'closed'=>0];
    $priorityCounts = ['low'=>0,'normal'=>0,'high'=>0];
    $topCategories = [];
    $avgResolutionDays = 0;
    $rows = [];
    $totalTickets = 0;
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
            <i class="bi bi-tools me-2 text-secondary"></i>Maintenance Summary
          </h1>
          <p class="text-muted mb-0">Ticket volumes, categories, priorities, and SLA aging.</p>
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
          <select class="form-select" name="status">
            <option value="all" <?php echo $status==='all'?'selected':''; ?>>All Statuses</option>
            <option value="open" <?php echo $status==='open'?'selected':''; ?>>Open</option>
            <option value="in_progress" <?php echo $status==='in_progress'?'selected':''; ?>>In Progress</option>
            <option value="resolved" <?php echo $status==='resolved'?'selected':''; ?>>Resolved</option>
            <option value="closed" <?php echo $status==='closed'?'selected':''; ?>>Closed</option>
          </select>
        </div>
        <div class="col-md-3">
          <select class="form-select" name="priority">
            <option value="all" <?php echo $priority==='all'?'selected':''; ?>>All Priorities</option>
            <option value="low" <?php echo $priority==='low'?'selected':''; ?>>Low</option>
            <option value="normal" <?php echo $priority==='normal'?'selected':''; ?>>Normal</option>
            <option value="high" <?php echo $priority==='high'?'selected':''; ?>>High</option>
          </select>
        </div>
        <div class="col-md-2">
          <input type="date" class="form-control" name="from" value="<?php echo htmlspecialchars($fromDate); ?>" placeholder="From">
        </div>
        <div class="col-md-2">
          <input type="date" class="form-control" name="to" value="<?php echo htmlspecialchars($toDate); ?>" placeholder="To">
        </div>
        <div class="col-md-2">
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search title, category, unit, tenant">
          </div>
        </div>
        <div class="col-12 col-md-2 d-grid">
          <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
        </div>
      </form>

      <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Tickets</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo (int)$totalTickets; ?></div>
                <small class="text-muted">Within filters</small>
              </div>
              <i class="bi bi-clipboard-check fa-2x text-primary"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-warning shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Open</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo (int)$statusCounts['open']; ?></div>
                <small class="text-muted">Needs attention</small>
              </div>
              <i class="bi bi-exclamation-circle fa-2x text-warning"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-info shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">In Progress</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo (int)$statusCounts['in_progress']; ?></div>
                <small class="text-muted">Ongoing</small>
              </div>
              <i class="bi bi-arrow-repeat fa-2x text-info"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-success shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Avg Resolution</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo number_format($avgResolutionDays, 2); ?> days</div>
                <small class="text-muted">Resolved/Closed</small>
              </div>
              <i class="bi bi-clock-history fa-2x text-success"></i>
            </div>
          </div>
        </div>
      </div>

      <div class="row mb-4">
        <div class="col-lg-6">
          <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Status Distribution</h6></div>
            <div class="card-body">
              <div style="height:280px"><canvas id="statusChart"></canvas></div>
            </div>
          </div>
        </div>
        <div class="col-lg-6">
          <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Priority Distribution</h6></div>
            <div class="card-body">
              <div style="height:280px"><canvas id="priorityChart"></canvas></div>
            </div>
          </div>
        </div>
      </div>

      <div class="card shadow">
        <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Top Categories</h6></div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-sm table-striped mb-0">
              <thead class="table-light">
                <tr>
                  <th>Category</th>
                  <th class="text-end">Count</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($topCategories)): ?>
                  <tr><td colspan="2" class="text-center text-muted py-3">No data</td></tr>
                <?php else: ?>
                  <?php foreach ($topCategories as $c): ?>
                    <tr>
                      <td><?php echo htmlspecialchars($c['category']); ?></td>
                      <td class="text-end"><?php echo (int)$c['cnt']; ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="card shadow mt-4">
        <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Tickets</h6></div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-striped table-hover mb-0 align-middle">
              <thead class="table-light">
                <tr>
                  <th>ID</th>
                  <th>Title</th>
                  <th>Category</th>
                  <th>Priority</th>
                  <th>Status</th>
                  <th>Unit</th>
                  <th>Tenant</th>
                  <th>Created</th>
                  <th>Updated</th>
                  <th class="text-end">Age (days)</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($rows)): ?>
                  <tr><td colspan="10" class="text-center text-muted py-4">No records found</td></tr>
                <?php else: ?>
                  <?php foreach ($rows as $r): ?>
                    <tr>
                      <td><?php echo (int)$r['id']; ?></td>
                      <td><?php echo htmlspecialchars($r['title']); ?></td>
                      <td><?php echo htmlspecialchars($r['category']); ?></td>
                      <td><span class="badge bg-<?php echo $r['priority']==='high'?'danger':($r['priority']==='normal'?'primary':'secondary'); ?>"><?php echo ucfirst($r['priority']); ?></span></td>
                      <td><?php echo getStatusBadge($r['status']); ?></td>
                      <td><?php echo htmlspecialchars($r['unit_code']); ?></td>
                      <td><?php echo htmlspecialchars($r['tenant_name']); ?></td>
                      <td><?php echo htmlspecialchars(formatDateTime($r['created_at'])); ?></td>
                      <td><?php echo htmlspecialchars(formatDateTime($r['updated_at'])); ?></td>
                      <td class="text-end <?php echo ((int)$r['age_days'] > 7 && $r['status'] !== 'resolved' && $r['status'] !== 'closed') ? 'text-danger fw-bold':''; ?>">
                        <?php echo (int)$r['age_days']; ?>
                      </td>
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
  const statusData = [
    <?php echo (int)$statusCounts['open']; ?>,
    <?php echo (int)$statusCounts['in_progress']; ?>,
    <?php echo (int)$statusCounts['resolved']; ?>,
    <?php echo (int)$statusCounts['closed']; ?>
  ];
  const statusCtx = document.getElementById('statusChart') ? document.getElementById('statusChart').getContext('2d') : null;
  if (statusCtx) {
    new Chart(statusCtx, {
      type: 'doughnut',
      data: {
        labels: ['Open','In Progress','Resolved','Closed'],
        datasets: [{ data: statusData, backgroundColor: ['#dc3545','#0dcaf0','#198754','#6c757d'], borderWidth: 0 }]
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });
  }

  const prData = [
    <?php echo (int)$priorityCounts['low']; ?>,
    <?php echo (int)$priorityCounts['normal']; ?>,
    <?php echo (int)$priorityCounts['high']; ?>
  ];
  const prCtx = document.getElementById('priorityChart') ? document.getElementById('priorityChart').getContext('2d') : null;
  if (prCtx) {
    new Chart(prCtx, {
      type: 'bar',
      data: {
        labels: ['Low','Normal','High'],
        datasets: [{ data: prData, backgroundColor: ['#6c757d','#0d6efd','#dc3545'] }]
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
  }
})();
</script>

<style>
.table thead th { text-transform: uppercase; font-size: 0.85rem; }
.border-left-primary { border-left: 4px solid #4e73df !important; }
.border-left-success { border-left: 4px solid #1cc88a !important; }
.border-left-warning { border-left: 4px solid #f6c23e !important; }
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>