-- Payment Archive System Migration
-- 3-Tier Strategy: Active Table, Recent Archive, Long-term Archive
-- Created: 2025-01-07

-- 1. Create Recent Archive Table (payments last 2 years)
CREATE TABLE IF NOT EXISTS `payments_recent_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL COMMENT 'Original payment ID',
  `lease_id` int NOT NULL,
  `invoice_id` int DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` varchar(50) DEFAULT NULL,
  `payment_method` varchar(100) NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `or_number` varchar(50) NOT NULL DEFAULT '',
  `notes` text,
  `gcash_reference` varchar(100) DEFAULT NULL,
  `check_number` varchar(50) DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `paid_at` timestamp NOT NULL,
  `created_at` timestamp NOT NULL,
  `status` enum('active','void','refunded') DEFAULT 'active',
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_by` int DEFAULT NULL COMMENT 'User who archived this payment',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_original_id` (`original_id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_method` (`method`),
  KEY `idx_paid_at` (`paid_at`),
  KEY `idx_or_number` (`or_number`),
  KEY `idx_status` (`status`),
  KEY `idx_archived_date` (`archived_at`),
  CONSTRAINT `fk_payments_recent_archive_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_recent_archive_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payments_recent_archive_user` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Create Long-term Archive Table (payments older than 2 years)
CREATE TABLE IF NOT EXISTS `payments_longterm_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL COMMENT 'Original payment ID',
  `lease_id` int NOT NULL,
  `invoice_id` int DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` varchar(50) DEFAULT NULL,
  `payment_method` varchar(100) NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `or_number` varchar(50) NOT NULL DEFAULT '',
  `notes` text,
  `gcash_reference` varchar(100) DEFAULT NULL,
  `check_number` varchar(50) DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `paid_at` timestamp NOT NULL,
  `created_at` timestamp NOT NULL,
  `status` enum('active','void','refunded') DEFAULT 'active',
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_by` int DEFAULT NULL,
  `compressed_data` longblob DEFAULT NULL COMMENT 'Compressed JSON data for space efficiency',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_original_id` (`original_id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_method` (`method`),
  KEY `idx_paid_at` (`paid_at`),
  KEY `idx_or_number` (`or_number`),
  KEY `idx_status` (`status`),
  KEY `idx_archived_date` (`archived_at`),
  CONSTRAINT `fk_payments_longterm_archive_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_longterm_archive_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payments_longterm_archive_user` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Create Archive Management Table
CREATE TABLE IF NOT EXISTS `payment_archive_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `archive_type` enum('recent','longterm') NOT NULL,
  `payment_count` int NOT NULL DEFAULT 0,
  `total_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `archived_by` int DEFAULT NULL,
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notes` text,
  PRIMARY KEY (`id`),
  KEY `idx_archive_type` (`archive_type`),
  KEY `idx_archived_date` (`archived_at`),
  CONSTRAINT `fk_payment_archive_log_user` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Add Performance Indexes to Main Payments Table
ALTER TABLE `payments` ADD INDEX `idx_payments_status_date` (`status`, `paid_at`);
ALTER TABLE `payments` ADD INDEX `idx_payments_method_date` (`method`, `paid_at`);
ALTER TABLE `payments` ADD INDEX `idx_payments_recent` (`paid_at`) WHERE `paid_at` >= DATE_SUB(NOW(), INTERVAL 6 MONTH);
ALTER TABLE `payments` ADD INDEX `idx_payments_active` (`status`, `paid_at`) WHERE `status` = 'active';

-- 5. Create Payment Analytics Table
CREATE TABLE IF NOT EXISTS `payment_analytics` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `total_payments` int NOT NULL DEFAULT 0,
  `total_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `cash_count` int NOT NULL DEFAULT 0,
  `cash_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `online_count` int NOT NULL DEFAULT 0,
  `online_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `check_count` int NOT NULL DEFAULT 0,
  `check_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `active_tenants` int NOT NULL DEFAULT 0,
  `collection_rate` decimal(5,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_date` (`date`),
  KEY `idx_date` (`date`),
  KEY `idx_collection_rate` (`collection_rate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Create Archive Stored Procedures
DELIMITER //

-- Procedure to archive payments older than specified days
CREATE PROCEDURE ArchivePayments(IN days_old INT, IN archive_type ENUM('recent','longterm'), IN user_id INT)
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE payment_id INT;
    DECLARE payment_count INT DEFAULT 0;
    DECLARE total_amount DECIMAL(15,2) DEFAULT 0.00;
    
    DECLARE payment_cursor CURSOR FOR
        SELECT p.id, p.amount
        FROM payments p
        WHERE p.status = 'active' 
        AND p.paid_at < DATE_SUB(NOW(), INTERVAL days_old DAY);
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    START TRANSACTION;
    
    OPEN payment_cursor;
    
    read_loop: LOOP
        FETCH payment_cursor INTO payment_id, total_amount;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- Archive to appropriate table based on type
        IF archive_type = 'recent' THEN
            INSERT INTO payments_recent_archive 
            SELECT id, id as original_id, lease_id, invoice_id, amount, method, payment_method,
                   reference_no, or_number, notes, gcash_reference, check_number, bank_name,
                   paid_at, created_at, status, NOW() as archived_at, user_id as archived_by
            FROM payments WHERE id = payment_id;
            
        ELSEIF archive_type = 'longterm' THEN
            INSERT INTO payments_longterm_archive 
            SELECT id, id as original_id, lease_id, invoice_id, amount, method, payment_method,
                   reference_no, or_number, notes, gcash_reference, check_number, bank_name,
                   paid_at, created_at, status, NOW() as archived_at, user_id as archived_by, NULL as compressed_data
            FROM payments WHERE id = payment_id;
        END IF;
        
        -- Delete from main table
        DELETE FROM payments WHERE id = payment_id;
        
        SET payment_count = payment_count + 1;
        
    END LOOP;
    
    CLOSE payment_cursor;
    
    -- Log the archive operation
    INSERT INTO payment_archive_log (archive_type, payment_count, total_amount, archived_by, notes)
    VALUES (archive_type, payment_count, total_amount, user_id, CONCAT('Archived ', payment_count, ' payments older than ', days_old, ' days'));
    
    COMMIT;
    
    SELECT CONCAT('Successfully archived ', payment_count, ' payments') as result;
    
END //

-- Procedure to get payment archive statistics
CREATE PROCEDURE GetPaymentArchiveStatistics()
BEGIN
    SELECT 
        'Active Payments' as table_name,
        COUNT(*) as record_count,
        SUM(amount) as total_amount,
        MIN(paid_at) as oldest_record,
        MAX(paid_at) as newest_record
    FROM payments
    WHERE status = 'active'
    
    UNION ALL
    
    SELECT 
        'Recent Archive' as table_name,
        COUNT(*) as record_count,
        SUM(amount) as total_amount,
        MIN(archived_at) as oldest_record,
        MAX(archived_at) as newest_record
    FROM payments_recent_archive
    
    UNION ALL
    
    SELECT 
        'Long-term Archive' as table_name,
        COUNT(*) as record_count,
        SUM(amount) as total_amount,
        MIN(archived_at) as oldest_record,
        MAX(archived_at) as newest_record
    FROM payments_longterm_archive;
END //

-- Procedure to generate daily payment analytics
CREATE PROCEDURE GeneratePaymentAnalytics(IN target_date DATE)
BEGIN
    DECLARE total_payments INT DEFAULT 0;
    DECLARE total_amount DECIMAL(15,2) DEFAULT 0.00;
    DECLARE cash_count INT DEFAULT 0;
    DECLARE cash_amount DECIMAL(15,2) DEFAULT 0.00;
    DECLARE online_count INT DEFAULT 0;
    DECLARE online_amount DECIMAL(15,2) DEFAULT 0.00;
    DECLARE check_count INT DEFAULT 0;
    DECLARE check_amount DECIMAL(15,2) DEFAULT 0.00;
    DECLARE active_tenants INT DEFAULT 0;
    DECLARE collection_rate DECIMAL(5,2) DEFAULT 0.00;
    
    -- Get payment statistics for the day
    SELECT 
        COUNT(*) as payments,
        COALESCE(SUM(amount), 0) as amount,
        SUM(CASE WHEN method = 'cash' THEN 1 ELSE 0 END) as cash_payments,
        COALESCE(SUM(CASE WHEN method = 'cash' THEN amount ELSE 0 END), 0) as cash_amount,
        SUM(CASE WHEN method = 'online' THEN 1 ELSE 0 END) as online_payments,
        COALESCE(SUM(CASE WHEN method = 'online' THEN amount ELSE 0 END), 0) as online_amount,
        SUM(CASE WHEN method = 'check' THEN 1 ELSE 0 END) as check_payments,
        COALESCE(SUM(CASE WHEN method = 'check' THEN amount ELSE 0 END), 0) as check_amount
    INTO total_payments, total_amount, cash_count, cash_amount, online_count, online_amount, check_count, check_amount
    FROM payments 
    WHERE DATE(paid_at) = target_date AND status = 'active';
    
    -- Get active tenants count
    SELECT COUNT(DISTINCT t.id) INTO active_tenants
    FROM tenants t
    JOIN leases l ON t.id = l.tenant_id
    WHERE l.status = 'active';
    
    -- Calculate collection rate (simplified)
    SET collection_rate = CASE 
        WHEN active_tenants > 0 THEN (total_payments / active_tenants) * 100
        ELSE 0
    END;
    
    -- Insert or update analytics record
    INSERT INTO payment_analytics (
        date, total_payments, total_amount, cash_count, cash_amount,
        online_count, online_amount, check_count, check_amount,
        active_tenants, collection_rate
    ) VALUES (
        target_date, total_payments, total_amount, cash_count, cash_amount,
        online_count, online_amount, check_count, check_amount,
        active_tenants, collection_rate
    ) ON DUPLICATE KEY UPDATE
        total_payments = VALUES(total_payments),
        total_amount = VALUES(total_amount),
        cash_count = VALUES(cash_count),
        cash_amount = VALUES(cash_amount),
        online_count = VALUES(online_count),
        online_amount = VALUES(online_amount),
        check_count = VALUES(check_count),
        check_amount = VALUES(check_amount),
        active_tenants = VALUES(active_tenants),
        collection_rate = VALUES(collection_rate),
        updated_at = NOW();
    
    SELECT CONCAT('Analytics generated for ', target_date) as result;
    
END //

DELIMITER ;

-- 7. Insert initial configuration
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('payment_archive_enabled', '1', 'Enable automatic payment archiving'),
('payment_recent_archive_days', '180', 'Days before moving payments to recent archive (6 months)'),
('payment_longterm_archive_days', '730', 'Days before moving payments to long-term archive (2 years)'),
('payment_archive_auto_run', '1', 'Enable automatic archiving via cron job'),
('payment_performance_monitoring', '1', 'Enable performance monitoring for payment queries'),
('payment_analytics_enabled', '1', 'Enable payment analytics generation');

-- 8. Create views for easy access to all payments
CREATE VIEW `v_all_payments` AS
SELECT 
    id, lease_id, invoice_id, amount, method, payment_method, reference_no, or_number,
    notes, gcash_reference, check_number, bank_name, paid_at, created_at, status,
    paid_at as record_date, 'active' as source_table
FROM payments
WHERE status = 'active'

UNION ALL

SELECT 
    original_id as id, lease_id, invoice_id, amount, method, payment_method, reference_no, or_number,
    notes, gcash_reference, check_number, bank_name, paid_at, created_at, status,
    archived_at as record_date, 'recent_archive' as source_table
FROM payments_recent_archive

UNION ALL

SELECT 
    original_id as id, lease_id, invoice_id, amount, method, payment_method, reference_no, or_number,
    notes, gcash_reference, check_number, bank_name, paid_at, created_at, status,
    archived_at as record_date, 'longterm_archive' as source_table
FROM payments_longterm_archive;

-- Migration completed successfully
SELECT 'Payment Archive System Migration Completed Successfully' as status;
