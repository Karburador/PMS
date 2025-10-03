<?php
/**
 * eLease - Create Lease
 * Admin page for creating new lease agreements
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/billing_functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Create Lease';
$tenantId = intval($_GET['tenant_id'] ?? 0);
$editLeaseId = intval($_GET['edit'] ?? 0);
$isEditMode = $editLeaseId > 0;

// Handle edit mode
if ($isEditMode) {
    $pageTitle = 'Edit Lease';
}

try {
    $db = Database::getInstance();
    
    // Get tenant details
    if ($isEditMode) {
        // In edit mode, get tenant from the lease
        $stmt = $db->prepare("
            SELECT t.*, u.name, u.email, u.phone, l.*
            FROM leases l
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users u ON t.user_id = u.id
            WHERE l.id = ?
        ");
        $stmt->execute([$editLeaseId]);
        $leaseData = $stmt->fetch();
        
        if (!$leaseData) {
            setFlashMessage('error', 'Lease not found.');
            header('Location: leases.php');
            exit;
        }
        
        $tenant = $leaseData;
        $tenantId = $leaseData['tenant_id'];
    } else {
        // In create mode, get tenant by ID
        if (!$tenantId) {
            setFlashMessage('error', 'Invalid tenant ID.');
            header('Location: tenants.php');
            exit;
        }
        
        $stmt = $db->prepare("
            SELECT t.*, u.name, u.email, u.phone
            FROM tenants t
            JOIN users u ON t.user_id = u.id
            WHERE t.id = ?
        ");
        $stmt->execute([$tenantId]);
        $tenant = $stmt->fetch();
        
        if (!$tenant) {
            setFlashMessage('error', 'Tenant not found.');
            header('Location: tenants.php');
            exit;
        }
    }
    
    // Get available units (and current unit if editing)
    if ($isEditMode) {
        $stmt = $db->prepare("
            SELECT id, unit_code, monthly_rent, status
            FROM units
            WHERE status = 'available' OR id = ?
            ORDER BY unit_code
        ");
        $stmt->execute([$leaseData['unit_id']]);
    } else {
        $stmt = $db->prepare("
            SELECT id, unit_code, monthly_rent, status
            FROM units
            WHERE status = 'available'
            ORDER BY unit_code
        ");
        $stmt->execute();
    }
    $availableUnits = $stmt->fetchAll();
    
    // Determine initial lease duration selection and end date visibility for Tailwind UI
    $selectedDuration = '1year';
    $showEndDateField = false;
    $prefillEndDate = '';
    if ($isEditMode) {
        $prefillEndDate = $leaseData['end_date'] ?? '';
        if (!empty($leaseData['start_date']) && !empty($leaseData['end_date'])) {
            try {
                $sd = new DateTime($leaseData['start_date']);
                $ed = new DateTime($leaseData['end_date']);
                $diff = $sd->diff($ed);
                $months = ($diff->y * 12) + $diff->m;
                if ($months === 6) {
                    $selectedDuration = '6months';
                } elseif ($months === 12) {
                    $selectedDuration = '1year';
                } else {
                    $selectedDuration = 'custom';
                    $showEndDateField = true;
                }
            } catch (Exception $e) {
                $selectedDuration = 'custom';
                $showEndDateField = true;
            }
        }
    }
    // In create mode, default to 1 year and keep end date hidden until user picks custom

    // Compute initial sidebar lease period note
    $leasePeriodNote = 'Select duration';
    if ($selectedDuration === '6months') {
        $leasePeriodNote = 'At least 6 months';
    } elseif ($selectedDuration === '1year') {
        $leasePeriodNote = '1 year fixed';
    } elseif ($selectedDuration === 'custom') {
        $leasePeriodNote = !empty($prefillEndDate) ? ('Ends ' . $prefillEndDate) : 'Custom end date';
    }

} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load data: ' . $e->getMessage());
    header('Location: tenants.php');
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $unit_id = intval($_POST['unit_id'] ?? 0);
    $start_date = $_POST['start_date'] ?? '';
    $lease_duration = $_POST['lease_duration'] ?? '1year';
    $end_date = $_POST['end_date'] ?? '';
    $rent_amount = floatval($_POST['monthly_rent'] ?? 0);
    $initial_water_reading = floatval($_POST['water_meter_initial'] ?? 0);
    // Water reading is optional, default to 0 if not provided
    $deposit_amount = floatval($_POST['deposit_amount'] ?? 0);
    $advance_amount = floatval($_POST['advance_amount'] ?? 0);
    $cusa_amount = floatval($_POST['cusa_amount'] ?? 0);
    
    // Parking variables
    $include_parking = isset($_POST['include_parking']) && $_POST['include_parking'] == '1';
    $parking_type = $_POST['parking_type'] ?? '';
    $parking_space_id = intval($_POST['parking_space_id'] ?? 0);
    
    // Set default amounts based on new requirements
    if ($advance_amount == 0 && $rent_amount > 0) {
        $advance_amount = $rent_amount; // 1 month advance
    }
    if ($deposit_amount == 0 && $rent_amount > 0) {
        $deposit_amount = $rent_amount * 2; // 2 months deposit
    }
    if ($cusa_amount == 0) {
        $cusa_amount = 1000.00; // ₱1,000 CUSA
    }

    // Derived values
    $anniversary_day = !empty($start_date) ? (int)(new DateTime($start_date))->format('j') : null;
    $last_water_reading = $initial_water_reading;
    
    // Calculate end date based on lease duration
    if ($lease_duration !== 'custom' && !empty($start_date)) {
        $startDateObj = new DateTime($start_date);
        switch ($lease_duration) {
            case '6months':
                $startDateObj->modify('+6 months');
                $end_date = $startDateObj->format('Y-m-d');
                break;
            case '1year':
                $startDateObj->modify('+1 year');
                $end_date = $startDateObj->format('Y-m-d');
                break;
        }
    }
    
    // Validation
    $errors = [];
    
    if (!$unit_id) $errors[] = 'Unit selection is required.';
    if (empty($start_date)) $errors[] = 'Start date is required.';
    if (empty($rent_amount) || $rent_amount <= 0) $errors[] = 'Valid monthly rent amount is required.';
    if ($initial_water_reading < 0) $errors[] = 'Initial water reading cannot be negative.';
    if ($deposit_amount < 0) $errors[] = 'Deposit amount cannot be negative.';
    if ($advance_amount < 0) $errors[] = 'Advance amount cannot be negative.';
    if ($cusa_amount < 0) $errors[] = 'CUSA (Common Use Service Area) amount cannot be negative.';
    
    // Parking validation - only validate if parking is explicitly included and fields are provided
    if ($include_parking && (!empty($parking_type) || $parking_space_id > 0)) {
        if (empty($parking_type)) $errors[] = 'Parking type is required when including parking.';
        if (!$parking_space_id) $errors[] = 'Parking slot selection is required when including parking.';
        if (!in_array($parking_type, ['car', 'motorcycle'])) $errors[] = 'Invalid parking type selected.';
    }
    
    // If custom date is selected, validate it
    if ($lease_duration === 'custom') {
        if (empty($end_date)) {
            $errors[] = 'End date is required for custom duration.';
        } elseif (!empty($start_date) && $end_date <= $start_date) {
            $errors[] = 'End date must be after start date.';
        }
    }
    
    // Check if unit is still available
    if ($unit_id) {
        try {
            $stmt = $db->prepare("SELECT status FROM units WHERE id = ?");
            $stmt->execute([$unit_id]);
            $unitStatus = $stmt->fetch();
            if (!$unitStatus || $unitStatus['status'] !== 'available') {
                $errors[] = 'Selected unit is no longer available.';
            }
        } catch (Exception $e) {
            $errors[] = 'Failed to verify unit availability.';
        }
    }
    
    // CRITICAL: Check if tenant already has an active lease (prevent multiple leases)
    if (!$isEditMode) { // Only check for new leases, not edits
        $leaseValidationErrors = validateSingleActiveLease($tenantId);
        $errors = array_merge($errors, $leaseValidationErrors);
    }
    
    if (empty($errors)) {
        try {
            $db->getConnection()->beginTransaction();
            
            if ($isEditMode) {
                // Update existing lease
                $stmt = $db->prepare("
                    UPDATE leases SET 
                        unit_id = ?, start_date = ?, end_date = ?, rent_amount = ?,
                        initial_water_reading = ?, last_water_reading = ?, 
                        deposit_amount = ?, advance_amount = ?, cusa_amount = ?, payment_anniversary_day = ?, 
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([
                    $unit_id, $start_date, $end_date ?: null, $rent_amount,
                    $initial_water_reading, $last_water_reading, 
                    $deposit_amount, $advance_amount, $cusa_amount, $anniversary_day, $editLeaseId
                ]);
                $leaseId = $editLeaseId;
            } else {
                // Create new lease
                $stmt = $db->prepare("
                    INSERT INTO leases (tenant_id, unit_id, start_date, end_date, rent_amount,
                                      initial_water_reading, last_water_reading, status, deposit_amount, advance_amount, cusa_amount, payment_anniversary_day, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, NOW(), NOW())
                ");
                $stmt->execute([
                    $tenantId, $unit_id, $start_date, $end_date ?: null, $rent_amount,
                    $initial_water_reading, $last_water_reading, $deposit_amount, $advance_amount, $cusa_amount, $anniversary_day
                ]);
                $leaseId = $db->getConnection()->lastInsertId();
            }
            
            // Update unit status to occupied
            $stmt = $db->prepare("UPDATE units SET status = 'occupied' WHERE id = ?");
            $stmt->execute([$unit_id]);

            // Synchronize tenant's current unit assignment
            $stmt = $db->prepare("UPDATE tenants SET unit_id = ? WHERE id = ?");
            $stmt->execute([$unit_id, $tenantId]);
            
            // Create ledger entries for all invoices to ensure proper accounting
            
            // Create separate Advance, Deposit, and CUSA invoices
            $advanceInvoiceId = null;
            $depositInvoiceId = null;
            $cusaInvoiceId = null;
            
            // Debug logging
            error_log("Creating separate invoices - Advance: $advance_amount, Deposit: $deposit_amount, CUSA: $cusa_amount");
            
            // Create Advance Payment Invoice
            if ($advance_amount > 0) {
                $invNoAdvance = generateInvoiceNumber('advance');
                // Due date is 3 days after the start date
                $dueDate = (new DateTime($start_date))->modify('+3 days')->format('Y-m-d');
                $stmt = $db->prepare("
                    INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                    VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'advance', 'Advance Payment Invoice', NOW())
                ");
                $stmt->execute([
                    $leaseId,
                    $invNoAdvance,
                    $start_date,
                    $dueDate,
                    $advance_amount,
                    $advance_amount
                ]);
                $advanceInvoiceId = $db->getConnection()->lastInsertId();
                
                // Add advance invoice item
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                    VALUES (?, 'advance', 'Advance Payment (1 month)', 1, ?, ?, NOW())
                ");
                $stmt->execute([$advanceInvoiceId, $advance_amount, $advance_amount]);
                
                // Create ledger entry for advance payment
                createLedgerEntry($leaseId, 'debit', 'advance', 'Advance Payment (1 month)', $advance_amount, $advanceInvoiceId, 'invoice', $start_date);
                
                error_log("Advance invoice created - ID: $advanceInvoiceId, Invoice No: $invNoAdvance");
            }
            
            // Create Security Deposit Invoice
            if ($deposit_amount > 0) {
                $invNoDeposit = generateInvoiceNumber('deposit');
                // Due date is 3 days after the start date
                $dueDate = (new DateTime($start_date))->modify('+3 days')->format('Y-m-d');
                $stmt = $db->prepare("
                    INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                    VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'deposit', 'Security Deposit Invoice', NOW())
                ");
                $stmt->execute([
                    $leaseId,
                    $invNoDeposit,
                    $start_date,
                    $dueDate,
                    $deposit_amount,
                    $deposit_amount
                ]);
                $depositInvoiceId = $db->getConnection()->lastInsertId();
                
                // Add deposit invoice item
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                    VALUES (?, 'deposit', 'Security Deposit (2 months)', 1, ?, ?, NOW())
                ");
                $stmt->execute([$depositInvoiceId, $deposit_amount, $deposit_amount]);
                
                // Create ledger entry for security deposit
                createLedgerEntry($leaseId, 'debit', 'deposit', 'Security Deposit (2 months)', $deposit_amount, $depositInvoiceId, 'invoice', $start_date);
                
                error_log("Deposit invoice created - ID: $depositInvoiceId, Invoice No: $invNoDeposit");
            }
            
            // Create CUSA Invoice
            if ($cusa_amount > 0) {
                $invNoCusa = generateInvoiceNumber('cusa');
                // Due date is 3 days after the start date
                $dueDate = (new DateTime($start_date))->modify('+3 days')->format('Y-m-d');
                $stmt = $db->prepare("
                    INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                    VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'cusa', 'CUSA Invoice', NOW())
                ");
                $stmt->execute([
                    $leaseId,
                    $invNoCusa,
                    $start_date,
                    $dueDate,
                    $cusa_amount,
                    $cusa_amount
                ]);
                $cusaInvoiceId = $db->getConnection()->lastInsertId();
                
                // Add CUSA invoice item
                $stmt = $db->prepare("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                    VALUES (?, 'cusa', 'CUSA (Common Use Service Area) (₱1,000)', 1, ?, ?, NOW())
                ");
                $stmt->execute([$cusaInvoiceId, $cusa_amount, $cusa_amount]);
                
                // Create ledger entry for CUSA
                createLedgerEntry($leaseId, 'debit', 'cusa', 'CUSA (Common Use Service Area)', $cusa_amount, $cusaInvoiceId, 'invoice', $start_date);
                
                error_log("CUSA invoice created - ID: $cusaInvoiceId, Invoice No: $invNoCusa");
            }

            // Handle parking assignment and invoice
            $parkingInvoiceId = null;
            if ($include_parking && $parking_space_id) {
                // Get parking fee based on type
                $parking_fee = ($parking_type === 'car') ? 2500.00 : 800.00;
                
                // Reserve parking space
                $stmt = $db->prepare("
                    UPDATE parking_spaces 
                    SET status = 'reserved' 
                    WHERE id = ? AND status = 'available'
                ");
                $stmt->execute([$parking_space_id]);
                
                if ($stmt->rowCount() > 0) {
                    // Create parking assignment
                    $stmt = $db->prepare("
                        INSERT INTO parking_assignments (lease_id, parking_space_id, start_date, monthly_fee, status, created_at, updated_at)
                        VALUES (?, ?, ?, ?, 'active', NOW(), NOW())
                    ");
                    $stmt->execute([$leaseId, $parking_space_id, $start_date, $parking_fee]);
                    $parkingAssignmentId = $db->getConnection()->lastInsertId();
                    
                    // Create parking invoice
                    $invNoParking = generateInvoiceNumber('parking');
                    // Due date is 3 days after the start date
                    $dueDate = (new DateTime($start_date))->modify('+3 days')->format('Y-m-d');
                    $stmt = $db->prepare("
                        INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                        VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'parking', 'Parking Fee Invoice', NOW())
                    ");
                    $stmt->execute([
                        $leaseId,
                        $invNoParking,
                        $start_date,
                        $dueDate,
                        $parking_fee,
                        $parking_fee
                    ]);
                    $parkingInvoiceId = $db->getConnection()->lastInsertId();
                    
                    // Add parking invoice item
                    $stmt = $db->prepare("
                        INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                        VALUES (?, 'parking', ?, 1, ?, ?, NOW())
                    ");
                    $description = "Parking Fee - " . ucfirst($parking_type) . " (₱" . number_format($parking_fee, 0) . "/month)";
                    $stmt->execute([$parkingInvoiceId, $description, $parking_fee, $parking_fee]);
                    
                    // Create ledger entry for parking
                    createLedgerEntry($leaseId, 'debit', 'parking', $description, $parking_fee, $parkingInvoiceId, 'invoice', $start_date);
                    
                    error_log("Parking assignment created - ID: $parkingAssignmentId, Invoice ID: $parkingInvoiceId");
                } else {
                    $errors[] = 'Selected parking slot is no longer available.';
                }
            }

            // Set enhanced metadata for advance invoice if columns exist
            if ($advanceInvoiceId) {
                try {
                    $stmt = $db->prepare("
                        UPDATE invoices
                        SET base_rent = 0.00,
                            water_amount = 0.00,
                            penalty_amount = 0.00
                        WHERE id = ?
                    ");
                    $stmt->execute([$advanceInvoiceId]);
                } catch (Exception $e) {
                    // Non-fatal if columns missing on older schema
                }
            }
            
            // Set enhanced metadata for deposit invoice if columns exist
            if ($depositInvoiceId) {
                try {
                    $stmt = $db->prepare("
                        UPDATE invoices
                        SET base_rent = 0.00,
                            water_amount = 0.00,
                            penalty_amount = 0.00
                        WHERE id = ?
                    ");
                    $stmt->execute([$depositInvoiceId]);
                } catch (Exception $e) {
                    // Non-fatal if columns missing on older schema
                }
            }
            
            // Set enhanced metadata for CUSA invoice if columns exist
            if ($condoDueInvoiceId) {
                try {
                    $stmt = $db->prepare("
                        UPDATE invoices
                        SET base_rent = 0.00,
                            water_amount = 0.00,
                            penalty_amount = 0.00
                        WHERE id = ?
                    ");
                    $stmt->execute([$cusaInvoiceId]);
                } catch (Exception $e) {
                    // Non-fatal if columns missing on older schema
                }
            }


            
            // Create notification for tenant
            $invoiceInfo = '';
            $invoiceCount = 0;
            $invoiceDetails = [];
            
            if ($advanceInvoiceId) {
                $invoiceDetails[] = "advance payment (₱" . number_format($advance_amount, 2) . ")";
                $invoiceCount++;
            }
            if ($depositInvoiceId) {
                $invoiceDetails[] = "security deposit (₱" . number_format($deposit_amount, 2) . ")";
                $invoiceCount++;
            }
            if ($condoDueInvoiceId) {
                $invoiceDetails[] = "CUSA (Common Use Service Area) (₱" . number_format($cusa_amount, 2) . ")";
                $invoiceCount++;
            }
            
            if ($invoiceCount > 0) {
                if ($invoiceCount === 1) {
                    $invoiceInfo = " An invoice has been created for " . $invoiceDetails[0] . ".";
                } else {
                    $invoiceInfo = " Separate invoices have been created for " . implode(', ', $invoiceDetails) . ".";
                }
            }
            
            $stmt = $db->prepare("
                INSERT INTO notifications (user_id, title, body, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([
                $tenant['user_id'],
                "New Lease Agreement Created",
                "Your lease agreement has been created. Welcome to your new home!" . $invoiceInfo
            ]);
            
            $db->getConnection()->commit();
            
            if ($isEditMode) {
                logAction($_SESSION['user_id'], 'update', 'leases', $leaseId, "Updated lease for tenant: {$tenant['name']}");
                $message = 'Lease updated successfully!';
                if ($parkingInvoiceId) $message .= ' Parking space assigned and invoice created.';
                setFlashMessage('success', $message);
            } else {
                logAction($_SESSION['user_id'], 'create', 'leases', $leaseId, "Created lease for tenant: {$tenant['name']}");
                $message = 'Lease created successfully!';
                if ($parkingInvoiceId) $message .= ' Parking space assigned and invoice created.';
                setFlashMessage('success', $message);
            }
            
            header('Location: lease_view.php?id=' . $leaseId);
            exit;
            
        } catch (Exception $e) {
            $db->getConnection()->rollBack();
            setFlashMessage('error', 'Failed to create lease: ' . $e->getMessage());
        }
    } else {
        setFlashMessage('error', implode('<br>', $errors));
    }
}

// Get parking slot counts and data for display
$availableCarCount = 0;
$availableMotorcycleCount = 0;
$availableCarSlots = [];
$availableMotorcycleSlots = [];

try {
    // Get car parking spaces
    $stmt = $db->prepare("SELECT id, code, type, status FROM parking_spaces WHERE type = 'car' AND status = 'available' ORDER BY code");
    $stmt->execute();
    $availableCarSlots = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $availableCarCount = count($availableCarSlots);
    
    // Get motorcycle parking spaces
    $stmt = $db->prepare("SELECT id, code, type, status FROM parking_spaces WHERE type = 'motorcycle' AND status = 'available' ORDER BY code");
    $stmt->execute();
    $availableMotorcycleSlots = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $availableMotorcycleCount = count($availableMotorcycleSlots);
} catch (Exception $e) {
    // Handle error silently for now
    error_log("Error loading parking slot data: " . $e->getMessage());
}

include __DIR__ . '/../views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-file-earmark-text mr-2 text-primary-600"></i>
                        <?php echo $isEditMode ? 'Edit Lease' : 'Create New Lease'; ?>
                    </h1>
                    <p class="mt-1 text-sm text-gray-600">Set up a new rental agreement for this tenant</p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <a href="tenant_view.php?id=<?php echo $tenantId; ?>" class="inline-flex items-center justify-center px-3 py-1.5 border border-gray-300 rounded-lg shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                        <i class="bi bi-arrow-left mr-1"></i>Back to Tenant
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
            
        <!-- Tenant Information -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 bg-white">
                    <div class="flex items-center mb-2 lg:mb-0">
                        <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-person text-primary-600 text-base"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Tenant Information</h3>
                            <p class="text-gray-600 text-xs">Review tenant details before creating lease</p>
                        </div>
                    </div>
                </div>
                <div class="p-4">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="flex items-center p-3 bg-gray-50 rounded-lg">
                            <div class="w-8 h-8 bg-primary-100 rounded-full flex items-center justify-center mr-3">
                                <i class="bi bi-person text-primary-600"></i>
                            </div>
                            <div>
                                <div class="text-sm font-medium text-gray-500">Name</div>
                                <div class="text-base font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['name']); ?></div>
                            </div>
                        </div>
                        <div class="flex items-center p-3 bg-gray-50 rounded-lg">
                            <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                                <i class="bi bi-envelope text-blue-600 text-base"></i>
                            </div>
                            <div>
                                <div class="text-sm font-medium text-gray-500">Email</div>
                                <div class="text-base font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['email']); ?></div>
                            </div>
                        </div>
                        <div class="flex items-center p-3 bg-gray-50 rounded-lg">
                            <div class="w-8 h-8 bg-green-100 rounded-full flex items-center justify-center mr-3">
                                <i class="bi bi-telephone text-green-600 text-base"></i>
                            </div>
                            <div>
                                <div class="text-sm font-medium text-gray-500">Phone</div>
                                <div class="text-base font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['phone']); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
            
        <!-- Lease Form -->
        <div class="px-4 mb-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Main Form -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="px-4 py-3 border-b border-gray-200 bg-white">
                            <div class="flex items-center mb-2 lg:mb-0">
                                <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center mr-3">
                                    <i class="bi bi-file-earmark-text text-primary-600 text-base"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-gray-900">Lease Details</h3>
                                    <p class="text-gray-600 text-xs">Configure rental agreement terms and conditions</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-4">
                            <form method="POST" id="leaseForm" class="space-y-4">
                                <?php echo getCsrfTokenField(); ?>
                                
                                <!-- Unit and Rent Section -->
                                <div class="border-l-4 border-l-blue-500 pl-4">
                                    <div class="flex items-center mb-2">
                                        <i class="bi bi-building text-blue-600 mr-2"></i>
                                        <h4 class="text-base font-semibold text-gray-900">Unit & Rent Information</h4>
                                    </div>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label for="unit_id" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-building mr-1 text-gray-500"></i>Unit *
                                            </label>
                                            <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" id="unit_id" name="unit_id" required>
                                                <option value="">Select Unit</option>
                                                <?php if (empty($availableUnits)): ?>
                                                    <option value="" disabled>No available units</option>
                                                <?php else: ?>
                                                    <?php foreach ($availableUnits as $unit): ?>
                                                        <option value="<?php echo $unit['id']; ?>" 
                                                                data-rent="<?php echo $unit['monthly_rent']; ?>"
                                                                <?php echo ($isEditMode && $unit['id'] == $leaseData['unit_id']) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($unit['unit_code']); ?> - ₱<?php echo number_format($unit['monthly_rent'], 2); ?>/month
                                                        </option>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </select>
                                            <?php if (empty($availableUnits)): ?>
                                                <p class="mt-2 text-sm text-red-600">No available units. Please add units first.</p>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <label for="monthly_rent" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-currency-peso mr-1 text-gray-500"></i>Monthly Rent *
                                            </label>
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                                    <span class="text-gray-500 sm:text-sm">₱</span>
                                                </div>
                                                <input type="number" class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" 
                                                       id="monthly_rent" name="monthly_rent" step="0.01" min="0" 
                                                       value="<?php echo $isEditMode ? $leaseData['rent_amount'] : ''; ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Lease Period Section -->
                                <div class="border-l-4 border-l-green-500 pl-4">
                                    <div class="flex items-center mb-2">
                                        <i class="bi bi-calendar text-green-600 mr-2"></i>
                                        <h4 class="text-base font-semibold text-gray-900">Lease Period</h4>
                                    </div>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label for="start_date" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-calendar-event mr-1 text-gray-500"></i>Start Date *
                                            </label>
                                            <input type="date" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" 
                                                   id="start_date" name="start_date" 
                                                   value="<?php echo $isEditMode ? $leaseData['start_date'] : date('Y-m-d'); ?>" required>
                                        </div>
                                        <div>
                                            <label for="lease_duration" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-clock mr-1 text-gray-500"></i>Lease Duration
                                            </label>
                                            <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" id="lease_duration" name="lease_duration">
                                                <option value="6months" <?php echo ($selectedDuration === '6months') ? 'selected' : ''; ?>>6 months minimum</option>
                                                <option value="1year" <?php echo ($selectedDuration === '1year') ? 'selected' : ''; ?>>1 year</option>
                                                <option value="custom" <?php echo ($selectedDuration === 'custom') ? 'selected' : ''; ?>>Custom end date</option>
                                            </select>
                                            <input type="date" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors mt-2 <?php echo $showEndDateField ? '' : 'hidden'; ?>" id="end_date" name="end_date" value="<?php echo htmlspecialchars($prefillEndDate); ?>">
                                            <p class="mt-1 text-xs text-gray-500" id="duration_help">
                                                <?php 
                                                    if ($selectedDuration === '6months' && $isEditMode && !empty($leaseData['start_date'])) {
                                                        $d = new DateTime($leaseData['start_date']);
                                                        $d->modify('+6 months');
                                                        echo 'End date will be: ' . $d->format('Y-m-d');
                                                    } elseif ($selectedDuration === '1year' && $isEditMode && !empty($leaseData['start_date'])) {
                                                        $d = new DateTime($leaseData['start_date']);
                                                        $d->modify('+1 year');
                                                        echo 'End date will be: ' . $d->format('Y-m-d');
                                                    } elseif ($selectedDuration === 'custom' && !empty($prefillEndDate)) {
                                                        echo 'Selected end date: ' . htmlspecialchars($prefillEndDate);
                                                    } else {
                                                        echo 'Select lease duration option';
                                                    }
                                                ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Payment Information Section -->
                                <div class="border-l-4 border-l-yellow-500 pl-4">
                                    <div class="flex items-center mb-2">
                                        <i class="bi bi-bank text-yellow-600 mr-2"></i>
                                        <h4 class="text-base font-semibold text-gray-900">Payment Information</h4>
                                    </div>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        <div>
                                            <label for="advance_amount" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-arrow-up-circle mr-1 text-gray-500"></i>Advance Payment
                                            </label>
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                                    <span class="text-gray-500 sm:text-sm">₱</span>
                                                </div>
                                                <input type="number" class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors"
                                                       id="advance_amount" name="advance_amount" step="0.01" min="0" 
                                                       value="<?php echo $isEditMode ? $leaseData['advance_amount'] : ''; ?>">
                                            </div>
                                            <p class="mt-1 text-xs text-gray-500">1 month advance (auto-filled from monthly rent)</p>
                                        </div>
                                        <div>
                                            <label for="deposit_amount" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-shield-check mr-1 text-gray-500"></i>Security Deposit
                                            </label>
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                                    <span class="text-gray-500 sm:text-sm">₱</span>
                                                </div>
                                                <input type="number" class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors"
                                                       id="deposit_amount" name="deposit_amount" step="0.01" min="0" 
                                                       value="<?php echo $isEditMode ? $leaseData['deposit_amount'] : ''; ?>">
                                            </div>
                                            <p class="mt-1 text-xs text-gray-500">2 months deposit (auto-filled from monthly rent)</p>
                                        </div>
                                        <div>
                                            <label for="cusa_amount" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-building mr-1 text-gray-500"></i>CUSA (Common Use Service Area)
                                            </label>
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                                    <span class="text-gray-500 sm:text-sm">₱</span>
                                                </div>
                                                <input type="number" class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors"
                                                       id="cusa_amount" name="cusa_amount" step="0.01" min="0" 
                                                       value="<?php echo $isEditMode ? ($leaseData['cusa_amount'] ?? 1000) : '1000'; ?>">
                                            </div>
                                            <p class="mt-1 text-xs text-gray-500">CUSA (Common Use Service Area) amount (default ₱1,000)</p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Parking Options Section -->
                                <div class="border-l-4 border-l-purple-500 pl-4">
                                    <div class="flex items-center mb-2">
                                        <i class="bi bi-car-front text-purple-600 mr-2"></i>
                                        <h4 class="text-base font-semibold text-gray-900">Parking Options</h4>
                                    </div>
                                    
                                    <div class="space-y-3">
                                        <div class="flex items-center">
                                            <input type="checkbox" id="include_parking" name="include_parking" value="1" 
                                                   class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded" 
                                                   <?php echo $isEditMode && !empty($leaseData['parking_space_id']) ? 'checked' : ''; ?>>
                                            <label for="include_parking" class="ml-2 text-sm font-medium text-gray-700">
                                                Include Parking Space
                                            </label>
                                        </div>
                                        
                                        <div id="parking_options" class="space-y-3" style="display: <?php echo $isEditMode && !empty($leaseData['parking_space_id']) ? 'block' : 'none'; ?>;">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                <div>
                                                    <label for="parking_type" class="block text-sm font-medium text-gray-700 mb-2">
                                                        <i class="bi bi-car-front mr-1 text-gray-500"></i>Parking Type
                                                    </label>
                                                    <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" 
                                                            id="parking_type" name="parking_type">
                                                        <option value="">Select Type</option>
                                                        <option value="car" data-fee="2500">Car (₱2,500/month) - <?php echo $availableCarCount; ?> available</option>
                                                        <option value="motorcycle" data-fee="800">Motorcycle (₱800/month) - <?php echo $availableMotorcycleCount; ?> available</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label for="parking_space_id" class="block text-sm font-medium text-gray-700 mb-2">
                                                        <i class="bi bi-geo-alt mr-1 text-gray-500"></i>Available Slots
                                                    </label>
                                                    <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors" 
                                                            id="parking_space_id" name="parking_space_id">
                                                        <option value="">Select Slot</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div id="parking_fee_display" class="text-sm text-gray-600 hidden">
                                                <i class="bi bi-info-circle mr-1"></i>
                                                Monthly parking fee: <span id="parking_fee_amount">₱0</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Water Reading Section -->
                                <div class="border-l-4 border-l-blue-500 pl-4">
                                    <div class="flex items-center mb-2">
                                        <i class="bi bi-droplet text-blue-600 mr-2"></i>
                                        <h4 class="text-base font-semibold text-gray-900">Water Meter Reading</h4>
                                    </div>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label for="water_meter_initial" class="block text-sm font-medium text-gray-700 mb-2">
                                                <i class="bi bi-speedometer mr-2 text-gray-500"></i>Initial Water Reading *
                                            </label>
                                            <input type="number" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-colors"
                                                   id="water_meter_initial" name="water_meter_initial" step="0.01" min="0" 
                                                   value="<?php echo $isEditMode ? ($leaseData['initial_water_reading'] ?? 0) : ''; ?>" required>
                                            <p class="mt-1 text-xs text-gray-500">Current water meter reading (required for billing)</p>
                                        </div>
                                        <div><!-- intentionally left empty for alignment --></div>
                                    </div>
                                </div>
                                

                                
                                <!-- Form Actions -->
                                <div class="px-4 py-3 bg-gray-50 border-t border-gray-200">
                                    <div class="flex items-center justify-end space-x-2">
                                        <a href="tenant_view.php?id=<?php echo $tenantId; ?>" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors">
                                            Cancel
                                        </a>
                                        <button type="submit" class="px-4 py-2 border border-transparent rounded-lg text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" <?php echo empty($availableUnits) ? 'disabled' : ''; ?>>
                                            <i class="bi bi-check-circle mr-1"></i><?php echo $isEditMode ? 'Update Lease' : 'Create Lease'; ?>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Sidebar -->
                <div class="lg:col-span-1">
                    <div class="space-y-3">
                        <!-- Important Notes -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                            <div class="px-4 py-2 border-b border-gray-200 bg-white">
                                <div class="flex items-center">
                                    <div class="w-7 h-7 bg-blue-100 rounded-lg flex items-center justify-center mr-2">
                                        <i class="bi bi-info-circle text-blue-600 text-xs"></i>
                                    </div>
                                    <h3 class="text-base font-semibold text-gray-900">Important Notes</h3>
                                </div>
                            </div>
                            <div class="p-4">
                                <ul class="space-y-2">
                                    <li class="flex items-start">
                                        <i class="bi bi-building text-blue-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">Unit Status</div>
                                            <div class="text-xs text-gray-600">Will be marked as occupied</div>
                                        </div>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-calculator text-primary-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">Advance Payment</div>
                                            <div class="text-xs text-gray-600">1 month advance payment</div>
                                        </div>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-shield-check text-green-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">Security Deposit</div>
                                            <div class="text-xs text-gray-600">2 months deposit (refundable)</div>
                                        </div>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-building text-orange-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">CUSA (Common Use Service Area)</div>
                                            <div class="text-xs text-gray-600">₱1,000 CUSA fee</div>
                                        </div>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-droplet text-blue-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">Water Reading</div>
                                            <div class="text-xs text-gray-600">Required for billing cycle</div>
                                        </div>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-car-front text-purple-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">Parking Space</div>
                                            <div class="text-xs text-gray-600">Optional - Car (₱2,500) or Motorcycle (₱800)</div>
                                        </div>
                                    </li>
                                    <li class="flex items-start" id="leasePeriodNoteItem">
                                        <i class="bi bi-calendar-event text-purple-500 mr-2 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">Lease Period</div>
                                            <div class="text-xs text-gray-600" id="leasePeriodNote"><?php echo htmlspecialchars($leasePeriodNote); ?></div>
                                        </div>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        
                        <?php if (empty($availableUnits)): ?>
                            <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4">
                                <div class="text-center">
                                        <div class="w-10 h-10 bg-yellow-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                        <i class="bi bi-exclamation-triangle text-yellow-600 text-lg"></i>
                                    </div>
                                    <h6 class="text-base font-medium text-yellow-800 mb-1">No Available Units</h6>
                                    <p class="text-yellow-700 text-xs mb-3">You need to add units first before creating leases.</p>
                                    <a href="units.php" class="inline-flex items-center justify-center px-3 py-1.5 border border-yellow-300 rounded-lg text-xs font-medium text-yellow-700 bg-yellow-100 hover:bg-yellow-200 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors">
                                        <i class="bi bi-plus-circle mr-1"></i>Add Units
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
// Parking data from PHP
const parkingData = {
    car: <?php echo json_encode($availableCarSlots); ?>,
    motorcycle: <?php echo json_encode($availableMotorcycleSlots); ?>
};

// Auto-fill monthly rent when unit is selected
document.getElementById('unit_id').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const rentAmount = selectedOption.dataset.rent;
    if (rentAmount) {
        document.getElementById('monthly_rent').value = rentAmount;
        // Auto-fill advance payment (1 month) and security deposit (2 months)
        document.getElementById('advance_amount').value = rentAmount;
        document.getElementById('deposit_amount').value = rentAmount * 2;
        // Set CUSA to default ₱1,000
        document.getElementById('cusa_amount').value = 1000;
    }
});

// Auto-fill advance payment and security deposit with rent amount
document.getElementById('monthly_rent').addEventListener('input', function() {
    const rentAmount = parseFloat(this.value) || 0;
    document.getElementById('advance_amount').value = rentAmount;
    document.getElementById('deposit_amount').value = rentAmount * 2;
    // Keep CUSA at ₱1,000 unless manually changed
    if (document.getElementById('cusa_amount').value === '' || document.getElementById('cusa_amount').value === '0') {
        document.getElementById('cusa_amount').value = 1000;
    }
});

// Handle lease duration selection
document.getElementById('lease_duration').addEventListener('change', function() {
    const endDateField = document.getElementById('end_date');
    const durationHelp = document.getElementById('duration_help');
    const startDate = document.getElementById('start_date').value;
    const leasePeriodNote = document.getElementById('leasePeriodNote');
    
    switch(this.value) {
        case '6months':
            endDateField.classList.add('hidden');
            if (startDate) {
                const endDate = new Date(startDate);
                endDate.setMonth(endDate.getMonth() + 6);
                durationHelp.textContent = 'End date will be: ' + endDate.toISOString().split('T')[0];
                if (leasePeriodNote) leasePeriodNote.textContent = 'Ends ' + endDate.toISOString().split('T')[0];
            } else {
                durationHelp.textContent = '6 months from start date';
                if (leasePeriodNote) leasePeriodNote.textContent = 'At least 6 months';
            }
            endDateField.value = '';
            break;
        case '1year':
            endDateField.classList.add('hidden');
            if (startDate) {
                const endDate = new Date(startDate);
                endDate.setFullYear(endDate.getFullYear() + 1);
                durationHelp.textContent = 'End date will be: ' + endDate.toISOString().split('T')[0];
                if (leasePeriodNote) leasePeriodNote.textContent = 'Ends ' + endDate.toISOString().split('T')[0];
            } else {
                durationHelp.textContent = '1 year from start date';
                if (leasePeriodNote) leasePeriodNote.textContent = '1 year fixed';
            }
            endDateField.value = '';
            break;
        case 'custom':
            endDateField.classList.remove('hidden');
            durationHelp.textContent = 'Select a custom end date';
            if (leasePeriodNote) leasePeriodNote.textContent = endDateField.value ? ('Ends ' + endDateField.value) : 'Custom end date';
            // Don't clear the value, let user set it
            break;
    }
});

// Update duration help when start date changes
document.getElementById('start_date').addEventListener('change', function() {
    const durationSelect = document.getElementById('lease_duration');
    const durationHelp = document.getElementById('duration_help');
    const endDateField = document.getElementById('end_date');
    const leasePeriodNote = document.getElementById('leasePeriodNote');
    const startDate = this.value;
    
    if (!startDate) return;
    
    switch(durationSelect.value) {
        case '6months':
            const sixMonthsDate = new Date(startDate);
            sixMonthsDate.setMonth(sixMonthsDate.getMonth() + 6);
            durationHelp.textContent = 'End date will be: ' + sixMonthsDate.toISOString().split('T')[0];
            if (leasePeriodNote) leasePeriodNote.textContent = 'Ends ' + sixMonthsDate.toISOString().split('T')[0];
            endDateField.value = '';
            break;
        case '1year':
            const oneYearDate = new Date(startDate);
            oneYearDate.setFullYear(oneYearDate.getFullYear() + 1);
            durationHelp.textContent = 'End date will be: ' + oneYearDate.toISOString().split('T')[0];
            if (leasePeriodNote) leasePeriodNote.textContent = 'Ends ' + oneYearDate.toISOString().split('T')[0];
            endDateField.value = '';
            break;
    }
});

// Auto-populate advance, deposit, and CUSA amounts when monthly rent is entered
document.getElementById('monthly_rent').addEventListener('input', function() {
    const monthlyRent = parseFloat(this.value) || 0;
    const advanceAmount = document.getElementById('advance_amount');
    const depositAmount = document.getElementById('deposit_amount');
    const cusaAmount = document.getElementById('cusa_amount');
    
    // Only auto-populate if fields are empty
    if (advanceAmount.value === '' || advanceAmount.value === '0') {
        advanceAmount.value = monthlyRent; // 1 month advance
    }
    if (depositAmount.value === '' || depositAmount.value === '0') {
        depositAmount.value = monthlyRent * 2; // 2 months deposit
    }
    if (cusaAmount.value === '' || cusaAmount.value === '0') {
        cusaAmount.value = 1000; // ₱1,000 CUSA
    }
});

// Form validation
document.getElementById('leaseForm').addEventListener('submit', function(e) {
    const unitId = document.getElementById('unit_id').value;
    const monthlyRent = parseFloat(document.getElementById('monthly_rent').value) || 0;
    const durationSelect = document.getElementById('lease_duration');
    const endDateField = document.getElementById('end_date');
    const leasePeriodNote = document.getElementById('leasePeriodNote');
    
    if (!unitId) {
        e.preventDefault();
        alert('Please select a unit.');
        return false;
    }
    
    if (monthlyRent <= 0) {
        e.preventDefault();
        alert('Please enter a valid monthly rent amount.');
        return false;
    }
    
// If custom date is selected, validate it (Tailwind 'hidden' used)
    if (durationSelect.value === 'custom' && !endDateField.classList.contains('hidden')) {
        if (!endDateField.value) {
            e.preventDefault();
            alert('Please select an end date.');
            return false;
        }
        
        const startDate = document.getElementById('start_date').value;
        if (startDate && endDateField.value <= startDate) {
            e.preventDefault();
            alert('End date must be after start date.');
            return false;
        }
        if (leasePeriodNote) leasePeriodNote.textContent = 'Ends ' + endDateField.value;
    }
    
    return true;
});

// Parking functionality
document.addEventListener('DOMContentLoaded', function() {
    const includeParkingCheckbox = document.getElementById('include_parking');
    const parkingOptions = document.getElementById('parking_options');
    const parkingTypeSelect = document.getElementById('parking_type');
    const parkingSpaceSelect = document.getElementById('parking_space_id');
    const parkingFeeDisplay = document.getElementById('parking_fee_display');
    const parkingFeeAmount = document.getElementById('parking_fee_amount');

    // Toggle parking options visibility
    includeParkingCheckbox.addEventListener('change', function() {
        if (this.checked) {
            parkingOptions.style.display = 'block';
        } else {
            parkingOptions.style.display = 'none';
            parkingTypeSelect.value = '';
            parkingSpaceSelect.innerHTML = '<option value="">Select Slot</option>';
            parkingFeeDisplay.classList.add('hidden');
        }
    });

    // Load available parking slots when type is selected
    parkingTypeSelect.addEventListener('change', function() {
        const selectedType = this.value;
        const selectedOption = this.options[this.selectedIndex];
        const fee = selectedOption.dataset.fee;
        
        // Clear previous options
        parkingSpaceSelect.innerHTML = '<option value="">Loading...</option>';
        
        if (selectedType) {
            // Show fee
            parkingFeeAmount.textContent = '₱' + fee;
            parkingFeeDisplay.classList.remove('hidden');
            
            // Load available slots via AJAX
            loadAvailableParkingSlots(selectedType);
        } else {
            parkingFeeDisplay.classList.add('hidden');
            parkingSpaceSelect.innerHTML = '<option value="">Select Slot</option>';
        }
    });

    function loadAvailableParkingSlots(type) {
        console.log('Loading parking slots for type:', type);
        
        // Get slots from the data loaded from PHP
        const slots = parkingData[type] || [];
        
        // Clear previous options
        parkingSpaceSelect.innerHTML = '<option value="">Select Slot</option>';
        
        if (slots.length > 0) {
            slots.forEach(slot => {
                const option = document.createElement('option');
                option.value = slot.id;
                option.textContent = slot.code + ' (Available)';
                parkingSpaceSelect.appendChild(option);
            });
            console.log('Loaded', slots.length, 'slots for', type);
        } else {
            console.log('No slots available for', type);
            parkingSpaceSelect.innerHTML = '<option value="">No slots available</option>';
        }
    }
});
</script>


<?php include __DIR__ . '/../views/footer.php'; ?>
