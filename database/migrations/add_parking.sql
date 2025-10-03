-- Migration: Parking Support (slots, assignments, defaults)
-- Version: 1.7.0
-- Description: Adds parking spaces and assignments with default fees and seeds

START TRANSACTION;

-- Parking spaces table
CREATE TABLE IF NOT EXISTS parking_spaces (
    id INT(11) NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    type ENUM('car','motorcycle') NOT NULL,
    status ENUM('available','reserved','occupied') NOT NULL DEFAULT 'available',
    notes VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_parking_code (code),
    KEY idx_type_status (type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Parking assignments table
CREATE TABLE IF NOT EXISTS parking_assignments (
    id INT(11) NOT NULL AUTO_INCREMENT,
    lease_id INT(11) NOT NULL,
    parking_space_id INT(11) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE DEFAULT NULL,
    monthly_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status ENUM('active','ended') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lease_status (lease_id, status),
    CONSTRAINT fk_pa_lease FOREIGN KEY (lease_id) REFERENCES leases(id) ON DELETE CASCADE,
    CONSTRAINT fk_pa_space FOREIGN KEY (parking_space_id) REFERENCES parking_spaces(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- System settings defaults (idempotent)
INSERT INTO system_settings (setting_key, setting_value, description)
VALUES
('parking_fee_car', '2500', 'Default monthly parking fee for car'),
('parking_fee_motorcycle', '800', 'Default monthly parking fee for motorcycle')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), description = VALUES(description);

-- Seed 8 car slots P-C01..P-C08, 10 motorcycle slots P-M01..P-M10 (idempotent)
-- Car
INSERT IGNORE INTO parking_spaces (code, type) VALUES
('P-C01','car'),('P-C02','car'),('P-C03','car'),('P-C04','car'),
('P-C05','car'),('P-C06','car'),('P-C07','car'),('P-C08','car');
-- Motorcycle
INSERT IGNORE INTO parking_spaces (code, type) VALUES
('P-M01','motorcycle'),('P-M02','motorcycle'),('P-M03','motorcycle'),('P-M04','motorcycle'),
('P-M05','motorcycle'),('P-M06','motorcycle'),('P-M07','motorcycle'),('P-M08','motorcycle'),('P-M09','motorcycle'),('P-M10','motorcycle');

COMMIT;
