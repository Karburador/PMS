<?php
/**
 * Payment Archive Management Functions
 * 3-Tier Strategy: Active Table, Recent Archive, Long-term Archive
 */

/**
 * Archive payments older than specified days
 * @param int $daysOld Days old threshold
 * @param string $archiveType 'recent' or 'longterm'
 * @param int $userId User performing the archive
 * @return array Result with success status and message
 */
function archivePayments($daysOld = 180, $archiveType = 'recent', $userId = null) {
    try {
        $db = Database::getInstance();
        
        // Validate archive type
        if (!in_array($archiveType, ['recent', 'longterm'])) {
            throw new Exception('Invalid archive type. Must be "recent" or "longterm"');
        }
        
        // Get payments to archive
        $paymentsToArchive = $db->fetchAll("
            SELECT p.id, p.lease_id, p.invoice_id, p.amount, p.method, p.payment_method,
                   p.reference_no, p.or_number, p.notes, p.gcash_reference, p.check_number,
                   p.bank_name, p.paid_at, p.created_at, p.status
            FROM payments p
            WHERE p.status = 'active' 
            AND p.paid_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ORDER BY p.paid_at ASC
        ", [$daysOld]);
        
        if (empty($paymentsToArchive)) {
            return [
                'success' => true,
                'message' => 'No payments found to archive',
                'count' => 0
            ];
        }
        
        $db->beginTransaction();
        
        $archivedCount = 0;
        $totalAmount = 0;
        
        foreach ($paymentsToArchive as $payment) {
            // Archive payment
            if ($archiveType === 'recent') {
                $archiveTable = 'payments_recent_archive';
            } else {
                $archiveTable = 'payments_longterm_archive';
            }
            
            // Insert into archive table
            $db->query("
                INSERT INTO {$archiveTable} 
                (original_id, lease_id, invoice_id, amount, method, payment_method, reference_no,
                 or_number, notes, gcash_reference, check_number, bank_name, paid_at, created_at,
                 status, archived_at, archived_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)
            ", [
                $payment['id'], $payment['lease_id'], $payment['invoice_id'], $payment['amount'],
                $payment['method'], $payment['payment_method'], $payment['reference_no'],
                $payment['or_number'], $payment['notes'], $payment['gcash_reference'],
                $payment['check_number'], $payment['bank_name'], $payment['paid_at'],
                $payment['created_at'], $payment['status'], $userId
            ]);
            
            // Delete from main table
            $db->query("DELETE FROM payments WHERE id = ?", [$payment['id']]);
            
            $archivedCount++;
            $totalAmount += $payment['amount'];
        }
        
        // Log the archive operation
        $db->query("
            INSERT INTO payment_archive_log (archive_type, payment_count, total_amount, archived_by, notes)
            VALUES (?, ?, ?, ?, ?)
        ", [
            $archiveType, $archivedCount, $totalAmount, $userId,
            "Archived {$archivedCount} payments older than {$daysOld} days"
        ]);
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => "Successfully archived {$archivedCount} payments",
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
 * Get payment archive statistics
 * @return array Archive statistics
 */
function getPaymentArchiveStatistics() {
    try {
        $db = Database::getInstance();
        
        $stats = [];
        
        // Active payments
        $activeStats = $db->fetch("
            SELECT 
                COUNT(*) as count,
                SUM(amount) as total_amount,
                MIN(paid_at) as oldest_record,
                MAX(paid_at) as newest_record
            FROM payments
            WHERE status = 'active'
        ");
        $stats['active'] = array_merge($activeStats, ['table' => 'Active Payments']);
        
        // Recent archive
        $recentStats = $db->fetch("
            SELECT 
                COUNT(*) as count,
                SUM(amount) as total_amount,
                MIN(archived_at) as oldest_record,
                MAX(archived_at) as newest_record
            FROM payments_recent_archive
        ");
        $stats['recent_archive'] = array_merge($recentStats, ['table' => 'Recent Archive']);
        
        // Long-term archive
        $longtermStats = $db->fetch("
            SELECT 
                COUNT(*) as count,
                SUM(amount) as total_amount,
                MIN(archived_at) as oldest_record,
                MAX(archived_at) as newest_record
            FROM payments_longterm_archive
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
 * Restore payment from archive
 * @param int $originalId Original payment ID
 * @param string $archiveType 'recent' or 'longterm'
 * @param int $userId User performing the restore
 * @return array Result with success status
 */
function restorePaymentFromArchive($originalId, $archiveType = 'recent', $userId = null) {
    try {
        $db = Database::getInstance();
        
        if (!in_array($archiveType, ['recent', 'longterm'])) {
            throw new Exception('Invalid archive type');
        }
        
        $archiveTable = $archiveType === 'recent' ? 'payments_recent_archive' : 'payments_longterm_archive';
        
        // Get archived payment
        $archivedPayment = $db->fetch("
            SELECT * FROM {$archiveTable} WHERE original_id = ?
        ", [$originalId]);
        
        if (!$archivedPayment) {
            throw new Exception('Payment not found in archive');
        }
        
        $db->beginTransaction();
        
        // Restore payment to main table
        $db->query("
            INSERT INTO payments 
            (id, lease_id, invoice_id, amount, method, payment_method, reference_no,
             or_number, notes, gcash_reference, check_number, bank_name, paid_at, created_at, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $originalId, $archivedPayment['lease_id'], $archivedPayment['invoice_id'],
            $archivedPayment['amount'], $archivedPayment['method'], $archivedPayment['payment_method'],
            $archivedPayment['reference_no'], $archivedPayment['or_number'], $archivedPayment['notes'],
            $archivedPayment['gcash_reference'], $archivedPayment['check_number'],
            $archivedPayment['bank_name'], $archivedPayment['paid_at'], $archivedPayment['created_at'],
            $archivedPayment['status']
        ]);
        
        // Remove from archive
        $db->query("DELETE FROM {$archiveTable} WHERE original_id = ?", [$originalId]);
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => 'Payment restored successfully'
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
 * Get payments from archive with pagination
 * @param string $archiveType 'recent' or 'longterm'
 * @param int $page Page number
 * @param int $limit Records per page
 * @param array $filters Search filters
 * @return array Paginated archive results
 */
function getArchivedPayments($archiveType = 'recent', $page = 1, $limit = 20, $filters = []) {
    try {
        $db = Database::getInstance();
        
        if (!in_array($archiveType, ['recent', 'longterm'])) {
            throw new Exception('Invalid archive type');
        }
        
        $archiveTable = $archiveType === 'recent' ? 'payments_recent_archive' : 'payments_longterm_archive';
        $offset = ($page - 1) * $limit;
        
        // Build where clause
        $whereClause = '';
        $params = [];
        
        if (!empty($filters['search'])) {
            $whereClause = "WHERE (usr.name LIKE ? OR u.unit_code LIKE ? OR p.or_number LIKE ?)";
            $searchTerm = "%{$filters['search']}%";
            $params = [$searchTerm, $searchTerm, $searchTerm];
        }
        
        // Get archived payments with tenant and unit info
        $sql = "
            SELECT p.*, 
                   i.invoice_no,
                   i.invoice_type,
                   usr.name as tenant_name,
                   usr.email as tenant_email,
                   u.unit_code,
                   prop.name as property_name,
                   DATEDIFF(NOW(), p.archived_at) as days_archived
            FROM {$archiveTable} p
            JOIN leases l ON p.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties prop ON u.property_id = prop.id
            LEFT JOIN invoices i ON p.invoice_id = i.id
            {$whereClause}
            ORDER BY p.archived_at DESC
            LIMIT ? OFFSET ?
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(array_merge($params, [$limit, $offset]));
        $payments = $stmt->fetchAll();
        
        // Get total count
        $countSql = "
            SELECT COUNT(*) as total
            FROM {$archiveTable} p
            JOIN leases l ON p.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties prop ON u.property_id = prop.id
            LEFT JOIN invoices i ON p.invoice_id = i.id
            {$whereClause}
        ";
        
        $stmt = $db->prepare($countSql);
        $stmt->execute($params);
        $total = $stmt->fetch()['total'];
        
        return [
            'payments' => $payments,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total / $limit)
        ];
        
    } catch (Exception $e) {
        return [
            'error' => 'Failed to get archived payments: ' . $e->getMessage()
        ];
    }
}

/**
 * Auto-archive cron job function
 * @return array Result of auto-archive operation
 */
function runPaymentAutoArchive() {
    try {
        $db = Database::getInstance();
        
        // Get archive settings
        $recentDays = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = 'payment_recent_archive_days'")['setting_value'] ?? 180;
        $longtermDays = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = 'payment_longterm_archive_days'")['setting_value'] ?? 730;
        
        $results = [];
        
        // Archive to recent archive (6 months)
        $recentResult = archivePayments($recentDays, 'recent', null);
        $results['recent'] = $recentResult;
        
        // Archive from recent to long-term (2 years total)
        if ($recentResult['success']) {
            $longtermResult = archivePayments($longtermDays, 'longterm', null);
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
 * Get payment performance metrics
 * @return array Performance metrics
 */
function getPaymentPerformanceMetrics() {
    try {
        $db = Database::getInstance();
        
        $metrics = [];
        
        // Query execution times (simplified - in production, use proper profiling)
        $start = microtime(true);
        
        // Test active payments query
        $db->fetchAll("
            SELECT COUNT(*) as count FROM payments 
            WHERE status = 'active'
        ");
        $metrics['active_query_time'] = round((microtime(true) - $start) * 1000, 2);
        
        // Test archive query
        $start = microtime(true);
        $db->fetchAll("
            SELECT COUNT(*) as count FROM payments_recent_archive
        ");
        $metrics['archive_query_time'] = round((microtime(true) - $start) * 1000, 2);
        
        // Table sizes
        $metrics['active_table_size'] = $db->fetch("
            SELECT COUNT(*) as count FROM payments WHERE status = 'active'
        ")['count'];
        
        $metrics['recent_archive_size'] = $db->fetch("
            SELECT COUNT(*) as count FROM payments_recent_archive
        ")['count'];
        
        $metrics['longterm_archive_size'] = $db->fetch("
            SELECT COUNT(*) as count FROM payments_longterm_archive
        ")['count'];
        
        return $metrics;
        
    } catch (Exception $e) {
        return [
            'error' => 'Failed to get performance metrics: ' . $e->getMessage()
        ];
    }
}

/**
 * Generate payment analytics for a specific date
 * @param string $date Date in Y-m-d format
 * @return array Analytics result
 */
function generatePaymentAnalytics($date = null) {
    try {
        $db = Database::getInstance();
        
        $targetDate = $date ?: date('Y-m-d');
        
        // Call stored procedure
        $result = $db->fetch("CALL GeneratePaymentAnalytics(?)", [$targetDate]);
        
        return [
            'success' => true,
            'message' => "Analytics generated for {$targetDate}",
            'date' => $targetDate
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Analytics generation failed: ' . $e->getMessage()
        ];
    }
}

/**
 * Get payment analytics data
 * @param string $period 'daily', 'weekly', 'monthly'
 * @param int $limit Number of records to return
 * @return array Analytics data
 */
function getPaymentAnalytics($period = 'daily', $limit = 30) {
    try {
        $db = Database::getInstance();
        
        $dateFormat = match($period) {
            'daily' => '%Y-%m-%d',
            'weekly' => '%Y-%u',
            'monthly' => '%Y-%m',
            default => '%Y-%m-%d'
        };
        
        $analytics = $db->fetchAll("
            SELECT 
                DATE_FORMAT(date, '{$dateFormat}') as period,
                SUM(total_payments) as total_payments,
                SUM(total_amount) as total_amount,
                SUM(cash_count) as cash_count,
                SUM(cash_amount) as cash_amount,
                SUM(online_count) as online_count,
                SUM(online_amount) as online_amount,
                SUM(check_count) as check_count,
                SUM(check_amount) as check_amount,
                AVG(collection_rate) as avg_collection_rate
            FROM payment_analytics
            WHERE date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            GROUP BY DATE_FORMAT(date, '{$dateFormat}')
            ORDER BY period DESC
            LIMIT ?
        ", [$limit * ($period === 'daily' ? 1 : ($period === 'weekly' ? 7 : 30)), $limit]);
        
        return [
            'success' => true,
            'analytics' => $analytics,
            'period' => $period
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Failed to get analytics: ' . $e->getMessage()
        ];
    }
}
