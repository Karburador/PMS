-- Invoice Archive System Migration
-- 3-Tier Strategy: Active Table, Recent Archive, Long-term Archive
-- Created: 2025-01-07

-- 1. Create Recent Archive Table (paid invoices last 2 years)
CREATE TABLE IF NOT EXISTS `invoices_recent_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL COMMENT 'Original invoice ID',
  `lease_id` int NOT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('paid','void') NOT NULL,
  `total_due` decimal(10,2) NOT NULL,
  `total_paid` decimal(10,2) DEFAULT '0.00',
  `balance_due` decimal(10,2) DEFAULT '0.00',
  `penalty_amount` decimal(10,2) DEFAULT '0.00',
  `notes` text,
  `invoice_type` varchar(50) DEFAULT NULL,
  `base_rent` decimal(10,2) DEFAULT NULL,
  `water_amount` decimal(10,2) DEFAULT NULL,
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_by` int DEFAULT NULL COMMENT 'User who archived this invoice',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_original_id` (`original_id`),
  KEY `idx_invoice_no` (`invoice_no`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_status` (`status`),
  KEY `idx_archived_date` (`archived_at`),
  KEY `idx_issue_date` (`issue_date`),
  CONSTRAINT `fk_invoices_recent_archive_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_invoices_recent_archive_user` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Create Long-term Archive Table (paid invoices older than 2 years)
CREATE TABLE IF NOT EXISTS `invoices_longterm_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL COMMENT 'Original invoice ID',
  `lease_id` int NOT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('paid','void') NOT NULL,
  `total_due` decimal(10,2) NOT NULL,
  `total_paid` decimal(10,2) DEFAULT '0.00',
  `balance_due` decimal(10,2) DEFAULT '0.00',
  `penalty_amount` decimal(10,2) DEFAULT '0.00',
  `notes` text,
  `invoice_type` varchar(50) DEFAULT NULL,
  `base_rent` decimal(10,2) DEFAULT NULL,
  `water_amount` decimal(10,2) DEFAULT NULL,
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_by` int DEFAULT NULL,
  `compressed_data` longblob DEFAULT NULL COMMENT 'Compressed JSON data for space efficiency',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_original_id` (`original_id`),
  KEY `idx_invoice_no` (`invoice_no`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_status` (`status`),
  KEY `idx_archived_date` (`archived_at`),
  CONSTRAINT `fk_invoices_longterm_archive_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_invoices_longterm_archive_user` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Create Archive Items Tables
CREATE TABLE IF NOT EXISTS `invoice_items_recent_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL,
  `invoice_id` int NOT NULL,
  `kind` enum('rent','water','maintenance','advance','deposit','penalty','other') NOT NULL,
  `description` varchar(255) NOT NULL,
  `qty` decimal(10,2) NOT NULL DEFAULT '1.00',
  `unit_price` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_kind` (`kind`),
  KEY `idx_archived_date` (`archived_at`),
  CONSTRAINT `fk_invoice_items_recent_archive` FOREIGN KEY (`invoice_id`) REFERENCES `invoices_recent_archive` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoice_items_longterm_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL,
  `invoice_id` int NOT NULL,
  `kind` enum('rent','water','maintenance','advance','deposit','penalty','other') NOT NULL,
  `description` varchar(255) NOT NULL,
  `qty` decimal(10,2) NOT NULL DEFAULT '1.00',
  `unit_price` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_kind` (`kind`),
  KEY `idx_archived_date` (`archived_at`),
  CONSTRAINT `fk_invoice_items_longterm_archive` FOREIGN KEY (`invoice_id`) REFERENCES `invoices_longterm_archive` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Create Archive Management Table
CREATE TABLE IF NOT EXISTS `invoice_archive_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `archive_type` enum('recent','longterm') NOT NULL,
  `invoice_count` int NOT NULL DEFAULT 0,
  `total_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `archived_by` int DEFAULT NULL,
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notes` text,
  PRIMARY KEY (`id`),
  KEY `idx_archive_type` (`archive_type`),
  KEY `idx_archived_date` (`archived_at`),
  CONSTRAINT `fk_invoice_archive_log_user` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Add Performance Indexes to Main Tables
ALTER TABLE `invoices` ADD INDEX `idx_invoices_status_date` (`status`, `due_date`);
ALTER TABLE `invoices` ADD INDEX `idx_invoices_lease_status` (`lease_id`, `status`);
ALTER TABLE `invoices` ADD INDEX `idx_invoices_overdue` (`status`, `due_date`) WHERE `status` IN ('unpaid', 'partial');
ALTER TABLE `invoices` ADD INDEX `idx_invoices_recent` (`created_at`) WHERE `created_at` >= DATE_SUB(NOW(), INTERVAL 1 YEAR);

-- 6. Create Archive Stored Procedures
DELIMITER //

