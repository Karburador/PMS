-- Update payment methods to standardized Cash/Online/Check system
-- Run this migration to update the payment_submissions table

-- Update the method enum to support the new standardized payment methods
ALTER TABLE `payment_submissions` 
MODIFY COLUMN `method` enum('cash','online','check') COLLATE utf8mb4_unicode_ci NOT NULL;

-- Add new columns for additional payment details
ALTER TABLE `payment_submissions` 
ADD COLUMN `online_method` varchar(50) NULL AFTER `method`,
ADD COLUMN `check_number` varchar(100) NULL AFTER `online_method`,
ADD COLUMN `bank_info` varchar(255) NULL AFTER `check_number`;

-- Update existing records to map to new system
UPDATE `payment_submissions` 
SET 
    `method` = 'online',
    `online_method` = CASE 
        WHEN `method` = 'gcash_qr' THEN 'gcash'
        WHEN `method` = 'gcash' THEN 'gcash'
        WHEN `method` = 'paymaya' THEN 'maya'
        WHEN `method` = 'bank_transfer' THEN 'others'
        WHEN `method` = 'advance_payment' THEN 'others'
        WHEN `method` = 'other' THEN 'others'
        ELSE 'others'
    END
WHERE `method` IN ('gcash_qr', 'gcash', 'paymaya', 'bank_transfer', 'advance_payment', 'other');

UPDATE `payment_submissions` 
SET `method` = 'cash' 
WHERE `method` = 'cash_deposit';

-- Also update the payments table if it has similar enum constraints
-- Check if payments table has method enum and update accordingly
-- ALTER TABLE `payments` 
-- MODIFY COLUMN `method` varchar(50) NULL;

-- Add indexes for better performance
CREATE INDEX idx_payment_submissions_method ON payment_submissions(method);
CREATE INDEX idx_payment_submissions_online_method ON payment_submissions(online_method);
