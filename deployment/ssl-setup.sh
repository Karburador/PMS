#!/bin/bash

# SSL Certificate Setup for PMS using Let's Encrypt (Certbot)
# This script configures HTTPS for your PMS installation

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}=== PMS SSL Certificate Setup ===${NC}"

# Check if domain is provided
if [ -z "$1" ]; then
    echo -e "${RED}Error: Domain name required${NC}"
    echo "Usage: $0 your-domain.com"
    echo "Example: $0 pms.yourcompany.com"
    exit 1
fi

DOMAIN=$1
EMAIL="admin@$DOMAIN"

echo -e "${YELLOW}Setting up SSL certificate for domain: $DOMAIN${NC}"

# Check if running as root
if [ "$EUID" -ne 0 ]; then
    echo -e "${RED}Please run this script as root or with sudo${NC}"
    exit 1
fi

echo -e "${YELLOW}1. Installing Certbot...${NC}"
apt update
apt install -y certbot python3-certbot-apache

echo -e "${YELLOW}2. Updating Apache configuration for SSL...${NC}"

# Update the Apache virtual host configuration
tee /etc/apache2/sites-available/pms.conf > /dev/null <<EOF
<VirtualHost *:80>
    ServerName $DOMAIN
    ServerAlias www.$DOMAIN
    DocumentRoot /var/www/html/PMS
    
    # Redirect all HTTP to HTTPS
    RewriteEngine On
    RewriteCond %{HTTPS} off
    RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]
</VirtualHost>

<VirtualHost *:443>
    ServerName $DOMAIN
    ServerAlias www.$DOMAIN
    DocumentRoot /var/www/html/PMS
    
    <Directory /var/www/html/PMS>
        AllowOverride All
        Require all granted
        Options -Indexes
    </Directory>
    
    # Security headers
    Header always set X-Content-Type-Options nosniff
    Header always set X-Frame-Options DENY
    Header always set X-XSS-Protection "1; mode=block"
    Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' cdn.jsdelivr.net fonts.googleapis.com; font-src 'self' fonts.gstatic.com; img-src 'self' data:; connect-src 'self'"
    
    # PHP configuration
    php_admin_value upload_max_filesize 10M
    php_admin_value post_max_size 10M
    php_admin_value max_execution_time 300
    php_admin_value memory_limit 256M
    
    # SSL Configuration (will be added by Certbot)
    SSLEngine on
    
    ErrorLog \${APACHE_LOG_DIR}/pms_ssl_error.log
    CustomLog \${APACHE_LOG_DIR}/pms_ssl_access.log combined
</VirtualHost>
EOF

echo -e "${YELLOW}3. Enabling required Apache modules...${NC}"
a2enmod ssl
a2enmod headers
a2enmod rewrite
systemctl reload apache2

echo -e "${YELLOW}4. Obtaining SSL certificate from Let's Encrypt...${NC}"
echo "This will obtain a free SSL certificate for $DOMAIN"
echo "Make sure your domain is pointing to this server's IP address!"
echo ""

# Get SSL certificate
certbot --apache -d $DOMAIN -d www.$DOMAIN --email $EMAIL --agree-tos --no-eff-email --redirect

echo -e "${YELLOW}5. Setting up automatic certificate renewal...${NC}"

# Create renewal cron job
crontab -l 2>/dev/null | grep -v certbot || true > /tmp/crontab_backup
echo "0 12 * * * /usr/bin/certbot renew --quiet" >> /tmp/crontab_backup
crontab /tmp/crontab_backup
rm /tmp/crontab_backup

echo -e "${YELLOW}6. Testing SSL configuration...${NC}"
systemctl reload apache2

# Test SSL
echo "Testing SSL certificate..."
if command -v curl &> /dev/null; then
    if curl -s -I https://$DOMAIN | grep -q "200 OK"; then
        echo -e "${GREEN}✓ SSL certificate is working correctly${NC}"
    else
        echo -e "${YELLOW}⚠ SSL test inconclusive - please test manually${NC}"
    fi
else
    echo -e "${YELLOW}⚠ curl not available for testing - please test manually${NC}"
fi

echo ""
echo -e "${GREEN}✓ SSL setup completed successfully!${NC}"
echo ""
echo -e "${BLUE}=== SSL Configuration Summary ===${NC}"
echo "• Domain: $DOMAIN"
echo "• Certificate: Let's Encrypt (free)"
echo "• Auto-renewal: Enabled (daily check at 12:00 PM)"
echo "• HTTP to HTTPS: Automatic redirect enabled"
echo "• Security headers: Enabled"
echo ""
echo -e "${YELLOW}Important Notes:${NC}"
echo "• Certificate is valid for 90 days and will auto-renew"
echo "• Update your PMS config.php SITE_URL to use https://"
echo "• Test your site: https://$DOMAIN"
echo ""
echo -e "${YELLOW}Manual renewal test:${NC}"
echo "sudo certbot renew --dry-run"
echo ""
echo -e "${GREEN}Your PMS system is now secured with SSL!${NC}"
