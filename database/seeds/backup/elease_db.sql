-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 01, 2025 at 01:19 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `elease_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `advance_payments`
--

CREATE TABLE `advance_payments` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `applied_to_invoice_id` int(11) DEFAULT NULL,
  `applied_date` date DEFAULT NULL,
  `status` enum('available','applied','expired') DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `body` text NOT NULL,
  `priority` enum('low','normal','high') NOT NULL DEFAULT 'normal',
  `target_audience` enum('all','tenants','admin') NOT NULL DEFAULT 'all',
  `published_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `billing_schedule`
--

CREATE TABLE `billing_schedule` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `billing_date` date NOT NULL,
  `due_date` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `advance_applied` decimal(10,2) DEFAULT 0.00,
  `status` enum('pending','generated','paid','overdue') DEFAULT 'pending',
  `invoice_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `contractors`
--

CREATE TABLE `contractors` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `company` varchar(255) DEFAULT NULL,
  `phone` varchar(50) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `specialties` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`specialties`)),
  `rating` int(11) DEFAULT 5 CHECK (`rating` >= 1 and `rating` <= 5),
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoices`
--

CREATE TABLE `invoices` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('unpaid','partial','paid','void') NOT NULL DEFAULT 'unpaid',
  `total_due` decimal(10,2) NOT NULL,
  `total_paid` decimal(10,2) DEFAULT 0.00,
  `balance_due` decimal(10,2) DEFAULT NULL,
  `subtotal` decimal(10,2) DEFAULT NULL,
  `penalty_amount` decimal(10,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_overdue` tinyint(1) DEFAULT 0 COMMENT 'Flag for overdue invoices',
  `invoice_type` varchar(50) DEFAULT NULL COMMENT 'Type of invoice (monthly_rent, water, etc.)',
  `base_rent` decimal(10,2) DEFAULT NULL COMMENT 'Base rent amount',
  `water_amount` decimal(10,2) DEFAULT NULL COMMENT 'Water charges amount'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `invoices`
--

INSERT INTO `invoices` (`id`, `lease_id`, `invoice_no`, `issue_date`, `due_date`, `status`, `total_due`, `total_paid`, `balance_due`, `subtotal`, `penalty_amount`, `notes`, `created_at`, `updated_at`, `is_overdue`, `invoice_type`, `base_rent`, `water_amount`) VALUES
(1, 1, 'INV-ADVANCE-202510-001', '2025-10-01', '2025-10-04', 'paid', 17000.00, 17000.00, 0.00, NULL, 0.00, 'Advance Payment Invoice', '2025-10-01 11:07:28', '2025-10-01 11:07:52', 0, 'advance', 0.00, 0.00),
(2, 1, 'INV-DEPOSIT-202510-001', '2025-10-01', '2025-10-04', 'paid', 34000.00, 34000.00, 0.00, NULL, 0.00, 'Security Deposit Invoice', '2025-10-01 11:07:28', '2025-10-01 11:08:11', 0, 'deposit', 0.00, 0.00),
(3, 1, 'INV-CUSA-202510-001', '2025-10-01', '2025-10-04', 'paid', 1000.00, 1000.00, 0.00, NULL, 0.00, 'CUSA Invoice', '2025-10-01 11:07:28', '2025-10-01 11:08:26', 0, 'cusa', NULL, NULL),
(4, 1, 'INV-PARKING-202510-001', '2025-10-01', '2025-10-04', 'paid', 2500.00, 2500.00, 0.00, NULL, 0.00, 'Parking Fee Invoice', '2025-10-01 11:07:28', '2025-10-01 11:08:37', 0, 'parking', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `invoice_items`
--

CREATE TABLE `invoice_items` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `kind` enum('rent','water','maintenance','advance','deposit','penalty','parking','cusa','other') DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `qty` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `invoice_items`
--

INSERT INTO `invoice_items` (`id`, `invoice_id`, `kind`, `description`, `qty`, `unit_price`, `total`, `created_at`) VALUES
(1, 1, 'advance', 'Advance Payment (1 month)', 1.00, 17000.00, 17000.00, '2025-10-01 11:07:28'),
(2, 2, 'deposit', 'Security Deposit (2 months)', 1.00, 34000.00, 34000.00, '2025-10-01 11:07:28'),
(3, 3, 'cusa', 'CUSA (Common Use Service Area) (₱1,000)', 1.00, 1000.00, 1000.00, '2025-10-01 11:07:28'),
(4, 4, 'parking', 'Parking Fee - Car (₱2,500/month)', 1.00, 2500.00, 2500.00, '2025-10-01 11:07:28');

-- --------------------------------------------------------

--
-- Table structure for table `leases`
--

CREATE TABLE `leases` (
  `id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `rent_amount` decimal(10,2) NOT NULL,
  `status` enum('active','ended') NOT NULL DEFAULT 'active',
  `initial_water_reading` decimal(10,2) NOT NULL,
  `last_water_reading` decimal(10,2) NOT NULL,
  `deposit_amount` decimal(10,2) NOT NULL,
  `advance_amount` decimal(10,2) NOT NULL,
  `cusa_amount` decimal(10,2) DEFAULT 1000.00 COMMENT 'CUSA amount (default ₱1,000)',
  `final_water_reading` decimal(10,2) DEFAULT NULL,
  `move_out_condition` text DEFAULT NULL,
  `move_out_notes` text DEFAULT NULL,
  `checklist_items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`checklist_items`)),
  `security_deposit_return` decimal(10,2) DEFAULT 0.00,
  `final_billing_amount` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `payment_anniversary_day` int(11) DEFAULT NULL COMMENT 'The day of the month when rent is due based on first payment date',
  `monthly_rent` decimal(10,2) DEFAULT NULL COMMENT 'Monthly rent amount',
  `lease_type` enum('regular','transient') DEFAULT 'regular' COMMENT 'Type of lease'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `leases`
--

INSERT INTO `leases` (`id`, `tenant_id`, `unit_id`, `start_date`, `end_date`, `rent_amount`, `status`, `initial_water_reading`, `last_water_reading`, `deposit_amount`, `advance_amount`, `cusa_amount`, `final_water_reading`, `move_out_condition`, `move_out_notes`, `checklist_items`, `security_deposit_return`, `final_billing_amount`, `created_at`, `updated_at`, `payment_anniversary_day`, `monthly_rent`, `lease_type`) VALUES
(1, 1, 13, '2025-10-01', '2026-10-01', 17000.00, 'active', 500.00, 500.00, 34000.00, 17000.00, 1000.00, NULL, NULL, NULL, NULL, 0.00, 0.00, '2025-10-01 11:07:28', '2025-10-01 11:07:28', 1, NULL, 'regular');

-- --------------------------------------------------------

--
-- Table structure for table `lease_termination_logs`
--

CREATE TABLE `lease_termination_logs` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `termination_type` enum('normal','force') NOT NULL DEFAULT 'normal',
  `final_water_reading` decimal(10,2) DEFAULT NULL,
  `unit_condition` varchar(50) DEFAULT NULL,
  `security_deposit_return` decimal(10,2) DEFAULT NULL,
  `final_billing_amount` decimal(10,2) DEFAULT NULL,
  `move_out_notes` text DEFAULT NULL,
  `checklist_items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`checklist_items`)),
  `terminated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lease_termination_requests`
