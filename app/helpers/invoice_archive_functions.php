<?php
/**
 * Invoice Archive Management Functions
 * 3-Tier Strategy: Active Table, Recent Archive, Long-term Archive
 */

/**
 * Archive paid invoices older than specified days
 * @param int $daysOld Days old threshold
 * @param string $archiveType 'recent' or 'longterm'
 * @param int $userId User performing the archive
 * @return array Result with success status and message
 */
function archivePaidInvoices($daysOld = 730, $archiveType = 'recent', $userId = null) {
    try {
        $db = Database::getInstance();
        
        // Validate archive type
        if (!in_array($archiveType, ['recent', 'longterm'])) {
            throw new Exception('Invalid archive type. Must be "recent" or "longterm"');
        }
        
        // Get invoices to archive
        $invoicesToArchive = $db->fetchAll("
            SELECT i.id, i.lease_id, i.invoice_no, i.issue_date, i.due_date, i.status,
                   i.total_due, i.total_paid, i.balance_due, i.penalty_amount, i.notes,
                   i.invoice_type, i.base_rent, i.water_amount, i.created_at
            FROM invoices i
            WHERE i.status = 'paid' 
            AND i.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ORDER BY i.created_at ASC
        ", [$daysOld]);
        
        if (empty($invoicesToArchive)) {
            return [
                'success' => true,
                'message' => 'No invoices found to archive',
                'count' => 0
            ];
        }
        
        $db->beginTransaction();
        
        $archivedCount = 0;
        $totalAmount = 0;
        
        foreach ($invoicesToArchive as $invoice) {
            // Archive invoice
            if ($archiveType === 'recent') {
                $archiveTable = 'invoices_recent_archive';
                $itemsTable = 'invoice_items_recent_archive';
            } else {
                $archiveTable = 'invoices_longterm_archive';
                $itemsTable = 'invoice_items_longterm_archive';
            }
            
            // Insert into archive table
            $db->query("
                INSERT INTO {$archiveTable} 
                (original_id, lease_id, invoice_no, issue_date, due_date, status, total_due, 
                 total_paid, balance_due, penalty_amount, notes, invoice_type, base_rent, 
                 water_amount, archived_at, archived_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)
            ", [
                $invoice['id'], $invoice['lease_id'], $invoice['invoice_no'], 
                $invoice['issue_date'], $invoice['due_date'], $invoice['status'],
                $invoice['total_due'], $invoice['total_paid'], $invoice['balance_due'],
                $invoice['penalty_amount'], $invoice['notes'], $invoice['invoice_type'],
                $invoice['base_rent'], $invoice['water_amount'], $userId
            ]);
            
            $archiveId = $db->lastInsertId();
            
            // Archive invoice items
            $items = $db->fetchAll("
                SELECT id, kind, description, qty, unit_price, total
                FROM invoice_items 
                WHERE invoice_id = ?
            ", [$invoice['id']]);
            
            foreach ($items as $item) {
                $db->query("
                    INSERT INTO {$itemsTable} 
                    (original_id, invoice_id, kind, description, qty, unit_price, total, archived_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ", [
                    $item['id'], $archiveId, $item['kind'], $item['description'],
                    $item['qty'], $item['unit_price'], $item['total']
                ]);
            }
            
            // Delete from main tables
            $db->query("DELETE FROM invoice_items WHERE invoice_id = ?", [$invoice['id']]);
            $db->query("DELETE FROM invoices WHERE id = ?", [$invoice['id']]);
            
            $archivedCount++;
            $totalAmount += $invoice['total_due'];
        }
        
        // Log the archive operation
        $db->query("
            INSERT INTO invoice_archive_log (archive_type, invoice_count, total_amount, archived_by, notes)
            VALUES (?, ?, ?, ?, ?)
        ", [
            $archiveType, $archivedCount, $totalAmount, $userId,
            "Archived {$archivedCount} invoices older than {$daysOld} days"
        ]);
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => "Successfully archived {$archivedCount} invoices",
            'count' => $archivedCount,
            'total_amount' => $totalAmount
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        
        return [
            'success' => false,
            'message' => 'Archive failed: ' . $e->getMessage(),
            'count' => 0
        ];
    }
}

/**
 * Get archive statistics
 * @return array Archive statistics
 */
