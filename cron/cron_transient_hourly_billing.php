<?php
/**
 * Cron job for hourly transient billing
 * Runs every hour to check for overdue transient stays and apply hourly charges
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

$db = Database::getInstance();

echo "=== Transient Hourly Billing Cron Job ===\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n\n";

try {
    // Get all active transient occupancies that are past their checkout time
    $currentDateTime = new DateTime();
    $currentDate = $currentDateTime->format('Y-m-d');
    $currentTime = $currentDateTime->format('H:i:s');
    
    $occupancies = $db->fetchAll("
        SELECT to_occ.*, u.unit_code, t.first_name, t.last_name, usr.phone, usr.email
        FROM transient_occupancy to_occ
        JOIN units u ON to_occ.unit_id = u.id
        JOIN tenants t ON to_occ.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE to_occ.status = 'active' 
        AND (
            to_occ.check_out_date < ? 
            OR (to_occ.check_out_date = ? AND to_occ.check_out_time < ?)
        )
        ORDER BY to_occ.check_out_date, to_occ.check_out_time
    ", [$currentDate, $currentDate, $currentTime]);
    
    echo "Found " . count($occupancies) . " overdue transient occupancies\n\n";
    
    $totalCharged = 0;
    $processedCount = 0;
    
    foreach ($occupancies as $occupancy) {
        echo "Processing occupancy ID: {$occupancy['id']} - Unit: {$occupancy['unit_code']}\n";
        echo "Guest: {$occupancy['first_name']} {$occupancy['last_name']}\n";
        echo "Scheduled checkout: {$occupancy['check_out_date']} {$occupancy['check_out_time']}\n";
        
        // Calculate hours overdue
        $scheduledCheckOut = new DateTime($occupancy['check_out_date'] . ' ' . $occupancy['check_out_time']);
        $timeDiff = $currentDateTime->getTimestamp() - $scheduledCheckOut->getTimestamp();
        $hoursOverdue = ceil($timeDiff / 3600); // Round up to next hour
        
        echo "Hours overdue: {$hoursOverdue}\n";
        
        if ($hoursOverdue > 0) {
            // Calculate hourly charge (₱100 per hour)
            $hourlyCharge = $hoursOverdue * 100;
            $totalCharged += $hourlyCharge;
            
            echo "Hourly charge: ₱{$hourlyCharge}\n";
            
            // Create hourly billing record
            $stmt = $db->prepare("
                INSERT INTO transient_billing 
                (occupancy_id, unit_id, tenant_id, billing_date, daily_rate, amount, status, billing_type) 
                VALUES (?, ?, ?, ?, 0, ?, 'pending', 'late_checkout')
            ");
            $stmt->execute([
                $occupancy['id'], 
                $occupancy['unit_id'], 
                $occupancy['tenant_id'], 
                $currentDate, 
                $hourlyCharge
            ]);
            
            // Update occupancy record with latest late checkout info
            $stmt = $db->prepare("
                UPDATE transient_occupancy 
                SET late_checkout_hours = ?, late_checkout_fee = ?
                WHERE id = ?
            ");
            $stmt->execute([$hoursOverdue, $hourlyCharge, $occupancy['id']]);
            
            // Create ledger entry
            createLedgerEntry(
                $occupancy['tenant_id'], 
                'debit', 
                'transient', 
                "Late checkout fee - {$hoursOverdue} hours overdue", 
                $hourlyCharge, 
                null, 
                'late_checkout', 
                $currentDate
            );
            
            // Log the action
            logAction(
                $_SESSION['user_id'] ?? 1, 
                'update', 
                'transient_occupancy', 
                $occupancy['id'], 
                "Applied hourly late checkout fee: ₱{$hourlyCharge} for {$hoursOverdue} hours overdue"
            );
            
            echo "✓ Applied hourly charge of ₱{$hourlyCharge}\n";
        }
        
        $processedCount++;
        echo "---\n";
    }
    
    echo "\n=== Summary ===\n";
    echo "Processed: {$processedCount} occupancies\n";
    echo "Total charged: ₱{$totalCharged}\n";
    echo "Completed at: " . date('Y-m-d H:i:s') . "\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    error_log("Transient hourly billing cron error: " . $e->getMessage());
}
?>
