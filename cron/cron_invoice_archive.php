<?php
/**
 * Invoice Auto-Archive Cron Job
 * Runs daily to automatically archive old paid invoices
 * 
 * This script should be run daily via cron job:
 * 0 2 * * * php /path/to/eLease/cron_invoice_archive.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/invoice_archive_functions.php';

try {
    $db = Database::getInstance();
    
    echo "Starting invoice auto-archive process..." . PHP_EOL;
    echo "Timestamp: " . date('Y-m-d H:i:s') . PHP_EOL;
    
    // Check if auto-archive is enabled
    $autoArchiveEnabled = $db->fetch("
        SELECT setting_value FROM system_settings 
        WHERE setting_key = 'invoice_archive_auto_run'
    ");
    
    if (!$autoArchiveEnabled || $autoArchiveEnabled['setting_value'] !== '1') {
        echo "Auto-archive is disabled. Exiting." . PHP_EOL;
        exit(0);
    }
    
    // Run auto-archive
    $result = runAutoArchive();
    
    if ($result['success']) {
        echo "Auto-archive completed successfully!" . PHP_EOL;
        
        foreach ($result['results'] as $type => $archiveResult) {
            if ($archiveResult['success']) {
                echo "  {$type}: {$archiveResult['message']}" . PHP_EOL;
                if ($archiveResult['count'] > 0) {
                    echo "    - Archived {$archiveResult['count']} invoices" . PHP_EOL;
                    echo "    - Total amount: ₱" . number_format($archiveResult['total_amount'], 2) . PHP_EOL;
                }
            } else {
                echo "  {$type}: FAILED - {$archiveResult['message']}" . PHP_EOL;
            }
        }
        
        // Get updated statistics
        $stats = getArchiveStatistics();
        echo PHP_EOL . "Updated Archive Statistics:" . PHP_EOL;
        foreach ($stats as $table => $stat) {
            echo "  {$stat['table']}: {$stat['count']} invoices (₱" . number_format($stat['total_amount'], 2) . ")" . PHP_EOL;
        }
        
        // Log the operation
        logAction(
            null, // System action
            'auto_archive_completed', 
            'invoices', 
            null, 
            "Auto-archive completed successfully. Recent: {$result['results']['recent']['count']}, Long-term: {$result['results']['longterm']['count']}"
        );
        
    } else {
        echo "Auto-archive FAILED: {$result['message']}" . PHP_EOL;
        
        // Log the failure
        logAction(
            null, // System action
            'auto_archive_failed', 
            'invoices', 
            null, 
            "Auto-archive failed: {$result['message']}"
        );
        
        exit(1);
    }
    
    // Performance check
    $metrics = getInvoicePerformanceMetrics();
    if (!isset($metrics['error'])) {
        echo PHP_EOL . "Performance Metrics:" . PHP_EOL;
        echo "  Active invoices query time: {$metrics['active_query_time']}ms" . PHP_EOL;
        echo "  Archive query time: {$metrics['archive_query_time']}ms" . PHP_EOL;
        echo "  Active table size: {$metrics['active_table_size']} invoices" . PHP_EOL;
        echo "  Recent archive size: {$metrics['recent_archive_size']} invoices" . PHP_EOL;
        echo "  Long-term archive size: {$metrics['longterm_archive_size']} invoices" . PHP_EOL;
    }
    
    echo PHP_EOL . "Invoice auto-archive process completed successfully!" . PHP_EOL;
    
} catch (Exception $e) {
    echo "Error in invoice auto-archive process: " . $e->getMessage() . PHP_EOL;
    
    // Log the error
    try {
        logAction(
            null, // System action
            'auto_archive_error', 
            'invoices', 
            null, 
            "Auto-archive error: " . $e->getMessage()
        );
    } catch (Exception $logError) {
        echo "Failed to log error: " . $logError->getMessage() . PHP_EOL;
    }
    
    exit(1);
}
