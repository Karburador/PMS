-- MySQL dump 10.13  Distrib 8.0.43, for Win64 (x86_64)
--
-- Host: localhost    Database: elease_db
-- ------------------------------------------------------
-- Server version	8.0.43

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
-- Table structure for table `charges`
--

DROP TABLE IF EXISTS `charges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `charges` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lease_id` int NOT NULL,
  `charge_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `charge_type` enum('rent','water','advance','deposit','cusa','parking','maintenance','penalty','other') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('pending','invoiced','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `invoice_id` int DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `charge_no` (`charge_no`),
  KEY `lease_id` (`lease_id`),
  KEY `charge_type` (`charge_type`),
  KEY `status` (`status`),
  KEY `due_date` (`due_date`),
  KEY `created_at` (`created_at`),
  KEY `charges_invoice_id_fk` (`invoice_id`),
  CONSTRAINT `charges_invoice_id_fk` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `charges_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `charges`
--

LOCK TABLES `charges` WRITE;
/*!40000 ALTER TABLE `charges` DISABLE KEYS */;
/*!40000 ALTER TABLE `charges` ENABLE KEYS */;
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contractors`
--

LOCK TABLES `contractors` WRITE;
/*!40000 ALTER TABLE `contractors` DISABLE KEYS */;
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
-- Table structure for table `expenses`
--

DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `expenses` (
  `id` int NOT NULL AUTO_INCREMENT,
  `expense_date` date NOT NULL,
  `category` enum('communication','water_expense','electricity_expense','salaries_wages','thirteenth_month','sss_phic_hdmf','repairs_maintenance','taxes_licenses','transportation','office_supplies','notarial_photocopy','representation','miscellaneous') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `vendor` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` int DEFAULT NULL COMMENT 'User ID who created this expense',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_expense_date` (`expense_date`),
  KEY `idx_category` (`category`),
  KEY `idx_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expenses`
--

LOCK TABLES `expenses` WRITE;
/*!40000 ALTER TABLE `expenses` DISABLE KEYS */;
/*!40000 ALTER TABLE `expenses` ENABLE KEYS */;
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
INSERT INTO `invoice_items` VALUES (1,1,'advance','Advance Payment (1 month)',1.00,18500.00,18500.00,'2025-10-11 09:21:33'),(2,2,'deposit','Security Deposit (2 months)',1.00,37000.00,37000.00,'2025-10-11 09:21:33'),(3,3,'cusa','CUSA (Fixed Amount)',1.00,1000.00,1000.00,'2025-10-11 09:21:33'),(4,4,'parking','Parking Fee - Car (P-C01)',1.00,2500.00,2500.00,'2025-10-11 09:21:33');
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
INSERT INTO `invoices` VALUES (1,1,'INV-ADVANCE-202510-001','2025-10-11','2025-10-11','unpaid',18500.00,0.00,18500.00,NULL,0.00,'Advance Payment Invoice','2025-10-11 09:21:33','2025-10-11 09:21:33',0,'advance',NULL,NULL),(2,1,'INV-DEPOSIT-202510-001','2025-10-11','2025-10-11','unpaid',37000.00,0.00,37000.00,NULL,0.00,'Security Deposit Invoice','2025-10-11 09:21:33','2025-10-11 09:21:33',0,'deposit',NULL,NULL),(3,1,'INV-CUSA-202510-001','2025-10-11','2025-10-11','unpaid',1000.00,0.00,1000.00,NULL,0.00,'CUSA Invoice','2025-10-11 09:21:33','2025-10-11 09:21:33',0,'cusa',NULL,NULL),(4,1,'INV-PARKING-202510-001','2025-10-11','2025-10-11','unpaid',2500.00,0.00,2500.00,NULL,0.00,'Parking Fee Invoice','2025-10-11 09:21:33','2025-10-11 09:21:33',0,'parking',NULL,NULL);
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
INSERT INTO `leases` VALUES (1,1,4,'2025-10-11','2026-10-11',18500.00,'active',505.00,505.00,37000.00,18500.00,1000.00,NULL,NULL,NULL,NULL,0.00,0.00,'2025-10-11 09:21:33','2025-10-11 09:21:33',NULL,18500.00,'regular');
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
  `type` enum('advance','deposit','rent','water','payment','cusa','parking','penalty','maintenance','other') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_type` (`type`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_ledger_entries_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ledger_entries`
--

LOCK TABLES `ledger_entries` WRITE;
/*!40000 ALTER TABLE `ledger_entries` DISABLE KEYS */;
INSERT INTO `ledger_entries` VALUES (1,1,'advance','Advance Rent - Move In [Invoice: INV-ADVANCE-202510-001]',18500.00,'2025-10-10 16:00:00'),(2,1,'deposit','Security Deposit - Move In [Invoice: INV-DEPOSIT-202510-001]',37000.00,'2025-10-10 16:00:00'),(3,1,'cusa','CUSA (₱1,000) - Move In [Invoice: INV-CUSA-202510-001]',1000.00,'2025-10-10 16:00:00'),(4,1,'parking','Parking Fee - Car (P-C01) [Invoice: INV-PARKING-202510-001]',2500.00,'2025-10-10 16:00:00');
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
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
INSERT INTO `parking_assignments` VALUES (1,1,1,'2025-10-11',NULL,2500.00,'active','2025-10-11 09:21:33','2025-10-11 09:21:33');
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
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `parking_spaces`
--

LOCK TABLES `parking_spaces` WRITE;
/*!40000 ALTER TABLE `parking_spaces` DISABLE KEYS */;
INSERT INTO `parking_spaces` VALUES (1,'P-C01','car','occupied',NULL,'2025-10-10 09:15:04','2025-10-11 09:21:33'),(2,'P-C02','car','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(3,'P-C03','car','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(4,'P-C04','car','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(5,'P-C05','car','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(6,'P-C06','car','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(7,'P-C07','car','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(8,'P-C08','car','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(9,'P-M01','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(10,'P-M02','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(11,'P-M03','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(12,'P-M04','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(13,'P-M05','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(14,'P-M06','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(15,'P-M07','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(16,'P-M08','motorcycle','available',NULL,'2025-10-10 09:15:04','2025-10-10 09:15:04'),(17,'P-M09','motorcycle','available',NULL,'2025-10-10 09:15:05','2025-10-10 09:15:05'),(18,'P-M10','motorcycle','available',NULL,'2025-10-10 09:15:05','2025-10-10 09:15:05');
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
-- Table structure for table `payment_analytics`
--

DROP TABLE IF EXISTS `payment_analytics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_analytics` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `total_payments` int NOT NULL DEFAULT '0',
  `total_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `cash_count` int NOT NULL DEFAULT '0',
  `cash_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `online_count` int NOT NULL DEFAULT '0',
  `online_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `check_count` int NOT NULL DEFAULT '0',
  `check_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `active_tenants` int NOT NULL DEFAULT '0',
  `collection_rate` decimal(5,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_date` (`date`),
  KEY `idx_date` (`date`),
  KEY `idx_collection_rate` (`collection_rate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_analytics`
--

LOCK TABLES `payment_analytics` WRITE;
/*!40000 ALTER TABLE `payment_analytics` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_analytics` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_archive_log`
--

DROP TABLE IF EXISTS `payment_archive_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_archive_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `archive_type` enum('recent','longterm') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_count` int NOT NULL DEFAULT '0',
  `total_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `archived_by` int DEFAULT NULL,
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `idx_archive_type` (`archive_type`),
  KEY `idx_archived_date` (`archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_archive_log`
--

LOCK TABLES `payment_archive_log` WRITE;
/*!40000 ALTER TABLE `payment_archive_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_archive_log` ENABLE KEYS */;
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
  `reference_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `gcash_reference` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `check_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `online_provider` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `paid_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('active','void','refunded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active' COMMENT 'Payment status',
  PRIMARY KEY (`id`),
  KEY `idx_lease_id` (`lease_id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_method` (`method`),
  KEY `idx_paid_at` (`paid_at`),
  KEY `idx_or_number` (`or_number`),
  KEY `idx_check_number` (`check_number`),
  KEY `idx_bank_name` (`bank_name`),
  KEY `idx_payments_method_date` (`method`,`paid_at`),
  KEY `or_number` (`or_number`),
  CONSTRAINT `fk_payments_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payments_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments_longterm_archive`
--

DROP TABLE IF EXISTS `payments_longterm_archive`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments_longterm_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL,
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
  `paid_at` timestamp NOT NULL,
  `created_at` timestamp NOT NULL,
  `status` enum('active','void','refunded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_by` int DEFAULT NULL,
  `compressed_data` longblob,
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments_longterm_archive`
--

LOCK TABLES `payments_longterm_archive` WRITE;
/*!40000 ALTER TABLE `payments_longterm_archive` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments_longterm_archive` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments_recent_archive`
--

DROP TABLE IF EXISTS `payments_recent_archive`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments_recent_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `original_id` int NOT NULL,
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
  `paid_at` timestamp NOT NULL,
  `created_at` timestamp NOT NULL,
  `status` enum('active','void','refunded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_by` int DEFAULT NULL,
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments_recent_archive`
--

LOCK TABLES `payments_recent_archive` WRITE;
/*!40000 ALTER TABLE `payments_recent_archive` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments_recent_archive` ENABLE KEYS */;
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
) ENGINE=InnoDB AUTO_INCREMENT=218 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_logs`
--

LOCK TABLES `system_logs` WRITE;
/*!40000 ALTER TABLE `system_logs` DISABLE KEYS */;
INSERT INTO `system_logs` VALUES (1,3,'login','users',3,'User logged in successfully','2025-10-08 00:19:37'),(2,3,'login','users',3,'User logged in successfully','2025-10-08 02:56:01'),(3,3,'logout','users',3,'User logged out','2025-10-08 02:56:06'),(4,3,'login','users',3,'User logged in successfully','2025-10-08 02:56:46'),(5,3,'create','tenants',1,'Created tenant: Ser Chit','2025-10-08 03:03:11'),(6,3,'logout','users',3,'User logged out','2025-10-08 03:16:52'),(7,3,'login','users',3,'User logged in successfully','2025-10-08 05:26:23'),(8,3,'login','users',3,'User logged in successfully','2025-10-08 06:28:01'),(9,3,'login','users',3,'User logged in successfully','2025-10-08 07:30:59'),(10,3,'login','users',3,'User logged in successfully','2025-10-08 07:53:22'),(11,3,'login','users',3,'User logged in successfully','2025-10-08 08:53:53'),(12,3,'login','users',3,'User logged in successfully','2025-10-08 09:36:47'),(13,3,'create','units',32,'Created unit: 507','2025-10-08 09:55:17'),(14,3,'logout','users',3,'User logged out','2025-10-08 10:00:11'),(15,3,'login','users',3,'User logged in successfully','2025-10-08 10:00:16'),(16,3,'delete','units',32,'Deleted unit','2025-10-08 10:06:11'),(17,3,'login','users',3,'User logged in successfully','2025-10-09 09:14:31'),(18,3,'login','users',3,'User logged in successfully','2025-10-09 13:04:03'),(19,3,'login','users',3,'User logged in successfully','2025-10-09 14:18:40'),(20,3,'login','users',3,'User logged in successfully','2025-10-09 16:20:25'),(21,3,'login','users',3,'User logged in successfully','2025-10-09 16:35:15'),(22,NULL,'login_failed','users',NULL,'Failed login attempt for email: pmslease@gmail.com','2025-10-09 17:19:03'),(23,3,'login','users',3,'User logged in successfully','2025-10-09 17:19:08'),(24,3,'login','users',3,'User logged in successfully','2025-10-10 00:43:46'),(25,3,'login','users',3,'User logged in successfully','2025-10-10 02:36:42'),(26,3,'login','users',3,'User logged in successfully','2025-10-10 03:45:19'),(27,3,'login','users',3,'User logged in successfully','2025-10-10 04:47:36'),(28,3,'login','users',3,'User logged in successfully','2025-10-10 05:07:48'),(29,3,'update','units',2,'Updated unit: 101','2025-10-10 05:12:23'),(30,3,'update','units',3,'Updated unit: 102','2025-10-10 05:13:52'),(31,3,'update','units',4,'Updated unit: 103','2025-10-10 05:16:25'),(32,3,'update','units',5,'Updated unit: 104','2025-10-10 05:17:06'),(33,3,'update','units',6,'Updated unit: 201','2025-10-10 05:21:56'),(34,3,'update','units',7,'Updated unit: 202','2025-10-10 05:22:46'),(35,3,'update','units',8,'Updated unit: 203','2025-10-10 05:23:25'),(36,3,'update','units',9,'Updated unit: 204','2025-10-10 05:23:59'),(37,3,'update','units',10,'Updated unit: 205','2025-10-10 05:24:31'),(38,3,'update','units',26,'Updated unit: 206','2025-10-10 05:29:11'),(39,3,'update','units',11,'Updated unit: 301','2025-10-10 05:29:39'),(40,3,'update','units',12,'Updated unit: 302','2025-10-10 05:30:09'),(41,3,'update','units',13,'Updated unit: 303','2025-10-10 05:30:45'),(42,3,'update','units',14,'Updated unit: 304','2025-10-10 05:31:28'),(43,3,'update','units',15,'Updated unit: 305','2025-10-10 05:32:02'),(44,3,'update','units',27,'Updated unit: 306','2025-10-10 05:41:21'),(45,3,'update','units',16,'Updated unit: 401','2025-10-10 05:41:51'),(46,3,'update','units',17,'Updated unit: 402','2025-10-10 05:42:45'),(47,3,'update','units',18,'Updated unit: 403','2025-10-10 05:43:07'),(48,3,'update','units',19,'Updated unit: 404','2025-10-10 05:43:47'),(49,3,'update','units',20,'Updated unit: 405','2025-10-10 05:46:36'),(50,3,'update','units',28,'Updated unit: 406','2025-10-10 05:47:07'),(51,3,'update','units',21,'Updated unit: 501','2025-10-10 05:47:46'),(52,3,'update','units',22,'Updated unit: 502','2025-10-10 05:48:25'),(53,3,'update','units',23,'Updated unit: 503','2025-10-10 05:48:59'),(54,3,'update','units',24,'Updated unit: 504','2025-10-10 05:49:31'),(55,3,'update','units',25,'Updated unit: 505','2025-10-10 05:50:00'),(56,3,'update','units',29,'Updated unit: 506','2025-10-10 05:50:35'),(57,3,'login','users',3,'User logged in successfully','2025-10-10 06:00:16'),(58,3,'logout','users',3,'User logged out','2025-10-10 06:04:03'),(59,3,'login','users',3,'User logged in successfully','2025-10-10 06:13:32'),(60,3,'create','tenants',1,'Created tenant application: Ser Chit','2025-10-10 06:52:51'),(61,3,'delete','tenants',1,'Tenant and linked user deleted','2025-10-10 06:55:11'),(62,3,'create','tenants',2,'Added tenant application: Ser Chit','2025-10-10 07:03:04'),(63,3,'login','users',3,'User logged in successfully','2025-10-10 07:05:50'),(64,3,'create','units',33,'Created unit: 601','2025-10-10 07:08:00'),(65,3,'delete','units',33,'Unit deleted','2025-10-10 07:08:06'),(66,3,'delete','tenants',2,'Tenant and linked user deleted','2025-10-10 07:11:23'),(67,3,'create','tenants',3,'Added tenant application: Ser Chit','2025-10-10 07:11:50'),(68,3,'delete','tenants',3,'Tenant and linked user deleted','2025-10-10 07:32:31'),(69,3,'create','tenants',4,'Added tenant application: Ser Chit','2025-10-10 07:32:51'),(70,3,'update','tenants',4,'Updated tenant application: Ser Chit','2025-10-10 07:52:58'),(71,3,'update','tenants',4,'Updated tenant application: Ser Chit','2025-10-10 07:58:36'),(72,3,'login','users',3,'User logged in successfully','2025-10-10 08:06:09'),(73,3,'delete','tenants',4,'Tenant and linked user deleted','2025-10-10 08:32:50'),(74,3,'create','tenants',5,'Added tenant application: Ser Chit','2025-10-10 08:33:13'),(75,3,'delete','tenants',5,'Tenant and linked user deleted','2025-10-10 08:35:02'),(76,3,'create','tenants',6,'Added tenant application: Ser Chit','2025-10-10 08:35:21'),(77,3,'create','leases',1,'Created lease for tenant: Ser Chit','2025-10-10 08:44:01'),(78,3,'logout','users',3,'User logged out','2025-10-10 08:47:59'),(79,3,'login','users',3,'User logged in successfully','2025-10-10 08:52:55'),(80,3,'create','tenants',1,'Added tenant application: Ser Chit','2025-10-10 08:53:24'),(81,3,'delete','tenants',1,'Tenant and linked user deleted','2025-10-10 08:54:10'),(82,3,'logout','users',3,'User logged out','2025-10-10 08:54:51'),(83,3,'login','users',3,'User logged in successfully','2025-10-10 08:55:01'),(84,3,'create','tenants',2,'Added tenant application: Ser Chit','2025-10-10 08:55:33'),(85,3,'delete','tenants',2,'Tenant and linked user deleted','2025-10-10 08:59:36'),(86,3,'create','tenants',3,'Added tenant application: Ser Chit','2025-10-10 09:00:16'),(87,3,'delete','tenants',3,'Tenant and linked user deleted','2025-10-10 09:01:28'),(88,3,'create','tenants',4,'Added tenant application: Ser Chit','2025-10-10 09:05:38'),(89,3,'delete','tenants',4,'Tenant and linked user deleted','2025-10-10 09:09:32'),(90,3,'create','tenants',5,'Added tenant application: Ser Chit','2025-10-10 09:12:22'),(91,3,'delete','tenants',5,'Tenant and linked user deleted','2025-10-10 09:37:33'),(92,3,'create','tenants',6,'Added tenant application: Ser Chit','2025-10-10 09:39:31'),(93,3,'delete','tenants',6,'Tenant and linked user deleted','2025-10-10 09:40:58'),(94,3,'login','users',3,'User logged in successfully','2025-10-10 09:56:19'),(95,3,'create','tenants',7,'Added tenant application: Ser Chit','2025-10-10 10:00:23'),(96,3,'create','leases',1,'Created lease for tenant: Ser Chit','2025-10-10 10:00:45'),(97,3,'logout','users',3,'User logged out','2025-10-10 10:28:40'),(98,3,'login','users',3,'User logged in successfully','2025-10-10 10:28:45'),(99,3,'login','users',3,'User logged in successfully','2025-10-10 22:54:28'),(100,3,'login','users',3,'User logged in successfully','2025-10-10 23:58:05'),(101,3,'logout','users',3,'User logged out','2025-10-11 00:08:58'),(102,3,'login','users',3,'User logged in successfully','2025-10-11 00:09:02'),(103,3,'logout','users',3,'User logged out','2025-10-11 00:12:06'),(104,3,'login','users',3,'User logged in successfully','2025-10-11 00:12:11'),(105,3,'logout','users',3,'User logged out','2025-10-11 00:24:21'),(106,3,'login','users',3,'User logged in successfully','2025-10-11 00:24:26'),(107,3,'create','tenants',1,'Added tenant application: Ser Chit','2025-10-11 00:30:58'),(108,3,'delete','tenants',1,'Tenant and linked user deleted','2025-10-11 00:33:12'),(109,3,'create','tenants',2,'Added tenant application: Ser Chit','2025-10-11 00:34:23'),(110,3,'delete','tenants',2,'Tenant and linked user deleted','2025-10-11 00:52:49'),(111,3,'create','tenants',3,'Added tenant application: Ser Chit','2025-10-11 00:54:12'),(112,3,'delete','tenants',3,'Tenant and linked user deleted','2025-10-11 00:55:51'),(113,3,'create','tenants',4,'Added tenant application: Ser Chit','2025-10-11 01:10:52'),(114,3,'delete','tenants',4,'Tenant and linked user deleted','2025-10-11 01:14:30'),(115,3,'create','tenants',5,'Added tenant application: Ser Chit','2025-10-11 01:17:36'),(116,3,'login','users',3,'User logged in successfully','2025-10-11 01:30:13'),(117,3,'delete','tenants',5,'Tenant and linked user deleted','2025-10-11 01:38:57'),(118,3,'logout','users',3,'User logged out','2025-10-11 01:39:07'),(119,3,'login','users',3,'User logged in successfully','2025-10-11 01:39:11'),(120,3,'create','tenants',6,'Added tenant application: Ser Chit','2025-10-11 01:39:47'),(121,3,'delete','tenants',6,'Tenant and linked user deleted','2025-10-11 01:40:09'),(122,3,'create','tenants',7,'Added tenant application: Ser Chit','2025-10-11 01:47:58'),(123,3,'delete','tenants',7,'Tenant and linked user deleted','2025-10-11 01:48:28'),(124,3,'create','tenants',8,'Added tenant application: Ser Chit','2025-10-11 01:50:48'),(125,3,'delete','tenants',8,'Tenant and linked user deleted','2025-10-11 02:03:24'),(126,3,'create','tenants',9,'Added tenant application: Ser Chit','2025-10-11 02:11:12'),(127,3,'delete','tenants',9,'Tenant and linked user deleted','2025-10-11 02:14:41'),(128,3,'create','tenants',10,'Added tenant application: Ser Chit','2025-10-11 02:20:37'),(129,3,'delete','tenants',10,'Tenant and linked user deleted','2025-10-11 02:22:59'),(130,3,'create','tenants',11,'Added tenant application: Ser Chit','2025-10-11 02:23:32'),(131,3,'delete','tenants',11,'Tenant and linked user deleted','2025-10-11 02:24:45'),(132,3,'create','tenants',12,'Added tenant application: Ser Chit','2025-10-11 02:25:46'),(133,3,'delete','tenants',12,'Tenant and linked user deleted','2025-10-11 02:29:23'),(134,3,'create','tenants',13,'Added tenant application: Ser Chit','2025-10-11 02:31:06'),(135,3,'delete','tenants',13,'Tenant and linked user deleted','2025-10-11 02:37:18'),(136,3,'create','tenants',14,'Added tenant application: Ser Chit','2025-10-11 02:37:45'),(137,3,'login','users',3,'User logged in successfully','2025-10-11 02:42:22'),(138,3,'delete','tenants',14,'Tenant and linked user deleted','2025-10-11 02:42:55'),(139,3,'create','tenants',15,'Added tenant application: Ser Chit','2025-10-11 02:43:30'),(140,3,'delete','tenants',15,'Tenant and linked user deleted','2025-10-11 02:46:15'),(141,3,'create','tenants',16,'Added tenant application: Ser Chit','2025-10-11 02:47:03'),(142,3,'logout','users',3,'User logged out','2025-10-11 02:50:48'),(143,3,'login','users',3,'User logged in successfully','2025-10-11 02:50:54'),(144,3,'delete','tenants',16,'Tenant and linked user deleted','2025-10-11 02:50:59'),(145,3,'create','tenants',17,'Added tenant application: Ser Chit','2025-10-11 02:51:28'),(146,3,'delete','tenants',17,'Tenant and linked user deleted','2025-10-11 02:52:51'),(147,3,'login','users',3,'User logged in successfully','2025-10-11 03:07:55'),(148,3,'logout','users',3,'User logged out','2025-10-11 03:57:57'),(149,3,'login','users',3,'User logged in successfully','2025-10-11 03:58:40'),(150,3,'login','users',3,'User logged in successfully','2025-10-11 04:11:07'),(151,3,'create','tenants',19,'Added tenant: Patrick Toledo','2025-10-11 04:26:27'),(152,3,'delete','tenants',19,'Tenant and linked user deleted','2025-10-11 04:29:44'),(153,3,'create','tenants',20,'Added tenant: Sir Chit','2025-10-11 04:30:10'),(154,3,'delete','tenants',20,'Tenant and linked user deleted','2025-10-11 04:33:13'),(155,3,'create','tenants',21,'Added tenant: Sir Chit','2025-10-11 04:33:48'),(156,3,'delete','tenants',21,'Tenant and linked user deleted','2025-10-11 04:36:29'),(157,3,'create','tenants',22,'Added tenant: Sir Chit','2025-10-11 04:37:08'),(158,3,'delete','tenants',22,'Tenant and linked user deleted','2025-10-11 04:40:32'),(159,3,'logout','users',3,'User logged out','2025-10-11 04:41:23'),(160,3,'login','users',3,'User logged in successfully','2025-10-11 04:41:29'),(161,3,'login','users',3,'User logged in successfully','2025-10-11 04:43:35'),(162,3,'create','tenants',23,'Added tenant: Sir Chit','2025-10-11 04:59:17'),(163,3,'delete','tenants',23,'Tenant and linked user deleted','2025-10-11 05:06:07'),(164,3,'create','tenants',24,'Added tenant: Sir Chit','2025-10-11 05:15:26'),(165,3,'delete','tenants',24,'Tenant and linked user deleted','2025-10-11 05:15:55'),(166,3,'create','tenants',25,'Added tenant: Sir Chit','2025-10-11 05:16:10'),(167,3,'delete','tenants',25,'Tenant and linked user deleted','2025-10-11 05:18:43'),(168,3,'create','tenants',26,'Added tenant: Sir Chit','2025-10-11 05:19:55'),(169,3,'delete','tenants',26,'Tenant and linked user deleted','2025-10-11 05:20:05'),(170,3,'create','tenants',27,'Added tenant: Sir Chit','2025-10-11 05:20:30'),(171,3,'delete','tenants',27,'Tenant and linked user deleted','2025-10-11 05:20:59'),(172,3,'create','tenants',28,'Added tenant: Sir Chit','2025-10-11 05:21:19'),(173,3,'delete','tenants',28,'Tenant and linked user deleted','2025-10-11 05:23:50'),(174,3,'create','tenants',29,'Added tenant: Sir Chit','2025-10-11 05:24:08'),(175,3,'logout','users',3,'User logged out','2025-10-11 05:26:29'),(176,3,'login','users',3,'User logged in successfully','2025-10-11 05:26:34'),(177,3,'delete','tenants',29,'Tenant and linked user deleted','2025-10-11 05:27:49'),(178,3,'create','tenants',30,'Added tenant: Sir Chit','2025-10-11 05:28:09'),(179,3,'delete','tenants',30,'Tenant and linked user deleted','2025-10-11 05:29:47'),(180,3,'create','tenants',31,'Added tenant: Sir Chit','2025-10-11 05:30:10'),(181,3,'delete','tenants',31,'Tenant and linked user deleted','2025-10-11 05:30:36'),(182,3,'create','tenants',32,'Added tenant: Sir Chit','2025-10-11 05:30:55'),(183,3,'delete','tenants',32,'Tenant and linked user deleted','2025-10-11 05:32:47'),(184,3,'create','tenants',33,'Added tenant: Sir Chit','2025-10-11 05:33:11'),(185,3,'delete','tenants',33,'Tenant and linked user deleted','2025-10-11 05:35:27'),(186,3,'create','tenants',34,'Added tenant: Sir Chit','2025-10-11 05:35:49'),(187,3,'logout','users',3,'User logged out','2025-10-11 05:36:03'),(188,NULL,'login_failed','users',NULL,'Failed login attempt for email: pmslease@gmail.com','2025-10-11 05:36:09'),(189,3,'login','users',3,'User logged in successfully','2025-10-11 05:38:31'),(190,3,'delete','tenants',34,'Tenant and linked user deleted','2025-10-11 05:38:41'),(191,3,'create','tenants',35,'Added tenant: Sir Chit','2025-10-11 05:39:01'),(192,3,'delete','tenants',35,'Tenant and linked user deleted','2025-10-11 05:43:05'),(193,3,'create','tenants',36,'Added tenant: Sir Chit','2025-10-11 05:48:43'),(194,3,'delete','tenants',36,'Tenant and linked user deleted','2025-10-11 05:52:15'),(195,3,'create','tenants',37,'Added tenant: Sir Chit','2025-10-11 05:52:35'),(196,3,'delete','tenants',37,'Tenant and linked user deleted','2025-10-11 05:57:00'),(197,3,'create','tenants',38,'Added tenant: Sir Chit','2025-10-11 05:57:18'),(198,3,'delete','tenants',38,'Tenant and linked user deleted','2025-10-11 06:00:10'),(199,3,'create','tenants',39,'Added tenant: Sir Chit','2025-10-11 06:00:32'),(200,3,'login','users',3,'User logged in successfully','2025-10-11 06:29:50'),(201,3,'logout','users',3,'User logged out','2025-10-11 06:34:10'),(202,3,'login','users',3,'User logged in successfully','2025-10-11 06:34:23'),(203,3,'delete','tenants',39,'Tenant and linked user deleted','2025-10-11 06:50:16'),(204,3,'create','tenants',40,'Added tenant: Sir Chit','2025-10-11 06:51:33'),(205,3,'login','users',3,'User logged in successfully','2025-10-11 07:36:20'),(206,3,'logout','users',3,'User logged out','2025-10-11 08:05:42'),(207,3,'login','users',3,'User logged in successfully','2025-10-11 08:05:47'),(208,3,'create','leases',7,'Created lease #7 for tenant Sir Chit in unit 103','2025-10-11 08:36:16'),(209,3,'logout','users',3,'User logged out','2025-10-11 08:56:18'),(210,3,'login','users',3,'User logged in successfully','2025-10-11 08:56:45'),(211,3,'login','users',3,'User logged in successfully','2025-10-11 08:57:59'),(212,3,'login','users',3,'User logged in successfully','2025-10-11 09:15:19'),(213,3,'create','tenants',1,'Added tenant: Ser Chit','2025-10-11 09:20:24'),(214,3,'create','leases',1,'Created lease #1 for tenant Ser Chit in unit 103','2025-10-11 09:21:33'),(215,3,'logout','users',3,'User logged out','2025-10-11 09:37:40'),(216,3,'login','users',3,'User logged in successfully','2025-10-11 09:38:54'),(217,3,'login','users',3,'User logged in successfully','2025-10-11 10:41:11');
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
) ENGINE=InnoDB AUTO_INCREMENT=62 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES (1,'overdue_penalty_enabled','1','Enable/disable overdue penalty (1=enabled, 0=disabled)','2025-10-02 00:26:56','2025-10-05 15:29:05'),(2,'overdue_penalty_rate','5','Overdue penalty rate as percentage of base rent','2025-10-02 00:26:56','2025-10-05 15:29:05'),(3,'penalty_grace_period','3','Grace period in days before penalty applies','2025-10-02 00:26:56','2025-10-05 15:29:05'),(4,'water_rate','115.12','Water billing rate per unit','2025-10-02 00:26:56','2025-10-05 15:29:05'),(5,'auto_generate_receipts','1','Automatically generate receipts for payments','2025-10-02 00:26:56','2025-10-05 15:29:05'),(6,'receipt_prefix','AR','Official receipt number prefix','2025-10-02 00:26:56','2025-10-05 15:29:05'),(7,'receipt_counter','10','Current receipt counter for sequential numbering','2025-10-02 07:29:38','2025-10-05 07:27:26'),(14,'preparer_name','Alice Frias','Name of the person who prepares documents','2025-10-05 13:23:00','2025-10-05 15:29:06'),(15,'preparer_title','Accounting Officer','Title/position of the document preparer','2025-10-05 13:23:00','2025-10-05 15:29:06');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tenant_application_details`
--

DROP TABLE IF EXISTS `tenant_application_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tenant_application_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL,
  `alias` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address_city` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address_province` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `birthday` date DEFAULT NULL,
  `birthplace` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `company_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `position` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `company_phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `salary` decimal(12,2) DEFAULT NULL,
  `other_allowances` decimal(12,2) DEFAULT NULL,
  `spouse_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `spouse_company` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `spouse_position` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `spouse_phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `spouse_salary` decimal(12,2) DEFAULT NULL,
  `spouse_allowances` decimal(12,2) DEFAULT NULL,
  `business_nature` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `business_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `business_ownership` enum('owned','shared') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `business_address` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `business_phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unit_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unit_area` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `monthly_rental` decimal(10,2) DEFAULT NULL,
  `other_dues` decimal(10,2) DEFAULT NULL,
  `parking_fee` decimal(10,2) DEFAULT NULL,
  `electric_meter_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `water_meter_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `water_consumption_rate` decimal(8,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tenant_id` (`tenant_id`),
  CONSTRAINT `fk_tenant_app_details_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tenant_application_details`
--

LOCK TABLES `tenant_application_details` WRITE;
/*!40000 ALTER TABLE `tenant_application_details` DISABLE KEYS */;
INSERT INTO `tenant_application_details` VALUES (1,1,'Chit','2238-G Vitas St. Tondo, manila','','1983-12-05','Baguio City','NA','NA','',0.00,0.00,'Eileen Toledo','MASCO','Division Secretary','09161951433',0.00,0.00,'NA','NA',NULL,'NA','NA',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-10-11 09:20:24','2025-10-11 09:20:24');
/*!40000 ALTER TABLE `tenant_application_details` ENABLE KEYS */;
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
-- Table structure for table `tenant_occupants`
--

DROP TABLE IF EXISTS `tenant_occupants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tenant_occupants` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `age` int DEFAULT NULL,
  `relationship` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tenant_id` (`tenant_id`),
  CONSTRAINT `fk_tenant_occupants_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tenant_occupants`
--

LOCK TABLES `tenant_occupants` WRITE;
/*!40000 ALTER TABLE `tenant_occupants` DISABLE KEYS */;
INSERT INTO `tenant_occupants` VALUES (1,1,'Eileen Toledo',40,'Wife','09161951433','2025-10-11 09:20:24','2025-10-11 09:20:24'),(2,1,'Vincent Toledo',15,'Son','09161951433','2025-10-11 09:20:24','2025-10-11 09:20:24'),(3,1,'Von Toledo',134,'Son','09161951433','2025-10-11 09:20:24','2025-10-11 09:20:24');
/*!40000 ALTER TABLE `tenant_occupants` ENABLE KEYS */;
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
  `contract_document_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emergency_contact_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emergency_contact_phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_unit_id` (`unit_id`),
  KEY `idx_contract_document_path` (`contract_document_path`),
  CONSTRAINT `fk_tenants_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tenants_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tenants`
--

LOCK TABLES `tenants` WRITE;
/*!40000 ALTER TABLE `tenants` DISABLE KEYS */;
INSERT INTO `tenants` VALUES (1,6,NULL,'uploads/tenants/68ea21582ebb2_1760174424.jpg','uploads/tenants/68ea21582eedd_1760174424.pdf','Eileen Toledo','09161951433','2025-10-11 09:20:24','2025-10-11 09:20:24');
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
  `status` enum('pending','paid','overdue','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `paid_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `billing_type` enum('daily','deposit','late_checkout','consolidated') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'daily' COMMENT 'Type of billing',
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
  `status` enum('active','completed','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active',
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
  `property_id` int DEFAULT NULL,
  `unit_type` enum('residential_2br','commercial','studio_type','transient') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'residential_2br' COMMENT 'Type of rental unit',
  `billing_frequency` enum('monthly','daily','weekly') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'monthly' COMMENT 'How often this unit is billed',
  `daily_rate` decimal(10,2) DEFAULT NULL COMMENT 'Daily rate for transient units',
  `size_sqm` decimal(10,2) DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `weekly_rate` decimal(10,2) DEFAULT NULL COMMENT 'Weekly rate for weekly billing units',
  `unit_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `monthly_rent` decimal(10,2) NOT NULL,
  `status` enum('available','occupied') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `lease_contract_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `electricity_meter_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Electricity meter number for the unit',
  `water_meter_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Water meter number for the unit',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_unit_code` (`unit_code`),
  KEY `idx_status` (`status`),
  KEY `idx_monthly_rent` (`monthly_rent`),
  KEY `idx_property_id` (`property_id`),
  KEY `idx_unit_type` (`unit_type`),
  KEY `idx_billing_frequency` (`billing_frequency`),
  KEY `idx_units_electricity_meter` (`electricity_meter_no`),
  KEY `idx_units_water_meter` (`water_meter_no`),
  CONSTRAINT `fk_units_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=34 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Units table (Independent units for lease)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `units`
--

LOCK TABLES `units` WRITE;
/*!40000 ALTER TABLE `units` DISABLE KEYS */;
INSERT INTO `units` VALUES (2,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'101',17000.00,'available','uploads/contracts/68e54ad049328_1759857360.pdf','2025-10-01 16:14:55','2025-10-10 09:08:15','524FAA12060','185046-11'),(3,1,'commercial','monthly',1800.00,31.93,NULL,NULL,'102',18500.00,'available',NULL,'2025-10-01 16:15:56','2025-10-10 05:13:52','516FAL002517','185038-11'),(4,1,'commercial','monthly',1800.00,31.93,NULL,NULL,'103',18500.00,'occupied',NULL,'2025-10-01 16:16:11','2025-10-11 09:21:33','524FAA11923','184898-11'),(5,1,'commercial','monthly',1800.00,31.93,NULL,NULL,'104',18500.00,'available',NULL,'2025-10-01 16:16:25','2025-10-10 05:17:06','512FAE001317','184900-11'),(6,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'201',17000.00,'available',NULL,'2025-10-01 16:24:52','2025-10-10 05:21:56','524FAA012057','211051-11'),(7,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'202',17000.00,'available',NULL,'2025-10-01 16:25:02','2025-10-10 05:22:46','506FA001927','211051-11'),(8,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'203',17000.00,'available',NULL,'2025-10-01 16:25:11','2025-10-10 05:23:25','524FAA012597','184901-11'),(9,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'204',17000.00,'available',NULL,'2025-10-01 16:25:27','2025-10-10 05:23:59','524FAA012061','184899-11'),(10,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'205',17000.00,'available',NULL,'2025-10-01 16:25:36','2025-10-10 05:24:31','524FAA012290','184906-11'),(11,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'301',17000.00,'available',NULL,'2025-10-01 16:25:47','2025-10-10 05:29:39','506FA003507','211057-11'),(12,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'302',17000.00,'available',NULL,'2025-10-01 16:25:58','2025-10-10 05:30:09','524FAA012062','185039-11'),(13,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'303',17000.00,'available',NULL,'2025-10-01 16:26:18','2025-10-10 05:30:45','524FAA012089','524FAA012089'),(14,1,'transient','daily',1800.00,41.20,NULL,NULL,'304',0.00,'available',NULL,'2025-10-01 16:41:56','2025-10-10 05:31:28','524FAA012089','184907-11'),(15,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'305',17000.00,'available',NULL,'2025-10-01 16:42:15','2025-10-10 05:32:02','506FA001904','184904-11'),(16,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'401',17000.00,'available',NULL,'2025-10-01 16:42:28','2025-10-10 05:41:51','512FAE007532','185045-11'),(17,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'402',17000.00,'available',NULL,'2025-10-01 16:42:39','2025-10-10 05:42:44','507FA003941','507FA003941'),(18,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'403',17000.00,'available',NULL,'2025-10-01 16:42:53','2025-10-10 05:43:07','524FAA011924','184903-11'),(19,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'404',17000.00,'available',NULL,'2025-10-01 16:43:02','2025-10-10 05:43:47','507FA003460','211052-11'),(20,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'405',17000.00,'available',NULL,'2025-10-01 16:43:23','2025-10-10 05:46:36','524FAA012781','211050-11'),(21,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'501',17000.00,'available',NULL,'2025-10-01 16:43:43','2025-10-10 05:47:46','512FAE001333','185042-11'),(22,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'502',17000.00,'available',NULL,'2025-10-01 16:43:58','2025-10-10 05:48:25','512FAE002131','185041-11'),(23,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'503',17000.00,'available',NULL,'2025-10-01 16:44:07','2025-10-10 05:48:59','512FAE012048','211054-11'),(24,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'504',17000.00,'available',NULL,'2025-10-01 16:44:15','2025-10-10 05:49:31','518FAL006577','184902-11'),(25,1,'residential_2br','monthly',1800.00,41.20,NULL,NULL,'505',17000.00,'available',NULL,'2025-10-01 16:44:24','2025-10-10 05:50:00','512FAE003131','211503-11'),(26,1,'studio_type','monthly',1800.00,21.90,NULL,NULL,'206',12000.00,'available',NULL,'2025-10-01 16:44:43','2025-10-10 05:29:11','524FAA012059','211048-11'),(27,1,'studio_type','monthly',1800.00,21.90,NULL,NULL,'306',12000.00,'available',NULL,'2025-10-01 16:45:00','2025-10-10 05:41:21','506FA002131','211055-11'),(28,1,'studio_type','monthly',1800.00,21.90,NULL,NULL,'406',12000.00,'available',NULL,'2025-10-01 16:48:14','2025-10-10 05:47:07','513FAL003643','185044-11'),(29,1,'studio_type','monthly',1800.00,21.90,NULL,NULL,'506',12000.00,'available',NULL,'2025-10-01 16:48:27','2025-10-10 05:50:34','512FAE009211','185043-11');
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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (3,'admin','Alice Frias','pmslease@gmail.com','09161951432','$2y$10$7ZQEwgCkTdOEUClZqbP6uOfew2nj75Ch6utz2Ni.PmfdgKbywq4Bq','2025-10-01 15:55:56','2025-10-01 16:06:25'),(5,'staff','Patrick Toledo','patricktld@gmail.com','09161951432','$2y$10$4gr1tuqQM1ONfQ5mXs0rmeGbE5qLWPBJhTJI.zv7IXHRRK1rWbZiG','2025-10-02 08:59:57','2025-10-06 14:46:38'),(6,'tenant','Ser Chit','serchit143@gmail.com','09161951433','$2y$10$vI3oClTvxh9ON2QQnMWsDuKr/hc5FHEmMTjrO5KuftwAQnaIlxuK2','2025-10-11 09:20:24','2025-10-11 09:20:24');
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

-- Dump completed on 2025-10-11 18:49:20
