# PMS Ubuntu Server Deployment Guide

This guide will help you deploy the Property Management System (PMS) on an Ubuntu server with Apache, MySQL, and automated cron jobs.

## 📋 Prerequisites

- Ubuntu Server 20.04 LTS or newer
- Root or sudo access
- Domain name pointing to your server (for SSL)
- At least 2GB RAM and 20GB disk space

## 🚀 Quick Deployment

### Step 1: Initial Server Setup

```bash
# 1. Upload deployment files to your server
scp -r deployment/ user@your-server:/tmp/

# 2. Connect to your server
ssh user@your-server

# 3. Run the main setup script
cd /tmp/deployment
chmod +x ubuntu-setup.sh
sudo ./ubuntu-setup.sh
```

### Step 2: Upload PMS Files

```bash
# Upload your PMS files to the server
scp -r PMS/ user@your-server:/var/www/html/

# Or use git if your code is in a repository
cd /var/www/html
sudo git clone https://github.com/yourusername/PMS.git
sudo chown -R www-data:www-data PMS/
```

### Step 3: Database Setup

```bash
# 1. Secure MySQL installation
sudo mysql_secure_installation

# 2. Create database and user
sudo mysql < /tmp/deployment/database-setup.sql

# 3. Import your database schema
sudo mysql pms_elease < /path/to/your/database-dump.sql
```

### Step 4: Configure PMS

```bash
# 1. Copy configuration template
sudo cp /tmp/deployment/config-template.php /var/www/html/PMS/config/config.php

# 2. Edit configuration with your settings
sudo nano /var/www/html/PMS/config/config.php

# Update these important settings:
# - DB_PASS: Your secure database password
# - SITE_URL: Your domain (https://your-domain.com/)
# - SMTP settings for email notifications
```

### Step 5: Setup Cron Jobs

```bash
# Run the cron job setup script
cd /tmp/deployment
chmod +x setup-cron-jobs.sh
sudo ./setup-cron-jobs.sh
```

### Step 6: SSL Certificate (Recommended)

```bash
# Setup SSL with Let's Encrypt
chmod +x ssl-setup.sh
sudo ./ssl-setup.sh your-domain.com
```

## 🔧 Cron Jobs Configuration

The system includes the following automated jobs:

| Job | Schedule | Purpose |
|-----|----------|---------|
| **Rent Invoices** | Daily at 12:00 AM | Generate monthly rent invoices based on payment anniversary dates |
| **Water Billing** | Daily at 1:00 AM | Generate water bills on the 6th of each month |
| **Parking Invoices** | Daily at 2:00 AM | Generate parking and condo association invoices |
| **Lease Expiration** | Daily at 6:00 AM | Check for expiring leases and send notifications |
| **Water Reminders** | Daily at 8:00 AM | Send water reading reminders on billing day |
| **Transient Billing** | Every hour | Check for overdue transient stays and apply hourly charges |
| **Log Cleanup** | Weekly (Sunday 3:00 AM) | Clean up old log files (keep 30 days) |

### Cron Job Features

