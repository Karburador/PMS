<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Occupancy & Vacancy';

// Filters
$status = $_GET['status'] ?? 'all'; // all|occupied|available
if (!in_array($status, ['all','occupied','available'], true)) {
    $status = 'all';
}
$q = trim($_GET['q'] ?? '');

// Build conditions
$conds = [];
$params = [];

if ($status !== 'all') {
    $conds[] = "u.status = ?";
    $params[] = $status;
}
if ($q !== '') {
    // Search by unit or tenant (if any active lease)
    $conds[] = "(u.unit_code LIKE ? OR usr.name LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}

$whereSql = count($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

try {
    $db = Database::getInstance();

    // Headline stats (overall, not filtered)
    $head = $db->fetch("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) AS occupied
        FROM units
    ");
    $totalUnits = (int)($head['total'] ?? 0);
    $occupiedUnits = (int)($head['occupied'] ?? 0);
    $availableUnits = max(0, $totalUnits - $occupiedUnits);
    $occupancyRate = $totalUnits > 0 ? round(($occupiedUnits / $totalUnits) * 100, 1) : 0.0;

    // Details list (with active tenant if occupied)
    // Join to active lease and tenant (if any)
    $rows = $db->fetchAll("
        SELECT
            u.id,
            u.unit_code,
            u.monthly_rent,
            u.status,
            l.id AS lease_id,
            l.start_date,
            l.end_date,
            usr.name AS tenant_name
        FROM units u
        LEFT JOIN leases l
            ON l.unit_id = u.id AND l.status = 'active'
        LEFT JOIN tenants t
            ON t.id = l.tenant_id
        LEFT JOIN users usr
            ON usr.id = t.user_id
        $whereSql
        ORDER BY u.status DESC, u.unit_code ASC
    ", $params);

    // Aggregates (filtered view)
    $agg = [
        'count_occupied' => 0,
        'count_available' => 0,
        'rent_occupied' => 0.0,
        'rent_available' => 0.0,
        'rent_total' => 0.0,
    ];
    foreach ($rows as $r) {
        $rent = (float)($r['monthly_rent'] ?? 0.0);
        $agg['rent_total'] += $rent;
        if (($r['status'] ?? '') === 'occupied') {
            $agg['count_occupied']++;
            $agg['rent_occupied'] += $rent;
        } else {
            $agg['count_available']++;
            $agg['rent_available'] += $rent;
        }
    }

    // CSV export
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'occupancy_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel
        fprintf($out, "\xEF\xBB\xBF");

        fputcsv($out, ['Unit', 'Status', 'Monthly Rent', 'Tenant', 'Lease Start', 'Lease End']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['unit_code'],
                strtoupper($r['status']),
                number_format((float)$r['monthly_rent'], 2, '.', ''),
                $r['tenant_name'] ?? '',
                $r['start_date'] ?? '',
                $r['end_date'] ?? '',
            ]);
        }

        fputcsv($out, []);
        fputcsv($out, ['Summary (Filtered View)']);
        fputcsv($out, ['Occupied Units', (int)$agg['count_occupied']]);
        fputcsv($out, ['Available Units', (int)$agg['count_available']]);
        fputcsv($out, ['Total Monthly Rent (All Listed Units)', number_format($agg['rent_total'], 2, '.', '')]);
        fputcsv($out, ['Monthly Rent (Occupied)', number_format($agg['rent_occupied'], 2, '.', '')]);
        fputcsv($out, ['Monthly Rent (Available)', number_format($agg['rent_available'], 2, '.', '')]);

        fclose($out);
        exit;
    }

} catch (Exception $e) {
    $error = 'Failed to load occupancy report: ' . $e->getMessage();
    $totalUnits = $occupiedUnits = $availableUnits = 0;
    $occupancyRate = 0.0;
    $rows = [];
    $agg = ['count_occupied' => 0, 'count_available' => 0, 'rent_occupied' => 0.0, 'rent_available' => 0.0, 'rent_total' => 0.0];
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
            <i class="bi bi-building-check me-2 text-primary"></i>Occupancy & Vacancy
          </h1>
          <p class="text-muted mb-0">Snapshot of unit utilization and potential monthly rent.</p>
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

      <!-- Headline KPIs (overall) -->
      <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Occupancy Rate</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo number_format($occupancyRate, 1); ?>%</div>
                <small class="text-muted"><?php echo $occupiedUnits; ?> of <?php echo $totalUnits; ?> units</small>
              </div>
              <i class="bi bi-houses-fill fa-2x text-primary"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-success shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Occupied</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo (int)$occupiedUnits; ?></div>
                <small class="text-muted">Units currently leased</small>
              </div>
              <i class="bi bi-person-square fa-2x text-success"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-warning shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Available</div>
                <div class="h5 mb-0 font-weight-bold"><?php echo (int)$availableUnits; ?></div>
                <small class="text-muted">Units ready to lease</small>
              </div>
              <i class="bi bi-door-open fa-2x text-warning"></i>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
          <div class="card border-left-info shadow h-100 py-2">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Potential Monthly Rent</div>
                <div class="h5 mb-0 font-weight-bold">₱<?php echo number_format((float)$agg['rent_total'], 2); ?></div>
                <small class="text-muted">Sum of listed units</small>
              </div>
              <i class="bi bi-wallet2 fa-2x text-info"></i>
            </div>
          </div>
        </div>
      </div>

      <!-- Filters -->
      <form class="row g-2 mb-3" method="get" action="">
        <div class="col-md-4">
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search unit or tenant">
          </div>
        </div>
        <div class="col-md-3">
          <select class="form-select" name="status">
            <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All</option>
            <option value="occupied" <?php echo $status === 'occupied' ? 'selected' : ''; ?>>Occupied</option>
            <option value="available" <?php echo $status === 'available' ? 'selected' : ''; ?>>Available</option>
          </select>
        </div>
        <div class="col-md-2 d-grid">
          <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
        </div>
      </form>

      <!-- Filtered aggregates -->
      <div class="row mb-3">
        <div class="col-lg-6">
          <div class="card shadow h-100">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold">Filtered Summary</h6></div>
            <div class="card-body">
              <div class="table-responsive">
                <table class="table table-sm mb-0">
                  <tbody>
                    <tr><th>Units (Occupied)</th><td class="text-end"><?php echo (int)$agg['count_occupied']; ?></td></tr>
                    <tr><th>Units (Available)</th><td class="text-end"><?php echo (int)$agg['count_available']; ?></td></tr>
                    <tr class="table-light"><th>Total Monthly Rent</th><td class="text-end fw-bold">₱<?php echo number_format((float)$agg['rent_total'], 2); ?></td></tr>
                    <tr><th>Monthly Rent (Occupied)</th><td class="text-end">₱<?php echo number_format((float)$agg['rent_occupied'], 2); ?></td></tr>
                    <tr><th>Monthly Rent (Available)</th><td class="text-end">₱<?php echo number_format((float)$agg['rent_available'], 2); ?></td></tr>
                  </tbody>
                </table>
              </div>
              <div class="mt-2 text-muted small">
                Note: Tenant and lease dates appear only for units with an active lease.
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Details table -->
      <div class="card shadow">
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-striped table-hover mb-0 align-middle">
              <thead class="table-light">
                <tr>
                  <th>Unit</th>
                  <th>Status</th>
                  <th class="text-end">Monthly Rent</th>
                  <th>Tenant (Active)</th>
                  <th>Lease Start</th>
                  <th>Lease End</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($rows)): ?>
                  <tr><td colspan="6" class="text-center text-muted py-4">No records found</td></tr>
                <?php else: ?>
                  <?php foreach ($rows as $r): ?>
                    <tr>
                      <td><strong><?php echo htmlspecialchars($r['unit_code']); ?></strong></td>
                      <td>
                        <?php
                          $badge = ($r['status'] === 'occupied') ? 'success' : 'secondary';
                        ?>
                        <span class="badge bg-<?php echo $badge; ?>"><?php echo ucfirst($r['status']); ?></span>
                      </td>
                      <td class="text-end">₱<?php echo number_format((float)$r['monthly_rent'], 2); ?></td>
                      <td><?php echo htmlspecialchars($r['tenant_name'] ?? ''); ?></td>
                      <td><?php echo !empty($r['start_date']) ? htmlspecialchars(formatDate($r['start_date'])) : ''; ?></td>
                      <td><?php echo !empty($r['end_date']) ? htmlspecialchars(formatDate($r['end_date'])) : ''; ?></td>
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

<style>
.table thead th { text-transform: uppercase; font-size: 0.85rem; }
.border-left-primary { border-left: 4px solid #4e73df !important; }
.border-left-success { border-left: 4px solid #1cc88a !important; }
.border-left-warning { border-left: 4px solid #f6c23e !important; }
.border-left-info { border-left: 4px solid #36b9cc !important; }
</style>

<?php include __DIR__ . '/../views/footer.php'; ?>