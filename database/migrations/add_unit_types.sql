-- Migration: Add Unit Types and Billing Frequency Support
-- Version: 1.6.0
-- Date: 2025-01-26
-- Description: Add support for transient units with daily billing

-- Add new columns to units table
ALTER TABLE units 
ADD COLUMN unit_type ENUM('residential', 'commercial', 'transient') DEFAULT 'residential' AFTER property_id,
ADD COLUMN billing_frequency ENUM('monthly', 'daily', 'weekly') DEFAULT 'monthly' AFTER unit_type,
ADD COLUMN daily_rate DECIMAL(10,2) DEFAULT NULL AFTER billing_frequency,
ADD COLUMN weekly_rate DECIMAL(10,2) DEFAULT NULL AFTER daily_rate;

-- Add indexes for better performance
ALTER TABLE units 
ADD INDEX idx_unit_type (unit_type),
ADD INDEX idx_billing_frequency (billing_frequency);

-- Update existing units to have proper billing frequency based on unit type
UPDATE units SET 
    unit_type = 'residential',
    billing_frequency = 'monthly'
WHERE unit_type IS NULL OR unit_type = '';

-- Add comments for documentation
ALTER TABLE units 
MODIFY COLUMN unit_type ENUM('residential', 'commercial', 'transient') DEFAULT 'residential' COMMENT 'Type of rental unit',
MODIFY COLUMN billing_frequency ENUM('monthly', 'daily', 'weekly') DEFAULT 'monthly' COMMENT 'How often this unit is billed',
MODIFY COLUMN daily_rate DECIMAL(10,2) DEFAULT NULL COMMENT 'Daily rate for transient units',
MODIFY COLUMN weekly_rate DECIMAL(10,2) DEFAULT NULL COMMENT 'Weekly rate for weekly billing units';

-- Create a view for easy unit type filtering
CREATE OR REPLACE VIEW units_by_type AS
SELECT 
    u.*,
    p.name as property_name,
    p.property_type,
    CASE 
        WHEN u.unit_type = 'transient' THEN u.daily_rate
        WHEN u.billing_frequency = 'weekly' THEN u.weekly_rate
        ELSE u.monthly_rent
    END as effective_rate,
    CASE 
        WHEN u.unit_type = 'transient' THEN 'Daily'
        WHEN u.billing_frequency = 'weekly' THEN 'Weekly'
        ELSE 'Monthly'
    END as rate_period
FROM units u
LEFT JOIN properties p ON u.property_id = p.id;

-- Add sample transient unit (optional - remove if not needed)
-- INSERT INTO units (property_id, unit_code, unit_type, billing_frequency, daily_rate, monthly_rent, status) 
-- VALUES (1, 'TR-001', 'transient', 'daily', 1800.00, 0, 'available');

-- Update system settings to include transient billing settings
INSERT INTO system_settings (setting_key, setting_value, description) VALUES 
('transient_billing_enabled', '1', 'Enable daily billing for transient units'),
('transient_auto_billing', '1', 'Automatically generate daily bills for transient units'),
('transient_checkout_time', '12:00', 'Default checkout time for transient units'),
('transient_grace_period_hours', '2', 'Grace period in hours for late checkout')
ON DUPLICATE KEY UPDATE 
setting_value = VALUES(setting_value),
description = VALUES(description);

-- Create table for transient occupancy tracking
CREATE TABLE IF NOT EXISTS transient_occupancy (
    id INT(11) NOT NULL AUTO_INCREMENT,
    unit_id INT(11) NOT NULL,
    tenant_id INT(11) NOT NULL,
    check_in_date DATE NOT NULL,
    check_out_date DATE NOT NULL,
    check_in_time TIME DEFAULT '15:00',
    check_out_time TIME DEFAULT '12:00',
    daily_rate DECIMAL(10,2) NOT NULL,
    total_days INT(11) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('active', 'completed', 'cancelled') DEFAULT 'active',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_unit_id (unit_id),
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_check_in_date (check_in_date),
    INDEX idx_check_out_date (check_out_date),
    INDEX idx_status (status),
    CONSTRAINT fk_transient_occupancy_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE CASCADE,
    CONSTRAINT fk_transient_occupancy_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create table for transient billing
CREATE TABLE IF NOT EXISTS transient_billing (
    id INT(11) NOT NULL AUTO_INCREMENT,
    occupancy_id INT(11) NOT NULL,
    unit_id INT(11) NOT NULL,
    tenant_id INT(11) NOT NULL,
    billing_date DATE NOT NULL,
    daily_rate DECIMAL(10,2) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'paid', 'overdue') DEFAULT 'pending',
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_occupancy_id (occupancy_id),
    INDEX idx_unit_id (unit_id),
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_billing_date (billing_date),
    INDEX idx_status (status),
    CONSTRAINT fk_transient_billing_occupancy FOREIGN KEY (occupancy_id) REFERENCES transient_occupancy(id) ON DELETE CASCADE,
    CONSTRAINT fk_transient_billing_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE CASCADE,
    CONSTRAINT fk_transient_billing_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add comments for documentation
ALTER TABLE transient_occupancy 
MODIFY COLUMN check_in_date DATE NOT NULL COMMENT 'Date when guest checked in',
MODIFY COLUMN check_out_date DATE NOT NULL COMMENT 'Date when guest is expected to check out',
MODIFY COLUMN check_in_time TIME DEFAULT '15:00' COMMENT 'Time when guest checked in',
MODIFY COLUMN check_out_time TIME DEFAULT '12:00' COMMENT 'Time when guest is expected to check out',
MODIFY COLUMN daily_rate DECIMAL(10,2) NOT NULL COMMENT 'Daily rate charged for this stay',
MODIFY COLUMN total_days INT(11) NOT NULL COMMENT 'Total number of days for this stay',
MODIFY COLUMN total_amount DECIMAL(10,2) NOT NULL COMMENT 'Total amount for the entire stay',
MODIFY COLUMN status ENUM('active', 'completed', 'cancelled') DEFAULT 'active' COMMENT 'Current status of the occupancy';

-- Create indexes for better performance on transient tables
CREATE INDEX idx_transient_occupancy_dates ON transient_occupancy (check_in_date, check_out_date);
CREATE INDEX idx_transient_billing_dates ON transient_billing (billing_date, status);

-- Add sample data (optional - remove if not needed)
-- INSERT INTO units (property_id, unit_code, unit_type, billing_frequency, daily_rate, monthly_rent, status) 
-- VALUES (1, 'TR-001', 'transient', 'daily', 1800.00, 0, 'available');

COMMIT;
