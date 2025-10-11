-- Simplified Payment Archive System Migration
-- Essential tables only - no stored procedures for now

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
  KEY `idx_archived_date` (`archived_at`)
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
  KEY `idx_archived_date` (`archived_at`)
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
  KEY `idx_archived_date` (`archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Create Payment Analytics Table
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

-- 5. Add Performance Indexes to Main Payments Table (if they don't exist)
-- Note: These indexes may already exist, so we'll skip if they do
SET @sql = 'ALTER TABLE `payments` ADD INDEX `idx_payments_status_date` (`status`, `paid_at`)';
SET @sql = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_payments_status_date') = 0, @sql, 'SELECT "Index idx_payments_status_date already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = 'ALTER TABLE `payments` ADD INDEX `idx_payments_method_date` (`method`, `paid_at`)';
SET @sql = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_payments_method_date') = 0, @sql, 'SELECT "Index idx_payments_method_date already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 6. Insert initial configuration
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('payment_archive_enabled', '1', 'Enable automatic payment archiving'),
('payment_recent_archive_days', '180', 'Days before moving payments to recent archive (6 months)'),
('payment_longterm_archive_days', '730', 'Days before moving payments to long-term archive (2 years)'),
('payment_archive_auto_run', '1', 'Enable automatic archiving via cron job'),
('payment_performance_monitoring', '1', 'Enable performance monitoring for payment queries'),
('payment_analytics_enabled', '1', 'Enable payment analytics generation');

-- Migration completed successfully
SELECT 'Payment Archive System Migration Completed Successfully' as status;
