-- Migration: Enhanced Lease Termination Features
-- Add checklist_items column to leases table for move-out checklist tracking

-- Add checklist_items column to leases table
ALTER TABLE `leases` ADD COLUMN `checklist_items` JSON DEFAULT NULL AFTER `move_out_notes`;

-- Create lease_termination_logs table for enhanced audit trail
CREATE TABLE `lease_termination_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `lease_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `termination_type` enum('normal','force') NOT NULL DEFAULT 'normal',
  `final_water_reading` decimal(10,2) DEFAULT NULL,
  `unit_condition` varchar(50) DEFAULT NULL,
  `security_deposit_return` decimal(10,2) DEFAULT NULL,
  `final_billing_amount` decimal(10,2) DEFAULT NULL,
  `move_out_notes` text DEFAULT NULL,
  `checklist_items` json DEFAULT NULL,
  `terminated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `lease_id` (`lease_id`),
  KEY `admin_id` (`admin_id`),
  KEY `terminated_at` (`terminated_at`),
  CONSTRAINT `lease_termination_logs_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lease_termination_logs_admin_id_fk` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add indexes for better performance
ALTER TABLE `leases` ADD KEY `checklist_items` ((CAST(`checklist_items` AS CHAR(255) ARRAY)));

