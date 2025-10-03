-- MySQL dump 10.13  Distrib 8.0.43, for Win64 (x86_64)
--
-- Host: 192.168.1.199    Database: elease_db
-- ------------------------------------------------------
-- Server version	8.0.43-0ubuntu0.24.04.2

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `advance_payments`
--

DROP TABLE IF EXISTS `advance_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `advance_payments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `applied_to_invoice_id` int DEFAULT NULL,
  `applied_date` date DEFAULT NULL,
  `status` enum('available','applied','expired') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lease_status` (`lease_id`,`status`),
  KEY `idx_payment_date` (`payment_date`),
  KEY `idx_applied_invoice` (`applied_to_invoice_id`),
  CONSTRAINT `fk_advance_payments_invoice` FOREIGN KEY (`applied_to_invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_advance_payments_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `advance_payments`
--

LOCK TABLES `advance_payments` WRITE;
/*!40000 ALTER TABLE `advance_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `advance_payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `announcements`
--

DROP TABLE IF EXISTS `announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `announcements` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` enum('low','normal','high') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `target_audience` enum('all','tenants','admin') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `published_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_priority` (`priority`),
  KEY `idx_target_audience` (`target_audience`),
  KEY `idx_published_at` (`published_at`),
  CONSTRAINT `fk_announcements_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `announcements`
--

LOCK TABLES `announcements` WRITE;
/*!40000 ALTER TABLE `announcements` DISABLE KEYS */;
/*!40000 ALTER TABLE `announcements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `billing_schedule`
--

DROP TABLE IF EXISTS `billing_schedule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `billing_schedule` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `billing_date` date NOT NULL,
  `due_date` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `advance_applied` decimal(10,2) DEFAULT '0.00',
  `status` enum('pending','generated','paid','overdue') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `invoice_id` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_lease_billing` (`lease_id`,`billing_date`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_status` (`status`),
  KEY `idx_due_date` (`due_date`),
  CONSTRAINT `fk_billing_schedule_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_billing_schedule_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `billing_schedule`
--

LOCK TABLES `billing_schedule` WRITE;
/*!40000 ALTER TABLE `billing_schedule` DISABLE KEYS */;
/*!40000 ALTER TABLE `billing_schedule` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `contractors`
--

DROP TABLE IF EXISTS `contractors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contractors` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `company` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `specialties` json DEFAULT NULL,
  `rating` int DEFAULT '5',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rating` (`rating`),
  KEY `idx_company` (`company`),
  CONSTRAINT `contractors_chk_1` CHECK (((`rating` >= 1) and (`rating` <= 5)))
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contractors`
--

LOCK TABLES `contractors` WRITE;
/*!40000 ALTER TABLE `contractors` DISABLE KEYS */;
INSERT INTO `contractors` VALUES (1,'Angelo Trias','BuildMasters','09161951488','angelo69@gmail.com','[\"Plumbing\", \"Electrical\", \"HVAC\", \"Appliances\", \"Structural\", \"Security\", \"Other\"]',5,'','2025-10-02 09:05:17','2025-10-02 09:05:17'),(2,'Joshua Gonzales','Golden Hammer Contruction','09161951477','joshua.gonzales@gmail.com','[\"Plumbing\", \"Electrical\", \"Appliances\", \"Structural\", \"Other\"]',4,'','2025-10-02 09:06:28','2025-10-02 09:06:28');
/*!40000 ALTER TABLE `contractors` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `daily_checklist_completions`
--

DROP TABLE IF EXISTS `daily_checklist_completions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `daily_checklist_completions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `task_id` varchar(100) NOT NULL,
  `completion_date` date NOT NULL,
  `notes` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_completion` (`user_id`,`task_id`,`completion_date`),
  CONSTRAINT `daily_checklist_completions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `daily_checklist_completions`
--

LOCK TABLES `daily_checklist_completions` WRITE;
/*!40000 ALTER TABLE `daily_checklist_completions` DISABLE KEYS */;
/*!40000 ALTER TABLE `daily_checklist_completions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `daily_notes`
--

DROP TABLE IF EXISTS `daily_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `daily_notes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `category` varchar(50) NOT NULL,
  `note` text NOT NULL,
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `daily_notes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `daily_notes`
--

LOCK TABLES `daily_notes` WRITE;
/*!40000 ALTER TABLE `daily_notes` DISABLE KEYS */;
/*!40000 ALTER TABLE `daily_notes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoice_items`
--

DROP TABLE IF EXISTS `invoice_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `invoice_id` int NOT NULL,
  `kind` enum('rent','water','maintenance','advance','deposit','penalty','parking','cusa','other') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `qty` decimal(10,2) NOT NULL DEFAULT '1.00',
  `unit_price` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_kind` (`kind`),
  CONSTRAINT `fk_invoice_items_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoice_items`
--

LOCK TABLES `invoice_items` WRITE;
/*!40000 ALTER TABLE `invoice_items` DISABLE KEYS */;
INSERT INTO `invoice_items` VALUES (1,1,'advance','Advance Payment (1 month)',1.00,17000.00,17000.00,'2025-10-03 08:42:47'),(2,2,'deposit','Security Deposit (2 months)',1.00,34000.00,34000.00,'2025-10-03 08:42:47'),(3,3,'cusa','CUSA (Common Use Service Area) (₱1,000)',1.00,1000.00,1000.00,'2025-10-03 08:42:47'),(4,4,'parking','Parking Fee - Car (₱2,500/month)',1.00,2500.00,2500.00,'2025-10-03 08:42:47');
/*!40000 ALTER TABLE `invoice_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoices`
--

DROP TABLE IF EXISTS `invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoices` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `invoice_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('unpaid','partial','paid','void') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unpaid',
  `total_due` decimal(10,2) NOT NULL,
  `total_paid` decimal(10,2) DEFAULT '0.00',
  `balance_due` decimal(10,2) DEFAULT NULL,
  `subtotal` decimal(10,2) DEFAULT NULL,
  `penalty_amount` decimal(10,2) DEFAULT '0.00',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `is_overdue` tinyint(1) DEFAULT '0' COMMENT 'Flag for overdue invoices',
  `invoice_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Type of invoice (monthly_rent, water, etc.)',
  `base_rent` decimal(10,2) DEFAULT NULL COMMENT 'Base rent amount',
  `water_amount` decimal(10,2) DEFAULT NULL COMMENT 'Water charges amount',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_invoice_no` (`invoice_no`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_status` (`status`),
  KEY `idx_due_date` (`due_date`),
  KEY `idx_issue_date` (`issue_date`),
  KEY `idx_invoice_type` (`invoice_type`),
  KEY `idx_is_overdue` (`is_overdue`),
  CONSTRAINT `fk_invoices_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoices`
--

LOCK TABLES `invoices` WRITE;
/*!40000 ALTER TABLE `invoices` DISABLE KEYS */;
INSERT INTO `invoices` VALUES (1,1,'INV-ADVANCE-202510-001','2025-10-03','2025-10-06','paid',17000.00,17000.00,0.00,NULL,0.00,'Advance Payment Invoice','2025-10-03 08:42:47','2025-10-03 08:44:47',0,'advance',0.00,0.00),(2,1,'INV-DEPOSIT-202510-001','2025-10-03','2025-10-06','paid',34000.00,34000.00,0.00,NULL,0.00,'Security Deposit Invoice','2025-10-03 08:42:47','2025-10-03 08:44:54',0,'deposit',0.00,0.00),(3,1,'INV-CUSA-202510-001','2025-10-03','2025-10-06','paid',1000.00,1000.00,0.00,NULL,0.00,'CUSA Invoice','2025-10-03 08:42:47','2025-10-03 08:45:00',0,'cusa',NULL,NULL),(4,1,'INV-PARKING-202510-001','2025-10-03','2025-10-06','paid',2500.00,2500.00,0.00,NULL,0.00,'Parking Fee Invoice','2025-10-03 08:42:47','2025-10-03 08:45:05',0,'parking',NULL,NULL);
/*!40000 ALTER TABLE `invoices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lease_termination_logs`
--

DROP TABLE IF EXISTS `lease_termination_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lease_termination_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `admin_id` int NOT NULL,
  `termination_type` enum('normal','force') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `final_water_reading` decimal(10,2) DEFAULT NULL,
  `unit_condition` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `security_deposit_return` decimal(10,2) DEFAULT NULL,
  `final_billing_amount` decimal(10,2) DEFAULT NULL,
  `move_out_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `checklist_items` json DEFAULT NULL,
  `terminated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_admin_id` (`admin_id`),
  KEY `idx_terminated_at` (`terminated_at`),
  CONSTRAINT `fk_lease_termination_logs_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lease_termination_logs_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lease_termination_logs`
--

LOCK TABLES `lease_termination_logs` WRITE;
/*!40000 ALTER TABLE `lease_termination_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `lease_termination_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lease_termination_requests`
--

DROP TABLE IF EXISTS `lease_termination_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lease_termination_requests` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `tenant_id` int NOT NULL,
  `reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `preferred_end_date` date DEFAULT NULL,
  `status` enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `admin_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `requested_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `processed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_tenant_id` (`tenant_id`),
  KEY `idx_status` (`status`),
  KEY `idx_requested_at` (`requested_at`),
  CONSTRAINT `fk_lease_termination_requests_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lease_termination_requests_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lease_termination_requests`
--

LOCK TABLES `lease_termination_requests` WRITE;
/*!40000 ALTER TABLE `lease_termination_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `lease_termination_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `leases`
--

DROP TABLE IF EXISTS `leases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `leases` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL,
  `unit_id` int NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `rent_amount` decimal(10,2) NOT NULL,
  `status` enum('active','ended') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `initial_water_reading` decimal(10,2) NOT NULL,
  `last_water_reading` decimal(10,2) NOT NULL,
  `deposit_amount` decimal(10,2) NOT NULL,
  `advance_amount` decimal(10,2) NOT NULL,
  `cusa_amount` decimal(10,2) DEFAULT '1000.00' COMMENT 'CUSA amount (default ₱1,000)',
  `final_water_reading` decimal(10,2) DEFAULT NULL,
  `move_out_condition` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `move_out_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `checklist_items` json DEFAULT NULL,
  `security_deposit_return` decimal(10,2) DEFAULT '0.00',
  `final_billing_amount` decimal(10,2) DEFAULT '0.00',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `payment_anniversary_day` int DEFAULT NULL COMMENT 'The day of the month when rent is due based on first payment date',
  `monthly_rent` decimal(10,2) DEFAULT NULL COMMENT 'Monthly rent amount',
  `lease_type` enum('regular','transient') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'regular' COMMENT 'Type of lease',
  PRIMARY KEY (`id`),
  KEY `idx_tenant_id` (`tenant_id`),
  KEY `idx_unit_id` (`unit_id`),
  KEY `idx_status` (`status`),
  KEY `idx_start_date` (`start_date`),
  KEY `idx_end_date` (`end_date`),
  KEY `idx_lease_type` (`lease_type`),
  CONSTRAINT `fk_leases_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_leases_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `leases`
--

LOCK TABLES `leases` WRITE;
/*!40000 ALTER TABLE `leases` DISABLE KEYS */;
INSERT INTO `leases` VALUES (1,1,2,'2025-10-03','2026-10-03',17000.00,'active',505.00,505.00,34000.00,17000.00,1000.00,NULL,NULL,NULL,NULL,0.00,0.00,'2025-10-03 08:42:47','2025-10-03 08:42:47',3,NULL,'regular');
/*!40000 ALTER TABLE `leases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ledger_entries`
--

DROP TABLE IF EXISTS `ledger_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ledger_entries` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `type` enum('advance','deposit','rent','water','payment','cusa','parking') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_type` (`type`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_ledger_entries_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ledger_entries`
--

LOCK TABLES `ledger_entries` WRITE;
/*!40000 ALTER TABLE `ledger_entries` DISABLE KEYS */;
INSERT INTO `ledger_entries` VALUES (1,1,'advance','Advance Payment (1 month) [Invoice: INV-ADVANCE-202510-001]',17000.00,'2025-10-03 00:00:00'),(2,1,'deposit','Security Deposit (2 months) [Invoice: INV-DEPOSIT-202510-001]',34000.00,'2025-10-03 00:00:00'),(3,1,'cusa','CUSA (Common Use Service Area) [Invoice: INV-CUSA-202510-001]',1000.00,'2025-10-03 00:00:00'),(4,1,'parking','Parking Fee - Car (₱2,500/month) [Invoice: INV-PARKING-202510-001]',2500.00,'2025-10-03 00:00:00'),(5,1,'payment','Payment received - Check #1234 (BDO) [Invoice: INV-ADVANCE-202510-001]',17000.00,'2025-10-03 00:00:00'),(6,1,'payment','Payment received - Check #1234 (BDO) [Invoice: INV-DEPOSIT-202510-001]',34000.00,'2025-10-03 00:00:00'),(7,1,'payment','Payment received - Check #1234 (BDO) [Invoice: INV-CUSA-202510-001]',1000.00,'2025-10-03 00:00:00'),(8,1,'payment','Payment received - Check #1234 (BDO) [Invoice: INV-PARKING-202510-001]',2500.00,'2025-10-03 00:00:00');
/*!40000 ALTER TABLE `ledger_entries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `maintenance_requests`
--

DROP TABLE IF EXISTS `maintenance_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_requests` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL,
  `unit_id` int NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` enum('low','normal','high') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `photo_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `admin_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `contractor_id` int DEFAULT NULL,
  `estimated_cost` decimal(10,2) DEFAULT NULL,
  `actual_cost` decimal(10,2) DEFAULT NULL,
  `cost_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` enum('open','in_progress','resolved','closed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tenant_id` (`tenant_id`),
  KEY `idx_unit_id` (`unit_id`),
  KEY `idx_priority` (`priority`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_contractor_id` (`contractor_id`),
  KEY `idx_category` (`category`),
  CONSTRAINT `fk_maintenance_requests_contractor` FOREIGN KEY (`contractor_id`) REFERENCES `contractors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_maintenance_requests_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_maintenance_requests_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `maintenance_requests`
--

LOCK TABLES `maintenance_requests` WRITE;
/*!40000 ALTER TABLE `maintenance_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,13,'New Lease Agreement Created','Your lease agreement has been created. Welcome to your new home! Separate invoices have been created for advance payment (₱17,000.00), security deposit (₱34,000.00).',0,'2025-10-03 08:42:47');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `parking_assignments`
--

DROP TABLE IF EXISTS `parking_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `parking_assignments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `parking_space_id` int NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `monthly_fee` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` enum('active','ended') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lease_status` (`lease_id`,`status`),
  KEY `idx_parking_space_id` (`parking_space_id`),
  KEY `idx_start_date` (`start_date`),
  CONSTRAINT `fk_parking_assignments_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_parking_assignments_space` FOREIGN KEY (`parking_space_id`) REFERENCES `parking_spaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `parking_assignments`
--

LOCK TABLES `parking_assignments` WRITE;
/*!40000 ALTER TABLE `parking_assignments` DISABLE KEYS */;
INSERT INTO `parking_assignments` VALUES (1,1,1,'2025-10-03',NULL,2500.00,'active','2025-10-03 08:42:47','2025-10-03 08:42:47');
/*!40000 ALTER TABLE `parking_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `parking_spaces`
--

DROP TABLE IF EXISTS `parking_spaces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `parking_spaces` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('car','motorcycle') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('available','reserved','occupied') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `notes` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_parking_code` (`code`),
  KEY `idx_type_status` (`type`,`status`)
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `parking_spaces`
--

LOCK TABLES `parking_spaces` WRITE;
/*!40000 ALTER TABLE `parking_spaces` DISABLE KEYS */;
INSERT INTO `parking_spaces` VALUES (1,'CAR01','car','reserved','Car parking space','2025-10-01 16:35:51','2025-10-03 08:42:47'),(2,'CAR02','car','available','Car parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(3,'CAR03','car','available','Car parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(4,'CAR04','car','available','Car parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(5,'CAR05','car','available','Car parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(6,'CAR06','car','available','Car parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(7,'CAR07','car','available','Car parking space','2025-10-01 16:35:51','2025-10-02 08:11:00'),(8,'CAR08','car','available','Car parking space','2025-10-01 16:35:51','2025-10-03 08:33:08'),(9,'MC01','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(10,'MC02','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(11,'MC03','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(12,'MC04','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(13,'MC05','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(14,'MC06','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(15,'MC07','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(16,'MC08','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(17,'MC09','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-01 16:35:51'),(18,'MC10','motorcycle','available','Motorcycle parking space','2025-10-01 16:35:51','2025-10-02 02:50:37');
/*!40000 ALTER TABLE `parking_spaces` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_resets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `token` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_token` (`token`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_expires_at` (`expires_at`),
  CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_resets`
--

LOCK TABLES `password_resets` WRITE;
/*!40000 ALTER TABLE `password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_resets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_submissions`
--

DROP TABLE IF EXISTS `payment_submissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_submissions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `invoice_id` int NOT NULL,
  `lease_id` int NOT NULL,
  `submitted_by` int NOT NULL,
  `method` enum('cash','online','check') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `online_method` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `check_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_info` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_method` enum('gcash_qr','cash') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `reference_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `proof_file` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reviewed_by` int DEFAULT NULL,
  `verified_by` int DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_submitted_by` (`submitted_by`),
  KEY `idx_status` (`status`),
  KEY `idx_method` (`method`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_reviewed_by` (`reviewed_by`),
  CONSTRAINT `fk_payment_submissions_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payment_submissions_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payment_submissions_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payment_submissions_submitted_by` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_submissions`
--

LOCK TABLES `payment_submissions` WRITE;
/*!40000 ALTER TABLE `payment_submissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_submissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `invoice_id` int DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_method` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `or_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `gcash_reference` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `check_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `paid_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_method` (`method`),
  KEY `idx_paid_at` (`paid_at`),
  KEY `idx_or_number` (`or_number`),
  KEY `idx_check_number` (`check_number`),
  KEY `idx_bank_name` (`bank_name`),
  CONSTRAINT `fk_payments_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payments_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
INSERT INTO `payments` VALUES (1,1,1,17000.00,'check','Check #1234 (BDO)',NULL,'12345','',NULL,'1234','BDO','2025-10-03 16:44:47','2025-10-03 08:44:47'),(2,1,2,34000.00,'check','Check #1234 (BDO)',NULL,'12345','',NULL,'1234','BDO','2025-10-03 16:44:54','2025-10-03 08:44:54'),(3,1,3,1000.00,'check','Check #1234 (BDO)',NULL,'12345','',NULL,'1234','BDO','2025-10-03 16:45:00','2025-10-03 08:45:00'),(4,1,4,2500.00,'check','Check #1234 (BDO)',NULL,'12345','',NULL,'1234','BDO','2025-10-03 16:45:05','2025-10-03 08:45:05');
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `properties`
--

DROP TABLE IF EXISTS `properties`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `properties` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `property_type` enum('residential','commercial','mix-use') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'residential',
  `address` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_name` (`name`),
  KEY `idx_property_type` (`property_type`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `properties`
--

LOCK TABLES `properties` WRITE;
/*!40000 ALTER TABLE `properties` DISABLE KEYS */;
INSERT INTO `properties` VALUES (1,'3rd Avenue Residences','mix-use','33 3rd Ave. Brgy. Bagong Lipunan Crame, Quezon City, Philippines','Total of 28 Units','3 Commercial Units, 21 Residential Units, 4 Studio Type','2025-10-01 16:08:51','2025-10-01 16:08:51');
/*!40000 ALTER TABLE `properties` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `receipts`
--

DROP TABLE IF EXISTS `receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `receipts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `receipt_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_id` int NOT NULL,
  `lease_id` int NOT NULL,
  `tenant_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `rent_amount` decimal(10,2) DEFAULT '0.00',
  `water_amount` decimal(10,2) DEFAULT '0.00',
  `penalty_amount` decimal(10,2) DEFAULT '0.00',
  `advance_amount` decimal(10,2) DEFAULT '0.00',
  `deposit_amount` decimal(10,2) DEFAULT '0.00',
  `total_amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','bank','online') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `balance_remaining` decimal(10,2) DEFAULT '0.00',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_receipt_number` (`receipt_number`),
  KEY `idx_payment_id` (`payment_id`),
  KEY `idx_lease_id` (`lease_id`),
  CONSTRAINT `fk_receipts_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_receipts_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receipts`
--

LOCK TABLES `receipts` WRITE;
/*!40000 ALTER TABLE `receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_logs`
--

DROP TABLE IF EXISTS `system_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `action` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int DEFAULT NULL,
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_entity` (`entity`),
  KEY `idx_entity_id` (`entity_id`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_system_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_logs`
--

LOCK TABLES `system_logs` WRITE;
/*!40000 ALTER TABLE `system_logs` DISABLE KEYS */;
INSERT INTO `system_logs` VALUES (1,3,'create','tenants',1,'Created tenant: Ser Chit','2025-10-03 08:33:56'),(2,13,'login','users',13,'User logged in successfully','2025-10-03 08:34:51'),(3,3,'create','leases',1,'Created lease for tenant: Ser Chit','2025-10-03 08:42:47'),(4,3,'create','payments',1,'Recorded check payment','2025-10-03 08:44:47'),(5,3,'create','payments',2,'Recorded check payment','2025-10-03 08:44:54'),(6,3,'create','payments',3,'Recorded check payment','2025-10-03 08:45:00'),(7,3,'create','payments',4,'Recorded check payment','2025-10-03 08:45:05'),(8,3,'login','users',3,'User logged in successfully','2025-10-03 08:49:06'),(9,3,'login','users',3,'User logged in successfully','2025-10-03 08:59:26');
/*!40000 ALTER TABLE `system_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES (1,'overdue_penalty_enabled','1','Enable/disable overdue penalty (1=enabled, 0=disabled)','2025-10-02 00:26:56','2025-10-02 00:26:56'),(2,'overdue_penalty_rate','5','Overdue penalty rate as percentage of base rent','2025-10-02 00:26:56','2025-10-02 00:26:56'),(3,'penalty_grace_period','3','Grace period in days before penalty applies','2025-10-02 00:26:56','2025-10-02 00:26:56'),(4,'water_rate','115.12','Water billing rate per unit','2025-10-02 00:26:56','2025-10-02 00:26:56'),(5,'auto_generate_receipts','1','Automatically generate receipts for payments','2025-10-02 00:26:56','2025-10-02 00:26:56'),(6,'receipt_prefix','AR','Official receipt number prefix','2025-10-02 00:26:56','2025-10-02 00:26:56'),(7,'receipt_counter','9','Current receipt counter for sequential numbering','2025-10-02 07:29:38','2025-10-03 07:12:23');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tenant_companions`
--

DROP TABLE IF EXISTS `tenant_companions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tenant_companions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL,
  `full_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `relationship` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `government_id_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tenant_id` (`tenant_id`),
  CONSTRAINT `fk_tenant_companions_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tenant_companions`
--

LOCK TABLES `tenant_companions` WRITE;
/*!40000 ALTER TABLE `tenant_companions` DISABLE KEYS */;
/*!40000 ALTER TABLE `tenant_companions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tenants`
--

DROP TABLE IF EXISTS `tenants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tenants` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `unit_id` int DEFAULT NULL,
  `id_document_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emergency_contact_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emergency_contact_phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_unit_id` (`unit_id`),
  CONSTRAINT `fk_tenants_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tenants_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tenants`
--

LOCK TABLES `tenants` WRITE;
/*!40000 ALTER TABLE `tenants` DISABLE KEYS */;
INSERT INTO `tenants` VALUES (1,13,2,NULL,'Patrick Toledo','09161951432','2025-10-03 08:33:56','2025-10-03 08:42:47');
/*!40000 ALTER TABLE `tenants` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transient_billing`
--

DROP TABLE IF EXISTS `transient_billing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transient_billing` (
  `id` int NOT NULL AUTO_INCREMENT,
  `occupancy_id` int NOT NULL,
  `unit_id` int NOT NULL,
  `tenant_id` int NOT NULL,
  `billing_date` date NOT NULL,
  `daily_rate` decimal(10,2) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pending','paid','overdue') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `paid_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `billing_type` enum('daily','deposit','late_checkout') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'daily' COMMENT 'Type of billing',
  `payment_id` int DEFAULT NULL COMMENT 'Reference to payments table',
  PRIMARY KEY (`id`),
  KEY `idx_occupancy_id` (`occupancy_id`),
  KEY `idx_unit_id` (`unit_id`),
  KEY `idx_tenant_id` (`tenant_id`),
  KEY `idx_billing_date` (`billing_date`),
  KEY `idx_status` (`status`),
  KEY `idx_billing_type` (`billing_type`),
  CONSTRAINT `fk_transient_billing_occupancy` FOREIGN KEY (`occupancy_id`) REFERENCES `transient_occupancy` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_transient_billing_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_transient_billing_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transient_billing`
--

LOCK TABLES `transient_billing` WRITE;
/*!40000 ALTER TABLE `transient_billing` DISABLE KEYS */;
/*!40000 ALTER TABLE `transient_billing` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transient_occupancy`
--

DROP TABLE IF EXISTS `transient_occupancy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transient_occupancy` (
  `id` int NOT NULL AUTO_INCREMENT,
  `unit_id` int NOT NULL,
  `tenant_id` int NOT NULL,
  `check_in_date` date NOT NULL COMMENT 'Date when guest checked in',
  `check_out_date` date NOT NULL COMMENT 'Date when guest is expected to check out',
  `check_in_time` time DEFAULT '15:00:00' COMMENT 'Time when guest checked in',
  `check_out_time` time DEFAULT '12:00:00' COMMENT 'Time when guest is expected to check out',
  `daily_rate` decimal(10,2) NOT NULL COMMENT 'Daily rate charged for this stay',
  `total_days` int NOT NULL COMMENT 'Total number of days for this stay',
  `total_amount` decimal(10,2) NOT NULL COMMENT 'Total amount for the entire stay',
  `status` enum('active','completed','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active' COMMENT 'Current status of the occupancy',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `late_checkout_hours` int DEFAULT '0' COMMENT 'Hours of late checkout',
  `late_checkout_fee` decimal(10,2) DEFAULT '0.00' COMMENT 'Fee for late checkout',
  `actual_check_out_date` date DEFAULT NULL COMMENT 'Actual check-out date',
  `actual_check_out_time` time DEFAULT NULL COMMENT 'Actual check-out time',
  `final_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'Final notes at checkout',
  `completed_at` timestamp NULL DEFAULT NULL COMMENT 'When occupancy was completed',
  PRIMARY KEY (`id`),
  KEY `idx_unit_id` (`unit_id`),
  KEY `idx_tenant_id` (`tenant_id`),
  KEY `idx_check_in_date` (`check_in_date`),
  KEY `idx_check_out_date` (`check_out_date`),
  KEY `idx_status` (`status`),
  KEY `idx_daily_rate` (`daily_rate`),
  CONSTRAINT `fk_transient_occupancy_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_transient_occupancy_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transient_occupancy`
--

LOCK TABLES `transient_occupancy` WRITE;
/*!40000 ALTER TABLE `transient_occupancy` DISABLE KEYS */;
/*!40000 ALTER TABLE `transient_occupancy` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `units`
--

DROP TABLE IF EXISTS `units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `units` (
  `id` int NOT NULL AUTO_INCREMENT,
  `property_id` int NOT NULL DEFAULT '0',
  `unit_type` enum('residential_2br','commercial','studio_type','transient') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'residential_2br' COMMENT 'Type of rental unit',
  `billing_frequency` enum('monthly','daily','weekly') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'monthly' COMMENT 'How often this unit is billed',
  `daily_rate` decimal(10,2) DEFAULT NULL COMMENT 'Daily rate for transient units',
  `weekly_rate` decimal(10,2) DEFAULT NULL COMMENT 'Weekly rate for weekly billing units',
  `unit_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `monthly_rent` decimal(10,2) NOT NULL,
  `status` enum('available','occupied') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `lease_contract_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_unit_code` (`unit_code`),
  KEY `idx_status` (`status`),
  KEY `idx_monthly_rent` (`monthly_rent`),
  KEY `idx_property_id` (`property_id`),
  KEY `idx_unit_type` (`unit_type`),
  KEY `idx_billing_frequency` (`billing_frequency`),
  CONSTRAINT `fk_units_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Units table (Independent units for lease)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `units`
--

LOCK TABLES `units` WRITE;
/*!40000 ALTER TABLE `units` DISABLE KEYS */;
INSERT INTO `units` VALUES (2,1,'residential_2br','monthly',1800.00,NULL,'101',17000.00,'occupied',NULL,'2025-10-01 16:14:55','2025-10-03 08:42:47'),(3,1,'commercial','monthly',1800.00,NULL,'102',18500.00,'available',NULL,'2025-10-01 16:15:56','2025-10-01 16:15:56'),(4,1,'commercial','monthly',1800.00,NULL,'103',18500.00,'available',NULL,'2025-10-01 16:16:11','2025-10-01 16:16:11'),(5,1,'commercial','monthly',1800.00,NULL,'104',18500.00,'available',NULL,'2025-10-01 16:16:25','2025-10-03 06:50:54'),(6,1,'residential_2br','monthly',1800.00,NULL,'201',17000.00,'available',NULL,'2025-10-01 16:24:52','2025-10-01 16:24:52'),(7,1,'residential_2br','monthly',1800.00,NULL,'202',17000.00,'available',NULL,'2025-10-01 16:25:02','2025-10-01 16:25:02'),(8,1,'residential_2br','monthly',1800.00,NULL,'203',17000.00,'available',NULL,'2025-10-01 16:25:11','2025-10-02 09:12:34'),(9,1,'residential_2br','monthly',1800.00,NULL,'204',17000.00,'available',NULL,'2025-10-01 16:25:27','2025-10-02 08:11:00'),(10,1,'residential_2br','monthly',1800.00,NULL,'205',17000.00,'available',NULL,'2025-10-01 16:25:36','2025-10-01 16:25:36'),(11,1,'residential_2br','monthly',1800.00,NULL,'301',17000.00,'available',NULL,'2025-10-01 16:25:47','2025-10-01 16:25:47'),(12,1,'residential_2br','monthly',1800.00,NULL,'302',17000.00,'available',NULL,'2025-10-01 16:25:58','2025-10-01 16:25:58'),(13,1,'residential_2br','monthly',1800.00,NULL,'303',17000.00,'available',NULL,'2025-10-01 16:26:18','2025-10-01 16:26:18'),(14,1,'transient','daily',1800.00,NULL,'304',0.00,'available',NULL,'2025-10-01 16:41:56','2025-10-03 08:33:08'),(15,1,'residential_2br','monthly',1800.00,NULL,'305',17000.00,'available',NULL,'2025-10-01 16:42:15','2025-10-01 16:42:15'),(16,1,'residential_2br','monthly',1800.00,NULL,'401',17000.00,'available',NULL,'2025-10-01 16:42:28','2025-10-01 16:42:28'),(17,1,'residential_2br','monthly',1800.00,NULL,'402',17000.00,'available',NULL,'2025-10-01 16:42:39','2025-10-01 16:42:39'),(18,1,'residential_2br','monthly',1800.00,NULL,'403',17000.00,'available',NULL,'2025-10-01 16:42:53','2025-10-01 16:42:53'),(19,1,'residential_2br','monthly',1800.00,NULL,'404',17000.00,'available',NULL,'2025-10-01 16:43:02','2025-10-01 16:43:02'),(20,1,'residential_2br','monthly',1800.00,NULL,'405',17000.00,'available',NULL,'2025-10-01 16:43:23','2025-10-01 16:43:23'),(21,1,'residential_2br','monthly',1800.00,NULL,'501',17000.00,'available',NULL,'2025-10-01 16:43:43','2025-10-01 16:43:43'),(22,1,'residential_2br','monthly',1800.00,NULL,'502',17000.00,'available',NULL,'2025-10-01 16:43:58','2025-10-01 16:47:47'),(23,1,'residential_2br','monthly',1800.00,NULL,'503',17000.00,'available',NULL,'2025-10-01 16:44:07','2025-10-01 16:44:07'),(24,1,'residential_2br','monthly',1800.00,NULL,'504',17000.00,'available',NULL,'2025-10-01 16:44:15','2025-10-01 16:44:15'),(25,1,'residential_2br','monthly',1800.00,NULL,'505',17000.00,'available',NULL,'2025-10-01 16:44:24','2025-10-02 02:50:37'),(26,1,'studio_type','monthly',1800.00,NULL,'206',12000.00,'available',NULL,'2025-10-01 16:44:43','2025-10-01 16:44:43'),(27,1,'studio_type','monthly',1800.00,NULL,'306',12000.00,'available',NULL,'2025-10-01 16:45:00','2025-10-01 16:45:23'),(28,1,'studio_type','monthly',1800.00,NULL,'406',12000.00,'available',NULL,'2025-10-01 16:48:14','2025-10-01 16:48:14'),(29,1,'studio_type','monthly',1800.00,NULL,'506',12000.00,'available',NULL,'2025-10-01 16:48:27','2025-10-01 16:48:27');
/*!40000 ALTER TABLE `units` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary view structure for view `units_by_type`
--

DROP TABLE IF EXISTS `units_by_type`;
/*!50001 DROP VIEW IF EXISTS `units_by_type`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `units_by_type` AS SELECT 
 1 AS `id`,
 1 AS `property_id`,
 1 AS `unit_type`,
 1 AS `billing_frequency`,
 1 AS `daily_rate`,
 1 AS `weekly_rate`,
 1 AS `unit_code`,
 1 AS `monthly_rent`,
 1 AS `status`,
 1 AS `lease_contract_path`,
 1 AS `created_at`,
 1 AS `updated_at`,
 1 AS `property_name`,
 1 AS `property_type`,
 1 AS `effective_rate`,
 1 AS `rate_period`*/;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `role` enum('admin','tenant','staff') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'tenant',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_email` (`email`),
  KEY `idx_role` (`role`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (3,'admin','Alice Frias','pmslease@gmail.com','09161951432','$2y$10$7ZQEwgCkTdOEUClZqbP6uOfew2nj75Ch6utz2Ni.PmfdgKbywq4Bq','2025-10-01 15:55:56','2025-10-01 16:06:25'),(5,'staff','Patrick Toledo','patricktld@gmail.com','09161951432','$2y$10$bAn.PkdKWRkECQK8z6rH1OCMsLyWSmrl6LFpVLTwEisLsOfbHX.li','2025-10-02 08:59:57','2025-10-02 08:59:57'),(13,'tenant','Ser Chit','serchit143@gmail.com','09161951433','$2y$10$1zyvzAUZDD0A/d72uF9mZub/9UchSujWCY2p6yrfNItU8pCwEGjOu','2025-10-03 08:33:56','2025-10-03 08:33:56');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `water_readings`
--

DROP TABLE IF EXISTS `water_readings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `water_readings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `unit_id` int NOT NULL,
  `reading_date` date NOT NULL,
  `previous_reading` decimal(10,2) NOT NULL DEFAULT '0.00',
  `current_reading` decimal(10,2) NOT NULL,
  `consumption` decimal(10,2) NOT NULL,
  `rate_per_unit` decimal(10,2) NOT NULL DEFAULT '80.00',
  `total_amount` decimal(10,2) NOT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_unit_date` (`unit_id`,`reading_date`),
  KEY `idx_reading_date` (`reading_date`),
  KEY `idx_created_by` (`created_by`),
  CONSTRAINT `fk_water_readings_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_water_readings_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `water_readings`
--

LOCK TABLES `water_readings` WRITE;
/*!40000 ALTER TABLE `water_readings` DISABLE KEYS */;
/*!40000 ALTER TABLE `water_readings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Final view structure for view `units_by_type`
--

/*!50001 DROP VIEW IF EXISTS `units_by_type`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `units_by_type` AS select `u`.`id` AS `id`,`u`.`property_id` AS `property_id`,`u`.`unit_type` AS `unit_type`,`u`.`billing_frequency` AS `billing_frequency`,`u`.`daily_rate` AS `daily_rate`,`u`.`weekly_rate` AS `weekly_rate`,`u`.`unit_code` AS `unit_code`,`u`.`monthly_rent` AS `monthly_rent`,`u`.`status` AS `status`,`u`.`lease_contract_path` AS `lease_contract_path`,`u`.`created_at` AS `created_at`,`u`.`updated_at` AS `updated_at`,`p`.`name` AS `property_name`,`p`.`property_type` AS `property_type`,(case when (`u`.`unit_type` = 'transient') then `u`.`daily_rate` when (`u`.`billing_frequency` = 'weekly') then `u`.`weekly_rate` else `u`.`monthly_rent` end) AS `effective_rate`,(case when (`u`.`unit_type` = 'transient') then 'Daily' when (`u`.`billing_frequency` = 'weekly') then 'Weekly' else 'Monthly' end) AS `rate_period` from (`units` `u` left join `properties` `p` on((`u`.`property_id` = `p`.`id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2025-10-03 17:27:38