--

CREATE TABLE `lease_termination_requests` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `reason` text NOT NULL,
  `preferred_end_date` date DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `admin_notes` text DEFAULT NULL,
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `processed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ledger_entries`
--

CREATE TABLE `ledger_entries` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `type` enum('advance','deposit','rent','water','payment','cusa','parking') NOT NULL,
  `description` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ledger_entries`
--

INSERT INTO `ledger_entries` (`id`, `lease_id`, `type`, `description`, `amount`, `created_at`) VALUES
(1, 1, 'advance', 'Advance Payment (1 month) [Invoice: INV-ADVANCE-202510-001]', 17000.00, '2025-09-30 16:00:00'),
(2, 1, 'deposit', 'Security Deposit (2 months) [Invoice: INV-DEPOSIT-202510-001]', 34000.00, '2025-09-30 16:00:00'),
(3, 1, 'cusa', 'CUSA (Common Use Service Area) [Invoice: INV-CUSA-202510-001]', 1000.00, '2025-09-30 16:00:00'),
(4, 1, 'parking', 'Parking Fee - Car (₱2,500/month) [Invoice: INV-PARKING-202510-001]', 2500.00, '2025-09-30 16:00:00'),
(5, 1, 'payment', 'Payment received - Check #1234 (BDO) [Invoice: INV-ADVANCE-202510-001]', 17000.00, '2025-09-30 16:00:00'),
(6, 1, 'payment', 'Payment received - Check #1234 (BDO) [Invoice: INV-DEPOSIT-202510-001]', 34000.00, '2025-09-30 16:00:00'),
(7, 1, 'payment', 'Payment received - cash [Invoice: INV-CUSA-202510-001]', 1000.00, '2025-09-30 16:00:00'),
(8, 1, 'payment', 'Payment received - cash [Invoice: INV-PARKING-202510-001]', 2500.00, '2025-09-30 16:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `maintenance_requests`
--

CREATE TABLE `maintenance_requests` (
  `id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `category` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `priority` enum('low','normal','high') NOT NULL DEFAULT 'normal',
  `photo_path` varchar(500) DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `contractor_id` int(11) DEFAULT NULL,
  `estimated_cost` decimal(10,2) DEFAULT NULL,
  `actual_cost` decimal(10,2) DEFAULT NULL,
  `cost_notes` text DEFAULT NULL,
  `status` enum('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `body` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `body`, `is_read`, `created_at`) VALUES
(1, 4, 'New Lease Agreement Created', 'Your lease agreement has been created. Welcome to your new home! Separate invoices have been created for advance payment (₱17,000.00), security deposit (₱34,000.00).', 0, '2025-10-01 11:07:28'),
(2, 1, 'Payment Received', 'Your payment of ₱17,000.00 has been recorded for invoice INV-ADVANCE-202510-001.', 0, '2025-10-01 11:07:52'),
(3, 1, 'Payment Received', 'Your payment of ₱34,000.00 has been recorded for invoice INV-DEPOSIT-202510-001.', 0, '2025-10-01 11:08:11'),
(4, 1, 'Payment Received', 'Your payment of ₱1,000.00 has been recorded for invoice INV-CUSA-202510-001.', 0, '2025-10-01 11:08:26'),
(5, 1, 'Payment Received', 'Your payment of ₱2,500.00 has been recorded for invoice INV-PARKING-202510-001.', 0, '2025-10-01 11:08:37');

-- --------------------------------------------------------

--
-- Table structure for table `parking_assignments`
--

CREATE TABLE `parking_assignments` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `parking_space_id` int(11) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `monthly_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('active','ended') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `parking_assignments`
--

INSERT INTO `parking_assignments` (`id`, `lease_id`, `parking_space_id`, `start_date`, `end_date`, `monthly_fee`, `status`, `created_at`, `updated_at`) VALUES
(1, 1, 1, '2025-10-01', NULL, 2500.00, 'active', '2025-10-01 11:07:28', '2025-10-01 11:07:28');

-- --------------------------------------------------------

--
-- Table structure for table `parking_spaces`
--

CREATE TABLE `parking_spaces` (
  `id` int(11) NOT NULL,
  `code` varchar(32) NOT NULL,
  `type` enum('car','motorcycle') NOT NULL,
  `status` enum('available','reserved','occupied') NOT NULL DEFAULT 'available',
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `parking_spaces`
--

INSERT INTO `parking_spaces` (`id`, `code`, `type`, `status`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'P-C01', 'car', 'reserved', NULL, '2025-10-01 08:33:01', '2025-10-01 11:07:28'),
(2, 'P-C02', 'car', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(3, 'P-C03', 'car', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(4, 'P-C04', 'car', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(5, 'P-C05', 'car', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 09:44:59'),
(6, 'P-C06', 'car', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(7, 'P-C07', 'car', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(8, 'P-C08', 'car', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(9, 'P-M01', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(10, 'P-M02', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(11, 'P-M03', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(12, 'P-M04', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(13, 'P-M05', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(14, 'P-M06', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(15, 'P-M07', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(16, 'P-M08', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(17, 'P-M09', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 08:33:01'),
(18, 'P-M10', 'motorcycle', 'available', NULL, '2025-10-01 08:33:01', '2025-10-01 11:06:04');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(128) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` enum('cash','online','check','gcash_qr','bank_transfer') DEFAULT 'cash',
  `payment_method` enum('cash','online','check','gcash_qr','bank_transfer','online_payment') DEFAULT 'cash',
  `reference_no` varchar(100) DEFAULT NULL,
  `or_number` varchar(50) NOT NULL DEFAULT '',
  `notes` text DEFAULT NULL,
  `gcash_reference` varchar(100) DEFAULT NULL,
  `check_number` varchar(50) DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `paid_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `lease_id`, `invoice_id`, `amount`, `method`, `payment_method`, `reference_no`, `or_number`, `notes`, `gcash_reference`, `check_number`, `bank_name`, `paid_at`, `created_at`) VALUES
(1, 1, 1, 17000.00, 'check', '', NULL, '123456789', '', NULL, '1234', 'BDO', '2025-10-01 11:07:52', '2025-10-01 11:07:52'),
(2, 1, 2, 34000.00, 'check', '', NULL, '123456789', '', NULL, '1234', 'BDO', '2025-10-01 11:08:11', '2025-10-01 11:08:11'),
(3, 1, 3, 1000.00, 'cash', 'cash', NULL, '123456789', '', NULL, '', '', '2025-10-01 11:08:26', '2025-10-01 11:08:26'),
(4, 1, 4, 2500.00, 'cash', 'cash', NULL, '123456789', '', NULL, '', '', '2025-10-01 11:08:37', '2025-10-01 11:08:37');

-- --------------------------------------------------------

--
-- Table structure for table `payment_submissions`
--

CREATE TABLE `payment_submissions` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `submitted_by` int(11) NOT NULL,
  `method` enum('gcash_qr','cash') NOT NULL,
  `payment_method` enum('gcash_qr','cash') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `proof_file` varchar(500) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `properties`
--

CREATE TABLE `properties` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `property_type` enum('residential','commercial','mix-use') NOT NULL DEFAULT 'residential',
  `address` text NOT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `properties`
--

INSERT INTO `properties` (`id`, `name`, `property_type`, `address`, `description`, `notes`, `created_at`, `updated_at`) VALUES
(3, '3rd Avenue Residences', 'mix-use', '33 3rd Ave. Brgy. Bagong Lipunan Crame, Quezon City, Philippines', 'Total of 28 Units, 3 Commercial Untis, 4 Studio Type Units, 21 2BR Residential Units', '', '2025-09-26 01:18:50', '2025-09-26 02:17:45');

-- --------------------------------------------------------

--
-- Table structure for table `receipts`
--

CREATE TABLE `receipts` (
  `id` int(11) NOT NULL,
  `receipt_number` varchar(50) NOT NULL,
  `payment_id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `tenant_name` varchar(255) NOT NULL,
  `unit_code` varchar(50) NOT NULL,
  `rent_amount` decimal(10,2) DEFAULT 0.00,
  `water_amount` decimal(10,2) DEFAULT 0.00,
  `penalty_amount` decimal(10,2) DEFAULT 0.00,
  `advance_amount` decimal(10,2) DEFAULT 0.00,
  `deposit_amount` decimal(10,2) DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','bank','online') NOT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `balance_remaining` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `system_logs`
--

CREATE TABLE `system_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity` varchar(100) NOT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_logs`
--

INSERT INTO `system_logs` (`id`, `user_id`, `action`, `entity`, `entity_id`, `details`, `created_at`) VALUES
(1, 1, 'logout', 'users', 1, 'User logged out', '2025-10-01 11:06:08'),
(2, NULL, 'login_failed', 'users', NULL, 'Failed login attempt for email: pmslease@gmail.com', '2025-10-01 11:06:13'),
(3, 1, 'login', 'users', 1, 'User logged in successfully', '2025-10-01 11:06:17'),
(4, 1, 'create', 'tenants', 1, 'Created tenant: Ser Chit', '2025-10-01 11:06:55'),
(5, 1, 'create', 'leases', 1, 'Created lease for tenant: Ser Chit', '2025-10-01 11:07:28'),
(6, 1, 'create', 'payments', 1, 'Recorded check payment', '2025-10-01 11:07:55'),
(7, 1, 'create', 'payments', 2, 'Recorded check payment', '2025-10-01 11:08:14'),
(8, 1, 'create', 'payments', 3, 'Recorded cash payment', '2025-10-01 11:08:29'),
(9, 1, 'create', 'payments', 4, 'Recorded cash payment', '2025-10-01 11:08:40'),
(10, 1, 'logout', 'users', 1, 'User logged out', '2025-10-01 11:08:52'),
(11, 1, 'login', 'users', 1, 'User logged in successfully', '2025-10-06 11:09:04'),
(12, 1, 'login', 'users', 1, 'User logged in successfully', '2025-10-06 11:09:56'),
(13, 1, 'logout', 'users', 1, 'User logged out', '2025-10-01 11:19:23');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`id`, `setting_key`, `setting_value`, `description`, `created_at`, `updated_at`) VALUES
(1, 'overdue_penalty_enabled', '1', 'Enable/disable overdue penalty (1=enabled, 0=disabled)', '2025-10-06 11:10:42', '2025-10-06 11:10:42'),
(2, 'overdue_penalty_rate', '5', 'Overdue penalty rate as percentage of base rent', '2025-10-06 11:10:42', '2025-10-06 11:10:42'),
(3, 'penalty_grace_period', '3', 'Grace period in days before penalty applies', '2025-10-06 11:10:42', '2025-10-06 11:10:42'),
(4, 'water_rate', '115.12', 'Water billing rate per unit', '2025-10-06 11:10:42', '2025-10-06 11:10:42'),
(5, 'auto_generate_receipts', '1', 'Automatically generate receipts for payments', '2025-10-06 11:10:42', '2025-10-06 11:10:42'),
(6, 'receipt_prefix', 'AR', 'Official receipt number prefix', '2025-10-06 11:10:42', '2025-10-06 11:10:42');

-- --------------------------------------------------------

--
-- Table structure for table `tenants`
--

CREATE TABLE `tenants` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `unit_id` int(11) DEFAULT NULL,
  `id_document_path` varchar(500) DEFAULT NULL,
  `emergency_contact_name` varchar(255) DEFAULT NULL,
  `emergency_contact_phone` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tenants`
--

INSERT INTO `tenants` (`id`, `user_id`, `unit_id`, `id_document_path`, `emergency_contact_name`, `emergency_contact_phone`, `created_at`, `updated_at`) VALUES
(1, 4, 13, 'uploads/tenants/68dd0b4fad5e9_1759316815.jpg', 'Patrick Toledo', '09161951433', '2025-10-01 11:06:55', '2025-10-01 11:07:28');

-- --------------------------------------------------------

--
-- Table structure for table `tenant_companions`
--

CREATE TABLE `tenant_companions` (
  `id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `relationship` varchar(100) NOT NULL,
  `government_id_no` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transient_billing`
--

CREATE TABLE `transient_billing` (
  `id` int(11) NOT NULL,
  `occupancy_id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `billing_date` date NOT NULL,
  `daily_rate` decimal(10,2) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pending','paid','overdue') DEFAULT 'pending',
  `paid_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `billing_type` enum('daily','deposit','late_checkout') DEFAULT 'daily' COMMENT 'Type of billing',
  `payment_id` int(11) DEFAULT NULL COMMENT 'Reference to payments table'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transient_occupancy`
--

CREATE TABLE `transient_occupancy` (
  `id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `check_in_date` date NOT NULL COMMENT 'Date when guest checked in',
  `check_out_date` date NOT NULL COMMENT 'Date when guest is expected to check out',
  `check_in_time` time DEFAULT '15:00:00' COMMENT 'Time when guest checked in',
  `check_out_time` time DEFAULT '12:00:00' COMMENT 'Time when guest is expected to check out',
  `daily_rate` decimal(10,2) NOT NULL COMMENT 'Daily rate charged for this stay',
  `total_days` int(11) NOT NULL COMMENT 'Total number of days for this stay',
  `total_amount` decimal(10,2) NOT NULL COMMENT 'Total amount for the entire stay',
  `status` enum('active','completed','cancelled') DEFAULT 'active' COMMENT 'Current status of the occupancy',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `late_checkout_hours` int(11) DEFAULT 0 COMMENT 'Hours of late checkout',
  `late_checkout_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Fee for late checkout',
  `actual_check_out_date` date DEFAULT NULL COMMENT 'Actual check-out date',
  `actual_check_out_time` time DEFAULT NULL COMMENT 'Actual check-out time',
  `final_notes` text DEFAULT NULL COMMENT 'Final notes at checkout',
  `completed_at` timestamp NULL DEFAULT NULL COMMENT 'When occupancy was completed'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `units`
--

CREATE TABLE `units` (
  `id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL DEFAULT 0,
  `unit_type` enum('residential_2br','commercial','studio_type','transient') DEFAULT 'residential_2br' COMMENT 'Type of rental unit',
  `billing_frequency` enum('monthly','daily','weekly') DEFAULT 'monthly' COMMENT 'How often this unit is billed',
  `daily_rate` decimal(10,2) DEFAULT NULL COMMENT 'Daily rate for transient units',
  `weekly_rate` decimal(10,2) DEFAULT NULL COMMENT 'Weekly rate for weekly billing units',
  `unit_code` varchar(50) NOT NULL,
  `monthly_rent` decimal(10,2) NOT NULL,
  `status` enum('available','occupied') NOT NULL DEFAULT 'available',
  `lease_contract_path` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Units table (Independent units for lease)';

--
-- Dumping data for table `units`
--

INSERT INTO `units` (`id`, `property_id`, `unit_type`, `billing_frequency`, `daily_rate`, `weekly_rate`, `unit_code`, `monthly_rent`, `status`, `lease_contract_path`, `created_at`, `updated_at`) VALUES
(3, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '101', 17000.00, 'available', NULL, '2025-09-26 15:31:55', '2025-09-28 08:34:39'),
(4, 3, 'commercial', 'monthly', 1800.00, 0.00, '102', 18500.00, 'available', NULL, '2025-09-26 15:47:45', '2025-10-01 09:44:59'),
(5, 3, 'commercial', 'monthly', 1800.00, 0.00, '103', 18500.00, 'available', NULL, '2025-09-26 15:48:01', '2025-09-26 15:48:01'),
(6, 3, 'commercial', 'monthly', 1800.00, 0.00, '104', 18500.00, 'available', NULL, '2025-09-26 15:48:17', '2025-10-01 08:23:38'),
(7, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '201', 17000.00, 'available', NULL, '2025-09-26 15:50:45', '2025-09-26 15:50:45'),
(8, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '202', 17000.00, 'available', NULL, '2025-09-26 15:50:53', '2025-09-26 15:50:53'),
(9, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '203', 17000.00, 'available', NULL, '2025-09-26 15:51:03', '2025-10-01 07:09:09'),
(10, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '204', 17000.00, 'available', NULL, '2025-09-26 15:51:15', '2025-10-01 11:06:04'),
(11, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '205', 17000.00, 'available', NULL, '2025-09-26 15:51:35', '2025-09-26 15:51:47'),
(12, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '301', 17000.00, 'available', NULL, '2025-09-26 15:52:09', '2025-09-28 10:49:35'),
(13, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '302', 17000.00, 'occupied', NULL, '2025-09-26 15:52:36', '2025-10-01 11:07:28'),
(14, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '303', 17000.00, 'available', NULL, '2025-09-26 15:52:48', '2025-09-26 15:52:48'),
(15, 3, 'transient', 'daily', 1800.00, 0.00, '304', 0.00, 'available', NULL, '2025-09-26 15:53:03', '2025-09-29 03:02:30'),
(16, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '305', 17000.00, 'available', NULL, '2025-09-26 15:53:35', '2025-09-26 15:53:35'),
(17, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '401', 17000.00, 'available', NULL, '2025-09-26 15:54:02', '2025-09-26 15:54:02'),
(18, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '402', 17000.00, 'available', NULL, '2025-09-26 15:54:09', '2025-09-28 11:49:09'),
(19, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '403', 17000.00, 'available', NULL, '2025-09-26 15:54:18', '2025-09-26 15:54:18'),
(20, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '404', 17000.00, 'available', NULL, '2025-09-26 15:54:26', '2025-09-26 15:54:26'),
(21, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '405', 17000.00, 'available', NULL, '2025-09-26 15:54:34', '2025-09-26 15:54:34'),
(22, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '501', 17000.00, 'available', NULL, '2025-09-26 15:55:06', '2025-09-26 15:55:06'),
(23, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '502', 17000.00, 'available', NULL, '2025-09-26 15:55:13', '2025-09-28 08:38:53'),
(24, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '503', 17000.00, 'available', NULL, '2025-09-26 15:55:20', '2025-09-26 15:55:20'),
(25, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '504', 17000.00, 'available', NULL, '2025-09-26 15:55:27', '2025-09-26 15:55:27'),
(26, 3, 'residential_2br', 'monthly', 1800.00, 0.00, '505', 17000.00, 'available', NULL, '2025-09-26 15:55:35', '2025-09-26 15:55:35'),
(27, 3, 'studio_type', 'monthly', 1800.00, 0.00, '206', 12000.00, 'available', NULL, '2025-09-26 15:56:06', '2025-09-26 15:56:06'),
(28, 3, 'studio_type', 'monthly', 1800.00, 0.00, '306', 12000.00, 'available', NULL, '2025-09-26 15:56:14', '2025-09-26 15:56:14'),
(29, 3, 'studio_type', 'monthly', 1800.00, 0.00, '406', 12000.00, 'available', NULL, '2025-09-26 15:56:24', '2025-09-26 15:56:24'),
(30, 3, 'studio_type', 'monthly', 1800.00, 0.00, '506', 12000.00, 'available', NULL, '2025-09-26 15:56:34', '2025-10-01 07:09:09');

-- --------------------------------------------------------

--
-- Stand-in structure for view `units_by_type`
-- (See below for the actual view)
--
CREATE TABLE `units_by_type` (
`id` int(11)
,`property_id` int(11)
,`unit_type` enum('residential_2br','commercial','studio_type','transient')
,`billing_frequency` enum('monthly','daily','weekly')
,`daily_rate` decimal(10,2)
,`weekly_rate` decimal(10,2)
,`unit_code` varchar(50)
,`monthly_rent` decimal(10,2)
,`status` enum('available','occupied')
,`lease_contract_path` varchar(500)
,`created_at` timestamp
,`updated_at` timestamp
,`property_name` varchar(255)
,`property_type` enum('residential','commercial','mix-use')
,`effective_rate` decimal(10,2)
,`rate_period` varchar(7)
);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `role` enum('admin','tenant','staff') NOT NULL DEFAULT 'tenant',
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `role`, `name`, `email`, `phone`, `password_hash`, `created_at`, `updated_at`) VALUES
(1, 'admin', 'Alice Frias', 'pmslease@gmail.com', '09161951432', '$2y$10$uHYDX1INAyC9P3crNvI.3uIGnXHy0pKDnOPpszDlbCH5qwchgofA6', '2025-10-01 08:28:04', '2025-10-01 08:28:04'),
(3, 'admin', 'Patrick Toledo', 'patricktld@gmail.com', '09161951432', '$2y$10$LhcihkkYXEoZND5274NhFeTw2VpkLj/j87JxkDduMgeDNI6zovRum', '2025-10-01 09:30:58', '2025-10-01 09:30:58'),
(4, 'tenant', 'Ser Chit', 'serchit143@gmail.com', '09161951432', '$2y$10$s1ObVlVPEI3dN.8DRW2Zy.sn35EWoN2jRqz7NBt35ZyKjPv24VO5i', '2025-10-01 11:06:55', '2025-10-01 11:06:55');

-- --------------------------------------------------------

--
-- Table structure for table `water_readings`
--

CREATE TABLE `water_readings` (
  `id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `reading_date` date NOT NULL,
  `previous_reading` decimal(10,2) NOT NULL DEFAULT 0.00,
  `current_reading` decimal(10,2) NOT NULL,
  `consumption` decimal(10,2) NOT NULL,
  `rate_per_unit` decimal(10,2) NOT NULL DEFAULT 80.00,
  `total_amount` decimal(10,2) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure for view `units_by_type`
--
DROP TABLE IF EXISTS `units_by_type`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `units_by_type`  AS SELECT `u`.`id` AS `id`, `u`.`property_id` AS `property_id`, `u`.`unit_type` AS `unit_type`, `u`.`billing_frequency` AS `billing_frequency`, `u`.`daily_rate` AS `daily_rate`, `u`.`weekly_rate` AS `weekly_rate`, `u`.`unit_code` AS `unit_code`, `u`.`monthly_rent` AS `monthly_rent`, `u`.`status` AS `status`, `u`.`lease_contract_path` AS `lease_contract_path`, `u`.`created_at` AS `created_at`, `u`.`updated_at` AS `updated_at`, `p`.`name` AS `property_name`, `p`.`property_type` AS `property_type`, CASE WHEN `u`.`unit_type` = 'transient' THEN `u`.`daily_rate` WHEN `u`.`billing_frequency` = 'weekly' THEN `u`.`weekly_rate` ELSE `u`.`monthly_rent` END AS `effective_rate`, CASE WHEN `u`.`unit_type` = 'transient' THEN 'Daily' WHEN `u`.`billing_frequency` = 'weekly' THEN 'Weekly' ELSE 'Monthly' END AS `rate_period` FROM (`units` `u` left join `properties` `p` on(`u`.`property_id` = `p`.`id`)) ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `advance_payments`
--
ALTER TABLE `advance_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `applied_to_invoice_id` (`applied_to_invoice_id`),
  ADD KEY `idx_lease_status` (`lease_id`,`status`),
  ADD KEY `idx_payment_date` (`payment_date`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `priority` (`priority`),
  ADD KEY `target_audience` (`target_audience`),
  ADD KEY `published_at` (`published_at`);

--
-- Indexes for table `billing_schedule`
--
ALTER TABLE `billing_schedule`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_lease_billing` (`lease_id`,`billing_date`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `idx_lease_billing` (`lease_id`,`billing_date`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `contractors`
--
ALTER TABLE `contractors`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `invoices`
--
ALTER TABLE `invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `status` (`status`),
  ADD KEY `due_date` (`due_date`),
  ADD KEY `issue_date` (`issue_date`);

--
-- Indexes for table `invoice_items`
--
ALTER TABLE `invoice_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `kind` (`kind`);

--
-- Indexes for table `leases`
--
ALTER TABLE `leases`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tenant_id` (`tenant_id`),
  ADD KEY `unit_id` (`unit_id`),
  ADD KEY `status` (`status`),
  ADD KEY `start_date` (`start_date`);

--
-- Indexes for table `lease_termination_logs`
--
ALTER TABLE `lease_termination_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `admin_id` (`admin_id`),
  ADD KEY `terminated_at` (`terminated_at`);

--
-- Indexes for table `lease_termination_requests`
--
ALTER TABLE `lease_termination_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `tenant_id` (`tenant_id`),
  ADD KEY `status` (`status`);

--
-- Indexes for table `ledger_entries`
--
ALTER TABLE `ledger_entries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `type` (`type`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tenant_id` (`tenant_id`),
  ADD KEY `unit_id` (`unit_id`),
  ADD KEY `priority` (`priority`),
  ADD KEY `status` (`status`),
  ADD KEY `created_at` (`created_at`),
  ADD KEY `contractor_id` (`contractor_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `is_read` (`is_read`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `parking_assignments`
--
ALTER TABLE `parking_assignments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lease_status` (`lease_id`,`status`),
  ADD KEY `fk_pa_space` (`parking_space_id`);

--
-- Indexes for table `parking_spaces`
--
ALTER TABLE `parking_spaces`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_parking_code` (`code`),
  ADD KEY `idx_type_status` (`type`,`status`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_token` (`token`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `method` (`method`),
  ADD KEY `paid_at` (`paid_at`),
  ADD KEY `idx_payments_or_number` (`or_number`),
  ADD KEY `idx_payments_check_number` (`check_number`),
  ADD KEY `idx_payments_bank_name` (`bank_name`);

--
-- Indexes for table `payment_submissions`
--
ALTER TABLE `payment_submissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `submitted_by` (`submitted_by`),
  ADD KEY `status` (`status`),
  ADD KEY `method` (`method`),
  ADD KEY `created_at` (`created_at`),
  ADD KEY `reviewed_by` (`reviewed_by`);

--
-- Indexes for table `properties`
--
ALTER TABLE `properties`
  ADD PRIMARY KEY (`id`),
  ADD KEY `name` (`name`),
  ADD KEY `property_type` (`property_type`);

--
-- Indexes for table `receipts`
--
ALTER TABLE `receipts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `receipt_number` (`receipt_number`),
  ADD KEY `payment_id` (`payment_id`),
  ADD KEY `lease_id` (`lease_id`);

--
-- Indexes for table `system_logs`
--
ALTER TABLE `system_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `action` (`action`),
  ADD KEY `entity` (`entity`),
  ADD KEY `entity_id` (`entity_id`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `tenants`
--
ALTER TABLE `tenants`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `unit_id` (`unit_id`);

--
-- Indexes for table `tenant_companions`
--
ALTER TABLE `tenant_companions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tenant_id` (`tenant_id`);

--
-- Indexes for table `transient_billing`
--
ALTER TABLE `transient_billing`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_occupancy_id` (`occupancy_id`),
  ADD KEY `idx_unit_id` (`unit_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_billing_date` (`billing_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_transient_billing_dates` (`billing_date`,`status`);

--
-- Indexes for table `transient_occupancy`
--
ALTER TABLE `transient_occupancy`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_unit_id` (`unit_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_check_in_date` (`check_in_date`),
  ADD KEY `idx_check_out_date` (`check_out_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_transient_occupancy_dates` (`check_in_date`,`check_out_date`);

--
-- Indexes for table `units`
--
ALTER TABLE `units`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unit_code` (`unit_code`),
  ADD KEY `status` (`status`),
  ADD KEY `monthly_rent` (`monthly_rent`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `idx_unit_type` (`unit_type`),
  ADD KEY `idx_billing_frequency` (`billing_frequency`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `role` (`role`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `water_readings`
--
ALTER TABLE `water_readings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_unit_date` (`unit_id`,`reading_date`),
  ADD KEY `idx_unit_date` (`unit_id`,`reading_date`),
  ADD KEY `idx_reading_date` (`reading_date`),
  ADD KEY `created_by` (`created_by`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `advance_payments`
--
ALTER TABLE `advance_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `billing_schedule`
--
ALTER TABLE `billing_schedule`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `contractors`
--
ALTER TABLE `contractors`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoices`
--
ALTER TABLE `invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `invoice_items`
--
ALTER TABLE `invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `leases`
--
ALTER TABLE `leases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `lease_termination_logs`
--
ALTER TABLE `lease_termination_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `lease_termination_requests`
--
ALTER TABLE `lease_termination_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ledger_entries`
--
ALTER TABLE `ledger_entries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `parking_assignments`
--
ALTER TABLE `parking_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `parking_spaces`
--
ALTER TABLE `parking_spaces`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `payment_submissions`
--
ALTER TABLE `payment_submissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `properties`
--
ALTER TABLE `properties`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `receipts`
--
ALTER TABLE `receipts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `system_logs`
--
ALTER TABLE `system_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `tenants`
--
ALTER TABLE `tenants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `tenant_companions`
--
ALTER TABLE `tenant_companions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `transient_billing`
--
ALTER TABLE `transient_billing`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `transient_occupancy`
--
ALTER TABLE `transient_occupancy`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `units`
--
ALTER TABLE `units`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `water_readings`
--
ALTER TABLE `water_readings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `advance_payments`
--
ALTER TABLE `advance_payments`
  ADD CONSTRAINT `advance_payments_ibfk_1` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `advance_payments_ibfk_2` FOREIGN KEY (`applied_to_invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_created_by_fk` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `billing_schedule`
--
ALTER TABLE `billing_schedule`
  ADD CONSTRAINT `billing_schedule_ibfk_1` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `billing_schedule_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `invoices`
--
ALTER TABLE `invoices`
  ADD CONSTRAINT `invoices_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `invoice_items`
--
ALTER TABLE `invoice_items`
  ADD CONSTRAINT `invoice_items_invoice_id_fk` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `leases`
--
ALTER TABLE `leases`
  ADD CONSTRAINT `leases_tenant_id_fk` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `leases_unit_id_fk` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `lease_termination_logs`
--
ALTER TABLE `lease_termination_logs`
  ADD CONSTRAINT `lease_termination_logs_admin_id_fk` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `lease_termination_logs_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lease_termination_requests`
--
ALTER TABLE `lease_termination_requests`
  ADD CONSTRAINT `lease_termination_requests_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `lease_termination_requests_tenant_id_fk` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `ledger_entries`
--
ALTER TABLE `ledger_entries`
  ADD CONSTRAINT `ledger_entries_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  ADD CONSTRAINT `maintenance_requests_ibfk_1` FOREIGN KEY (`contractor_id`) REFERENCES `contractors` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `maintenance_requests_tenant_id_fk` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `maintenance_requests_unit_id_fk` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `parking_assignments`
--
ALTER TABLE `parking_assignments`
  ADD CONSTRAINT `fk_pa_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pa_space` FOREIGN KEY (`parking_space_id`) REFERENCES `parking_spaces` (`id`);

--
-- Constraints for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `password_resets_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_invoice_id_fk` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `payments_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `payment_submissions`
--
ALTER TABLE `payment_submissions`
  ADD CONSTRAINT `payment_submissions_invoice_id_fk` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `payment_submissions_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `payment_submissions_reviewed_by_fk` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `payment_submissions_submitted_by_fk` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `receipts`
--
ALTER TABLE `receipts`
  ADD CONSTRAINT `receipts_lease_id_fk` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `receipts_payment_id_fk` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `system_logs`
--
ALTER TABLE `system_logs`
  ADD CONSTRAINT `system_logs_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `tenants`
--
ALTER TABLE `tenants`
  ADD CONSTRAINT `tenants_unit_id_fk` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `tenants_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `tenant_companions`
--
ALTER TABLE `tenant_companions`
  ADD CONSTRAINT `tenant_companions_tenant_id_fk` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `transient_billing`
--
ALTER TABLE `transient_billing`
  ADD CONSTRAINT `fk_transient_billing_occupancy` FOREIGN KEY (`occupancy_id`) REFERENCES `transient_occupancy` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_transient_billing_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_transient_billing_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `transient_occupancy`
--
ALTER TABLE `transient_occupancy`
  ADD CONSTRAINT `fk_transient_occupancy_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_transient_occupancy_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `units`
--
ALTER TABLE `units`
  ADD CONSTRAINT `units_property_id_fk` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `water_readings`
--
ALTER TABLE `water_readings`
  ADD CONSTRAINT `water_readings_ibfk_1` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `water_readings_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
