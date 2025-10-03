-- Add CUSA and Parking types to ledger_entries table
ALTER TABLE ledger_entries 
MODIFY COLUMN type ENUM('advance','deposit','rent','water','payment','cusa','parking') NOT NULL;
