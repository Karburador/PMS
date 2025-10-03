<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Lease Expiry Pipeline';

// Filters
$days = isset($_GET['days']) ? (int)$_GET['days'] : 60; // default next 60 days
if ($days <= 0) { $days = 60; }

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

// Compute date range
$today = (new DateTime('today'))->format('Y-m-d');
$fromDate = $from !== '' ? date('Y-m-d', strtotime($from)) : $today;
$toDate = $to !== '' ? date('Y-m-d', strtotime($to)) : (new DateTime($today))->modify("+{$days} day")->format('Y-m-d');

// Build conditions
$conds = ["l.status = 'active'"];
$params = [];

$conds[] = "l.end_date BETWEEN ? AND ?";
$params[] = $fromDate;
$params[] = $toDate;

// Handle manual lease expiration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'expire_lease') {
    $leaseId = intval($_POST['lease_id'] ?? 0);
    
    if ($leaseId > 0) {
        try {
            $db = Database::getInstance();
            $db->beginTransaction();
            
            // Get lease details
            $lease = $db->fetch("
                SELECT l.*, u.unit_code, usr.name as tenant_name, usr.email as tenant_email
                FROM leases l
                JOIN units u ON l.unit_id = u.id
                JOIN tenants t ON l.tenant_id = t.id
                JOIN users usr ON t.user_id = usr.id
                WHERE l.id = ? AND l.status = 'active'
            ", [$leaseId]);
            
            if ($lease) {
                // Update lease status to expired
                $db->query("
                    UPDATE leases 
                    SET status = 'expired', updated_at = NOW()
                    WHERE id = ?
                ", [$leaseId]);
                
                // Log the action
                logAction(
                    $_SESSION['user_id'] ?? null,
                    'lease_expired_manual', 
                    'lease', 
                    $leaseId, 
                    "Lease manually expired for tenant {$lease['tenant_name']} in unit {$lease['unit_code']}"
                );
                
                // Send notification to tenant
                $emailMessage = "Your lease for unit {$lease['unit_code']} has been marked as expired.\n\n";
                $emailMessage .= "Please contact the property management to discuss renewal or move-out procedures.\n\n";
                $emailMessage .= "If you have any questions, please contact us immediately.";
                
                notifyUser(
                    $lease['user_id'],
                    "Lease Expired - Action Required",
                    $emailMessage,
                    true
                );
                
                setFlashMessage('success', "Lease for {$lease['tenant_name']} ({$lease['unit_code']}) has been marked as expired.");
            } else {
                setFlashMessage('error', 'Lease not found or already expired.');
            }
            
            $db->commit();
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            setFlashMessage('error', 'Error expiring lease: ' . $e->getMessage());
        }
        
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Optional search
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $conds[] = "(u.unit_code LIKE ? OR usr.name LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}

$whereSql = 'WHERE ' . implode(' AND ', $conds);

try {
    $db = Database::getInstance();

    // Detailed list
    $rows = $db->fetchAll("
        SELECT
            l.id AS lease_id,
            l.start_date,
            l.end_date,
            l.rent_amount,
            u.unit_code,
            usr.name AS tenant_name,
            DATEDIFF(l.end_date, CURDATE()) AS days_to_expiry
        FROM leases l
        JOIN units u ON u.id = l.unit_id
        JOIN tenants t ON t.id = l.tenant_id
        JOIN users usr ON usr.id = t.user_id
        $whereSql
        ORDER BY l.end_date ASC, u.unit_code ASC
    ", $params);

    // Summary by month
    $summary = $db->fetchAll("
        SELECT DATE_FORMAT(l.end_date, '%Y-%m') AS ym, COUNT(*) AS expiring
        FROM leases l
        $whereSql
        GROUP BY ym
        ORDER BY ym
    ", $params);

    $monthLabels = array_map(function($r){ return $r['ym']; }, $summary);
    $monthCounts = array_map(function($r){ return (int)$r['expiring']; }, $summary);

    // Get expired leases (end_date < today and status = 'active')
    $expiredLeases = $db->fetchAll("
        SELECT
            l.id AS lease_id,
            l.start_date,
            l.end_date,
            l.rent_amount,
            u.unit_code,
            usr.name AS tenant_name,
            DATEDIFF(CURDATE(), l.end_date) AS days_expired
        FROM leases l
        JOIN units u ON u.id = l.unit_id
        JOIN tenants t ON t.id = l.tenant_id
        JOIN users usr ON usr.id = t.user_id
        WHERE l.status = 'active' AND l.end_date < CURDATE()
        ORDER BY l.end_date ASC, u.unit_code ASC
    ");

    // CSV export
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'lease_expiry_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel
        fprintf($out, "\xEF\xBB\xBF");

        fputcsv($out, ['Unit', 'Tenant', 'Lease Start', 'Lease End', 'Days to Expiry', 'Monthly Rent']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['unit_code'],
                $r['tenant_name'],
                $r['start_date'],
                $r['end_date'],
                (int)$r['days_to_expiry'],
                number_format((float)$r['rent_amount'], 2, '.', ''),
            ]);
        }

        // Summary
        fputcsv($out, []);
        fputcsv($out, ['Summary by Month']);
        fputcsv($out, ['Month', 'Expiring Count']);
        foreach ($summary as $s) {
            fputcsv($out, [$s['ym'], (int)$s['expiring']]);
        }

        fclose($out);
        exit;
    }

} catch (Exception $e) {
    $error = 'Failed to load lease expiry pipeline: ' . $e->getMessage();
    $rows = [];
    $monthLabels = [];
    $monthCounts = [];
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
            <i class="bi bi-calendar-event me-2 text-info"></i>Lease Expiry Pipeline
          </h1>
          <p class="text-muted mb-0">Active leases ending within the selected date range.</p>
        </div>
        <div>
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
          <input type="date" class="form-control" name="from" value="<?php echo htmlspecialchars($fromDate); ?>" placeholder="From">
        </div>
        <div class="col-md-3">
          <input type="date" class="form-control" name="to" value="<?php echo htmlspecialchars($toDate); ?>" placeholder="To">
        </div>
        <div class="col-md-3">
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-clock"></i></span>
            <input type="number" min="1" class="form-control" name="days" value="<?php echo (int)($days); ?>" placeholder="Days ahead">
          </div>
        </div>
        <div class="col-md-3">
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search unit or tenant">
          </div>
        </div>
        <div class="col-12 col-md-2 d-grid mt-2">
          <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
        </div>
      </form>

      <div class="row mb-4">
        <div class="col-lg-7">
          <div class="card shadow h-100">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Expirations by Month</h6></div>
            <div class="card-body">
              <div style="height:300px">
                <canvas id="expiryChart"></canvas>
              </div>
            </div>
          </div>
        </div>
        <div class="col-lg-5">
          <div class="alert alert-info h-100">
            <i class="bi bi-info-circle me-1"></i>
            Track upcoming expirations to engage tenants for renewals or prepare units for vacancy turnover.
          </div>
        </div>
      </div>

      <?php if (!empty($expiredLeases)): ?>
      <div class="card shadow mb-4">
        <div class="card-header bg-danger text-white">
          <h6 class="m-0 font-weight-bold">
            <i class="bi bi-exclamation-triangle me-2"></i>Expired Leases (Action Required)
          </h6>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-striped table-hover mb-0 align-middle">
              <thead class="table-light">
                <tr>
                  <th>Unit</th>
                  <th>Tenant</th>
                  <th>Start</th>
                  <th>End</th>
                  <th class="text-end">Days Expired</th>
                  <th class="text-end">Monthly Rent</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($expiredLeases as $r): ?>
                  <tr>
                    <td><strong><?php echo htmlspecialchars($r['unit_code']); ?></strong></td>
                    <td><?php echo htmlspecialchars($r['tenant_name']); ?></td>
                    <td><?php echo htmlspecialchars(formatDate($r['start_date'])); ?></td>
                    <td><?php echo htmlspecialchars(formatDate($r['end_date'])); ?></td>
                    <td class="text-end text-danger">
                      <strong><?php echo (int)$r['days_expired']; ?></strong>
                    </td>
                    <td class="text-end">₱<?php echo number_format((float)$r['rent_amount'], 2); ?></td>
                    <td class="text-center">
                      <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to mark this lease as expired? This will notify the tenant.')">
                        <input type="hidden" name="action" value="expire_lease">
                        <input type="hidden" name="lease_id" value="<?php echo $r['lease_id']; ?>">
                        <button type="submit" class="btn btn-sm btn-warning">
                          <i class="bi bi-calendar-x me-1"></i>Mark as Expired
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <div class="card shadow">
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-striped table-hover mb-0 align-middle">
              <thead class="table-light">
                <tr>
                  <th>Unit</th>
                  <th>Tenant</th>
                  <th>Start</th>
                  <th>End</th>
                  <th class="text-end">Days to Expiry</th>
                  <th class="text-end">Monthly Rent</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($rows)): ?>
                  <tr><td colspan="6" class="text-center text-muted py-4">No leases expiring in the selected range</td></tr>
                <?php else: ?>
                  <?php foreach ($rows as $r): ?>
                    <tr>
                      <td><strong><?php echo htmlspecialchars($r['unit_code']); ?></strong></td>
                      <td><?php echo htmlspecialchars($r['tenant_name']); ?></td>
                      <td><?php echo htmlspecialchars(formatDate($r['start_date'])); ?></td>
                      <td><?php echo htmlspecialchars(formatDate($r['end_date'])); ?></td>
                      <td class="text-end <?php echo ((int)$r['days_to_expiry'] <= 15 ? 'text-danger' : ''); ?>">
                        <?php echo (int)$r['days_to_expiry']; ?>
                      </td>
                      <td class="text-end">₱<?php echo number_format((float)$r['rent_amount'], 2); ?></td>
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
(function() {
  const labels = <?php echo json_encode($monthLabels); ?>;
  const data = <?php echo json_encode($monthCounts); ?>;
  const ctx = document.getElementById('expiryChart') ? document.getElementById('expiryChart').getContext('2d') : null;
  if (ctx) {
    new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          label: 'Expiring Leases',
          data,
          backgroundColor: 'rgba(78, 115, 223, 0.8)',
          borderColor: 'rgba(78, 115, 223, 1)',
          borderWidth: 1
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
      }
    });
  }
})();
</script>

<style>
.table thead th { text-transform: uppercase; font-size: 0.85rem; }
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>