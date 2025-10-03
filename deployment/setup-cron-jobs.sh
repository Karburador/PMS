#!/bin/bash

# PMS Cron Jobs Setup Script for Ubuntu Server
# This script configures all automated billing and reminder cron jobs

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Configuration
PMS_PATH="/var/www/html/PMS"
CRON_LOG_DIR="/var/log/pms"
PHP_PATH="/usr/bin/php"

echo -e "${BLUE}=== PMS Cron Jobs Setup ===${NC}"
echo "Configuring automated billing and reminder jobs..."

# Check if PMS directory exists
if [ ! -d "$PMS_PATH" ]; then
    echo -e "${RED}Error: PMS directory not found at $PMS_PATH${NC}"
    echo "Please run the ubuntu-setup.sh script first or adjust the PMS_PATH variable."
    exit 1
fi

# Check if PHP is installed
if [ ! -f "$PHP_PATH" ]; then
    echo -e "${RED}Error: PHP not found at $PHP_PATH${NC}"
    echo "Please install PHP first: sudo apt install php php-cli"
    exit 1
fi

echo -e "${YELLOW}1. Creating cron job log directory...${NC}"
sudo mkdir -p $CRON_LOG_DIR
sudo chown www-data:www-data $CRON_LOG_DIR
sudo chmod 755 $CRON_LOG_DIR

echo -e "${YELLOW}2. Creating cron job wrapper scripts...${NC}"

# Create wrapper script for rent invoices (daily at midnight)
sudo tee $PMS_PATH/cron-wrapper-rent.sh > /dev/null <<EOF
#!/bin/bash
# PMS Rent Invoice Cron Wrapper
cd $PMS_PATH
$PHP_PATH app/controllers/cron_rent_invoices.php >> $CRON_LOG_DIR/rent-invoices.log 2>&1
EOF

# Create wrapper script for water billing (daily at 1 AM, runs only on 6th)
sudo tee $PMS_PATH/cron-wrapper-water.sh > /dev/null <<EOF
#!/bin/bash
# PMS Water Billing Cron Wrapper
cd $PMS_PATH
$PHP_PATH app/controllers/cron_water_billing.php >> $CRON_LOG_DIR/water-billing.log 2>&1
EOF

# Create wrapper script for water reminders (daily at 8 AM, runs only on 6th)
sudo tee $PMS_PATH/cron-wrapper-water-reminder.sh > /dev/null <<EOF
#!/bin/bash
# PMS Water Reminder Cron Wrapper
cd $PMS_PATH
$PHP_PATH app/controllers/cron_water_reminder.php >> $CRON_LOG_DIR/water-reminders.log 2>&1
EOF

# Create wrapper script for transient hourly billing (every hour)
sudo tee $PMS_PATH/cron-wrapper-transient.sh > /dev/null <<EOF
#!/bin/bash
# PMS Transient Hourly Billing Cron Wrapper
cd $PMS_PATH
$PHP_PATH app/controllers/cron_transient_hourly_billing.php >> $CRON_LOG_DIR/transient-billing.log 2>&1
EOF

# Create wrapper script for lease expiration (daily at 6 AM)
sudo tee $PMS_PATH/cron-wrapper-lease-expiration.sh > /dev/null <<EOF
#!/bin/bash
# PMS Lease Expiration Cron Wrapper
cd $PMS_PATH
$PHP_PATH app/controllers/cron_lease_expiration.php >> $CRON_LOG_DIR/lease-expiration.log 2>&1
EOF

# Create wrapper script for parking/condo invoices (daily at 2 AM)
sudo tee $PMS_PATH/cron-wrapper-parking.sh > /dev/null <<EOF
#!/bin/bash
# PMS Parking/Condo Invoice Cron Wrapper
cd $PMS_PATH
$PHP_PATH app/controllers/cron_parking_condo_invoices.php >> $CRON_LOG_DIR/parking-invoices.log 2>&1
EOF

echo -e "${YELLOW}3. Making wrapper scripts executable...${NC}"
sudo chmod +x $PMS_PATH/cron-wrapper-*.sh
sudo chown www-data:www-data $PMS_PATH/cron-wrapper-*.sh

echo -e "${YELLOW}4. Creating cron jobs for www-data user...${NC}"

# Create crontab content
CRON_CONTENT="# PMS (Property Management System) Automated Jobs
# Generated on $(date)

