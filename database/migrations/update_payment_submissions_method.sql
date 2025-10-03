-- Update payment_submissions table to support new payment methods
-- This migration updates the method column to support all payment types

USE elease_db;

-- Update the method column to support all payment methods
ALTER TABLE `payment_submissions` 
MODIFY COLUMN `method` enum('gcash_qr','cash','bank_transfer','gcash','paymaya','cash_deposit','advance_payment','other') COLLATE utf8mb4_unicode_ci NOT NULL;

-- Also update payment_method column for consistency (if it exists)
ALTER TABLE `payment_submissions` 
MODIFY COLUMN `payment_method` enum('gcash_qr','cash','bank_transfer','gcash','paymaya','cash_deposit','advance_payment','other') COLLATE utf8mb4_unicode_ci NOT NULL;

-- Show the updated structure
DESCRIBE `payment_submissions`;
