-- Add OR# (Official Receipt Number) column to payments table
ALTER TABLE payments 
ADD COLUMN or_number VARCHAR(50) NOT NULL DEFAULT '' AFTER reference_no;

-- Add index for better performance
CREATE INDEX idx_payments_or_number ON payments(or_number);
