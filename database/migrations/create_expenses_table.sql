-- Create comprehensive expenses table for P&L tracking
CREATE TABLE `expenses` (
  `id` int NOT NULL AUTO_INCREMENT,
  `expense_date` date NOT NULL,
  `category` enum('communication','water_expense','electricity_expense','salaries_wages','thirteenth_month','sss_phic_hdmf','repairs_maintenance','taxes_licenses','transportation','office_supplies','notarial_photocopy','representation','miscellaneous') NOT NULL,
  `description` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `vendor` varchar(100) DEFAULT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int DEFAULT NULL COMMENT 'User ID who created this expense',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_expense_date` (`expense_date`),
  KEY `idx_category` (`category`),
  KEY `idx_created_by` (`created_by`),
  CONSTRAINT `fk_expenses_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert sample expense categories for reference
INSERT INTO `expenses` (`expense_date`, `category`, `description`, `amount`, `vendor`, `reference_no`, `notes`) VALUES
('2025-01-01', 'communication', 'Internet and Phone Bills', 2500.00, 'PLDT', 'PLDT-001', 'Monthly internet and phone services'),
('2025-01-01', 'water_expense', 'Water Utility Bills', 2374.58, 'Maynilad', 'MAY-001', 'Monthly water consumption'),
('2025-01-01', 'electricity_expense', 'Electricity Bills', 12877.38, 'Meralco', 'MER-001', 'Monthly electricity consumption'),
('2025-01-01', 'salaries_wages', 'Staff Salaries', 54000.00, 'Internal', 'PAY-001', 'Monthly staff compensation'),
('2025-01-01', 'sss_phic_hdmf', 'Government Contributions', 7359.59, 'Government', 'GOV-001', 'SSS, PhilHealth, Pag-IBIG contributions'),
('2025-01-01', 'repairs_maintenance', 'Building Maintenance', 14980.00, 'ABC Construction', 'ABC-001', 'Monthly maintenance and repairs'),
('2025-01-01', 'taxes_licenses', 'Business Taxes and Licenses', 148560.31, 'BIR', 'BIR-001', 'Annual business taxes and permits'),
('2025-01-01', 'transportation', 'Transportation Expenses', 1344.00, 'Various', 'TRANS-001', 'Fuel and transportation costs'),
('2025-01-01', 'office_supplies', 'Office and Janitorial Supplies', 1292.00, 'Office Depot', 'OFF-001', 'Office supplies and cleaning materials'),
('2025-01-01', 'notarial_photocopy', 'Notarial and Photocopy Services', 886.00, 'Notary Public', 'NOT-001', 'Document notarization and photocopying'),
('2025-01-01', 'representation', 'Representation Expenses', 3595.00, 'Various', 'REP-001', 'Client meetings and business representation'),
('2025-01-01', 'miscellaneous', 'Miscellaneous Expenses', 1883.40, 'Various', 'MISC-001', 'Other miscellaneous business expenses');
