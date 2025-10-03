<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

requireAdmin();

$pageTitle = 'Rent Roll';

// Get filters
$status = $_GET['status'] ?? 'active';
if (!in_array($status, ['active', 'ended', 'all'], true)) {
    $status = 'active';
}
$q = trim($_GET['q'] ?? '');
$order = $_GET['order'] ?? 'unit'; // unit | tenant
if (!in_array($order, ['unit', 'tenant'], true)) {
    $order = 'unit';
}

// Build WHERE conditions
$where = [];
$params = [];

if ($status !== 'all') {
    $where[] = "l.status = ?";
    $params[] = $status;
}
if ($q !== '') {
    $where[] = "(u.unit_code LIKE ? OR usr.name LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}
$whereSql = count($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

// Sorting
$orderSql = $order === 'tenant' ? 'ORDER BY usr.name, u.unit_code' : 'ORDER BY u.unit_code, usr.name';

try {
    $db = Database::getInstance();

    $sql = "
        SELECT
            l.id AS lease_id,
            l.start_date,
            l.end_date,
            l.status,
            l.rent_amount,
            u.unit_code,
            usr.name AS tenant_name,
            COALESCE(inv.total_invoiced, 0) AS total_invoiced,
            COALESCE(pay.total_paid, 0) AS total_paid,
            COALESCE(wat.total_water, 0) AS total_water,
            COALESCE(pen.total_penalty, 0) AS total_penalty,
            GREATEST(COALESCE(inv.total_invoiced, 0) - COALESCE(pay.total_paid, 0), 0) AS balance
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        LEFT JOIN (
            SELECT i.lease_id, SUM(i.total_due) AS total_invoiced
            FROM invoices i
            GROUP BY i.lease_id
        ) inv ON inv.lease_id = l.id
        LEFT JOIN (
            SELECT p.lease_id, SUM(p.amount) AS total_paid
            FROM payments p
            GROUP BY p.lease_id
        ) pay ON pay.lease_id = l.id
        LEFT JOIN (
            SELECT i.lease_id, SUM(ii.total) AS total_water
            FROM invoice_items ii
            JOIN invoices i ON i.id = ii.invoice_id
            WHERE ii.kind = 'water'
            GROUP BY i.lease_id
        ) wat ON wat.lease_id = l.id
        LEFT JOIN (
            SELECT i.lease_id, SUM(ii.total) AS total_penalty
            FROM invoice_items ii
            JOIN invoices i ON i.id = ii.invoice_id
            WHERE ii.kind = 'penalty'
            GROUP BY i.lease_id
        ) pen ON pen.lease_id = l.id
        $whereSql
        $orderSql
    ";
    $rows = $db->fetchAll($sql, $params);

    // Totals
    $totals = [
        'rent_amount' => 0.0,
        'total_invoiced' => 0.0,
        'total_paid' => 0.0,
        'total_water' => 0.0,
        'total_penalty' => 0.0,
        'balance' => 0.0,
    ];
    foreach ($rows as $r) {
        $totals['rent_amount'] += (float)$r['rent_amount'];
        $totals['total_invoiced'] += (float)$r['total_invoiced'];
        $totals['total_paid'] += (float)$r['total_paid'];
        $totals['total_water'] += (float)($r['total_water'] ?? 0);
        $totals['total_penalty'] += (float)($r['total_penalty'] ?? 0);
        $totals['balance'] += (float)$r['balance'];
    }

    // CSV export
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'rent_roll_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel
        fprintf($out, "\xEF\xBB\xBF");

        fputcsv($out, [
            'Unit',
            'Tenant',
            'Lease Start',
            'Lease End',
            'Status',
            'Monthly Rent',
            'Water (Inv)',
            'Penalty (Inv)',
            'Total Invoiced',
            'Total Paid',
            'Balance'
        ]);
        
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['unit_code'],
                $r['tenant_name'],
                $r['start_date'],
                $r['end_date'],
                ucfirst($r['status']),
                number_format((float)$r['rent_amount'], 2, '.', ''),
                number_format((float)($r['total_water'] ?? 0), 2, '.', ''),
                number_format((float)($r['total_penalty'] ?? 0), 2, '.', ''),
                number_format((float)$r['total_invoiced'], 2, '.', ''),
                number_format((float)$r['total_paid'], 2, '.', ''),
                number_format((float)$r['balance'], 2, '.', ''),
            ]);
        }
        
        // Totals row
        fputcsv($out, [
            'TOTALS', '', '', '', '',
            number_format($totals['rent_amount'], 2, '.', ''),
            number_format($totals['total_water'], 2, '.', ''),
            number_format($totals['total_penalty'], 2, '.', ''),
            number_format($totals['total_invoiced'], 2, '.', ''),
            number_format($totals['total_paid'], 2, '.', ''),
            number_format($totals['balance'], 2, '.', ''),
        ]);

        fclose($out);
        exit;
    }
} catch (Exception $e) {
    $error = 'Failed to load rent roll: ' . $e->getMessage();
    $rows = [];
    $totals = ['rent_amount' => 0, 'total_invoiced' => 0, 'total_paid' => 0, 'balance' => 0];
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <div class="flex-1 flex flex-col overflow-hidden">
        <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-journal-text mr-2 text-primary-600"></i>
                        Rent Roll Report
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Current leases with monthly rent and outstanding balances</p>
                </div>
                <div class="mt-2 lg:mt-0 flex flex-col sm:flex-row gap-2">
                    <a href="?<?php
                        $qs = $_GET;
                        $qs['export'] = 'csv';
                        echo htmlspecialchars(http_build_query($qs));
                     ?>" class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                        <i class="bi bi-file-earmark-spreadsheet mr-1"></i>
                        Export CSV
                    </a>
                </div>
            </div>
        </div>

        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
            <?php if (!empty($error)): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4">
                    <i class="bi bi-exclamation-triangle mr-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Filters -->
        <div class="px-4 py-3 bg-white border-b border-gray-200">
            <form class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4" method="get" action="">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="bi bi-search text-gray-400"></i>
                        </div>
                        <input type="text" class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" 
                               name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search by unit or tenant">
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" name="status">
                        <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active Leases</option>
                        <option value="ended" <?php echo $status === 'ended' ? 'selected' : ''; ?>>Ended Leases</option>
                        <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Leases</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Sort By</label>
                    <select class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-sm" name="order">
                        <option value="unit" <?php echo $order === 'unit' ? 'selected' : ''; ?>>Unit</option>
                        <option value="tenant" <?php echo $order === 'tenant' ? 'selected' : ''; ?>>Tenant</option>
                    </select>
                </div>
                
                <div class="flex items-end">
                    <button type="submit" class="w-full inline-flex items-center justify-center px-4 py-2 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-funnel mr-2"></i>
                        Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Data Table -->
        <div class="px-4 py-4">
            <div class="bg-white shadow-sm rounded-lg border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Lease Start</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Lease End</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Monthly Rent</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Water (Inv)</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Penalty (Inv)</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Total Invoiced</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Total Paid</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="11" class="px-6 py-12 text-center text-gray-500">
                                        <div class="flex flex-col items-center">
                                            <i class="bi bi-inbox text-4xl text-gray-300 mb-2"></i>
                                            <p class="text-lg font-medium">No records found</p>
                                            <p class="text-sm">Try adjusting your filters to see more results</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r): ?>
                                    <tr class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                                <?php echo htmlspecialchars($r['unit_code']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($r['tenant_name']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo htmlspecialchars(formatDate($r['start_date'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo htmlspecialchars($r['end_date'] ? formatDate($r['end_date']) : '—'); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php echo getStatusBadge($r['status']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-right font-medium">
                                            ₱<?php echo number_format((float)$r['rent_amount'], 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-right">
                                            ₱<?php echo number_format((float)($r['total_water'] ?? 0), 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-right">
                                            ₱<?php echo number_format((float)($r['total_penalty'] ?? 0), 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-right font-medium">
                                            ₱<?php echo number_format((float)$r['total_invoiced'], 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-right font-medium">
                                            ₱<?php echo number_format((float)$r['total_paid'], 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-bold <?php echo ((float)$r['balance'] > 0 ? 'text-red-600' : 'text-green-600'); ?>">
                                            ₱<?php echo number_format((float)$r['balance'], 2); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="bg-gray-50">
                            <tr>
                                <td colspan="5" class="px-6 py-4 text-right text-sm font-bold text-gray-900">
                                    Totals:
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 text-right">
                                    ₱<?php echo number_format($totals['rent_amount'], 2); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 text-right">
                                    ₱<?php echo number_format($totals['total_water'], 2); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 text-right">
                                    ₱<?php echo number_format($totals['total_penalty'], 2); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 text-right">
                                    ₱<?php echo number_format($totals['total_invoiced'], 2); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 text-right">
                                    ₱<?php echo number_format($totals['total_paid'], 2); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-right <?php echo ($totals['balance'] > 0 ? 'text-red-600' : 'text-green-600'); ?>">
                                    ₱<?php echo number_format($totals['balance'], 2); ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- Back Button -->
        <div class="px-4 py-4 border-t border-gray-200 bg-white">
            <a href="<?php echo SITE_URL; ?>reports.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                <i class="bi bi-arrow-left mr-2"></i>
                Back to Reports
            </a>
        </div>
        </main>
        
        <!-- Footer -->
        <footer class="bg-white border-t border-gray-200 py-4">
            <div class="px-4">
                <div class="text-center">
                    <span class="text-sm text-gray-500">
                        &copy; <?php echo date('Y'); ?> PMS(Lease). A Thesis Requirement for BSCS, Arellano University. | Version <?php echo SITE_VERSION; ?>
                    </span>
                </div>
            </div>
        </footer>
    </div>
</div>