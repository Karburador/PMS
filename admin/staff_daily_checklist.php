<?php
/**
 * Staff Daily Checklist System
 * Comprehensive daily task management for property management staff
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require staff or admin access
if (!isLoggedIn() || ($_SESSION['user_role'] !== 'staff' && $_SESSION['user_role'] !== 'admin')) {
    setFlashMessage('error', 'Access denied. Staff or admin privileges required.');
    redirect(SITE_URL . 'login.php');
}

$pageTitle = 'Daily Checklist';

// Handle checklist actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        $db = Database::getInstance();
        
        switch ($action) {
            case 'mark_task_complete':
                $taskId = $_POST['task_id'] ?? '';
                $date = $_POST['date'] ?? date('Y-m-d');
                $notes = trim($_POST['notes'] ?? '');
                
                if (!empty($taskId)) {
                    // Record task completion
                    $stmt = $db->prepare("
                        INSERT INTO daily_checklist_completions (user_id, task_id, completion_date, notes, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                        ON DUPLICATE KEY UPDATE notes = VALUES(notes), updated_at = NOW()
                    ");
                    $stmt->execute([$_SESSION['user_id'], $taskId, $date, $notes]);
                    
                    setFlashMessage('success', 'Task marked as complete!');
                }
                break;
                
            case 'unmark_task':
                $taskId = $_POST['task_id'] ?? '';
                $date = $_POST['date'] ?? date('Y-m-d');
                
                if (!empty($taskId)) {
                    $stmt = $db->prepare("
                        DELETE FROM daily_checklist_completions 
                        WHERE user_id = ? AND task_id = ? AND completion_date = ?
                    ");
                    $stmt->execute([$_SESSION['user_id'], $taskId, $date]);
                    
                    setFlashMessage('info', 'Task unmarked.');
                }
                break;
                
            case 'add_note':
                $category = $_POST['category'] ?? '';
                $note = trim($_POST['note'] ?? '');
                $priority = $_POST['priority'] ?? 'normal';
                
                if (!empty($note)) {
                    $stmt = $db->prepare("
                        INSERT INTO daily_notes (user_id, category, note, priority, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$_SESSION['user_id'], $category, $note, $priority]);
                    
                    setFlashMessage('success', 'Note added successfully!');
                }
                break;
        }
    } catch (Exception $e) {
        setFlashMessage('error', 'Error: ' . $e->getMessage());
    }
}

// Get current date or selected date
$selectedDate = $_GET['date'] ?? date('Y-m-d');
$today = date('Y-m-d');
$isToday = ($selectedDate === $today);

try {
    $db = Database::getInstance();
    
    // Create tables if they don't exist
    $db->query("
        CREATE TABLE IF NOT EXISTS daily_checklist_completions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            task_id VARCHAR(100) NOT NULL,
            completion_date DATE NOT NULL,
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_completion (user_id, task_id, completion_date),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
    
    $db->query("
        CREATE TABLE IF NOT EXISTS daily_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            category VARCHAR(50) NOT NULL,
            note TEXT NOT NULL,
            priority ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
    
    // Get completed tasks for selected date
    $completedTasks = $db->fetchAll("
        SELECT task_id, notes FROM daily_checklist_completions 
        WHERE user_id = ? AND completion_date = ?
    ", [$_SESSION['user_id'], $selectedDate]);
    
    $completed = [];
    foreach ($completedTasks as $task) {
        $completed[$task['task_id']] = $task['notes'];
    }
    
    // Get recent notes
    $recentNotes = $db->fetchAll("
        SELECT * FROM daily_notes 
        WHERE user_id = ? AND DATE(created_at) = ?
        ORDER BY created_at DESC
    ", [$_SESSION['user_id'], $selectedDate]);
    
    // Get dashboard stats for today
    $stats = [];
    if ($isToday) {
        // Pending payment submissions
        $stats['pending_payments'] = $db->fetch("
            SELECT COUNT(*) as count FROM payment_submissions 
            WHERE status = 'pending'
        ")['count'] ?? 0;
        
        // Overdue invoices
        $stats['overdue_invoices'] = $db->fetch("
            SELECT COUNT(*) as count FROM invoices 
            WHERE status IN ('unpaid', 'partial') AND due_date < CURDATE()
        ")['count'] ?? 0;
        
        // Active transient guests
        $stats['active_transients'] = $db->fetch("
            SELECT COUNT(*) as count FROM transient_occupancy 
            WHERE status = 'active' AND check_out_date >= CURDATE()
        ")['count'] ?? 0;
        
        // Maintenance requests
        $stats['maintenance_requests'] = $db->fetch("
            SELECT COUNT(*) as count FROM maintenance_requests 
            WHERE status IN ('pending', 'in_progress')
        ")['count'] ?? 0;
        
        // Lease expirations (next 30 days)
        $stats['expiring_leases'] = $db->fetch("
            SELECT COUNT(*) as count FROM leases 
            WHERE status = 'active' AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ")['count'] ?? 0;
    }
    
} catch (Exception $e) {
    $completed = [];
    $recentNotes = [];
    $stats = [];
    $error = 'Database error: ' . $e->getMessage();
}

// Define daily checklist tasks - 8AM-5PM Schedule
$checklistTasks = [
    'morning_system' => [
        'title' => '🌅 8:00 AM - 9:00 AM: System Review & Notifications',
        'tasks' => [
            'check_notifications' => [
                'title' => 'Check System Notifications',
                'description' => 'Review all pending notifications and alerts',
                'priority' => 'high',
                'estimated_time' => '5 min'
            ],
            'review_overnight_activities' => [
                'title' => 'Review Overnight Activities',
                'description' => 'Check for any overnight transient check-ins/outs, emergency reports',
                'priority' => 'high',
                'estimated_time' => '10 min'
            ],
            'check_maintenance_requests' => [
                'title' => 'Check Maintenance Requests',
                'description' => 'Review new maintenance requests and prioritize urgent issues',
                'priority' => 'high',
                'estimated_time' => '15 min'
            ],
            'verify_transient_checkouts' => [
                'title' => 'Verify Transient Check-outs',
                'description' => 'Confirm scheduled transient guest departures',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ],
            'review_dashboard_stats' => [
                'title' => 'Review Dashboard Stats',
                'description' => 'Check key metrics and identify urgent issues',
                'priority' => 'high',
                'estimated_time' => '5 min'
            ]
        ]
    ],
    'morning_payments' => [
        'title' => '💳 9:00 AM - 10:00 AM: Payment Processing',
        'tasks' => [
            'process_payment_submissions' => [
                'title' => 'Process Payment Submissions',
                'description' => 'Process pending payment proofs from tenants',
                'priority' => 'high',
                'estimated_time' => '20 min'
            ],
            'verify_payment_proofs' => [
                'title' => 'Verify Payment Proofs',
                'description' => 'Verify payment proofs and update tenant accounts',
                'priority' => 'high',
                'estimated_time' => '15 min'
            ],
            'follow_up_overdue_invoices' => [
                'title' => 'Follow Up Overdue Invoices',
                'description' => 'Send reminders for overdue invoices',
                'priority' => 'high',
                'estimated_time' => '10 min'
            ],
            'update_financial_records' => [
                'title' => 'Update Financial Records',
                'description' => 'Record payments and reconcile accounts',
                'priority' => 'high',
                'estimated_time' => '5 min'
            ]
        ]
    ],
    'morning_maintenance' => [
        'title' => '🔧 10:00 AM - 11:00 AM: Maintenance Coordination',
        'tasks' => [
            'review_maintenance_requests' => [
                'title' => 'Review Maintenance Requests',
                'description' => 'Review and prioritize maintenance requests',
                'priority' => 'high',
                'estimated_time' => '15 min'
            ],
            'coordinate_contractors' => [
                'title' => 'Coordinate with Contractors',
                'description' => 'Follow up with contractors and maintenance staff',
                'priority' => 'high',
                'estimated_time' => '20 min'
            ],
            'schedule_maintenance' => [
                'title' => 'Schedule Maintenance Appointments',
                'description' => 'Schedule maintenance visits and follow-ups',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ],
            'update_maintenance_status' => [
                'title' => 'Update Maintenance Status',
                'description' => 'Track progress and update maintenance status',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ]
        ]
    ],
    'morning_communication' => [
        'title' => '💬 11:00 AM - 12:00 PM: Tenant Communication',
        'tasks' => [
            'respond_tenant_messages' => [
                'title' => 'Respond to Tenant Messages',
                'description' => 'Respond to tenant messages and concerns',
                'priority' => 'high',
                'estimated_time' => '25 min'
            ],
            'process_new_inquiries' => [
                'title' => 'Process New Tenant Inquiries',
                'description' => 'Respond to prospective tenant inquiries and schedule viewings',
                'priority' => 'medium',
                'estimated_time' => '15 min'
            ],
            'update_tenant_info' => [
                'title' => 'Update Tenant Information',
                'description' => 'Update tenant contact details and information',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ],
            'send_announcements' => [
                'title' => 'Send Important Announcements',
                'description' => 'Send announcements and updates to tenants',
                'priority' => 'medium',
                'estimated_time' => '5 min'
            ]
        ]
    ],
    'lunch_break' => [
        'title' => '🍽️ 12:00 PM - 1:00 PM: LUNCH BREAK',
        'tasks' => [
            'lunch_break' => [
                'title' => 'Take Lunch Break',
                'description' => 'Take a well-deserved break! Rest and recharge for the afternoon.',
                'priority' => 'low',
                'estimated_time' => '60 min'
            ]
        ]
    ],
    'afternoon_inspection' => [
        'title' => '👁️ 1:00 PM - 2:00 PM: Property Inspection',
        'tasks' => [
            'walk_common_areas' => [
                'title' => 'Walk Through Common Areas',
                'description' => 'Walk through common areas and check for issues',
                'priority' => 'medium',
                'estimated_time' => '30 min'
            ],
            'inspect_building_exterior' => [
                'title' => 'Inspect Building Exterior',
                'description' => 'Inspect building exterior and grounds',
                'priority' => 'medium',
                'estimated_time' => '15 min'
            ],
            'check_security_systems' => [
                'title' => 'Check Security Systems',
                'description' => 'Check security systems and access points',
                'priority' => 'high',
                'estimated_time' => '10 min'
            ]
        ]
    ],
    'afternoon_financial' => [
        'title' => '💰 2:00 PM - 3:00 PM: Financial Updates',
        'tasks' => [
            'update_tenant_accounts' => [
                'title' => 'Update Tenant Accounts',
                'description' => 'Update tenant accounts and payment records',
                'priority' => 'high',
                'estimated_time' => '20 min'
            ],
            'record_daily_income' => [
                'title' => 'Record Daily Income & Expenses',
                'description' => 'Record daily income and expenses',
                'priority' => 'high',
                'estimated_time' => '15 min'
            ],
            'prepare_daily_reports' => [
                'title' => 'Prepare Daily Financial Reports',
                'description' => 'Compile daily financial reports',
                'priority' => 'medium',
                'estimated_time' => '15 min'
            ],
            'reconcile_bank_deposits' => [
                'title' => 'Reconcile Bank Deposits',
                'description' => 'Reconcile bank deposits and payments',
                'priority' => 'high',
                'estimated_time' => '5 min'
            ]
        ]
    ],
    'afternoon_admin' => [
        'title' => '📋 3:00 PM - 4:00 PM: Administrative Tasks',
        'tasks' => [
            'process_lease_documents' => [
                'title' => 'Process Lease Documents',
                'description' => 'Review and file new lease agreements and renewals',
                'priority' => 'medium',
                'estimated_time' => '20 min'
            ],
            'update_unit_status' => [
                'title' => 'Update Unit Status',
                'description' => 'Verify and update unit availability status',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ],
            'file_organize_documents' => [
                'title' => 'File and Organize Documents',
                'description' => 'File and organize important documents',
                'priority' => 'medium',
                'estimated_time' => '15 min'
            ],
            'schedule_appointments' => [
                'title' => 'Schedule Appointments',
                'description' => 'Schedule viewings, maintenance visits, and meetings',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ]
        ]
    ],
    'afternoon_wrapup' => [
        'title' => '🌆 4:00 PM - 5:00 PM: End-of-Day Wrap-up',
        'tasks' => [
            'complete_daily_checklist' => [
                'title' => 'Complete Daily Checklist',
                'description' => 'Mark finished tasks and review completed work',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ],
            'prepare_handover_notes' => [
                'title' => 'Prepare Handover Notes',
                'description' => 'Document any issues for next shift or tomorrow',
                'priority' => 'medium',
                'estimated_time' => '10 min'
            ],
            'security_check' => [
                'title' => 'Security Check',
                'description' => 'Ensure all common areas are secure and locked',
                'priority' => 'high',
                'estimated_time' => '15 min'
            ],
            'backup_important_data' => [
                'title' => 'Backup Important Data',
                'description' => 'Ensure all important documents are saved and backed up',
                'priority' => 'medium',
                'estimated_time' => '5 min'
            ],
            'review_tomorrow_schedule' => [
                'title' => 'Review Tomorrow\'s Schedule',
                'description' => 'Review tomorrow\'s schedule and prepare materials',
                'priority' => 'medium',
                'estimated_time' => '15 min'
            ]
        ]
    ],
    'weekly' => [
        'title' => '📅 Weekly Tasks (As Needed)',
        'tasks' => [
            'deep_clean_common_areas' => [
                'title' => 'Deep Clean Common Areas',
                'description' => 'Coordinate thorough cleaning of lobbies, hallways, etc.',
                'priority' => 'medium',
                'estimated_time' => '2 hours'
            ],
            'review_lease_renewals' => [
                'title' => 'Review Upcoming Lease Renewals',
                'description' => 'Contact tenants with leases expiring in 60-90 days',
                'priority' => 'high',
                'estimated_time' => '1 hour'
            ],
            'inventory_supplies' => [
                'title' => 'Inventory Supplies',
                'description' => 'Check and reorder maintenance and office supplies',
                'priority' => 'low',
                'estimated_time' => '30 min'
            ],
            'review_vendor_contracts' => [
                'title' => 'Review Vendor Contracts',
                'description' => 'Check maintenance contracts and service agreements',
                'priority' => 'low',
                'estimated_time' => '45 min'
            ],
            'tenant_satisfaction_survey' => [
                'title' => 'Tenant Satisfaction Follow-up',
                'description' => 'Contact tenants for feedback and address concerns',
                'priority' => 'medium',
                'estimated_time' => '1 hour'
            ]
        ]
    ],
    'monthly' => [
        'title' => '📊 Monthly Tasks (Specific Days)',
        'tasks' => [
            'water_meter_readings' => [
                'title' => 'Water Meter Readings (6th of month)',
                'description' => 'Collect water meter readings from all units',
                'priority' => 'high',
                'estimated_time' => '2-3 hours'
            ],
            'generate_monthly_reports' => [
                'title' => 'Generate Monthly Reports',
                'description' => 'Prepare occupancy, financial, and maintenance reports',
                'priority' => 'high',
                'estimated_time' => '2 hours'
            ],
            'review_budget_variance' => [
                'title' => 'Review Budget Variance',
                'description' => 'Compare actual vs budgeted expenses',
                'priority' => 'medium',
                'estimated_time' => '1 hour'
            ],
            'update_emergency_contacts' => [
                'title' => 'Update Emergency Contacts',
                'description' => 'Verify tenant emergency contact information',
                'priority' => 'low',
                'estimated_time' => '45 min'
            ],
            'property_safety_inspection' => [
                'title' => 'Property Safety Inspection',
                'description' => 'Check fire safety equipment, emergency exits, etc.',
                'priority' => 'high',
                'estimated_time' => '1.5 hours'
            ]
        ]
    ]
];

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../app/views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto">
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-check2-square mr-2 text-primary-600"></i>
                        Daily Checklist
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">
                        8:00 AM - 5:00 PM Staff Daily Task Management System
                    </p>
                </div>
                <div class="mt-2 lg:mt-0 flex items-center space-x-2">
                    <a href="staff_daily_checklist_guide.php" class="inline-flex items-center px-3 py-1.5 bg-green-600 text-white rounded-lg hover:bg-green-700 text-sm font-medium">
                        <i class="bi bi-book mr-1"></i>View Guide
                    </a>
                    <input type="date" id="dateSelector" value="<?php echo $selectedDate; ?>" 
                           class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                           onchange="window.location.href='?date=' + this.value">
                    <?php if (!$isToday): ?>
                        <a href="staff_daily_checklist.php" class="inline-flex items-center px-3 py-1.5 bg-primary-600 text-white rounded-lg hover:bg-primary-700 text-sm font-medium">
                            <i class="bi bi-calendar-day mr-1"></i>Today
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
        
        <!-- Dashboard Stats (Today Only) -->
        <?php if ($isToday && !empty($stats)): ?>
        <div class="px-4 mb-4">
            <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                    <div class="flex items-center">
                        <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-credit-card text-yellow-600"></i>
                        </div>
                        <div>
                            <div class="text-lg font-bold text-gray-900"><?php echo $stats['pending_payments']; ?></div>
                            <div class="text-xs text-gray-500">Pending Payments</div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                    <div class="flex items-center">
                        <div class="w-8 h-8 bg-red-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-exclamation-triangle text-red-600"></i>
                        </div>
                        <div>
                            <div class="text-lg font-bold text-gray-900"><?php echo $stats['overdue_invoices']; ?></div>
                            <div class="text-xs text-gray-500">Overdue Invoices</div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                    <div class="flex items-center">
                        <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-people text-blue-600"></i>
                        </div>
                        <div>
                            <div class="text-lg font-bold text-gray-900"><?php echo $stats['active_transients']; ?></div>
                            <div class="text-xs text-gray-500">Active Guests</div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                    <div class="flex items-center">
                        <div class="w-8 h-8 bg-orange-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-tools text-orange-600"></i>
                        </div>
                        <div>
                            <div class="text-lg font-bold text-gray-900"><?php echo $stats['maintenance_requests']; ?></div>
                            <div class="text-xs text-gray-500">Maintenance</div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-3">
                    <div class="flex items-center">
                        <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center mr-3">
                            <i class="bi bi-calendar-x text-purple-600"></i>
                        </div>
                        <div>
                            <div class="text-lg font-bold text-gray-900"><?php echo $stats['expiring_leases']; ?></div>
                            <div class="text-xs text-gray-500">Expiring Soon</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Main Content -->
        <div class="px-4 pb-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                
                <!-- Checklist Tasks -->
                <div class="lg:col-span-2 space-y-4">
                    <?php foreach ($checklistTasks as $categoryKey => $category): ?>
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                            <div class="px-4 py-3 border-b border-gray-200">
                                <h3 class="text-base font-semibold text-gray-900"><?php echo $category['title']; ?></h3>
                            </div>
                            <div class="p-4">
                                <div class="space-y-3">
                                    <?php foreach ($category['tasks'] as $taskKey => $task): ?>
                                        <?php 
                                        $taskId = $categoryKey . '_' . $taskKey;
                                        $isCompleted = isset($completed[$taskId]);
                                        $priorityColors = [
                                            'low' => 'text-gray-500',
                                            'medium' => 'text-blue-500',
                                            'high' => 'text-orange-500',
                                            'urgent' => 'text-red-500'
                                        ];
                                        ?>
                                        <div class="flex items-start space-x-3 p-3 rounded-lg border <?php echo $isCompleted ? 'bg-green-50 border-green-200' : ($categoryKey === 'lunch_break' ? 'bg-yellow-50 border-yellow-200' : 'bg-gray-50 border-gray-200'); ?>">
                                            <div class="flex-shrink-0 mt-1">
                                                <?php if ($isCompleted): ?>
                                                    <button onclick="unmarkTask('<?php echo $taskId; ?>')" 
                                                            class="w-5 h-5 bg-green-500 text-white rounded flex items-center justify-center hover:bg-green-600 transition-colors">
                                                        <i class="bi bi-check text-xs"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button onclick="markTaskComplete('<?php echo $taskId; ?>', '<?php echo addslashes($task['title']); ?>')" 
                                                            class="w-5 h-5 border-2 border-gray-300 rounded hover:border-green-500 transition-colors"></button>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <div class="flex items-center justify-between">
                                                    <h4 class="text-sm font-medium <?php echo $isCompleted ? 'text-green-800 line-through' : 'text-gray-900'; ?>">
                                                        <?php echo htmlspecialchars($task['title']); ?>
                                                    </h4>
                                                    <div class="flex items-center space-x-2 text-xs">
                                                        <span class="<?php echo $priorityColors[$task['priority']]; ?>">
                                                            <i class="bi bi-flag-fill"></i>
                                                        </span>
                                                        <span class="text-gray-500"><?php echo $task['estimated_time']; ?></span>
                                                    </div>
                                                </div>
                                                <p class="text-xs text-gray-600 mt-1"><?php echo htmlspecialchars($task['description']); ?></p>
                                                <?php if ($isCompleted && !empty($completed[$taskId])): ?>
                                                    <div class="mt-2 p-2 bg-green-100 rounded text-xs text-green-800">
                                                        <strong>Note:</strong> <?php echo htmlspecialchars($completed[$taskId]); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Sidebar -->
                <div class="space-y-4">
                    
                    <!-- Progress Summary -->
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                        <div class="px-4 py-3 border-b border-gray-200">
                            <h3 class="text-base font-semibold text-gray-900 flex items-center">
                                <i class="bi bi-graph-up text-primary-600 mr-2"></i>
                                Progress Summary
                            </h3>
                        </div>
                        <div class="p-4">
                            <?php
                            $totalTasks = 0;
                            $completedCount = 0;
                            foreach ($checklistTasks as $categoryKey => $category) {
                                foreach ($category['tasks'] as $taskKey => $task) {
                                    $totalTasks++;
                                    $taskId = $categoryKey . '_' . $taskKey;
                                    if (isset($completed[$taskId])) {
                                        $completedCount++;
                                    }
                                }
                            }
                            $progressPercent = $totalTasks > 0 ? round(($completedCount / $totalTasks) * 100) : 0;
                            ?>
                            <div class="text-center mb-4">
                                <div class="text-3xl font-bold text-primary-600"><?php echo $progressPercent; ?>%</div>
                                <div class="text-sm text-gray-600"><?php echo $completedCount; ?> of <?php echo $totalTasks; ?> tasks completed</div>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-primary-600 h-2 rounded-full transition-all duration-300" style="width: <?php echo $progressPercent; ?>%"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                        <div class="px-4 py-3 border-b border-gray-200">
                            <h3 class="text-base font-semibold text-gray-900 flex items-center">
                                <i class="bi bi-lightning text-yellow-600 mr-2"></i>
                                Quick Actions
                            </h3>
                        </div>
                        <div class="p-4 space-y-2">
                            <a href="payment_submissions.php" class="block w-full text-left px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                                <i class="bi bi-credit-card mr-2 text-blue-500"></i>Review Payments
                            </a>
                            <a href="maintenance.php" class="block w-full text-left px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                                <i class="bi bi-tools mr-2 text-orange-500"></i>Maintenance Requests
                            </a>
                            <a href="transient_management.php" class="block w-full text-left px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                                <i class="bi bi-people mr-2 text-green-500"></i>Transient Management
                            </a>
                            <a href="invoices.php" class="block w-full text-left px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                                <i class="bi bi-receipt mr-2 text-purple-500"></i>Invoice Management
                            </a>
                            <a href="tenants_management.php" class="block w-full text-left px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 rounded-lg transition-colors">
                                <i class="bi bi-person mr-2 text-indigo-500"></i>Tenant Management
                            </a>
                        </div>
                    </div>
                    
                    <!-- Daily Notes -->
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                        <div class="px-4 py-3 border-b border-gray-200">
                            <h3 class="text-base font-semibold text-gray-900 flex items-center">
                                <i class="bi bi-journal-text text-green-600 mr-2"></i>
                                Daily Notes
                            </h3>
                        </div>
                        <div class="p-4">
                            <!-- Add Note Form -->
                            <form method="POST" class="mb-4">
                                <input type="hidden" name="action" value="add_note">
                                <div class="space-y-2">
                                    <select name="category" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                                        <option value="general">General</option>
                                        <option value="maintenance">Maintenance</option>
                                        <option value="tenant">Tenant Issue</option>
                                        <option value="payment">Payment</option>
                                        <option value="reminder">Reminder</option>
                                    </select>
                                    <textarea name="note" placeholder="Add a note..." 
                                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500" 
                                              rows="3" required></textarea>
                                    <div class="flex items-center justify-between">
                                        <select name="priority" class="px-2 py-1 border border-gray-300 rounded text-xs">
                                            <option value="normal">Normal</option>
                                            <option value="high">High</option>
                                            <option value="urgent">Urgent</option>
                                        </select>
                                        <button type="submit" class="px-3 py-1 bg-primary-600 text-white rounded text-xs hover:bg-primary-700">
                                            Add Note
                                        </button>
                                    </div>
                                </div>
                            </form>
                            
                            <!-- Recent Notes -->
                            <div class="space-y-2 max-h-64 overflow-y-auto">
                                <?php if (empty($recentNotes)): ?>
                                    <p class="text-sm text-gray-500 text-center py-4">No notes for this date</p>
                                <?php else: ?>
                                    <?php foreach ($recentNotes as $note): ?>
                                        <div class="p-2 bg-gray-50 rounded-lg">
                                            <div class="flex items-center justify-between mb-1">
                                                <span class="text-xs font-medium text-gray-600"><?php echo ucfirst($note['category']); ?></span>
                                                <div class="flex items-center space-x-1">
                                                    <?php if ($note['priority'] === 'high'): ?>
                                                        <i class="bi bi-flag-fill text-orange-500 text-xs"></i>
                                                    <?php elseif ($note['priority'] === 'urgent'): ?>
                                                        <i class="bi bi-flag-fill text-red-500 text-xs"></i>
                                                    <?php endif; ?>
                                                    <span class="text-xs text-gray-500"><?php echo date('H:i', strtotime($note['created_at'])); ?></span>
                                                </div>
                                            </div>
                                            <p class="text-sm text-gray-800"><?php echo htmlspecialchars($note['note']); ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Task Completion Modal -->
<div class="modal fade" id="taskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Mark Task Complete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="mark_task_complete">
                    <input type="hidden" name="task_id" id="modalTaskId">
                    <input type="hidden" name="date" value="<?php echo $selectedDate; ?>">
                    
                    <div class="mb-3">
                        <label class="form-label">Task</label>
                        <div id="modalTaskTitle" class="form-control-plaintext"></div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="modalNotes" class="form-label">Notes (Optional)</label>
                        <textarea class="form-control" id="modalNotes" name="notes" rows="3" 
                                  placeholder="Add any notes about completing this task..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Mark Complete</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function markTaskComplete(taskId, taskTitle) {
    document.getElementById('modalTaskId').value = taskId;
    document.getElementById('modalTaskTitle').textContent = taskTitle;
    document.getElementById('modalNotes').value = '';
    
    const modal = new bootstrap.Modal(document.getElementById('taskModal'));
    modal.show();
}

function unmarkTask(taskId) {
    if (confirm('Are you sure you want to unmark this task?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="unmark_task">
            <input type="hidden" name="task_id" value="${taskId}">
            <input type="hidden" name="date" value="<?php echo $selectedDate; ?>">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Auto-save notes
let noteTimeout;
function autoSaveNote() {
    clearTimeout(noteTimeout);
    noteTimeout = setTimeout(() => {
        // Could implement auto-save functionality here
    }, 2000);
}
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
