<?php
/**
 * Staff Daily Checklist Guide - 8 Hour Work Day
 * Comprehensive guide for property management staff daily tasks
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require staff or admin access
if (!isLoggedIn() || ($_SESSION['user_role'] !== 'staff' && $_SESSION['user_role'] !== 'admin')) {
    setFlashMessage('error', 'Access denied. Staff or admin privileges required.');
    redirect(SITE_URL . 'login.php');
}

$pageTitle = 'Daily Checklist Guide';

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
                        <i class="bi bi-book mr-2 text-primary-600"></i>
                        Daily Checklist Guide
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">
                        8-Hour Work Day Schedule for Property Management Staff
                    </p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <a href="staff_daily_checklist.php" class="inline-flex items-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 text-sm font-medium">
                        <i class="bi bi-check2-square mr-2"></i>
                        Go to Checklist
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="px-4 py-6">
            
            <!-- Introduction -->
            <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl p-6 mb-6 border border-blue-200">
                <div class="flex items-start">
                    <div class="flex-shrink-0">
                        <i class="bi bi-info-circle text-2xl text-blue-600"></i>
                    </div>
                    <div class="ml-4">
                        <h2 class="text-lg font-semibold text-blue-900 mb-2">8-Hour Daily Work Guide</h2>
                        <p class="text-blue-800 text-sm leading-relaxed">
                            This guide provides a structured 8-hour work schedule for property management staff. 
                            Each time block includes specific tasks with estimated durations to help you stay organized 
                            and ensure all critical property management functions are completed efficiently.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Time Schedule Overview -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4 flex items-center">
                        <i class="bi bi-clock mr-2 text-green-600"></i>
                        Morning Shift (8:00 AM - 12:00 PM)
                    </h3>
                    <div class="space-y-3">
                        <div class="flex items-center justify-between p-3 bg-green-50 rounded-lg">
                            <span class="text-sm font-medium text-green-800">8:00 - 9:00 AM</span>
                            <span class="text-xs text-green-600">System Review & Notifications</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-green-50 rounded-lg">
                            <span class="text-sm font-medium text-green-800">9:00 - 10:00 AM</span>
                            <span class="text-xs text-green-600">Payment Processing</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-green-50 rounded-lg">
                            <span class="text-sm font-medium text-green-800">10:00 - 11:00 AM</span>
                            <span class="text-xs text-green-600">Maintenance Coordination</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-green-50 rounded-lg">
                            <span class="text-sm font-medium text-green-800">11:00 - 12:00 PM</span>
                            <span class="text-xs text-green-600">Tenant Communication</span>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4 flex items-center">
                        <i class="bi bi-clock mr-2 text-orange-600"></i>
                        Afternoon Shift (1:00 PM - 5:00 PM)
                    </h3>
                    <div class="space-y-3">
                        <div class="flex items-center justify-between p-3 bg-orange-50 rounded-lg">
                            <span class="text-sm font-medium text-orange-800">1:00 - 2:00 PM</span>
                            <span class="text-xs text-orange-600">Property Inspection</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-orange-50 rounded-lg">
                            <span class="text-sm font-medium text-orange-800">2:00 - 3:00 PM</span>
                            <span class="text-xs text-orange-600">Financial Updates</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-orange-50 rounded-lg">
                            <span class="text-sm font-medium text-orange-800">3:00 - 4:00 PM</span>
                            <span class="text-xs text-orange-600">Administrative Tasks</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-orange-50 rounded-lg">
                            <span class="text-sm font-medium text-orange-800">4:00 - 5:00 PM</span>
                            <span class="text-xs text-orange-600">End-of-Day Wrap-up</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed Schedule -->
            <div class="space-y-6">
                
                <!-- 8:00 AM - 9:00 AM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-green-500 to-green-600 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-sunrise mr-2"></i>
                            8:00 AM - 9:00 AM: System Review & Notifications
                        </h3>
                        <p class="text-green-100 text-sm mt-1">Start your day with system checks and priority tasks</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-bell text-yellow-500 mr-2"></i>
                                    Priority Tasks (45 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Check system notifications and alerts (5 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Review overnight activities and emergency reports (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Check maintenance requests and prioritize urgent issues (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Verify transient guest check-ins/outs from previous night (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Review dashboard stats and key metrics (5 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-lightbulb text-blue-500 mr-2"></i>
                                    Tips & Best Practices
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Start with highest priority items first</li>
                                    <li>• Use the dashboard stats to identify urgent issues</li>
                                    <li>• Take notes on any critical issues that need follow-up</li>
                                    <li>• Check weather conditions for maintenance planning</li>
                                    <li>• Review any overnight security reports</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 9:00 AM - 10:00 AM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-credit-card mr-2"></i>
                            9:00 AM - 10:00 AM: Payment Processing
                        </h3>
                        <p class="text-blue-100 text-sm mt-1">Handle all payment-related tasks and financial updates</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-cash-stack text-green-500 mr-2"></i>
                                    Payment Tasks (50 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Process pending payment submissions from tenants (20 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Verify payment proofs and update tenant accounts (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Follow up on overdue invoices and send reminders (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Update financial records and reconcile accounts (5 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-shield-check text-purple-500 mr-2"></i>
                                    Quality Checks
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Verify all payment amounts match invoices</li>
                                    <li>• Check for duplicate payments</li>
                                    <li>• Ensure proper documentation is attached</li>
                                    <li>• Update tenant ledgers accurately</li>
                                    <li>• Flag any suspicious payment activities</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 10:00 AM - 11:00 AM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-orange-500 to-orange-600 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-tools mr-2"></i>
                            10:00 AM - 11:00 AM: Maintenance Coordination
                        </h3>
                        <p class="text-orange-100 text-sm mt-1">Coordinate maintenance work and property upkeep</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-wrench text-orange-500 mr-2"></i>
                                    Maintenance Tasks (55 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Review and prioritize maintenance requests (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Coordinate with contractors and maintenance staff (20 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Schedule maintenance appointments and follow-ups (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Update maintenance status and track progress (10 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-clipboard-check text-red-500 mr-2"></i>
                                    Safety & Compliance
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Ensure all work is properly authorized</li>
                                    <li>• Check contractor credentials and insurance</li>
                                    <li>• Verify safety protocols are followed</li>
                                    <li>• Document all maintenance activities</li>
                                    <li>• Follow up on emergency repairs immediately</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 11:00 AM - 12:00 PM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-people mr-2"></i>
                            11:00 AM - 12:00 PM: Tenant Communication
                        </h3>
                        <p class="text-purple-100 text-sm mt-1">Handle tenant inquiries, concerns, and communications</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-chat-dots text-purple-500 mr-2"></i>
                                    Communication Tasks (55 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Respond to tenant messages and concerns (25 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Process new tenant inquiries and schedule viewings (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Update tenant information and contact details (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Send important announcements and updates (5 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-heart text-pink-500 mr-2"></i>
                                    Customer Service
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Be professional and courteous in all communications</li>
                                    <li>• Respond to urgent issues within 2 hours</li>
                                    <li>• Document all tenant interactions</li>
                                    <li>• Follow up on previous issues</li>
                                    <li>• Maintain confidentiality of tenant information</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- LUNCH BREAK -->
                <div class="bg-gradient-to-r from-gray-100 to-gray-200 rounded-xl p-6 border border-gray-300">
                    <div class="text-center">
                        <h3 class="text-lg font-semibold text-gray-800 flex items-center justify-center">
                            <i class="bi bi-egg-fried mr-2 text-yellow-600"></i>
                            12:00 PM - 1:00 PM: LUNCH BREAK
                        </h3>
                        <p class="text-gray-600 text-sm mt-2">Take a well-deserved break! Rest and recharge for the afternoon.</p>
                    </div>
                </div>

                <!-- 1:00 PM - 2:00 PM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-indigo-500 to-indigo-600 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-eye mr-2"></i>
                            1:00 PM - 2:00 PM: Property Inspection
                        </h3>
                        <p class="text-indigo-100 text-sm mt-1">Conduct thorough property inspections and assessments</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-search text-indigo-500 mr-2"></i>
                                    Inspection Tasks (55 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Walk through common areas and check for issues (30 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Inspect building exterior and grounds (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Check security systems and access points (10 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-clipboard-data text-blue-500 mr-2"></i>
                                    Documentation
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Take photos of any issues found</li>
                                    <li>• Document maintenance needs</li>
                                    <li>• Note any safety concerns</li>
                                    <li>• Update property condition records</li>
                                    <li>• Report urgent issues immediately</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2:00 PM - 3:00 PM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-emerald-500 to-emerald-600 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-calculator mr-2"></i>
                            2:00 PM - 3:00 PM: Financial Updates
                        </h3>
                        <p class="text-emerald-100 text-sm mt-1">Update financial records and prepare reports</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-graph-up text-emerald-500 mr-2"></i>
                                    Financial Tasks (55 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Update tenant accounts and payment records (20 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Record daily income and expenses (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Prepare daily financial reports (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Reconcile bank deposits and payments (5 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-shield-lock text-green-500 mr-2"></i>
                                    Accuracy & Security
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Double-check all financial calculations</li>
                                    <li>• Ensure proper categorization of expenses</li>
                                    <li>• Verify all transactions are recorded</li>
                                    <li>• Maintain backup copies of financial data</li>
                                    <li>• Follow company financial policies</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3:00 PM - 4:00 PM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-pink-500 to-pink-600 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-file-text mr-2"></i>
                            3:00 PM - 4:00 PM: Administrative Tasks
                        </h3>
                        <p class="text-pink-100 text-sm mt-1">Handle paperwork, documentation, and administrative duties</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-folder text-pink-500 mr-2"></i>
                                    Admin Tasks (55 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Process lease documents and renewals (20 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Update unit status and availability (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>File and organize documents (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Schedule appointments and meetings (10 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-archive text-purple-500 mr-2"></i>
                                    Organization
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Keep all documents properly organized</li>
                                    <li>• Use consistent naming conventions</li>
                                    <li>• Maintain digital and physical backups</li>
                                    <li>• Update contact information regularly</li>
                                    <li>• Follow retention policies for documents</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4:00 PM - 5:00 PM -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="px-6 py-4 bg-gradient-to-r from-gray-600 to-gray-700 text-white rounded-t-xl">
                        <h3 class="text-lg font-semibold flex items-center">
                            <i class="bi bi-sunset mr-2"></i>
                            4:00 PM - 5:00 PM: End-of-Day Wrap-up
                        </h3>
                        <p class="text-gray-200 text-sm mt-1">Complete daily tasks and prepare for tomorrow</p>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-check2-all text-gray-500 mr-2"></i>
                                    Wrap-up Tasks (55 minutes)
                                </h4>
                                <ul class="space-y-2 text-sm">
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Complete daily checklist and mark finished tasks (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Prepare handover notes for next shift (10 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Security check and lock common areas (15 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Backup important data and documents (5 min)</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="bi bi-check-circle text-green-500 mr-2 mt-0.5"></i>
                                        <span>Review tomorrow's schedule and prepare materials (15 min)</span>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-3 flex items-center">
                                    <i class="bi bi-lightbulb text-yellow-500 mr-2"></i>
                                    Daily Reflection
                                </h4>
                                <ul class="space-y-2 text-sm text-gray-600">
                                    <li>• Review what was accomplished today</li>
                                    <li>• Note any issues that need follow-up</li>
                                    <li>• Identify areas for improvement</li>
                                    <li>• Plan priorities for tomorrow</li>
                                    <li>• Ensure all urgent matters are addressed</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Additional Resources -->
            <div class="mt-8 bg-white rounded-xl shadow-sm border border-gray-200">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                        <i class="bi bi-bookmark mr-2 text-blue-600"></i>
                        Additional Resources & Tips
                    </h3>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <h4 class="font-semibold text-gray-900 mb-3">Time Management Tips</h4>
                            <ul class="space-y-2 text-sm text-gray-600">
                                <li>• Use the 15-minute rule: if a task takes less than 15 minutes, do it immediately</li>
                                <li>• Batch similar tasks together for efficiency</li>
                                <li>• Set specific times for checking emails and messages</li>
                                <li>• Use the checklist system to stay organized</li>
                                <li>• Take short breaks between major tasks</li>
                            </ul>
                        </div>
                        <div>
                            <h4 class="font-semibold text-gray-900 mb-3">Emergency Procedures</h4>
                            <ul class="space-y-2 text-sm text-gray-600">
                                <li>• Always prioritize safety and security issues</li>
                                <li>• Have emergency contact numbers readily available</li>
                                <li>• Know the escalation procedures for urgent matters</li>
                                <li>• Document all emergency situations thoroughly</li>
                                <li>• Communicate with management about critical issues</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-8 flex flex-col sm:flex-row gap-4 justify-center">
                <a href="staff_daily_checklist.php" class="inline-flex items-center px-6 py-3 bg-primary-600 text-white rounded-lg hover:bg-primary-700 font-medium">
                    <i class="bi bi-check2-square mr-2"></i>
                    Start Today's Checklist
                </a>
                <button onclick="window.print()" class="inline-flex items-center px-6 py-3 bg-gray-600 text-white rounded-lg hover:bg-gray-700 font-medium">
                    <i class="bi bi-printer mr-2"></i>
                    Print Guide
                </button>
            </div>
        </div>
    </main>
</div>

<style>
@media print {
    .no-print { display: none !important; }
    body { background: white !important; }
    .bg-gray-50 { background: white !important; }
}
</style>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
