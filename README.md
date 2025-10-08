# Property Management System (PMS)

A comprehensive web-based property management system built with PHP, MySQL, and Bootstrap for managing residential properties, tenants, leases, billing, and payments.

## 🏠 Features

### Core Management
- **Property Management**: Manage units, buildings, and property details
- **Tenant Management**: Complete tenant profiles with contact information and documents
- **Lease Management**: Handle both regular and transient leases with automated billing
- **Invoice System**: Generate invoices for rent, water, deposits, and other charges
- **Payment Processing**: Record payments with multiple payment methods
- **Water Billing**: Automated water consumption tracking and billing
- **Ledger System**: Complete financial tracking with debit/credit entries

### User Management
- **Role-based Access**: Admin and tenant user roles
- **Authentication**: Secure login system with session management
- **User Profiles**: Complete user information management

### Billing & Payments
- **Automated Billing**: Cron jobs for monthly water billing and penalty application
- **Payment Methods**: Cash, check, and online payment support
- **Invoice Types**: Rent, water, advance, deposit, CUSA, parking, maintenance, penalty
- **Payment Tracking**: Complete payment history with OR numbers
- **Penalty System**: Automatic penalty application for overdue payments

### Reporting & Analytics
- **Tenant Dashboard**: Personal dashboard for tenants
- **Admin Dashboard**: Comprehensive admin overview
- **Payment History**: Complete ledger and payment tracking
- **Invoice Management**: Invoice generation, tracking, and status management

## 🚀 Installation

### Prerequisites
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Apache/Nginx web server
- Composer (for dependencies)

### Setup Instructions

1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd PMS
   ```

2. **Install dependencies**
   ```bash
   composer install
   ```

3. **Database Setup**
   - Create a MySQL database
   - Import the database schema from `database/migrations/schema.sql`
   - Run any additional migrations from `database/migrations/`

4. **Configuration**
   - Copy `deployment/config-template.php` to `config/config.php`
   - Update database credentials in `config/database.php`
   - Configure email settings if needed

5. **Web Server Configuration**
   - Point document root to the project directory
   - Ensure mod_rewrite is enabled (for Apache)
   - Set proper file permissions

6. **Cron Jobs Setup**
   ```bash
   # Water billing (6th of each month)
   0 0 6 * * /usr/bin/php /path/to/PMS/app/controllers/cron_water_billing.php
   
   # Water penalty (14th of each month)
   0 0 14 * * /usr/bin/php /path/to/PMS/app/controllers/cron_water_penalty.php
   
   # Water reminders (6th and 13th of each month)
   0 9 6,13 * * /usr/bin/php /path/to/PMS/app/controllers/cron_water_reminder.php
   ```

## 📁 Project Structure

```
PMS/
├── app/
│   ├── controllers/          # Main application controllers
│   │   ├── invoices.php      # Invoice management
│   │   ├── payments.php      # Payment processing
│   │   ├── billing_water.php # Water billing system
│   │   ├── tenant_dashboard.php # Tenant interface
│   │   └── ...
│   ├── helpers/              # Helper functions
│   │   ├── functions.php     # Core utility functions
│   │   ├── billing_functions.php # Billing-specific functions
│   │   └── ...
│   └── views/                # Shared view components
│       ├── header.php        # Common header
│       ├── footer.php        # Common footer
│       └── sidebar.php       # Navigation sidebar
├── config/                   # Configuration files
│   ├── config.php           # Main configuration
│   └── database.php         # Database configuration
├── database/                 # Database files
│   ├── migrations/          # Database migrations
│   └── seeds/              # Sample data
├── public/                   # Public assets
│   ├── assets/              # CSS, JS, images
│   └── index.php            # Public entry point
├── uploads/                  # File uploads
│   ├── contracts/           # Lease contracts
│   ├── receipts/            # Payment receipts
│   └── tenants/             # Tenant documents
└── vendor/                   # Composer dependencies
```

## 🔧 Configuration

### Database Configuration
Update `config/database.php` with your database credentials:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'pms_database');
define('DB_USER', 'your_username');
define('DB_PASS', 'your_password');
```

### Application Configuration
Update `config/config.php` with your application settings:

```php
define('APP_NAME', 'Property Management System');
define('APP_URL', 'http://localhost/PMS');
define('ADMIN_EMAIL', 'admin@example.com');
```

## 📊 Database Schema

### Key Tables
- **users**: User accounts and authentication
- **tenants**: Tenant information and profiles
- **units**: Property units and details
- **leases**: Lease agreements and terms
- **invoices**: Billing invoices and charges
- **payments**: Payment records and transactions
- **ledger_entries**: Financial ledger tracking
- **water_readings**: Water consumption data

## 🔄 Workflows

### Water Billing Workflow
1. **Monthly Reading Entry**: Manual entry of water meter readings
2. **Automated Billing**: Cron job creates invoices for active leases
3. **Penalty Application**: Automatic penalty for overdue payments
4. **Reminder System**: Email reminders for readings and due dates

### Payment Processing Workflow
1. **Invoice Selection**: Choose invoice to pay
2. **Payment Entry**: Enter amount, method, and details
3. **Confirmation**: Review payment details
4. **Processing**: Record payment and update invoice status
5. **Ledger Update**: Create ledger entries for accounting

