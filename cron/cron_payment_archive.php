<?php
/**
 * Payment Auto-Archive Cron Job
 * Runs daily to automatically archive old payments
 * 
 * This script should be run daily via cron job:
 * 0 3 * * * php /path/to/eLease/cron_payment_archive.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/payment_archive_functions.php';

try {
    $db = Database::getInstance();
    
    echo "Starting payment auto-archive process..." . PHP_EOL;
    echo "Timestamp: " . date('Y-m-d H:i:s') . PHP_EOL;
    
    // Check if auto-archive is enabled
    $autoArchiveEnabled = $db->fetch("
        SELECT setting_value FROM system_settings 
        WHERE setting_key = 'payment_archive_auto_run'
    ");
    
    if (!$autoArchiveEnabled || $autoArchiveEnabled['setting_value'] !== '1') {
        echo "Auto-archive is disabled. Exiting." . PHP_EOL;
        exit(0);
    }
    
    // Run auto-archive
    $result = runPaymentAutoArchive();
    
    if ($result['success']) {
        echo "Auto-archive completed successfully!" . PHP_EOL;
        
        foreach ($result['results'] as $type => $archiveResult) {
            if ($archiveResult['success']) {
                echo "  {$type}: {$archiveResult['message']}" . PHP_EOL;
                if ($archiveResult['count'] > 0) {
                    echo "    - Archived {$archiveResult['count']} payments" . PHP_EOL;
                    echo "    - Total amount: ₱" . number_format($archiveResult['total_amount'], 2) . PHP_EOL;
                }
            } else {
                echo "  {$type}: FAILED - {$archiveResult['message']}" . PHP_EOL;
            }
        }
        
        // Get updated statistics
        $stats = getPaymentArchiveStatistics();
        echo PHP_EOL . "Updated Archive Statistics:" . PHP_EOL;
        foreach ($stats as $table => $stat) {
            echo "  {$stat['table']}: {$stat['count']} payments (₱" . number_format($stat['total_amount'], 2) . ")" . PHP_EOL;
        }
        
        // Generate payment analytics for yesterday
        $analyticsResult = generatePaymentAnalytics(date('Y-m-d', strtotime('-1 day')));
        if ($analyticsResult['success']) {
            echo "  Analytics: {$analyticsResult['message']}" . PHP_EOL;
        }
        
        // Log the operation
        logAction(
            null, // System action
            'auto_archive_completed', 
            'payments', 
            null, 
            "Payment auto-archive completed successfully. Recent: {$result['results']['recent']['count']}, Long-term: {$result['results']['longterm']['count']}"
        );
        
    } else {
        echo "Auto-archive FAILED: {$result['message']}" . PHP_EOL;
        
        // Log the failure
        logAction(
            null, // System action
            'auto_archive_failed', 
            'payments', 
            null, 
            "Payment auto-archive failed: {$result['message']}"
        );
        
        exit(1);
    }
    
    // Performance check
    $metrics = getPaymentPerformanceMetrics();
    if (!isset($metrics['error'])) {
        echo PHP_EOL . "Performance Metrics:" . PHP_EOL;
        echo "  Active payments query time: {$metrics['active_query_time']}ms" . PHP_EOL;
        echo "  Archive query time: {$metrics['archive_query_time']}ms" . PHP_EOL;
        echo "  Active table size: {$metrics['active_table_size']} payments" . PHP_EOL;
        echo "  Recent archive size: {$metrics['recent_archive_size']} payments" . PHP_EOL;
        echo "  Long-term archive size: {$metrics['longterm_archive_size']} payments" . PHP_EOL;
    }
    
    echo PHP_EOL . "Payment auto-archive process completed successfully!" . PHP_EOL;
    
} catch (Exception $e) {
    echo "Error in payment auto-archive process: " . $e->getMessage() . PHP_EOL;
    
    // Log the error
    try {
        logAction(
            null, // System action
            'auto_archive_error', 
            'payments', 
            null, 
            "Payment auto-archive error: " . $e->getMessage()
        );
    } catch (Exception $logError) {
        echo "Failed to log error: " . $logError->getMessage() . PHP_EOL;
    }
    
    exit(1);
}