function getArchiveStatistics() {
    try {
        $db = Database::getInstance();
        
        $stats = [];
        
        // Active invoices (unpaid, partial)
        $activeStats = $db->fetch("
            SELECT 
                COUNT(*) as count,
                SUM(total_due) as total_amount,
                MIN(created_at) as oldest_record,
                MAX(created_at) as newest_record
            FROM invoices
            WHERE status IN ('unpaid', 'partial')
        ");
        $stats['active'] = array_merge($activeStats, ['table' => 'Active Invoices']);
        
        // Recent archive
        $recentStats = $db->fetch("
            SELECT 
                COUNT(*) as count,
                SUM(total_due) as total_amount,
                MIN(archived_at) as oldest_record,
                MAX(archived_at) as newest_record
            FROM invoices_recent_archive
        ");
        $stats['recent_archive'] = array_merge($recentStats, ['table' => 'Recent Archive']);
        
        // Long-term archive
        $longtermStats = $db->fetch("
            SELECT 
                COUNT(*) as count,
                SUM(total_due) as total_amount,
                MIN(archived_at) as oldest_record,
                MAX(archived_at) as newest_record
            FROM invoices_longterm_archive
        ");
        $stats['longterm_archive'] = array_merge($longtermStats, ['table' => 'Long-term Archive']);
        
        return $stats;
        
    } catch (Exception $e) {
        return [
            'error' => 'Failed to get archive statistics: ' . $e->getMessage()
        ];
    }
}

/**
 * Restore invoice from archive
 * @param int $originalId Original invoice ID
 * @param string $archiveType 'recent' or 'longterm'
 * @param int $userId User performing the restore
 * @return array Result with success status
 */
function restoreInvoiceFromArchive($originalId, $archiveType = 'recent', $userId = null) {
    try {
        $db = Database::getInstance();
        
        if (!in_array($archiveType, ['recent', 'longterm'])) {
            throw new Exception('Invalid archive type');
        }
        
        $archiveTable = $archiveType === 'recent' ? 'invoices_recent_archive' : 'invoices_longterm_archive';
        $itemsTable = $archiveType === 'recent' ? 'invoice_items_recent_archive' : 'invoice_items_longterm_archive';
        
        // Get archived invoice
        $archivedInvoice = $db->fetch("
            SELECT * FROM {$archiveTable} WHERE original_id = ?
        ", [$originalId]);
        
        if (!$archivedInvoice) {
            throw new Exception('Invoice not found in archive');
        }
        
        $db->beginTransaction();
        
        // Restore invoice to main table
        $db->query("
            INSERT INTO invoices 
            (id, lease_id, invoice_no, issue_date, due_date, status, total_due, 
             total_paid, balance_due, penalty_amount, notes, invoice_type, 
             base_rent, water_amount, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ", [
            $originalId, $archivedInvoice['lease_id'], $archivedInvoice['invoice_no'],
            $archivedInvoice['issue_date'], $archivedInvoice['due_date'], $archivedInvoice['status'],
            $archivedInvoice['total_due'], $archivedInvoice['total_paid'], $archivedInvoice['balance_due'],
            $archivedInvoice['penalty_amount'], $archivedInvoice['notes'], $archivedInvoice['invoice_type'],
            $archivedInvoice['base_rent'], $archivedInvoice['water_amount'], $archivedInvoice['archived_at']
        ]);
        
        // Restore invoice items
        $archivedItems = $db->fetchAll("
            SELECT * FROM {$itemsTable} WHERE invoice_id = ?
        ", [$archivedInvoice['id']]);
        
        foreach ($archivedItems as $item) {
            $db->query("
                INSERT INTO invoice_items 
                (id, invoice_id, kind, description, qty, unit_price, total, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ", [
                $item['original_id'], $originalId, $item['kind'], $item['description'],
                $item['qty'], $item['unit_price'], $item['total']
            ]);
        }
        
        // Remove from archive
        $db->query("DELETE FROM {$itemsTable} WHERE invoice_id = ?", [$archivedInvoice['id']]);
        $db->query("DELETE FROM {$archiveTable} WHERE original_id = ?", [$originalId]);
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => 'Invoice restored successfully'
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        
        return [
            'success' => false,
            'message' => 'Restore failed: ' . $e->getMessage()
        ];
    }
}

/**
 * Get invoices from archive with pagination
 * @param string $archiveType 'recent' or 'longterm'
 * @param int $page Page number
 * @param int $limit Records per page
 * @param array $filters Search filters
 * @return array Paginated archive results
 */
function getArchivedInvoices($archiveType = 'recent', $page = 1, $limit = 20, $filters = []) {
    try {
        $db = Database::getInstance();
        
        if (!in_array($archiveType, ['recent', 'longterm'])) {
            throw new Exception('Invalid archive type');
        }
        
        $archiveTable = $archiveType === 'recent' ? 'invoices_recent_archive' : 'invoices_longterm_archive';
        $offset = ($page - 1) * $limit;
        
        // Build where clause
        $whereClause = '';
        $params = [];
        
        if (!empty($filters['search'])) {
            $whereClause = "WHERE (i.invoice_no LIKE ? OR usr.name LIKE ? OR u.unit_code LIKE ?)";
            $searchTerm = "%{$filters['search']}%";
            $params = [$searchTerm, $searchTerm, $searchTerm];
        }
        
        // Get archived invoices with tenant and unit info
        $sql = "
            SELECT i.*, 
                   usr.name as tenant_name,
                   usr.email as tenant_email,
                   u.unit_code,
                   p.name as property_name,
                   DATEDIFF(NOW(), i.archived_at) as days_archived
            FROM {$archiveTable} i
            JOIN leases l ON i.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            {$whereClause}
            ORDER BY i.archived_at DESC
            LIMIT ? OFFSET ?
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(array_merge($params, [$limit, $offset]));
        $invoices = $stmt->fetchAll();
        
        // Get total count
        $countSql = "
            SELECT COUNT(*) as total
            FROM {$archiveTable} i
            JOIN leases l ON i.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            {$whereClause}
        ";
        
        $stmt = $db->prepare($countSql);
        $stmt->execute($params);
        $total = $stmt->fetch()['total'];
        
        return [
            'invoices' => $invoices,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total / $limit)
        ];
        
    } catch (Exception $e) {
        return [
            'error' => 'Failed to get archived invoices: ' . $e->getMessage()
        ];
    }
}

/**
 * Auto-archive cron job function
 * @return array Result of auto-archive operation
 */
function runAutoArchive() {
    try {
        $db = Database::getInstance();
        
        // Get archive settings
        $recentDays = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = 'invoice_recent_archive_days'")['setting_value'] ?? 730;
        $longtermDays = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = 'invoice_longterm_archive_days'")['setting_value'] ?? 1095;
        
        $results = [];
        
        // Archive to recent archive (2 years)
        $recentResult = archivePaidInvoices($recentDays, 'recent', null);
        $results['recent'] = $recentResult;
        
        // Archive from recent to long-term (3 years total)
        if ($recentResult['success']) {
            $longtermResult = archivePaidInvoices($longtermDays, 'longterm', null);
            $results['longterm'] = $longtermResult;
        }
        
        return [
            'success' => true,
            'message' => 'Auto-archive completed',
            'results' => $results
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Auto-archive failed: ' . $e->getMessage()
        ];
    }
}

/**
 * Get performance metrics for invoice queries
 * @return array Performance metrics
 */
function getInvoicePerformanceMetrics() {
    try {
        $db = Database::getInstance();
        
        $metrics = [];
        
        // Query execution times (simplified - in production, use proper profiling)
        $start = microtime(true);
        
        // Test active invoices query
        $db->fetchAll("
            SELECT COUNT(*) as count FROM invoices 
            WHERE status IN ('unpaid', 'partial')
        ");
        $metrics['active_query_time'] = round((microtime(true) - $start) * 1000, 2);
        
        // Test archive query
        $start = microtime(true);
        $db->fetchAll("
            SELECT COUNT(*) as count FROM invoices_recent_archive
        ");
        $metrics['archive_query_time'] = round((microtime(true) - $start) * 1000, 2);
        
        // Table sizes
        $metrics['active_table_size'] = $db->fetch("
            SELECT COUNT(*) as count FROM invoices WHERE status IN ('unpaid', 'partial')
        ")['count'];
        
        $metrics['recent_archive_size'] = $db->fetch("
            SELECT COUNT(*) as count FROM invoices_recent_archive
        ")['count'];
        
        $metrics['longterm_archive_size'] = $db->fetch("
            SELECT COUNT(*) as count FROM invoices_longterm_archive
        ")['count'];
        
        return $metrics;
        
    } catch (Exception $e) {
        return [
            'error' => 'Failed to get performance metrics: ' . $e->getMessage()
        ];
    }
}