### Lease Management Workflow
1. **Lease Creation**: Set up new lease agreement
2. **Initial Invoices**: Generate advance, deposit, CUSA, parking invoices
3. **Monthly Billing**: Automated rent and water billing
4. **Payment Tracking**: Monitor payment status and history

## 🛡️ Security Features

- **Double-Tap Protection**: Prevents duplicate form submissions
- **Session Management**: Secure user sessions
- **Input Validation**: Server-side validation for all inputs
- **SQL Injection Protection**: Prepared statements for all queries
- **File Upload Security**: Restricted file types and sizes
- **Role-Based Access**: Different permissions for admin and tenant users

## 🎨 UI/UX Features

- **Responsive Design**: Mobile-friendly interface
- **Modern UI**: Bootstrap-based design with custom styling
- **Interactive Modals**: Confirmation dialogs for important actions
- **Real-time Updates**: Dynamic form validation and feedback
- **Invoice Badges**: Color-coded invoice type indicators
- **Pagination**: Efficient data loading for large datasets

## 🔧 API Endpoints

### Main Controllers
- `invoices.php` - Invoice management and creation
- `payments.php` - Payment recording and history
- `billing_water.php` - Water billing system
- `tenant_dashboard.php` - Tenant interface
- `transient_lease_process.php` - Transient lease management

### Helper Functions
- `getInvoiceTypeBadge()` - Generate invoice type badges
- `generateInvoiceNumber()` - Create unique invoice numbers
- `createLedgerEntry()` - Add ledger entries
- `getEffectiveWaterRate()` - Calculate water rates

## 📈 Performance Optimizations

- **Database Indexing**: Optimized queries with proper indexes
- **Pagination**: Large dataset handling
- **Caching**: Session-based caching for frequently accessed data
- **Optimized Queries**: Efficient SQL with proper joins
- **Asset Optimization**: Minified CSS and JavaScript

## 🐛 Recent Bug Fixes

### Payment System Fixes (Latest Release)
- **Partial Payment Status**: Fixed issue where partial payments were incorrectly marked as "Paid"
  - Example: $200 payment against $362.63 invoice now correctly shows "Partial" with $162.63 balance
- **Balance Calculation**: Corrected invoice balance calculation in payment modals and lists
- **Status Display**: Ensured payment status shows correctly across all views (payments list, modals, etc.)
- **Database Consistency**: Fixed existing invoice statuses that were incorrectly marked as paid
- **Query Optimization**: Updated payment queries to properly calculate balance_due field

### UI/UX Improvements
- **Filter Consolidation**: Moved "Show Voided" button from header to search and filters section
- **Status Filter**: Updated void option label for consistency
- **Modal Enhancements**: Added prominent balance display in record payment modal
- **Cleaner Interface**: Removed redundant buttons and consolidated filtering options

### Technical Details
- **Payment Status Logic**: Updated SQL queries to use `total_due - total_paid` instead of relying on potentially NULL `balance_due` field
- **Query Optimization**: Added proper LEFT JOINs to calculate actual payment totals from payments table
- **Status Calculation**: Simplified status logic to check if `balance_due <= 0` for paid status
- **Database Updates**: Created scripts to fix existing incorrect invoice statuses
- **Code Consistency**: Applied fixes across all payment controllers (payments.php, payments_optimized.php, payments_backup.php)

## 🐛 Troubleshooting

### Common Issues

1. **Database Connection Errors**
   - Check database credentials in `config/database.php`
   - Ensure MySQL service is running
   - Verify database exists and is accessible

2. **File Upload Issues**
   - Check `uploads/` directory permissions
   - Verify file size limits in PHP configuration
   - Ensure proper file type restrictions

3. **Cron Job Issues**
   - Verify cron job syntax and paths
   - Check PHP executable path
   - Ensure proper file permissions

4. **Session Issues**
   - Check PHP session configuration
   - Verify session directory permissions
   - Clear browser cookies if needed

5. **Payment Status Issues**
   - If partial payments show as "Paid", check database invoice status
   - Verify payment queries are using correct balance calculation
   - Ensure `balance_due` field is properly calculated in queries
   - Check if invoice status needs to be updated in database

## 📝 Development

### Adding New Features
1. Create controller in `app/controllers/`
2. Add helper functions in `app/helpers/`
3. Update database schema if needed
4. Add proper validation and error handling
5. Test thoroughly before deployment

### Database Migrations
- Add new migration files in `database/migrations/`
- Use descriptive filenames with timestamps
- Test migrations on development environment first

## 📄 License

This project is proprietary software. All rights reserved.

## 👥 Support

For support and questions:
- Check the troubleshooting section above
- Review the code documentation
- Contact the development team

## 🔄 Version History

### Recent Updates (Latest)
- ✅ **Payment Status Logic Fixed**: Corrected payment status calculation for partial payments
- ✅ **Invoice Balance Display**: Fixed balance calculation in payment modals and lists
- ✅ **UI Improvements**: Moved "Show Voided" button to search and filters section
- ✅ **Status Consistency**: Ensured payment status shows correctly across all views
- ✅ **Database Corrections**: Fixed existing invoice statuses in database

### Previous Updates
- ✅ Fixed double-tap issues on all confirmation modals
- ✅ Implemented comprehensive payment protection
- ✅ Added invoice type badges with unique colors
- ✅ Enhanced water billing system
- ✅ Improved ledger display and OR number tracking
- ✅ Added server-side duplicate submission protection

---

**Property Management System** - Streamlining property management with modern technology.
# 3rdAvenue