- **Smart Scheduling**: Water billing only runs on the configured day (default: 6th of month)
- **Error Handling**: Each job has proper error handling and logging
- **Idempotent**: Safe to run multiple times (won't create duplicates)
- **Logging**: All activities logged to `/var/log/pms/`
- **User Permissions**: Runs as `www-data` user for proper file access

## 📊 Monitoring and Maintenance

### Check Cron Job Status

```bash
# View all cron jobs
sudo crontab -u www-data -l

# Check cron job status and recent logs
sudo /var/www/html/PMS/check-cron-status.sh

# View specific log files
tail -f /var/log/pms/rent-invoices.log
tail -f /var/log/pms/water-billing.log
tail -f /var/log/pms/transient-billing.log
```

### Manual Testing

```bash
# Test individual cron jobs manually
sudo -u www-data /var/www/html/PMS/cron-wrapper-rent.sh
sudo -u www-data /var/www/html/PMS/cron-wrapper-water.sh
sudo -u www-data /var/www/html/PMS/cron-wrapper-transient.sh
```

### Log Locations

- **Cron Logs**: `/var/log/pms/`
- **Apache Logs**: `/var/log/apache2/`
- **PHP Errors**: `/var/log/apache2/php_errors.log`
- **Application Logs**: `/var/log/pms/application.log`

## 🔒 Security Configuration

### File Permissions

```bash
# Set proper permissions
sudo chown -R www-data:www-data /var/www/html/PMS/
sudo chmod -R 755 /var/www/html/PMS/
sudo chmod -R 777 /var/www/html/PMS/uploads/
sudo chmod 600 /var/www/html/PMS/config/config.php
```

### Firewall Setup

```bash
# Enable UFW firewall
sudo ufw enable

# Allow necessary ports
sudo ufw allow 22    # SSH
sudo ufw allow 80    # HTTP
sudo ufw allow 443   # HTTPS

# Check status
sudo ufw status
```

### Database Security

```bash
# Secure MySQL installation
sudo mysql_secure_installation

# Create backup user (optional)
sudo mysql -e "CREATE USER 'backup'@'localhost' IDENTIFIED BY 'backup_password';"
sudo mysql -e "GRANT SELECT, LOCK TABLES ON pms_elease.* TO 'backup'@'localhost';"
```

## 📁 Directory Structure

```
/var/www/html/PMS/
├── app/
│   ├── controllers/
│   │   ├── cron_*.php          # Cron job scripts
│   │   └── ...
│   ├── helpers/
│   └── views/
├── config/
│   ├── config.php              # Main configuration
│   └── database.php
├── uploads/                    # File uploads (777 permissions)
├── cron-wrapper-*.sh          # Cron job wrappers
└── check-cron-status.sh       # Monitoring script
```

## 🔄 Backup Strategy

### Database Backup

```bash
# Create daily database backup
sudo crontab -e

# Add this line for daily backup at 3:30 AM
30 3 * * * mysqldump -u backup -pbackup_password pms_elease > /var/backups/pms_$(date +\%Y\%m\%d).sql
```

### File Backup

```bash
# Backup uploads and configuration
sudo tar -czf /var/backups/pms-files-$(date +%Y%m%d).tar.gz /var/www/html/PMS/uploads/ /var/www/html/PMS/config/
```

## 🚨 Troubleshooting

### Common Issues

1. **Cron jobs not running**
   ```bash
   # Check if cron service is running
   sudo systemctl status cron
   
   # Check cron logs
   sudo tail -f /var/log/syslog | grep CRON
   ```

2. **Permission errors**
   ```bash
   # Fix file permissions
   sudo chown -R www-data:www-data /var/www/html/PMS/
   sudo chmod -R 755 /var/www/html/PMS/
   ```

3. **Database connection issues**
   ```bash
   # Test database connection
   mysql -u pms_user -p pms_elease
   
   # Check MySQL status
   sudo systemctl status mysql
   ```

4. **PHP errors**
   ```bash
   # Check PHP error log
   sudo tail -f /var/log/apache2/php_errors.log
   
   # Check Apache error log
   sudo tail -f /var/log/apache2/error.log
   ```

### Performance Optimization

```bash
# Optimize MySQL
sudo mysql_secure_installation

# Enable Apache modules for performance
sudo a2enmod deflate
sudo a2enmod expires
sudo a2enmod headers
sudo systemctl restart apache2

# Monitor system resources
htop
df -h
free -h
```

## 📞 Support

For deployment issues:

1. Check the logs in `/var/log/pms/`
2. Verify file permissions and ownership
3. Test database connectivity
4. Check Apache and PHP configuration
5. Monitor system resources

## 🔄 Updates

To update the PMS system:

```bash
# 1. Backup current installation
sudo tar -czf /var/backups/pms-backup-$(date +%Y%m%d).tar.gz /var/www/html/PMS/

# 2. Upload new files (preserve config and uploads)
# 3. Run any database migrations
# 4. Clear any caches
# 5. Test functionality
```

---

**Note**: Always test the deployment on a staging server before deploying to production. Keep regular backups of both database and files.
