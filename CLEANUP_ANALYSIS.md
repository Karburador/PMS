# PMS System Cleanup Analysis

## 🗑️ **Files That Can Be Safely Deleted**

### **1. Duplicate Files (Already Copied to Organized Folders)**
Since we've organized files into admin/, tenant/, cron/, api/ folders, the original files in app/controllers/ are now duplicates:

**Admin Duplicates (21 files):**
- admin_dashboard.php
- announcements.php  
- contractors.php
- dashboard_analytics.php
- expense_management.php
- invoices.php
- invoices_optimized.php
- leases.php
- maintenance.php
- payments.php
- payments_backup.php
- payments_optimized.php
- properties.php
- reports.php
- settings.php
- staffs.php
- staff_daily_checklist.php
- staff_daily_checklist_guide.php
- staff_dashboard.php
- staff_logout.php
- units.php

**Tenant Duplicates (16 files):**
- tenant_add.php
- tenant_credentials_fix.php
- tenant_dashboard.php
- tenant_faq_new.php
- tenant_faq.php
- tenant_invoice_view.php
- tenant_invoices.php
- tenant_ledger_admin.php
- tenant_ledger.php
- tenant_maintenance.php
- tenant_parking_cancel.php
- tenant_payment_view.php
- tenant_payments.php
- tenant_profile.php
- tenant_termination_request.php
- tenant_view.php

**Cron Duplicates (18 files):**
- auto_apply_water_penalties.php
- billing_dashboard.php
- billing_water.php
- cron_invoice_archive.php
- cron_lease_expiration.php
- cron_parking_condo_invoices.php
- cron_payment_archive.php
- cron_rent_invoices.php
- cron_transient_hourly_billing.php
- cron_water_billing.php
- cron_water_penalty.php
- cron_water_reminder.php
- run_all_cron_jobs.php
- run_billing_automation.php
- run_cron_manually.php
- water_billing_simple.php
- water_billing_statement.php
- water_billing_workflow.php
- water_statement_interface.php

**API Duplicates (13 files):**
- add_companion.php
- add_parking_spaces.php
- add_parking.php
- delete_companion.php
- delete_parking_space.php
- export_invoices.php
- get_available_parking_slots.php
- get_previous_water_reading.php
- get_receipt_info.php
- mark_all_notifications_read.php
- mark_notification_read.php
- mark_notification_status.php
- view_file.php
- view_receipt.php

### **2. Potentially Unused Files**

**Development/Debug Files:**
- clear_all_data.php (DANGEROUS - clears all data)
- install.php (likely not needed in production)
- logs.php (might be useful for debugging)

**Backup Files:**
- payments_backup.php (backup version)
- invoices_optimized.php (optimized version - check if original is still used)

**Utility Files:**
- fix_water_penalties.php (one-time fix script)
- quick_penalty_check.php (utility script)
- tenant_credentials_fix.php (one-time fix script)

### **3. Empty Directories**
- classes/ (empty)
- includes/ (empty)

## 🚨 **Files to KEEP (Important)**

**Core System Files:**
- login.php, logout.php (authentication)
- profile.php (user profiles)
- forgot_password.php, reset_password.php (password recovery)
- landing.php (homepage)
- notifications.php (notification system)
- parking.php (parking management)
- payment_submissions.php (payment processing)
- payment_print.php, payment_view.php (payment display)
- invoice_create.php, invoice_print.php, invoice_view.php (invoice management)
- lease_create.php, lease_history.php, lease_view.php (lease management)
- tenants.php (tenant listing)
- transient_cancellation.php, transient_lease_process.php, transient_management.php (transient leases)
- unit_view.php (unit details)
- cash_flow_analysis.php, profit_loss_statement.php (financial reports)
- report_*.php files (all reporting functions)

## 📊 **Cleanup Summary**

**Total Files to Delete: 68+ files**
- 68 duplicate files from app/controllers/
- 3-5 utility/fix files
- 2 empty directories

**Space Saved: ~2-3 MB**
**Files Reduced: From 116 to ~48 files**

## ⚠️ **Safety Recommendations**

1. **Backup First**: Create a backup before deleting
2. **Test After**: Ensure system still works after cleanup
3. **Keep Originals**: Keep app/controllers/ as backup initially
4. **Gradual Cleanup**: Delete in batches to test

## 🎯 **Next Steps**

1. Delete duplicate files from app/controllers/
2. Remove empty directories
3. Clean up utility files
4. Update any remaining include paths
5. Test system functionality

