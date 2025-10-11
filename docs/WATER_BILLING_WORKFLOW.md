# Water Billing and Penalty Workflow Documentation

## Overview
This document outlines the complete water billing workflow and penalty system for the Property Management System (PMS). The system follows a specific schedule for water readings, due dates, and penalty application.

## Core Schedule
- **6th of Month**: Water reading day (cron job generates placeholder invoices)
- **13th of Month**: Last day before penalty (due date)
- **14th of Month**: Penalty application day (5% penalty applied to overdue bills)

## Workflow Components

### 1. Water Reading Entry (`app/controllers/billing_water.php`)

#### Single Reading Entry
- **Function**: `record_single_reading()`
- **Process**:
  1. Validates water reading data
  2. Calculates consumption: `current_reading - previous_reading`
  3. Uses `getEffectiveWaterRate()` for consistent rate calculation
  4. Calculates water charge: `consumption * rate`
  5. **No penalty applied** during manual entry (penalty applied by cron on 14th)
  6. Updates existing placeholder invoice or creates new one
  7. Recalculates invoice totals

#### Bulk Reading Entry
- **Function**: Bulk processing for multiple units
- **Process**: Same as single reading but processes multiple units in batch

### 2. Cron Job System

#### Water Billing Generation (`app/controllers/cron_water_billing.php`)
- **Schedule**: Runs on 6th of each month
- **Process**:
  1. Creates placeholder invoices with `total_due = 0`
  2. Sets due date to 13th of current month
  3. Creates invoice items for water consumption (pending actual reading)
  4. Generates invoice numbers using `generateInvoiceNumber('water')`

#### Water Penalty Application (`app/controllers/cron_water_penalty.php`)
- **Schedule**: Runs on 14th of each month
- **Process**:
  1. Finds all unpaid water invoices with due date < current date
  2. Calculates 5% penalty on water charge amount
  3. Adds penalty item to invoice_items table
  4. Updates invoice totals to include penalty
  5. Updates ledger entries

#### Water Reminder System (`app/controllers/cron_water_reminder.php`)
- **Schedule**: Runs on 6th and 13th of each month
- **Process**: Sends email reminders for water readings and due dates

### 3. Invoice Display and Penalty Logic

#### Automatic Penalty Application
The following files automatically apply penalties when viewing invoices (only on/after 14th):
- `app/controllers/tenant_invoice_view.php`
- `app/controllers/invoice_view.php`
- `app/controllers/tenant_invoices.php`
- `app/controllers/invoices.php`

**Penalty Logic**:
```php
if ($today >= $dueDate->modify('+1 day')) {
    // Apply penalty only on 14th or later
    applyWaterBillPenalty($invoiceId);
}
```

### 4. Water Statement Generation (`app/controllers/water_billing_statement.php`)

#### Statement Display Logic
- **Original Water Charge**: Shows base water consumption charge (without penalty)
- **Penalty**: Shows separately if applied
- **Total Amount Due**: Original charge + penalty
- **Payment Information**: Uses correct total including penalty

#### Calculation Method
```php
// Get penalty from database
$penalty = getPenaltyFromInvoiceItems($invoiceId);

// Calculate original water charge
$originalWaterCharge = $invoice['total_due'] - $penalty;

// Display correctly
Water Consumption Charge: $originalWaterCharge
Late Payment Penalty: $penalty
TOTAL AMOUNT DUE: $originalWaterCharge + $penalty
```

## Key Functions

### Helper Functions (`app/helpers/functions.php`)

#### `getEffectiveWaterRate()`
- Retrieves current water rate from system settings
- Ensures consistency across all water billing calculations

#### `calculateWaterConsumption($currentReading, $previousReading)`
- Calculates water consumption and cost
- Uses `getEffectiveWaterRate()` for rate
- Returns: consumption, rate, cost (no penalty)

#### `calculateWaterBillWithPenalty($currentReading, $previousReading, $dueDate)`
- Calculates water bill with optional penalty
- Only applies penalty if overdue
- Used by cron jobs and penalty application

### Billing Functions (`app/helpers/billing_functions.php`)

#### `applyWaterBillPenalty($invoiceId)`
- Applies 5% penalty to water invoice
- Adds penalty item to invoice_items
- Updates invoice totals
- Prevents duplicate penalties

## Database Schema

### Key Tables
- **invoices**: Stores invoice data with `total_due` and `balance_due`
- **invoice_items**: Stores individual charges (water, penalty, etc.)
- **water_readings**: Stores meter readings and consumption data
- **ledger_entries**: Financial transaction log

### Invoice Item Types
- **'water'**: Water consumption charge
- **'penalty'**: Late payment penalty (5%)

## Business Rules

### Water Billing Rules
1. **Reading Day**: 6th of each month
2. **Due Date**: 13th of each month
3. **Penalty Day**: 14th of each month
4. **Penalty Rate**: 5% of water charge amount
5. **Rate Source**: Always use `getEffectiveWaterRate()` from settings

### Penalty Application Rules
1. **No penalty on 13th**: Even if viewing invoice on due date
2. **Penalty on 14th+**: Applied automatically when viewing overdue invoices
3. **No duplicate penalties**: System checks for existing penalty items
4. **Consistent totals**: All displays show same total amount

### Invoice Update Rules
1. **Placeholder invoices**: Created on 6th with `total_due = 0`
2. **Manual readings**: Update existing placeholders, don't create duplicates
3. **Total recalculation**: Always recalculate from invoice_items when updating
4. **Penalty inclusion**: Penalties added as separate invoice items

## Error Prevention

### Data Consistency
- Always use `getEffectiveWaterRate()` for rate calculations
- Recalculate totals from invoice_items when updating
- Check for existing penalties before applying new ones
- Update both `total_due` and `balance_due` when modifying invoices

### Display Consistency
- Water statements show original charge + separate penalty
- All invoice views use same penalty application logic
- Payment information reflects correct total including penalties

## Testing Scenarios

### Normal Flow
1. **6th**: Cron creates placeholder water invoices
2. **6th-13th**: Manual water readings update invoices (no penalty)
3. **13th**: Viewing invoice shows no penalty
4. **14th+**: Viewing invoice shows penalty applied

### Edge Cases
1. **Late readings**: Readings entered after 13th should not apply penalty immediately
2. **Multiple readings**: Same month readings should update existing invoice
3. **Penalty duplicates**: System prevents multiple penalty applications
4. **Display consistency**: All views show same totals

## Maintenance

### Regular Tasks
- Monitor cron job execution logs
- Verify penalty application on 14th
- Check invoice total consistency
- Review water rate settings

### Troubleshooting
- Check `invoice_items` table for penalty entries
- Verify `total_due` matches sum of invoice items
- Confirm penalty logic uses correct date comparison
- Validate water rate consistency across functions

---

**Last Updated**: December 2024
**Version**: 1.0
**Status**: Production Ready

