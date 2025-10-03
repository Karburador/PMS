-- Enhanced Transient Tables Migration
-- Add new columns to support comprehensive transient lease process

-- Add new columns to transient_occupancy table
ALTER TABLE `transient_occupancy` 
ADD COLUMN `deposit_amount` decimal(10,2) DEFAULT 0.00 COMMENT 'Security deposit amount',
ADD COLUMN `total_with_deposit` decimal(10,2) DEFAULT 0.00 COMMENT 'Total amount including deposit',
ADD COLUMN `actual_check_out_date` date DEFAULT NULL COMMENT 'Actual check-out date',
ADD COLUMN `actual_check_out_time` time DEFAULT NULL COMMENT 'Actual check-out time',
ADD COLUMN `late_checkout_hours` int(11) DEFAULT 0 COMMENT 'Hours of late checkout',
ADD COLUMN `late_checkout_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Fee for late checkout',
ADD COLUMN `final_notes` text DEFAULT NULL COMMENT 'Final notes at checkout',
ADD COLUMN `completed_at` timestamp NULL DEFAULT NULL COMMENT 'When the stay was completed',
ADD COLUMN `invoice_id` int(11) DEFAULT NULL COMMENT 'Reference to main invoice',
ADD COLUMN `status` enum('active','completed','cancelled') DEFAULT 'active' COMMENT 'Current status of the occupancy';

-- Add new columns to transient_billing table
ALTER TABLE `transient_billing` 
ADD COLUMN `billing_type` enum('daily','deposit','late_checkout') DEFAULT 'daily' COMMENT 'Type of billing',
ADD COLUMN `payment_id` int(11) DEFAULT NULL COMMENT 'Reference to payment record',
ADD COLUMN `status` enum('pending','paid','cancelled') DEFAULT 'pending' COMMENT 'Payment status';

-- Add indexes for better performance
ALTER TABLE `transient_occupancy` 
ADD INDEX `idx_status` (`status`),
ADD INDEX `idx_completed_at` (`completed_at`),
ADD INDEX `idx_invoice_id` (`invoice_id`);

ALTER TABLE `transient_billing` 
ADD INDEX `idx_billing_type` (`billing_type`),
ADD INDEX `idx_payment_id` (`payment_id`),
ADD INDEX `idx_status` (`status`);

-- Add foreign key constraints
ALTER TABLE `transient_occupancy` 
ADD CONSTRAINT `fk_transient_occupancy_invoice` 
FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL;

ALTER TABLE `transient_billing` 
ADD CONSTRAINT `fk_transient_billing_payment` 
FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL;
