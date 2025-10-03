-- PMS Database Setup for Ubuntu Server
-- Run this script after installing MySQL on Ubuntu

-- Create database
CREATE DATABASE IF NOT EXISTS pms_elease CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Create database user (replace 'your_password' with a strong password)
CREATE USER IF NOT EXISTS 'pms_user'@'localhost' IDENTIFIED BY 'your_secure_password_here';

-- Grant privileges
GRANT ALL PRIVILEGES ON pms_elease.* TO 'pms_user'@'localhost';

-- Flush privileges
FLUSH PRIVILEGES;

-- Use the database
USE pms_elease;

-- Show status
SELECT 'Database pms_elease created successfully' AS status;
SELECT 'User pms_user created with full privileges' AS status;

-- Show databases to confirm
SHOW DATABASES LIKE 'pms_elease';

-- Show user privileges
SHOW GRANTS FOR 'pms_user'@'localhost';
