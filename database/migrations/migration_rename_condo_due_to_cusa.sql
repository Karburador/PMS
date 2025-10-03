-- Migration: Rename condo_due_amount to cusa_amount
-- This migration updates the database to match the code changes

-- Rename the column in leases table
ALTER TABLE `leases` CHANGE COLUMN `condo_due_amount` `cusa_amount` decimal(10,2) DEFAULT 1000.00 COMMENT 'CUSA amount (default ₱1,000)';

-- Update any existing data if needed (optional)
-- UPDATE `leases` SET `cusa_amount` = 1000.00 WHERE `cusa_amount` IS NULL;

-- Verify the change
-- DESCRIBE `leases`;
