#!/bin/bash
# Payment Archive Cron Job Setup Script
# This script sets up the automatic payment archiving system

echo "Setting up Payment Archive System..."

# Get the current directory (should be PMS root)
PMS_ROOT=$(pwd)
CRON_SCRIPT="$PMS_ROOT/app/controllers/cron_payment_archive.php"

echo "PMS Root Directory: $PMS_ROOT"
echo "Cron Script Path: $CRON_SCRIPT"

# Check if PHP is available
if ! command -v php &> /dev/null; then
    echo "Error: PHP is not installed or not in PATH"
    exit 1
fi

# Test the cron script
echo "Testing cron script..."
php "$CRON_SCRIPT"
if [ $? -eq 0 ]; then
    echo "✓ Cron script test successful"
else
    echo "✗ Cron script test failed"
    exit 1
fi

# Create cron job entry
CRON_ENTRY="0 3 * * * php $CRON_SCRIPT >> $PMS_ROOT/logs/payment_archive.log 2>&1"

echo ""
echo "Cron job entry to add:"
echo "$CRON_ENTRY"
echo ""

# Ask user if they want to add the cron job automatically
read -p "Do you want to add this cron job automatically? (y/n): " -n 1 -r
echo
if [[ $REPLY =~ ^[Yy]$ ]]; then
    # Add to crontab
    (crontab -l 2>/dev/null; echo "$CRON_ENTRY") | crontab -
    echo "✓ Cron job added successfully"
    echo "The payment archive will run daily at 3:00 AM"
else
    echo "Please add the cron job manually:"
    echo "Run: crontab -e"
    echo "Add this line: $CRON_ENTRY"
fi

# Create logs directory if it doesn't exist
mkdir -p "$PMS_ROOT/logs"
echo "✓ Logs directory created: $PMS_ROOT/logs"

# Set permissions
chmod +x "$CRON_SCRIPT"
echo "✓ Cron script permissions set"

echo ""
echo "Payment Archive System Setup Complete!"
echo ""
echo "Manual Archive Commands:"
echo "  Recent Archive (6 months): php $CRON_SCRIPT"
echo "  Long-term Archive (2+ years): php $CRON_SCRIPT"
echo ""
echo "Archive Management:"
echo "  - Access via payments.php → Archive Management"
echo "  - View archived payments: payments.php?show_archived=1"
echo "  - Restore payments from archive"
echo ""
echo "Performance Benefits:"
echo "  - Active table contains only recent payments (last 6 months)"
echo "  - Old payments automatically archived after 6 months"
echo "  - Long-term archive for payments older than 2 years"
echo "  - Optimized queries with proper indexing"
echo "  - Payment analytics dashboard"
echo ""
echo "Monitoring:"
echo "  - Check logs: tail -f $PMS_ROOT/logs/payment_archive.log"
echo "  - Archive statistics available in payments.php"
echo "  - Payment analytics dashboard"
echo ""
