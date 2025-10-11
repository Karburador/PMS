-- Migration: Create tenant application details table
-- This table stores comprehensive tenant application information

CREATE TABLE IF NOT EXISTS `tenant_application_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL,
  `alias` varchar(255) DEFAULT NULL,
  `address_city` varchar(255) DEFAULT NULL,
  `address_province` varchar(255) DEFAULT NULL,
  `birthday` date DEFAULT NULL,
  `birthplace` varchar(255) DEFAULT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `position` varchar(255) DEFAULT NULL,
  `company_phone` varchar(50) DEFAULT NULL,
  `salary` decimal(12,2) DEFAULT NULL,
  `other_allowances` decimal(12,2) DEFAULT NULL,
  `spouse_name` varchar(255) DEFAULT NULL,
  `spouse_company` varchar(255) DEFAULT NULL,
  `spouse_position` varchar(255) DEFAULT NULL,
  `spouse_phone` varchar(50) DEFAULT NULL,
  `spouse_salary` decimal(12,2) DEFAULT NULL,
  `spouse_allowances` decimal(12,2) DEFAULT NULL,
  `business_nature` varchar(255) DEFAULT NULL,
  `business_name` varchar(255) DEFAULT NULL,
  `business_ownership` enum('owned','shared') DEFAULT NULL,
  `business_address` varchar(500) DEFAULT NULL,
  `business_phone` varchar(50) DEFAULT NULL,
  `unit_number` varchar(50) DEFAULT NULL,
  `unit_area` varchar(50) DEFAULT NULL,
  `monthly_rental` decimal(10,2) DEFAULT NULL,
  `other_dues` decimal(10,2) DEFAULT NULL,
  `parking_fee` decimal(10,2) DEFAULT NULL,
  `electric_meter_no` varchar(100) DEFAULT NULL,
  `water_meter_no` varchar(100) DEFAULT NULL,
  `water_consumption_rate` decimal(8,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tenant_id` (`tenant_id`),
  CONSTRAINT `fk_tenant_app_details_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create table for tenant occupants
CREATE TABLE IF NOT EXISTS `tenant_occupants` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL,
  `name` varchar(255) NOT NULL,
  `age` int DEFAULT NULL,
  `relationship` varchar(100) DEFAULT NULL,
  `contact_no` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tenant_id` (`tenant_id`),
  CONSTRAINT `fk_tenant_occupants_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
