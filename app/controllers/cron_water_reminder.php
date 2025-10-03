<?php
/**
 * eLease - Water Reading Reminder
 * Cron job script for sending water reading reminders
 * 
 * This script is safe to run daily. It will send reminders only on the configured water_billing_day.
 * Suggested cron: 0 8 * * * php /path/to/eLease/cron_water_reminder.php
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

try {
    $db = Database::getInstance();

    // Gate by system settings
    $enabled = ((string)getSetting('water_billing_enabled', '1') === '1');
    if (!$enabled) {
        echo "Water reading reminders are disabled by settings.\n";
        exit(0);
    }
    $reminderDay = (int)getSetting('water_billing_day', (string)(defined('WATER_BILLING_DAY') ? WATER_BILLING_DAY : 6));
    $today = new DateTime();
    if ((int)$today->format('j') !== (int)$reminderDay) {
        echo "Skipping reminders: today (" . $today->format('Y-m-d') . ") != configured reminder day ({$reminderDay}).\n";
        exit(0);
    }
    $waterRate = (float)getEffectiveWaterRate();
    $overdueCfg = getOverdueSettings(); // ['enabled'=>bool, 'rate'=>float, 'grace_days'=>int]
    
    // Get all active leases
    $stmt = $db->prepare("
        SELECT l.*, u.unit_code, t.id as tenant_id, us.name as tenant_name, us.email, us.id as user_id
        FROM leases l
        JOIN units u ON l.unit_id = u.id
        JOIN tenants t ON l.tenant_id = t.id
        JOIN users us ON t.user_id = us.id
        WHERE l.status = 'active'
    ");
    $stmt->execute();
    $leases = $stmt->fetchAll();
    
    $remindersSent = 0;
    $errors = [];
    
    foreach ($leases as $lease) {
        try {
            // Compose reminder with context
            $dueDate = (new DateTime('last day of this month'))->format('Y-m-d');

            // Check if there are overdue water invoices for this lease
            $stmtW = $db->prepare("
                SELECT COUNT(*) AS c, COALESCE(SUM(ii.total),0) AS amt
                FROM invoices i
                JOIN invoice_items ii ON ii.invoice_id = i.id AND ii.kind = 'water'
                WHERE i.lease_id = ?
                  AND i.status IN ('unpaid','partial')
                  AND i.due_date < CURDATE()
            ");
            $stmtW->execute([$lease['id']]);
            $wStat = $stmtW->fetch() ?: ['c' => 0, 'amt' => 0];
            $overdueCount = (int)$wStat['c'];
            $overdueAmt = (float)$wStat['amt'];

            $penaltyNote = '';
            if (!empty($overdueCfg['enabled'])) {
                $penaltyNote = " Note: Overdue penalties may apply after " . ((int)$overdueCfg['grace_days']) . " day(s) past due.";
            }

            $body  = "Please submit your water meter reading for unit {$lease['unit_code']} today.\n";
            $body .= "Rate: ₱" . number_format($waterRate, 2) . " per unit. Due date for current water bill: " . formatDate($dueDate) . ".\n";
            if ($overdueCount > 0) {
                $body .= "You currently have {$overdueCount} overdue water invoice(s) totaling " . formatCurrency($overdueAmt) . ".{$penaltyNote}\n";
            } else {
                $body .= $penaltyNote ? trim($penaltyNote) . "\n" : "";
            }

            // Notify tenant (in-app + email)
            notifyUser(
                (int)$lease['user_id'],
                "Water Reading Reminder",
                $body,
                true
            );
            $remindersSent++;
        } catch (Exception $e) {
            $errors[] = "Failed to send reminder for lease ID {$lease['id']}: " . $e->getMessage();
        }
    }
    
    // Send reminder to staff and admin
    try {
        $staffRemindersSent = 0;
        
        // Get all admin and staff users
        $stmt = $db->prepare("
            SELECT u.id, u.name, u.email, u.role
            FROM users u
            WHERE u.role IN ('admin', 'staff') AND u.status = 'active'
        ");
        $stmt->execute();
        $staffUsers = $stmt->fetchAll();
        
        foreach ($staffUsers as $staff) {
            try {
                $body = "Water Reading Day Reminder\n\n";
                $body .= "Today is the 14th - Water meter readings are due!\n\n";
                $body .= "Please visit the Water Billing page to enter current water meter readings for all active units.\n\n";
                $body .= "Active leases requiring water readings: " . count($leases) . "\n";
                $body .= "Water rate: ₱" . number_format($waterRate, 2) . " per unit\n\n";
                $body .= "Login to the system and go to Billing > Water Billing to process readings.";
                
                // Notify staff/admin (in-app + email)
                notifyUser(
                    (int)$staff['id'],
                    "Water Reading Day - Action Required",
                    $body,
                    true
                );
                $staffRemindersSent++;
            } catch (Exception $e) {
                $errors[] = "Failed to send staff reminder to {$staff['email']}: " . $e->getMessage();
            }
        }
        
        echo "Staff reminders sent: {$staffRemindersSent}\n";
    } catch (Exception $e) {
        $errors[] = "Failed to send staff reminders: " . $e->getMessage();
    }

    // Log the cron job execution
    logAction(0, 'cron', 'water_reminder', 0, "Sent {$remindersSent} tenant reminders and {$staffRemindersSent} staff reminders on day {$reminderDay}. Errors: " . count($errors));
    
    if (!empty($errors)) {
        error_log("Water reminder cron job errors: " . implode(', ', $errors));
    }
    
    echo "Water reading reminder automation completed (day {$reminderDay}). Tenant reminders: {$remindersSent}, Staff reminders: {$staffRemindersSent}, Errors: " . count($errors) . "\n";
    
} catch (Exception $e) {
    error_log("Water reminder cron job failed: " . $e->getMessage());
    echo "Water reading reminder automation failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>