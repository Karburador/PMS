#!/bin/bash

# PMS (Property Management System) - Ubuntu Server Deployment Script
# This script sets up the PMS system on Ubuntu server with Apache and MySQL

set -e

echo "=== PMS Ubuntu Server Deployment Setup ==="
echo "Starting deployment configuration..."

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Configuration variables
PMS_PATH="/var/www/html/PMS"
APACHE_USER="www-data"
CRON_LOG_DIR="/var/log/pms"

echo -e "${YELLOW}1. Updating system packages...${NC}"
sudo apt update && sudo apt upgrade -y

echo -e "${YELLOW}2. Installing required packages...${NC}"
sudo apt install -y apache2 mysql-server php php-mysql php-cli php-curl php-json php-mbstring php-xml php-zip php-gd unzip curl

echo -e "${YELLOW}3. Enabling Apache modules...${NC}"
sudo a2enmod rewrite
sudo a2enmod ssl
sudo systemctl restart apache2

echo -e "${YELLOW}4. Creating PMS directory structure...${NC}"
sudo mkdir -p $PMS_PATH
sudo mkdir -p $CRON_LOG_DIR
sudo mkdir -p $PMS_PATH/uploads/{receipts,payment_proofs,tenants,contracts}

echo -e "${YELLOW}5. Setting proper permissions...${NC}"
sudo chown -R $APACHE_USER:$APACHE_USER $PMS_PATH
sudo chmod -R 755 $PMS_PATH
sudo chmod -R 777 $PMS_PATH/uploads
sudo chmod -R 777 $PMS_PATH/config/uploads
sudo chown -R $APACHE_USER:$APACHE_USER $CRON_LOG_DIR
sudo chmod -R 755 $CRON_LOG_DIR

echo -e "${YELLOW}6. Creating Apache virtual host...${NC}"
sudo tee /etc/apache2/sites-available/pms.conf > /dev/null <<EOF
<VirtualHost *:80>
    ServerName your-domain.com
    ServerAlias www.your-domain.com
    DocumentRoot $PMS_PATH
    
    <Directory $PMS_PATH>
        AllowOverride All
        Require all granted
        Options -Indexes
    </Directory>
    
    # Security headers
    Header always set X-Content-Type-Options nosniff
    Header always set X-Frame-Options DENY
    Header always set X-XSS-Protection "1; mode=block"
    
    # PHP configuration
    php_admin_value upload_max_filesize 10M
    php_admin_value post_max_size 10M
    php_admin_value max_execution_time 300
    php_admin_value memory_limit 256M
    
    ErrorLog \${APACHE_LOG_DIR}/pms_error.log
    CustomLog \${APACHE_LOG_DIR}/pms_access.log combined
</VirtualHost>
EOF

echo -e "${YELLOW}7. Enabling PMS site...${NC}"
sudo a2ensite pms.conf
sudo a2dissite 000-default.conf
sudo systemctl reload apache2

echo -e "${YELLOW}8. Creating PHP configuration...${NC}"
sudo tee /etc/php/*/apache2/conf.d/99-pms.ini > /dev/null <<EOF
; PMS PHP Configuration
upload_max_filesize = 10M
post_max_size = 10M
max_execution_time = 300
memory_limit = 256M
date.timezone = Asia/Manila
log_errors = On
error_log = /var/log/apache2/php_errors.log
EOF

echo -e "${YELLOW}9. Restarting Apache...${NC}"
sudo systemctl restart apache2

echo -e "${GREEN}✓ Basic server setup completed!${NC}"
echo ""
echo -e "${YELLOW}Next steps:${NC}"
echo "1. Upload your PMS files to $PMS_PATH"
echo "2. Configure database connection in config/config.php"
echo "3. Run the cron job setup script: ./setup-cron-jobs.sh"
echo "4. Configure SSL certificate (recommended)"
echo ""
echo -e "${YELLOW}Important files to configure:${NC}"
echo "- $PMS_PATH/config/config.php (database settings)"
echo "- $PMS_PATH/config/database.php (database connection)"
echo ""
echo -e "${GREEN}Setup completed successfully!${NC}"
