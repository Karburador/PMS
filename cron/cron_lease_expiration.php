<?php
/**
 * eLease - Lease Expiration Automation
 * Cron job script for automatically marking expired leases
 * 
 * This script should be run daily via cron job:
 * 0 0 * * * php /path/to/eLease/cron_lease_expiration.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

try {
    $db = Database::getInstance();
    
    echo "Starting lease expiration check..." . PHP_EOL;
    
    // Get leases that should be expired (end_date < today and status = 'active')
    $expiredLeases = $db->fetchAll("
        SELECT l.*, u.unit_code, usr.name as tenant_name, usr.email as tenant_email, usr.id as user_id
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.status = 'active' AND l.end_date < CURDATE()
        ORDER BY l.end_date ASC
    ");
    
    $expiredCount = count($expiredLeases);
    echo "Found {$expiredCount} leases that should be expired" . PHP_EOL;
    
    if ($expiredCount > 0) {
        $db->beginTransaction();
        
        try {
            foreach ($expiredLeases as $lease) {
                echo "Processing expired lease ID {$lease['id']}: {$lease['tenant_name']} ({$lease['unit_code']})" . PHP_EOL;
                
                // Update lease status to expired
                $stmt = $db->prepare("
                    UPDATE leases 
                    SET status = 'expired', 
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$lease['id']]);
                
                // Log the action
                logAction(
                    null, // System action
                    'lease_expired', 
                    'lease', 
                    $lease['id'], 
                    "Lease automatically expired on {$lease['end_date']} for tenant {$lease['tenant_name']} in unit {$lease['unit_code']}"
                );
                
                // Send notification to tenant
                $emailMessage = "Your lease for unit {$lease['unit_code']} has expired on {$lease['end_date']}.\n\n";
                $emailMessage .= "Please contact the property management to discuss renewal or move-out procedures.\n\n";
                $emailMessage .= "If you have any questions, please contact us immediately.";
                
                notifyUser(
                    $lease['user_id'],
                    "Lease Expired - Action Required",
                    $emailMessage,
                    true
                );
                
                echo "  - Marked as expired and notified tenant" . PHP_EOL;
            }
            
            $db->commit();
            echo "Successfully processed {$expiredCount} expired leases" . PHP_EOL;
            
        } catch (Exception $e) {
            $db->rollback();
            echo "Error processing expired leases: " . $e->getMessage() . PHP_EOL;
            throw $e;
        }
    }
    
    // Check for leases expiring soon (next 7 days) and send reminders
    echo "Checking for leases expiring soon..." . PHP_EOL;
    $expiringSoon = $db->fetchAll("
        SELECT l.*, u.unit_code, usr.name as tenant_name, usr.email as tenant_email, usr.id as user_id,
               DATEDIFF(l.end_date, CURDATE()) as days_remaining
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE l.status = 'active' 
        AND l.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        ORDER BY l.end_date ASC
    ");
    
    $expiringCount = count($expiringSoon);
    echo "Found {$expiringCount} leases expiring in the next 7 days" . PHP_EOL;
    
    if ($expiringCount > 0) {
        foreach ($expiringSoon as $lease) {
            echo "Sending expiration reminder for lease ID {$lease['id']}: {$lease['tenant_name']} ({$lease['unit_code']}) - {$lease['days_remaining']} days remaining" . PHP_EOL;
            
            $emailMessage = "Your lease for unit {$lease['unit_code']} will expire in {$lease['days_remaining']} days on {$lease['end_date']}.\n\n";
            $emailMessage .= "Please contact the property management to discuss renewal or move-out procedures.\n\n";
            $emailMessage .= "If you plan to renew, please submit your renewal request as soon as possible.";
            
            notifyUser(
                $lease['user_id'],
                "Lease Expiration Reminder",
                $emailMessage,
                true
            );
            
            echo "  - Reminder sent to tenant" . PHP_EOL;
        }
    }
    
    echo "Lease expiration check completed successfully!" . PHP_EOL;
    
} catch (Exception $e) {
    echo "Error in lease expiration check: " . $e->getMessage() . PHP_EOL;
    error_log('Lease expiration cron error: ' . $e->getMessage());
    exit(1);
}
?>