-- Procedure to archive paid invoices older than specified days
CREATE PROCEDURE ArchivePaidInvoices(IN days_old INT, IN archive_type ENUM('recent','longterm'), IN user_id INT)
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE invoice_id INT;
    DECLARE invoice_count INT DEFAULT 0;
    DECLARE total_amount DECIMAL(15,2) DEFAULT 0.00;
    
    DECLARE invoice_cursor CURSOR FOR
        SELECT i.id, i.total_due
        FROM invoices i
        WHERE i.status = 'paid' 
        AND i.created_at < DATE_SUB(NOW(), INTERVAL days_old DAY);
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    START TRANSACTION;
    
    OPEN invoice_cursor;
    
    read_loop: LOOP
        FETCH invoice_cursor INTO invoice_id, total_amount;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- Archive to appropriate table based on type
        IF archive_type = 'recent' THEN
            INSERT INTO invoices_recent_archive 
            SELECT id, id as original_id, lease_id, invoice_no, issue_date, due_date, status,
                   total_due, total_paid, balance_due, penalty_amount, notes, invoice_type,
                   base_rent, water_amount, NOW() as archived_at, user_id as archived_by
            FROM invoices WHERE id = invoice_id;
            
            INSERT INTO invoice_items_recent_archive
            SELECT id, id as original_id, invoice_id, kind, description, qty, unit_price, total, NOW() as archived_at
            FROM invoice_items WHERE invoice_id = invoice_id;
            
        ELSEIF archive_type = 'longterm' THEN
            INSERT INTO invoices_longterm_archive 
            SELECT id, id as original_id, lease_id, invoice_no, issue_date, due_date, status,
                   total_due, total_paid, balance_due, penalty_amount, notes, invoice_type,
                   base_rent, water_amount, NOW() as archived_at, user_id as archived_by, NULL as compressed_data
            FROM invoices WHERE id = invoice_id;
            
            INSERT INTO invoice_items_longterm_archive
            SELECT id, id as original_id, invoice_id, kind, description, qty, unit_price, total, NOW() as archived_at
            FROM invoice_items WHERE invoice_id = invoice_id;
        END IF;
        
        -- Delete from main tables
        DELETE FROM invoice_items WHERE invoice_id = invoice_id;
        DELETE FROM invoices WHERE id = invoice_id;
        
        SET invoice_count = invoice_count + 1;
        
    END LOOP;
    
    CLOSE invoice_cursor;
    
    -- Log the archive operation
    INSERT INTO invoice_archive_log (archive_type, invoice_count, total_amount, archived_by, notes)
    VALUES (archive_type, invoice_count, total_amount, user_id, CONCAT('Archived ', invoice_count, ' invoices older than ', days_old, ' days'));
    
    COMMIT;
    
    SELECT CONCAT('Successfully archived ', invoice_count, ' invoices') as result;
    
END //

-- Procedure to get archive statistics
CREATE PROCEDURE GetArchiveStatistics()
BEGIN
    SELECT 
        'Active Invoices' as table_name,
        COUNT(*) as record_count,
        SUM(total_due) as total_amount,
        MIN(created_at) as oldest_record,
        MAX(created_at) as newest_record
    FROM invoices
    WHERE status IN ('unpaid', 'partial')
    
    UNION ALL
    
    SELECT 
        'Recent Archive' as table_name,
        COUNT(*) as record_count,
        SUM(total_due) as total_amount,
        MIN(archived_at) as oldest_record,
        MAX(archived_at) as newest_record
    FROM invoices_recent_archive
    
    UNION ALL
    
    SELECT 
        'Long-term Archive' as table_name,
        COUNT(*) as record_count,
        SUM(total_due) as total_amount,
        MIN(archived_at) as oldest_record,
        MAX(archived_at) as newest_record
    FROM invoices_longterm_archive;
END //

DELIMITER ;

-- 7. Insert initial configuration
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('invoice_archive_enabled', '1', 'Enable automatic invoice archiving'),
('invoice_recent_archive_days', '730', 'Days before moving paid invoices to recent archive (2 years)'),
('invoice_longterm_archive_days', '1095', 'Days before moving paid invoices to long-term archive (3 years)'),
('invoice_archive_auto_run', '1', 'Enable automatic archiving via cron job'),
('invoice_performance_monitoring', '1', 'Enable performance monitoring for invoice queries');

-- 8. Create views for easy access to all invoices
CREATE VIEW `v_all_invoices` AS
SELECT 
    id, lease_id, invoice_no, issue_date, due_date, status, total_due, total_paid, 
    balance_due, penalty_amount, notes, invoice_type, base_rent, water_amount,
    created_at as record_date, 'active' as source_table
FROM invoices
WHERE status IN ('unpaid', 'partial')

UNION ALL

SELECT 
    original_id as id, lease_id, invoice_no, issue_date, due_date, status, total_due, total_paid,
    balance_due, penalty_amount, notes, invoice_type, base_rent, water_amount,
    archived_at as record_date, 'recent_archive' as source_table
FROM invoices_recent_archive

UNION ALL

SELECT 
    original_id as id, lease_id, invoice_no, issue_date, due_date, status, total_due, total_paid,
    balance_due, penalty_amount, notes, invoice_type, base_rent, water_amount,
    archived_at as record_date, 'longterm_archive' as source_table
FROM invoices_longterm_archive;

-- Migration completed successfully
SELECT 'Invoice Archive System Migration Completed Successfully' as status;
