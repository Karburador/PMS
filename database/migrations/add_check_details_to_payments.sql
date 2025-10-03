-- Add check payment details to payments table
-- Migration: add_check_details_to_payments.sql

-- Add check number and bank name columns to payments table
ALTER TABLE payments 
ADD COLUMN check_number VARCHAR(50) NULL AFTER gcash_reference,
ADD COLUMN bank_name VARCHAR(100) NULL AFTER check_number;

-- Add indexes for better performance
CREATE INDEX idx_payments_check_number ON payments (check_number);
CREATE INDEX idx_payments_bank_name ON payments (bank_name);

-- Update existing check payments to have proper method details
-- This will extract check number and bank name from the existing method field
UPDATE payments 
SET 
    check_number = CASE 
        WHEN method = 'check' AND payment_method LIKE 'Check #%' 
        THEN SUBSTRING(payment_method, 8, LOCATE(' (', payment_method) - 8)
        ELSE NULL 
    END,
    bank_name = CASE 
        WHEN method = 'check' AND payment_method LIKE '%(%' 
        THEN SUBSTRING(payment_method, LOCATE('(', payment_method) + 1, LOCATE(')', payment_method) - LOCATE('(', payment_method) - 1)
        ELSE NULL 
    END
WHERE method = 'check';
