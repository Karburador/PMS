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
    $today = new DateTime();
    $todayDay = (int)$today->format('j');
    
    // Run on day 6 (admin reading day) and day 13 (due date reminder)
    if ($todayDay !== 6 && $todayDay !== 13) {
        echo "Water reminder cron: Today is day {$todayDay}, skipping (runs on days 6 and 13).\n";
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
    
    if ($todayDay === 6) {
        // Day 6: Admin reading day - notify staff to read meters
        echo "Day 6: Sending admin water reading reminders...\n";
        
        foreach ($leases as $lease) {
            try {
                $body = "Water meter reading is due today for unit {$lease['unit_code']}.\n";
                $body .= "Please read the current water meter and enter the reading in the system.\n";
                $body .= "Water rate: ₱" . number_format($waterRate, 2) . " per cubic meter.\n";
                $body .= "Bills will be generated and due on the 13th of this month.";

                // Notify tenant about reading day
                notifyUser(
                    (int)$lease['user_id'],
                    "Water Meter Reading Day",
                    $body,
                    true
                );
                $remindersSent++;
            } catch (Exception $e) {
                $errors[] = "Failed to send reading reminder for lease ID {$lease['id']}: " . $e->getMessage();
            }
        }
    } elseif ($todayDay === 13) {
        // Day 13: Due date reminder - notify tenants about payment due
        echo "Day 13: Sending water bill due date reminders...\n";
        
        foreach ($leases as $lease) {
            try {
                // Check for current month water bills
                $stmtW = $db->prepare("
                    SELECT i.id, i.invoice_no, i.total_due, i.due_date
                    FROM invoices i
                    WHERE i.lease_id = ?
                      AND i.invoice_type = 'water'
                      AND i.status IN ('unpaid', 'partial')
                      AND DATE_FORMAT(i.issue_date, '%Y-%m') = ?
                ");
                $stmtW->execute([$lease['id'], $today->format('Y-m')]);
                $waterBills = $stmtW->fetchAll();

                if (!empty($waterBills)) {
                    $totalDue = array_sum(array_column($waterBills, 'total_due'));
                    
                    $body = "Your water bill is due today for unit {$lease['unit_code']}.\n\n";
                    $body .= "Total amount due: " . formatCurrency($totalDue) . "\n";
                    $body .= "Due date: " . formatDate($today->format('Y-m-d')) . "\n\n";
                    $body .= "Please pay immediately to avoid a 5% late payment penalty that will be applied tomorrow.\n";
                    $body .= "Payment methods: Cash at office or GCash (see payment instructions in your account).";

                    // Notify tenant about payment due
                    notifyUser(
                        (int)$lease['user_id'],
                        "Water Bill Due Today",
                        $body,
                        true
                    );
                    $remindersSent++;
                }
            } catch (Exception $e) {
                $errors[] = "Failed to send due date reminder for lease ID {$lease['id']}: " . $e->getMessage();
            }
        }
    }
    
    // Send reminder to staff and admin on day 6
    if ($todayDay === 6) {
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
                    $body = "Water Meter Reading Day - Action Required\n\n";
                    $body .= "Today is the 6th - Water meter readings are due!\n\n";
                    $body .= "Please visit the Water Billing page to enter current water meter readings for all active units.\n\n";
                    $body .= "Active leases requiring water readings: " . count($leases) . "\n";
                    $body .= "Water rate: ₱" . number_format($waterRate, 2) . " per cubic meter\n\n";
                    $body .= "Login to the system and go to Billing > Water Billing to process readings.\n";
                    $body .= "Bills will be due on the 13th of this month.";
                    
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
    } else {
        $staffRemindersSent = 0;
    }

    // Log the cron job execution
    logAction(0, 'cron', 'water_reminder', 0, "Sent {$remindersSent} tenant reminders and {$staffRemindersSent} staff reminders on day {$todayDay}. Errors: " . count($errors));
    
    if (!empty($errors)) {
        error_log("Water reminder cron job errors: " . implode(', ', $errors));
    }
    
    echo "Water reading reminder automation completed (day {$todayDay}). Tenant reminders: {$remindersSent}, Staff reminders: {$staffRemindersSent}, Errors: " . count($errors) . "\n";
    
} catch (Exception $e) {
    error_log("Water reminder cron job failed: " . $e->getMessage());
    echo "Water reading reminder automation failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>