-- Add index on email column for faster login lookups
-- This will significantly improve login performance

-- Check if index already exists before creating
SET @index_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS 
    WHERE TABLE_SCHEMA = 'elease_db' 
    AND TABLE_NAME = 'users' 
    AND INDEX_NAME = 'idx_users_email'
);

-- Only create index if it doesn't exist
SET @sql = IF(@index_exists = 0, 
    'CREATE INDEX idx_users_email ON users(email)', 
    'SELECT "Index idx_users_email already exists" as message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Also add index on role for faster role-based queries
SET @role_index_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS 
    WHERE TABLE_SCHEMA = 'elease_db' 
    AND TABLE_NAME = 'users' 
    AND INDEX_NAME = 'idx_users_role'
);

SET @sql2 = IF(@role_index_exists = 0, 
    'CREATE INDEX idx_users_role ON users(role)', 
    'SELECT "Index idx_users_role already exists" as message'
);

PREPARE stmt2 FROM @sql2;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;

-- Show current indexes on users table
SELECT 
    INDEX_NAME,
    COLUMN_NAME,
    NON_UNIQUE
FROM INFORMATION_SCHEMA.STATISTICS 
WHERE TABLE_SCHEMA = 'elease_db' 
AND TABLE_NAME = 'users'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;
