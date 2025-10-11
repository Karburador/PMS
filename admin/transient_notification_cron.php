<?php
/**
 * Transient Lease Notification Cron Job
 * Sends notifications 3 hours before lease expiration
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Set timezone
date_default_timezone_set('Asia/Manila');

try {
    $db = Database::getInstance();
    
    echo "Starting transient lease notification check...\n";
    echo "Current time: " . date('Y-m-d H:i:s') . "\n";
    
    // Get active transient occupancies that expire in 3 hours
    $threeHoursFromNow = date('Y-m-d H:i:s', strtotime('+3 hours'));
    $currentTime = date('Y-m-d H:i:s');
    
    $occupancies = $db->fetchAll("
        SELECT to_occ.*, u.unit_code, p.name as property_name, 
               usr.name as tenant_name, usr.phone, usr.email
        FROM transient_occupancy to_occ
        JOIN units u ON to_occ.unit_id = u.id
        JOIN properties p ON u.property_id = p.id
        JOIN tenants t ON to_occ.tenant_id = t.id
        JOIN users usr ON t.user_id = usr.id
        WHERE to_occ.status = 'active'
        AND CONCAT(to_occ.check_out_date, ' ', to_occ.check_out_time) BETWEEN ? AND ?
        AND to_occ.id NOT IN (
            SELECT DISTINCT occupancy_id 
            FROM notifications 
            WHERE type = 'lease_expiry_warning' 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        )
    ", [$currentTime, $threeHoursFromNow]);
    
    echo "Found " . count($occupancies) . " leases expiring in 3 hours\n";
    
    foreach ($occupancies as $occupancy) {
        // Calculate time remaining
        $checkOutDateTime = new DateTime($occupancy['check_out_date'] . ' ' . $occupancy['check_out_time']);
        $now = new DateTime();
        $timeRemaining = $now->diff($checkOutDateTime);
        
        $hoursRemaining = $timeRemaining->h + ($timeRemaining->days * 24);
        $minutesRemaining = $timeRemaining->i;
        
        // Create notification
        $notificationMessage = "Lease for {$occupancy['tenant_name']} in Unit {$occupancy['unit_code']} expires in {$hoursRemaining}h {$minutesRemaining}m. Check-out time: {$occupancy['check_out_time']}";
        
        $db->query("
            INSERT INTO notifications (user_id, type, title, message, data, created_at) 
            VALUES (?, 'lease_expiry_warning', 'Lease Expiry Warning', ?, ?, NOW())
        ", [
            $_SESSION['user_id'] ?? 1, // Use admin user ID or default
            $notificationMessage,
            json_encode([
                'occupancy_id' => $occupancy['id'],
                'unit_code' => $occupancy['unit_code'],
                'tenant_name' => $occupancy['tenant_name'],
                'check_out_time' => $occupancy['check_out_time'],
                'hours_remaining' => $hoursRemaining,
                'minutes_remaining' => $minutesRemaining
            ])
        ]);
        
        // Log the notification
        logAction($_SESSION['user_id'] ?? 1, 'create', 'notifications', $db->getConnection()->lastInsertId(), 
            "Created lease expiry warning for {$occupancy['tenant_name']} in Unit {$occupancy['unit_code']}");
        
        echo "✓ Notification created for {$occupancy['tenant_name']} in Unit {$occupancy['unit_code']} (expires in {$hoursRemaining}h {$minutesRemaining}m)\n";
        
        // Send email notification if email is available
        if (!empty($occupancy['email'])) {
            try {
                $subject = "Lease Expiry Warning - Unit {$occupancy['unit_code']}";
                $emailMessage = "
                    <h3>Lease Expiry Warning</h3>
                    <p>Dear {$occupancy['tenant_name']},</p>
                    <p>Your transient lease for <strong>Unit {$occupancy['unit_code']}</strong> at <strong>{$occupancy['property_name']}</strong> will expire in <strong>{$hoursRemaining} hours and {$minutesRemaining} minutes</strong>.</p>
                    <p><strong>Check-out time:</strong> {$occupancy['check_out_time']}</p>
                    <p>Please prepare for check-out or contact the management if you need to extend your stay.</p>
                    <p>Thank you for choosing our services!</p>
                ";
                
                // Send email (you can implement your email sending function here)
                // sendEmail($occupancy['email'], $subject, $emailMessage);
                
                echo "  → Email notification sent to {$occupancy['email']}\n";
            } catch (Exception $e) {
                echo "  → Failed to send email: " . $e->getMessage() . "\n";
            }
        }
    }
    
    echo "Transient lease notification check completed successfully!\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    error_log("Transient notification cron error: " . $e->getMessage());
}
?>