# Rent Invoice Generation - Daily at midnight
0 0 * * * $PMS_PATH/cron-wrapper-rent.sh

# Water Billing Generation - Daily at 1 AM (only runs on 6th of month)
0 1 * * * $PMS_PATH/cron-wrapper-water.sh

# Parking/Condo Invoice Generation - Daily at 2 AM
0 2 * * * $PMS_PATH/cron-wrapper-parking.sh

# Lease Expiration Check - Daily at 6 AM
0 6 * * * $PMS_PATH/cron-wrapper-lease-expiration.sh

# Water Reading Reminders - Daily at 8 AM (only runs on 6th of month)
0 8 * * * $PMS_PATH/cron-wrapper-water-reminder.sh

# Transient Hourly Billing - Every hour
0 * * * * $PMS_PATH/cron-wrapper-transient.sh

# Log rotation - Weekly cleanup of old logs (keep last 30 days)
0 3 * * 0 find $CRON_LOG_DIR -name '*.log' -mtime +30 -delete
"

# Install cron jobs for www-data user
echo "$CRON_CONTENT" | sudo crontab -u www-data -

echo -e "${YELLOW}5. Creating log rotation configuration...${NC}"
sudo tee /etc/logrotate.d/pms > /dev/null <<EOF
$CRON_LOG_DIR/*.log {
    daily
    rotate 30
    compress
    delaycompress
    missingok
    notifempty
    create 644 www-data www-data
}
EOF

echo -e "${YELLOW}6. Creating monitoring script...${NC}"
sudo tee $PMS_PATH/check-cron-status.sh > /dev/null <<EOF
#!/bin/bash
# PMS Cron Job Status Checker

echo "=== PMS Cron Job Status ==="
echo "Current time: \$(date)"
echo ""

echo "=== Cron Jobs for www-data user ==="
sudo crontab -u www-data -l
echo ""

echo "=== Recent Log Activity ==="
for log in rent-invoices water-billing water-reminders transient-billing lease-expiration parking-invoices; do
    if [ -f "$CRON_LOG_DIR/\$log.log" ]; then
        echo "--- \$log.log (last 5 lines) ---"
        tail -5 "$CRON_LOG_DIR/\$log.log"
        echo ""
    fi
done

echo "=== Log File Sizes ==="
ls -lh $CRON_LOG_DIR/*.log 2>/dev/null || echo "No log files found yet"
EOF

sudo chmod +x $PMS_PATH/check-cron-status.sh

echo -e "${YELLOW}7. Testing cron job setup...${NC}"
echo "Testing if cron service is running..."
if systemctl is-active --quiet cron; then
    echo -e "${GREEN}✓ Cron service is running${NC}"
else
    echo -e "${RED}✗ Cron service is not running${NC}"
    echo "Starting cron service..."
    sudo systemctl start cron
    sudo systemctl enable cron
fi

echo ""
echo -e "${GREEN}✓ Cron jobs setup completed successfully!${NC}"
echo ""
echo -e "${BLUE}=== Cron Job Schedule Summary ===${NC}"
echo "• Rent Invoices:        Daily at 12:00 AM (midnight)"
echo "• Water Billing:        Daily at 1:00 AM (only runs on 6th of month)"
echo "• Parking Invoices:     Daily at 2:00 AM"
echo "• Lease Expiration:     Daily at 6:00 AM"
echo "• Water Reminders:      Daily at 8:00 AM (only runs on 6th of month)"
echo "• Transient Billing:    Every hour"
echo "• Log Cleanup:          Weekly on Sunday at 3:00 AM"
echo ""
echo -e "${YELLOW}Important Notes:${NC}"
echo "• All cron jobs run as 'www-data' user for proper permissions"
echo "• Logs are stored in: $CRON_LOG_DIR"
echo "• Water billing only runs on the 6th of each month"
echo "• Transient billing runs every hour to check for overdue stays"
echo ""
echo -e "${YELLOW}Useful Commands:${NC}"
echo "• Check cron status:    $PMS_PATH/check-cron-status.sh"
echo "• View cron jobs:       sudo crontab -u www-data -l"
echo "• View logs:            tail -f $CRON_LOG_DIR/[logname].log"
echo "• Test single job:      sudo -u www-data $PMS_PATH/cron-wrapper-[name].sh"
echo ""
echo -e "${GREEN}Setup completed! Cron jobs are now active.${NC}"
