<?php
/**
 * eLease - Master Cron Job Runner
 * Executes all automated cron jobs in sequence
 * 
 * This script should be run daily via cron job:
 * 0 0 * * * php /path/to/eLease/run_all_cron_jobs.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

$startTime = microtime(true);
$results = [];

echo "=== eLease Cron Job Runner ===\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n\n";

// List of cron jobs to run in order
$cronJobs = [
    'rent_invoices' => 'Rent Invoice Generation',
    'parking_condo_invoices' => 'Parking & CUSA Invoice Generation',
    'water_reminder' => 'Water Bill Reminders',
    'water_penalty' => 'Water Bill Penalty Application',
    'lease_expiration' => 'Lease Expiration Notifications'
];

foreach ($cronJobs as $job => $description) {
    echo "Running: {$description}...\n";
    $jobStartTime = microtime(true);
    
    try {
        // Capture output from cron job
        ob_start();
        include __DIR__ . "/cron_{$job}.php";
        $output = ob_get_clean();
        
        $jobEndTime = microtime(true);
        $duration = round($jobEndTime - $jobStartTime, 2);
        
        $results[$job] = [
            'status' => 'success',
            'duration' => $duration,
            'output' => trim($output)
        ];
        
        echo "✓ Completed in {$duration}s\n";
        echo "Output: " . $output . "\n\n";
        
    } catch (Exception $e) {
        $jobEndTime = microtime(true);
        $duration = round($jobEndTime - $jobStartTime, 2);
        
        $results[$job] = [
            'status' => 'error',
            'duration' => $duration,
            'error' => $e->getMessage()
        ];
        
        echo "✗ Failed in {$duration}s: " . $e->getMessage() . "\n\n";
    }
}

$endTime = microtime(true);
$totalDuration = round($endTime - $startTime, 2);

echo "=== Cron Job Summary ===\n";
echo "Total execution time: {$totalDuration}s\n";
echo "Completed at: " . date('Y-m-d H:i:s') . "\n\n";

$successCount = 0;
$errorCount = 0;

foreach ($results as $job => $result) {
    $status = $result['status'] === 'success' ? '✓' : '✗';
    echo "{$status} {$cronJobs[$job]}: {$result['duration']}s\n";
    
    if ($result['status'] === 'success') {
        $successCount++;
    } else {
        $errorCount++;
        echo "  Error: " . $result['error'] . "\n";
    }
}

echo "\nSummary: {$successCount} successful, {$errorCount} failed\n";

// Log overall cron execution
try {
    logAction(null, 'cron', 'master_runner', null, "Executed all cron jobs. Success: {$successCount}, Errors: {$errorCount}, Duration: {$totalDuration}s");
} catch (Exception $e) {
    error_log('Failed to log master cron execution: ' . $e->getMessage());
}

if ($errorCount > 0) {
    exit(1);
}
?>
