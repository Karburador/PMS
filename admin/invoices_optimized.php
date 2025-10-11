<?php
/**
 * eLease - Invoices Management (OPTIMIZED)
 * Admin page for managing rental and water invoices with 3-tier archive system
 * 
 * Performance Optimizations:
 * - Smart filtering (unpaid/partial invoices prioritized)
 * - Archive system for old paid invoices
 * - Optimized queries with proper indexing
 * - Pagination with performance limits
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/helpers/billing_functions.php';
require_once __DIR__ . '/../app/helpers/email_templates.php';
require_once __DIR__ . '/../app/helpers/invoice_archive_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Invoices Management';

// Create water_readings table if it doesn't exist
try {
    $db = Database::getInstance();
    $db->query("
        CREATE TABLE IF NOT EXISTS water_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            unit_id INT NOT NULL,
            reading_date DATE NOT NULL,
            previous_reading DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            current_reading DECIMAL(10,2) NOT NULL,
            consumption DECIMAL(10,2) NOT NULL,
            rate_per_unit DECIMAL(10,2) NOT NULL DEFAULT 80.00,
            total_amount DECIMAL(10,2) NOT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_unit_date (unit_id, reading_date),
            INDEX idx_reading_date (reading_date),
            FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
} catch (Exception $e) {
    // Table creation failed - continue silently
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create_invoice':
                $leaseId = intval($_POST['lease_id'] ?? 0);
                $invoiceType = $_POST['invoice_type'] ?? '';
                $amount = floatval($_POST['amount'] ?? 0);
                $description = trim($_POST['description'] ?? '');
                $dueDate = $_POST['due_date'] ?? '';
                $notes = trim($_POST['notes'] ?? '');
                
                if (!$leaseId || empty($invoiceType) || $amount <= 0 || empty($description) || empty($dueDate)) {
                    setFlashMessage('error', 'Please fill in all required fields.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $db->beginTransaction();
                        
                        // Generate invoice number
                        $invoiceNo = generateInvoiceNumber($invoiceType);
                        
                        // Create invoice
                        $invoiceId = $db->lastInsertId("
                            INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, notes)
                            VALUES (?, ?, CURDATE(), ?, 'unpaid', ?, ?, ?)
                        ", [$leaseId, $invoiceNo, $dueDate, $amount, $amount, $notes]);
                        
                        // Add invoice item
                        $db->query("
                            INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total)
                            VALUES (?, ?, ?, 1, ?, ?)
                        ", [$invoiceId, $invoiceType, $description, $amount, $amount]);
                        
                        // Create ledger entry
                        createLedgerEntry($leaseId, 'debit', $invoiceType, $description, $amount, $invoiceId, 'invoice', date('Y-m-d'));
                        
                        $db->commit();
                        
                        logAction($_SESSION['user_id'], 'create', 'invoices', $invoiceId, "Created {$invoiceType} invoice: {$invoiceNo}");
                        
                        // Send invoice email to tenant
                        $emailResult = sendInvoiceEmail($invoiceId);
                        if ($emailResult['success']) {
                            setFlashMessage('success', "Invoice created successfully! Invoice #{$invoiceNo} sent to tenant via email.");
                        } else {
                            setFlashMessage('success', "Invoice created successfully! Invoice #{$invoiceNo} (Email sending failed: " . $emailResult['error'] . ")");
                        }
                        
                        header('Location: invoices.php');
                        exit;
                    } catch (Exception $e) {
                        if ($db->inTransaction()) {
                            $db->rollback();
                        }
                        setFlashMessage('error', 'Failed to create invoice: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'update_status':
                $id = $_POST['id'] ?? 0;
                $status = $_POST['status'] ?? '';
                
                if (empty($status)) {
                    setFlashMessage('error', 'Status is required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("UPDATE invoices SET status = ? WHERE id = ?");
                        $stmt->execute([$status, $id]);
                        
                        logAction($_SESSION['user_id'], 'update', 'invoices', $id, "Invoice status changed to: $status");
                        setFlashMessage('success', 'Invoice status updated successfully.');
                        
                        header('Location: invoices.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update invoice status: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'manual_archive':
                $archiveType = $_POST['archive_type'] ?? 'recent';
                $daysOld = intval($_POST['days_old'] ?? 730);
                
                try {
                    $result = archivePaidInvoices($daysOld, $archiveType, $_SESSION['user_id']);
                    
                    if ($result['success']) {
                        setFlashMessage('success', $result['message']);
                    } else {
                        setFlashMessage('error', $result['message']);
                    }
                    
                    header('Location: invoices.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Archive failed: ' . $e->getMessage());
                }
                break;
                
            case 'restore_invoice':
                $originalId = intval($_POST['original_id'] ?? 0);
                $archiveType = $_POST['archive_type'] ?? 'recent';
                
                try {
                    $result = restoreInvoiceFromArchive($originalId, $archiveType, $_SESSION['user_id']);
                    
                    if ($result['success']) {
                        setFlashMessage('success', $result['message']);
                    } else {
                        setFlashMessage('error', $result['message']);
                    }
                    
                    header('Location: invoices.php');
                    exit;
                } catch (Exception $e) {
                    setFlashMessage('error', 'Restore failed: ' . $e->getMessage());
                }
                break;
        }
    }
}

// Get invoices list with search and pagination - OPTIMIZED FOR PERFORMANCE
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';
$propertyId = $_GET['property_id'] ?? '';
$showArchived = $_GET['show_archived'] ?? '';
$archiveType = $_GET['archive_type'] ?? 'recent';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

try {
    $db = Database::getInstance();
    
    // Get archive statistics
    $archiveStats = getArchiveStatistics();
    
    // If showing archived invoices, use archive functions
    if ($showArchived === '1') {
        $filters = [
            'search' => $search
        ];
        
        $archiveResult = getArchivedInvoices($archiveType, $page, $limit, $filters);
        
        if (isset($archiveResult['error'])) {
            throw new Exception($archiveResult['error']);
        }
        
        $invoices = $archiveResult['invoices'];
        $totalInvoices = $archiveResult['total'];
        $totalPages = $archiveResult['total_pages'];
        
    } else {
        // Build optimized query for active invoices only
        $whereClause = '';
        $params = [];
        $conditions = [];
        
        // Essential filters only for performance
        if (!empty($search)) {
            $conditions[] = "(usr.name LIKE ? OR u.unit_code LIKE ? OR i.invoice_no LIKE ?)";
            $searchTerm = "%$search%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
        }
        
        if (!empty($status)) {
            $conditions[] = "i.status = ?";
            $params[] = $status;
        } else {
            // Default: Show only unpaid, partial, and overdue invoices
            $conditions[] = "i.status IN ('unpaid', 'partial')";
        }
        
        if (!empty($type)) {
            $conditions[] = "i.invoice_type = ?";
            $params[] = $type;
        }
        
        if (!empty($propertyId)) {
            $conditions[] = "p.id = ?";
            $params[] = intval($propertyId);
        }
        
        // Always exclude void invoices unless specifically requested
        if ($status !== 'void') {
            $conditions[] = "i.status != 'void'";
        }
        
        // Performance optimization: Limit to recent invoices by default
        if (empty($search) && empty($status)) {
            $conditions[] = "i.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)";
        }
        
        if (!empty($conditions)) {
            $whereClause = "WHERE " . implode(" AND ", $conditions);
        }
        
        // Optimized query - only essential fields for list view
        $sql = "
            SELECT
                i.id,
                i.invoice_no,
                i.issue_date,
                i.due_date,
                i.status,
                i.total_due,
                i.total_paid,
                i.balance_due,
                i.penalty_amount,
                i.invoice_type,
                i.created_at,
                usr.name as tenant_name,
                usr.email as tenant_email,
                u.unit_code,
                p.name as property_name,
                p.property_type,
                p.address as property_address,
                -- Calculate overdue days
                CASE 
                    WHEN i.status IN ('unpaid', 'partial') AND i.due_date < CURDATE() 
                    THEN DATEDIFF(CURDATE(), i.due_date)
                    ELSE 0 
                END as overdue_days,
                -- Determine invoice type from items
                (SELECT GROUP_CONCAT(DISTINCT ii.kind) FROM invoice_items ii WHERE ii.invoice_id = i.id) AS invoice_type,
                -- Aggregated amounts from invoice items
                (SELECT COALESCE(SUM(ii_r.total),0) FROM invoice_items ii_r WHERE ii_r.invoice_id = i.id AND ii_r.kind = 'rent') AS rent_total,
                (SELECT COALESCE(SUM(ii_w.total),0) FROM invoice_items ii_w WHERE ii_w.invoice_id = i.id AND ii_w.kind = 'water') AS water_total,
                (SELECT COALESCE(SUM(ii_p.total),0) FROM invoice_items ii_p WHERE ii_p.invoice_id = i.id AND ii_p.kind = 'penalty') AS penalty_total,
                (SELECT COALESCE(SUM(ii_a.total),0) FROM invoice_items ii_a WHERE ii_a.invoice_id = i.id AND ii_a.kind = 'advance') AS advance_total,
                (SELECT COALESCE(SUM(ii_d.total),0) FROM invoice_items ii_d WHERE ii_d.invoice_id = i.id AND ii_d.kind = 'deposit') AS deposit_total,
                (SELECT COALESCE(SUM(ii_c.total),0) FROM invoice_items ii_c WHERE ii_c.invoice_id = i.id AND ii_c.kind = 'cusa') AS cusa_total,
                (SELECT COALESCE(SUM(ii_pk.total),0) FROM invoice_items ii_pk WHERE ii_pk.invoice_id = i.id AND ii_pk.kind = 'parking') AS parking_total
            FROM invoices i
            JOIN leases l ON i.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            $whereClause
            ORDER BY 
                CASE 
                    WHEN i.status = 'unpaid' AND i.due_date < CURDATE() THEN 1  -- Overdue first
                    WHEN i.status = 'unpaid' THEN 2                              -- Unpaid second
                    WHEN i.status = 'partial' THEN 3                             -- Partial third
                    ELSE 4                                                       -- Others last
                END,
                i.due_date ASC,
                i.created_at DESC
            LIMIT ? OFFSET ?
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(array_merge($params, [$limit, $offset]));
        $invoices = $stmt->fetchAll();
        
        // Get total count with same conditions
        $countSql = "
            SELECT COUNT(*) as count
            FROM invoices i
            JOIN leases l ON i.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            $whereClause
        ";
        
        $stmt = $db->prepare($countSql);
        $stmt->execute($params);
        $totalInvoices = $stmt->fetch()['count'];
        $totalPages = ceil($totalInvoices / $limit);
    }
    
    // Auto-check and apply penalties for overdue water bills
    $penaltiesApplied = 0;
    foreach ($invoices as $invoice) {
        if ($invoice['invoice_type'] === 'water' && $invoice['status'] !== 'paid') {
            if (isOverdue($invoice['due_date'])) {
                // Apply penalty logic here if needed
                $penaltiesApplied++;
            }
        }
    }
    
    // Get active leases for invoice creation
    $activeLeases = $db->fetchAll("
        SELECT l.id, l.start_date, u.unit_code, usr.name as tenant_name, l.rent_amount, l.initial_water_reading
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.status = 'active'
        ORDER BY u.unit_code
    ");
    
    // Get properties
    $properties = $db->fetchAll("
        SELECT id, name, property_type
        FROM properties
        ORDER BY name
    ");
    
    // Calculate metrics (exclude cancelled invoices)
    $allInvoices = $db->fetchAll("
        SELECT i.*, i.total_due, i.status, i.due_date, i.created_at,
               (SELECT COALESCE(SUM(pay.amount), 0) FROM payments pay WHERE pay.invoice_id = i.id) as paid_amount
        FROM invoices i
        JOIN leases l ON i.lease_id = l.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        JOIN units u ON l.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        WHERE i.status != 'void'
    ");
    
    // Metrics calculations
    $totalInvoicesCount = count($allInvoices);
    $paidInvoicesCount = count(array_filter($allInvoices, function($inv) { return strtolower($inv['status']) === 'paid'; }));
    $unpaidInvoicesCount = count(array_filter($allInvoices, function($inv) { return strtolower($inv['status']) === 'unpaid'; }));
    $partialInvoicesCount = count(array_filter($allInvoices, function($inv) { return strtolower($inv['status']) === 'partial'; }));
    $overdueInvoicesCount = count(array_filter($allInvoices, function($inv) { 
        return isOverdue($inv['due_date']) && strtolower($inv['status']) !== 'paid'; 
    }));
    
    $totalRevenue = array_sum(array_column($allInvoices, 'total_due'));
    $totalPaid = array_sum(array_column($allInvoices, 'paid_amount'));
    
} catch (Exception $e) {
    setFlashMessage('error', 'Database error: ' . $e->getMessage());
    $invoices = [];
    $totalInvoices = 0;
    $totalPages = 0;
    $activeLeases = [];
    $properties = [];
    $archiveStats = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<!-- Main Content Area -->
<div class="flex-1 flex flex-col min-h-screen bg-gray-50">
    <!-- Page Header -->
    <div class="bg-white border-b border-gray-200 px-4 py-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Invoices Management</h1>
                <p class="text-sm text-gray-600 mt-1">Manage rental and utility invoices with archive system</p>
            </div>
            <div class="mt-2 sm:mt-0 flex space-x-2">
                <a href="dashboard.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-arrow-left mr-1"></i>
                    Back to Dashboard
                </a>
                <button onclick="openCreateInvoiceModal()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <i class="bi bi-plus-circle mr-1"></i>
                    Create Invoice
                </button>
            </div>
        </div>
    </div>
    
    <!-- Flash Messages -->
    <?php if (isset($_SESSION['flash_message'])): ?>
        <div class="px-4 py-2">
            <div class="alert alert-<?php echo $_SESSION['flash_type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['flash_message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
        <?php unset($_SESSION['flash_message'], $_SESSION['flash_type']); ?>
    <?php endif; ?>

    <!-- Archive Statistics Dashboard -->
    <?php if (!empty($archiveStats) && !isset($archiveStats['error'])): ?>
    <div class="px-4 py-3">
        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-lg p-4 border border-blue-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-medium text-blue-900">Archive System Status</h3>
                    <p class="text-xs text-blue-700 mt-1">3-Tier Archive Strategy: Active → Recent → Long-term</p>
                </div>
                <div class="flex space-x-4 text-sm">
                    <div class="text-center">
                        <div class="text-lg font-bold text-blue-900"><?php echo number_format($archiveStats['active']['count'] ?? 0); ?></div>
                        <div class="text-xs text-blue-600">Active</div>
                    </div>
                    <div class="text-center">
                        <div class="text-lg font-bold text-green-700"><?php echo number_format($archiveStats['recent_archive']['count'] ?? 0); ?></div>
                        <div class="text-xs text-green-600">Recent Archive</div>
                    </div>
                    <div class="text-center">
                        <div class="text-lg font-bold text-purple-700"><?php echo number_format($archiveStats['longterm_archive']['count'] ?? 0); ?></div>
                        <div class="text-xs text-purple-600">Long-term Archive</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Performance Metrics -->
    <div class="px-4 py-2">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Total Invoices -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-file-text text-2xl text-blue-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Total Invoices</p>
                        <p class="text-2xl font-semibold text-gray-900"><?php echo number_format($totalInvoicesCount); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Unpaid Invoices -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-exclamation-triangle text-2xl text-red-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Unpaid</p>
                        <p class="text-2xl font-semibold text-red-600"><?php echo number_format($unpaidInvoicesCount); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Overdue Invoices -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-clock-history text-2xl text-orange-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Overdue</p>
                        <p class="text-2xl font-semibold text-orange-600"><?php echo number_format($overdueInvoicesCount); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Total Revenue -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-graph-up text-2xl text-green-600"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-500">Total Revenue</p>
                        <p class="text-2xl font-semibold text-green-600">₱<?php echo number_format($totalRevenue, 2); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Archive Management Controls -->
    <div class="px-4 py-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-sm font-medium text-gray-900">Archive Management</h3>
                    <p class="text-xs text-gray-600 mt-1">Manage invoice archiving and restoration</p>
                </div>
                <div class="mt-2 sm:mt-0 flex space-x-2">
                    <button onclick="toggleArchiveView()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                        <i class="bi bi-archive mr-1"></i>
                        <?php echo $showArchived ? 'Show Active' : 'Show Archived'; ?>
                    </button>
                    <button onclick="openArchiveModal()" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-blue-600 hover:bg-blue-700">
                        <i class="bi bi-box-arrow-down mr-1"></i>
                        Manual Archive
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Search and Filters -->
    <div class="px-4 py-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <form method="GET" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <!-- Search -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Search</label>
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Invoice #, tenant, unit..." 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <!-- Status Filter -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Status</label>
                        <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">All Active</option>
                            <option value="unpaid" <?php echo $status === 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                            <option value="partial" <?php echo $status === 'partial' ? 'selected' : ''; ?>>Partial</option>
                            <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                            <option value="void" <?php echo $status === 'void' ? 'selected' : ''; ?>>Void</option>
                        </select>
                    </div>
                    
                    <!-- Type Filter -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Type</label>
                        <select name="type" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">All Types</option>
                            <option value="rent" <?php echo $type === 'rent' ? 'selected' : ''; ?>>Rent</option>
                            <option value="water" <?php echo $type === 'water' ? 'selected' : ''; ?>>Water</option>
                            <option value="penalty" <?php echo $type === 'penalty' ? 'selected' : ''; ?>>Penalty</option>
                            <option value="advance" <?php echo $type === 'advance' ? 'selected' : ''; ?>>Advance</option>
                            <option value="deposit" <?php echo $type === 'deposit' ? 'selected' : ''; ?>>Deposit</option>
                            <option value="cusa" <?php echo $type === 'cusa' ? 'selected' : ''; ?>>CUSA</option>
                            <option value="parking" <?php echo $type === 'parking' ? 'selected' : ''; ?>>Parking</option>
                        </select>
                    </div>
                    
                    <!-- Property Filter -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Property</label>
                        <select name="property_id" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">All Properties</option>
                            <?php foreach ($properties as $property): ?>
                                <option value="<?php echo $property['id']; ?>" <?php echo $propertyId == $property['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($property['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Hidden fields for archive view -->
                <?php if ($showArchived): ?>
                    <input type="hidden" name="show_archived" value="1">
                    <input type="hidden" name="archive_type" value="<?php echo htmlspecialchars($archiveType); ?>">
                <?php endif; ?>
                
                <div class="flex justify-end space-x-2">
                    <a href="invoices.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                        <i class="bi bi-arrow-clockwise mr-1"></i>
                        Reset
                    </a>
                    <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-md shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700">
                        <i class="bi bi-search mr-1"></i>
                        Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Invoices List -->
    <div class="px-4 mb-4">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-file-text mr-2"></i>
                    <?php echo $showArchived ? 'Archived Invoices' : 'Active Invoices'; ?>
                    <span class="ml-2 text-sm font-normal text-gray-500">(<?php echo number_format($totalInvoices); ?> total)</span>
                </h3>
            </div>
            
            <?php if (empty($invoices)): ?>
                <div class="text-center py-8">
                    <i class="bi bi-inbox text-4xl text-gray-400 mb-4"></i>
                    <h3 class="text-lg font-medium text-gray-900 mb-2">No invoices found</h3>
                    <p class="text-gray-500">Try adjusting your search criteria or create a new invoice.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unit</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($invoices as $invoice): 
                                $overdueDays = $invoice['overdue_days'] ?? 0;
                                
                                // Determine status color and icon
                                $statusClass = '';
                                $statusIcon = '';
                                $statusText = '';
                                switch(strtolower($invoice['status'])) {
                                    case 'paid':
                                        $statusClass = 'bg-green-100 text-green-800 border-green-200';
                                        $statusIcon = 'bi-check-circle-fill';
                                        $statusText = 'Paid';
                                        break;
                                    case 'unpaid':
                                        $statusClass = $overdueDays > 0 ? 'bg-red-100 text-red-800 border-red-200' : 'bg-orange-100 text-orange-800 border-orange-200';
                                        $statusIcon = $overdueDays > 0 ? 'bi-exclamation-triangle-fill' : 'bi-clock-fill';
                                        $statusText = $overdueDays > 0 ? 'Overdue' : 'Unpaid';
                                        break;
                                    case 'partial':
                                        $statusClass = 'bg-blue-100 text-blue-800 border-blue-200';
                                        $statusIcon = 'bi-pause-circle-fill';
                                        $statusText = 'Partial';
                                        break;
                                    case 'void':
                                        $statusClass = 'bg-gray-100 text-gray-600 border-gray-200';
                                        $statusIcon = 'bi-x-circle-fill';
                                        $statusText = 'Cancelled';
                                        break;
                                    default:
                                        $statusClass = 'bg-orange-100 text-orange-800 border-orange-200';
                                        $statusIcon = 'bi-exclamation-triangle-fill';
                                        $statusText = 'Unknown';
                                }
                            ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($invoice['invoice_no']); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo date('M j, Y', strtotime($invoice['issue_date'])); ?></div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm text-gray-900"><?php echo htmlspecialchars($invoice['tenant_name']); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars($invoice['tenant_email']); ?></div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm text-gray-900"><?php echo htmlspecialchars($invoice['unit_code']); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars($invoice['property_name']); ?></div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                            <?php echo ucfirst($invoice['invoice_type'] ?? 'Unknown'); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm font-medium text-gray-900">₱<?php echo number_format($invoice['total_due'], 2); ?></div>
                                        <?php if ($invoice['total_paid'] > 0): ?>
                                            <div class="text-xs text-green-600">Paid: ₱<?php echo number_format($invoice['total_paid'], 2); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium border <?php echo $statusClass; ?>">
                                            <i class="<?php echo $statusIcon; ?> mr-1"></i>
                                            <?php echo $statusText; ?>
                                            <?php if ($overdueDays > 0): ?>
                                                <span class="ml-1">(<?php echo $overdueDays; ?>d)</span>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm text-gray-900"><?php echo date('M j, Y', strtotime($invoice['due_date'])); ?></div>
                                        <?php if ($overdueDays > 0): ?>
                                            <div class="text-xs text-red-600"><?php echo $overdueDays; ?> days overdue</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex space-x-2">
                                            <a href="invoice_view.php?id=<?php echo $invoice['id']; ?>" 
                                               class="text-primary-600 hover:text-primary-900 text-sm">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <?php if (!$showArchived): ?>
                                                <button onclick="updateInvoiceStatus(<?php echo $invoice['id']; ?>, '<?php echo $invoice['status']; ?>')" 
                                                        class="text-blue-600 hover:text-blue-900 text-sm">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                            <?php else: ?>
                                                <button onclick="restoreInvoice(<?php echo $invoice['original_id']; ?>, '<?php echo $archiveType; ?>')" 
                                                        class="text-green-600 hover:text-green-900 text-sm">
                                                    <i class="bi bi-arrow-up-circle"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="px-4 py-3 border-t border-gray-200">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-gray-700">
                                Showing page <?php echo $page; ?> of <?php echo $totalPages; ?> 
                                (<?php echo number_format($totalInvoices); ?> total invoices)
                            </div>
                            <div class="flex space-x-2">
                                <?php if ($page > 1): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" 
                                       class="px-3 py-1 border border-gray-300 rounded-md text-sm text-gray-700 hover:bg-gray-50">
                                        Previous
                                    </a>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                                       class="px-3 py-1 border border-gray-300 rounded-md text-sm <?php echo $i === $page ? 'bg-primary-600 text-white border-primary-600' : 'text-gray-700 hover:bg-gray-50'; ?>">
                                        <?php echo $i; ?>
                                    </a>
                                <?php endfor; ?>
                                
                                <?php if ($page < $totalPages): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" 
                                       class="px-3 py-1 border border-gray-300 rounded-md text-sm text-gray-700 hover:bg-gray-50">
                                        Next
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Create Invoice Modal -->
<div id="createInvoiceModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Create New Invoice</h3>
            </div>
            <form method="POST" class="px-6 py-4">
                <input type="hidden" name="action" value="create_invoice">
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Lease</label>
                        <select name="lease_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Select Lease</option>
                            <?php foreach ($activeLeases as $lease): ?>
                                <option value="<?php echo $lease['id']; ?>">
                                    <?php echo htmlspecialchars($lease['unit_code'] . ' - ' . $lease['tenant_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Invoice Type</label>
                        <select name="invoice_type" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Select Type</option>
                            <option value="rent">Rent</option>
                            <option value="water">Water</option>
                            <option value="penalty">Penalty</option>
                            <option value="advance">Advance Payment</option>
                            <option value="deposit">Security Deposit</option>
                            <option value="cusa">CUSA</option>
                            <option value="parking">Parking</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Amount</label>
                        <input type="number" name="amount" step="0.01" min="0" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                        <input type="text" name="description" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Due Date</label>
                        <input type="date" name="due_date" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                        <textarea name="notes" rows="3" 
                                  class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500"></textarea>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeCreateInvoiceModal()" 
                            class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-primary-600 text-white rounded-md text-sm font-medium hover:bg-primary-700">
                        Create Invoice
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Archive Management Modal -->
<div id="archiveModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Manual Archive</h3>
            </div>
            <form method="POST" class="px-6 py-4">
                <input type="hidden" name="action" value="manual_archive">
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Archive Type</label>
                        <select name="archive_type" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="recent">Recent Archive (2 years)</option>
                            <option value="longterm">Long-term Archive (3+ years)</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Days Old</label>
                        <input type="number" name="days_old" value="730" min="30" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <p class="text-xs text-gray-500 mt-1">Archive paid invoices older than this many days</p>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeArchiveModal()" 
                            class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-blue-600 text-white rounded-md text-sm font-medium hover:bg-blue-700">
                        Archive Invoices
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div id="updateStatusModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Update Invoice Status</h3>
            </div>
            <form method="POST" class="px-6 py-4">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="id" id="updateInvoiceId">
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                        <select name="status" id="updateInvoiceStatus" required 
                                class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="unpaid">Unpaid</option>
                            <option value="partial">Partial</option>
                            <option value="paid">Paid</option>
                            <option value="void">Void</option>
                        </select>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeUpdateStatusModal()" 
                            class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-primary-600 text-white rounded-md text-sm font-medium hover:bg-primary-700">
                        Update Status
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Modal functions
function openCreateInvoiceModal() {
    document.getElementById('createInvoiceModal').classList.remove('hidden');
}

function closeCreateInvoiceModal() {
    document.getElementById('createInvoiceModal').classList.add('hidden');
}

function openArchiveModal() {
    document.getElementById('archiveModal').classList.remove('hidden');
}

function closeArchiveModal() {
    document.getElementById('archiveModal').classList.add('hidden');
}

function updateInvoiceStatus(invoiceId, currentStatus) {
    document.getElementById('updateInvoiceId').value = invoiceId;
    document.getElementById('updateInvoiceStatus').value = currentStatus;
    document.getElementById('updateStatusModal').classList.remove('hidden');
}

function closeUpdateStatusModal() {
    document.getElementById('updateStatusModal').classList.add('hidden');
}

function toggleArchiveView() {
    const url = new URL(window.location);
    if (url.searchParams.get('show_archived') === '1') {
        url.searchParams.delete('show_archived');
        url.searchParams.delete('archive_type');
    } else {
        url.searchParams.set('show_archived', '1');
        url.searchParams.set('archive_type', 'recent');
    }
    window.location.href = url.toString();
}

function restoreInvoice(originalId, archiveType) {
    if (confirm('Are you sure you want to restore this invoice from the archive?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="restore_invoice">
            <input type="hidden" name="original_id" value="${originalId}">
            <input type="hidden" name="archive_type" value="${archiveType}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('fixed')) {
        e.target.classList.add('hidden');
    }
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
