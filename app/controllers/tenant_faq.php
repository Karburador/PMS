<?php
/**
 * eLease - Tenant FAQ
 * Frequently Asked Questions for Tenants
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Frequently Asked Questions';

include __DIR__ . '/../views/header.php';
?>

<div class="container mx-auto px-6 py-8">
<!-- Dashboard Header -->
<div class="mb-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div>
            <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                <i class="bi bi-question-circle mr-2 text-blue-600"></i>Frequently Asked Questions
                    </h1>
            <p class="mt-1 text-sm text-gray-600">Common questions and helpful information for tenants</p>
        </div>
                </div>
            </div>
            
            <?php displayFlashMessage(); ?>
            
            <!-- FAQ Search -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="p-4">
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <i class="bi bi-search text-gray-400"></i>
                </div>
                <input type="text" 
                       class="w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500" 
                       id="faqSearch" 
                       placeholder="Search FAQ topics...">
            </div>
        </div>
                </div>
            </div>
            
            <!-- FAQ Categories -->
<div class="mb-4">
    <div class="flex flex-wrap gap-2">
        <button type="button" class="inline-flex items-center px-3 py-2 border border-blue-600 text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 active" data-category="all">All Topics</button>
        <button type="button" class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-category="account">Account & Login</button>
        <button type="button" class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-category="payments">Payments & Billing</button>
        <button type="button" class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-category="maintenance">Maintenance</button>
        <button type="button" class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-category="lease">Lease & Rental</button>
        <button type="button" class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" data-category="general">General</button>
                </div>
            </div>
            
            <!-- FAQ Accordion -->
<div class="space-y-3" id="faqAccordion">
                
                <!-- Account & Login Category -->
                <div class="faq-item" data-category="account">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse1">
                    <span class="flex items-center">
                        <i class="bi bi-person-circle mr-2"></i>How do I log into my tenant account?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                                </button>
                        </div>
                        <div id="collapse1" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                                <p>To log into your tenant account:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                                    <li>Go to the login page</li>
                                    <li>Enter your email address (the one provided when your account was created)</li>
                                    <li>Enter your password (sent to you via email when your account was created)</li>
                                    <li>Click "Sign In"</li>
                                </ol>
                    <p class="mt-3"><strong>Note:</strong> All tenant accounts use secure auto-generated passwords that are sent via email. If you've forgotten your password, use the "Forgot Password" link on the login page.</p>
                            </div>
                        </div>
                    </div>
                </div>
                
    <div class="faq-item" data-category="account">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse2">
                    <span class="flex items-center">
                        <i class="bi bi-key mr-2"></i>How do I change my password?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse2" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>To change your password:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                        <li>Log into your account</li>
                        <li>Go to your Profile page</li>
                        <li>Click on "Change Password"</li>
                        <li>Enter your current password and new password</li>
                        <li>Click "Update Password"</li>
                    </ol>
                    <p class="mt-3">If you've forgotten your current password, you can use the "Forgot Password" option on the login page to reset it.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="account">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse3">
                    <span class="flex items-center">
                        <i class="bi bi-person-gear mr-2"></i>How do I update my contact information?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse3" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>Profile changes are managed by the administrator. To update your contact information:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                        <li>Contact the property management office</li>
                        <li>Request the specific changes you need (phone number, emergency contact, etc.)</li>
                        <li>Provide any required documentation</li>
                        <li>The administrator will update your profile</li>
                        <li>Changes will be reflected in your Profile section</li>
                    </ol>
                    <p class="mt-3"><strong>Note:</strong> All profile changes including email address, phone number, and personal details require administrative approval and processing.</p>
                </div>
            </div>
        </div>
    </div>
                
    <!-- Payments & Billing Category -->
    <div class="faq-item" data-category="payments">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse4">
                    <span class="flex items-center">
                        <i class="bi bi-credit-card mr-2"></i>How do I pay my rent and utilities?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse4" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>Currently, the system supports the following payment methods:</p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li><strong>Cash Payment:</strong> Visit the property management office during business hours (Monday-Friday, 9:00 AM - 5:00 PM)</li>
                        <li><strong>GCash Payment:</strong> Use the GCash QR code provided in the Make Payment section</li>
                    </ul>
                    <p class="mt-3"><strong>Important:</strong> After making any payment, please notify the administration with your transaction details. Payments will be reflected in your account within 24 hours after verification.</p>
                    <p class="mt-2"><strong>Note:</strong> The system currently displays payment instructions and outstanding invoices, but payments are recorded by administrative staff after verification.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="payments">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse5">
                    <span class="flex items-center">
                        <i class="bi bi-calendar-event mr-2"></i>When is rent due each month?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse5" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p><strong>Rent invoices are typically generated on the 1st of each month.</strong></p>
                    <p>Key billing dates (as configured in the system):</p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li><strong>Rent Billing Day:</strong> 1st of each month</li>
                        <li><strong>Water Billing Day:</strong> 14th of each month (based on meter readings)</li>
                        <li><strong>Water Rate:</strong> ₱80.00 per cubic meter</li>
                    </ul>
                    <p class="mt-3"><strong>Note:</strong> Actual due dates and payment terms may vary based on your specific lease agreement. Check your invoices for exact due dates and payment terms.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="payments">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse6">
                    <span class="flex items-center">
                        <i class="bi bi-receipt mr-2"></i>How do I view my invoices and payment history?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse6" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>You can access your financial information through several sections:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                        <li><strong>Dashboard:</strong> Shows recent invoices and payment summary</li>
                        <li><strong>My Invoices:</strong> Lists all invoices (paid, unpaid, partial) with details</li>
                        <li><strong>Make Payment:</strong> Shows outstanding invoices that need payment</li>
                        <li><strong>Payment History:</strong> Complete ledger of all payments made</li>
                    </ol>
                    <p class="mt-3"><strong>Available Features:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li>View invoice details by clicking on any invoice</li>
                        <li>See payment status (Paid, Unpaid, Partial)</li>
                        <li>Track payment amounts and methods used</li>
                        <li>Monitor total balance due</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="payments">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse7">
                    <span class="flex items-center">
                        <i class="bi bi-droplet mr-2"></i>How is water billing calculated?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse7" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>Water billing is calculated as follows:</p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li><strong>Rate:</strong> ₱80.00 per cubic meter</li>
                        <li><strong>Reading Date:</strong> 14th of each month</li>
                        <li><strong>Calculation:</strong> (Current Reading - Previous Reading) × ₱80.00</li>
                        <li><strong>Billing:</strong> Appears on your next monthly invoice</li>
                    </ul>
                    <p class="mt-3"><strong>Tips to reduce water costs:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li>Check for leaks regularly</li>
                        <li>Use water-efficient appliances</li>
                        <li>Report any plumbing issues immediately</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
                
    <!-- Maintenance Category -->
    <div class="faq-item" data-category="maintenance">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse8">
                    <span class="flex items-center">
                        <i class="bi bi-tools mr-2"></i>How do I submit a maintenance request?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse8" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>To submit a maintenance request through the system:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                        <li>Log into your tenant account</li>
                        <li>Go to the Maintenance section in the sidebar</li>
                        <li>Click "Submit New Request" button</li>
                        <li>Fill in the required fields:
                            <ul class="list-disc list-inside mt-1 space-y-1 ml-4">
                                <li><strong>Title:</strong> Brief description of the issue</li>
                                <li><strong>Category:</strong> Select from dropdown (plumbing, electrical, etc.)</li>
                                <li><strong>Priority:</strong> Normal, High, or Emergency</li>
                                <li><strong>Description:</strong> Detailed explanation of the problem</li>
                            </ul>
                        </li>
                        <li>Submit the request</li>
                    </ol>
                    <p class="mt-3"><strong>After submission:</strong> You'll receive a confirmation and can track the status of your request in the same Maintenance section.</p>
                    <p class="mt-2"><strong>For true emergencies:</strong> Contact the office directly for immediate assistance.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="maintenance">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse9">
                    <span class="flex items-center">
                        <i class="bi bi-clock mr-2"></i>How can I track my maintenance requests?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse9" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>You can track your maintenance requests through the Maintenance section:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                        <li>Go to the Maintenance section in your tenant portal</li>
                        <li>View all your submitted requests in the table</li>
                        <li>Check the status of each request (Open, In Progress, Completed, etc.)</li>
                        <li>See when each request was submitted</li>
                        <li>View any comments or updates from maintenance staff</li>
                    </ol>
                    <p class="mt-3"><strong>Request Statuses:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li><strong>Open:</strong> Request received and pending review</li>
                        <li><strong>In Progress:</strong> Work has begun on your request</li>
                        <li><strong>Completed:</strong> Issue has been resolved</li>
                    </ul>
                    <p class="mt-3"><strong>Priority Levels Available:</strong> Normal, High, Emergency</p>
                </div>
            </div>
        </div>
    </div>
                
    <!-- Lease & Rental Category -->
    <div class="faq-item" data-category="lease">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse10">
                    <span class="flex items-center">
                        <i class="bi bi-file-earmark-text mr-2"></i>How do I request lease termination?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse10" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>The system provides a dedicated lease termination request process:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                        <li>Log into your tenant account</li>
                        <li>Go to the "Lease Termination" section in the sidebar</li>
                        <li>Fill out the termination request form with:
                            <ul class="list-disc list-inside mt-1 space-y-1 ml-4">
                                <li><strong>Preferred End Date:</strong> Your desired move-out date</li>
                                <li><strong>Reason:</strong> Explanation for termination (required)</li>
                            </ul>
                        </li>
                        <li>Submit the request</li>
                    </ol>
                    <p class="mt-3"><strong>After Submission:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li>Your request will be marked as "Pending" status</li>
                        <li>Only one pending request is allowed at a time</li>
                        <li>Property management will review and respond</li>
                        <li>You can view your request status in the same section</li>
                    </ul>
                    <p class="mt-3"><strong>Note:</strong> Check your lease agreement for required notice periods and terms.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="account">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse11">
                    <span class="flex items-center">
                        <i class="bi bi-people mr-2"></i>How do I view or update my profile information?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse11" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>You can view and manage your profile information in the Profile section:</p>
                    <p class="mt-2"><strong>Information Available:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li>Personal details (name, email, phone)</li>
                        <li>Unit assignment and rental information</li>
                        <li>Lease details (if active lease exists)</li>
                        <li>Companion information (people living with you)</li>
                    </ul>
                    <p class="mt-3"><strong>What You Can Do:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li>View your current unit and monthly rent</li>
                        <li>See lease start and end dates</li>
                        <li>Check companion details</li>
                        <li>View account status</li>
                    </ul>
                    <p class="mt-3"><strong>Note:</strong> For profile updates or changes, please contact the property management office as most profile changes require administrative approval.</p>
                </div>
            </div>
        </div>
    </div>
                
    <!-- General Category -->
    <div class="faq-item" data-category="general">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse12">
                    <span class="flex items-center">
                        <i class="bi bi-clock mr-2"></i>What are the office hours?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse12" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p><strong>Property Management Office Hours:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li><strong>Monday - Friday:</strong> 8:00 AM - 5:00 PM</li>
                        <li><strong>Saturday:</strong> 9:00 AM - 1:00 PM</li>
                        <li><strong>Sunday:</strong> Closed</li>
                        <li><strong>Holidays:</strong> Closed</li>
                    </ul>
                    <p class="mt-3"><strong>Emergency Contact:</strong> For after-hours emergencies, call the emergency maintenance line provided in your lease agreement.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="general">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse13">
                    <span class="flex items-center">
                        <i class="bi bi-envelope mr-2"></i>How do I contact property management?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse13" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p><strong>Contact Methods:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li><strong>Email:</strong> Use the contact form in your tenant portal</li>
                        <li><strong>Phone:</strong> Call during office hours</li>
                        <li><strong>In Person:</strong> Visit the office during business hours</li>
                        <li><strong>Maintenance:</strong> Submit requests through the online portal</li>
                    </ul>
                    <p class="mt-3"><strong>For fastest response:</strong> Use the online portal for non-emergency issues. This creates a ticket and ensures your request is tracked and addressed promptly.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="general">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse14">
                    <span class="flex items-center">
                        <i class="bi bi-shield-check mr-2"></i>What security measures are in place?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse14" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p><strong>Security Features:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li>24/7 Security personnel</li>
                        <li>CCTV monitoring</li>
                        <li>Controlled access to building</li>
                        <li>Visitor registration system</li>
                        <li>Emergency communication systems</li>
                    </ul>
                    <p class="mt-3"><strong>Safety Tips:</strong></p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        <li>Always lock your doors and windows</li>
                        <li>Report suspicious activities immediately</li>
                        <li>Don't let unknown persons into the building</li>
                        <li>Keep emergency numbers handy</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="general">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-sm font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse15">
                    <span class="flex items-center">
                        <i class="bi bi-question-circle mr-2"></i>What if my question isn't answered here?
                    </span>
                    <i class="bi bi-chevron-down transform transition-transform duration-200"></i>
                </button>
            </div>
            <div id="collapse15" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-4 py-3 text-sm text-gray-700">
                    <p>If you can't find the answer to your question:</p>
                    <ol class="list-decimal list-inside mt-2 space-y-1">
                        <li><strong>Contact Support:</strong> Reach out through your tenant portal</li>
                        <li><strong>Call the Office:</strong> Speak with a property manager during business hours</li>
                        <li><strong>Schedule a Meeting:</strong> Request an appointment for complex issues</li>
                        <li><strong>Check Your Lease:</strong> Many questions are answered in your lease agreement</li>
                    </ol>
                    <p class="mt-3">We're here to help! Don't hesitate to reach out with any questions or concerns.</p>
                </div>
            </div>
        </div>
    </div>
                
            </div>
            
            <!-- Contact Support Section -->
<div class="mt-8">
    <div class="bg-blue-600 rounded-xl shadow-sm">
        <div class="px-4 py-3">
            <h5 class="text-lg font-semibold text-white flex items-center">
                <i class="bi bi-headset mr-2"></i>Still Need Help?
            </h5>
        </div>
        <div class="px-4 py-3 bg-white rounded-b-xl">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <h6 class="text-sm font-semibold text-gray-900 mb-2">Contact Property Management</h6>
                    <p class="text-sm text-gray-600 mb-3">Our team is here to assist you with any questions or concerns.</p>
                    <ul class="space-y-1 text-sm text-gray-600">
                        <li class="flex items-center">
                            <i class="bi bi-clock mr-2 text-blue-600"></i>Monday - Friday: 8:00 AM - 5:00 PM
                        </li>
                        <li class="flex items-center">
                            <i class="bi bi-clock mr-2 text-blue-600"></i>Saturday: 9:00 AM - 1:00 PM
                        </li>
                    </ul>
                </div>
                <div>
                    <h6 class="text-sm font-semibold text-gray-900 mb-2">Submit a Support Request</h6>
                    <p class="text-sm text-gray-600 mb-3">For non-emergency issues, submit a maintenance request through your tenant portal.</p>
                    <a href="<?php echo SITE_URL; ?>tenant_maintenance.php" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="bi bi-plus-circle mr-1"></i>Submit Maintenance Request
                            </a>
                        </div>
                    </div>
                </div>
    </div>
</div>


<script>
$(document).ready(function() {
    // FAQ Search Functionality
    $('#faqSearch').on('keyup', function() {
        var searchTerm = $(this).val().toLowerCase();
        
        $('.faq-item').each(function() {
            var faqText = $(this).text().toLowerCase();
            if (faqText.includes(searchTerm)) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
        
        // If search is empty, show all items based on current category
        if (searchTerm === '') {
            var activeCategory = $('[data-category].active').data('category');
            filterByCategory(activeCategory);
        }
    });
    
    // Category Filtering
    $('[data-category]').on('click', function() {
        $('[data-category]').removeClass('active bg-blue-600 text-white').addClass('bg-white text-gray-700 border-gray-300');
        $(this).removeClass('bg-white text-gray-700 border-gray-300').addClass('active bg-blue-600 text-white border-blue-600');
        
        var category = $(this).data('category');
        filterByCategory(category);
        
        // Clear search when changing categories
        $('#faqSearch').val('');
    });
    
    function filterByCategory(category) {
        if (category === 'all') {
            $('.faq-item').show();
        } else {
            $('.faq-item').hide();
            $('.faq-item[data-category="' + category + '"]').show();
        }
    }
    
    // Auto-expand if URL has hash
    if (window.location.hash) {
        var target = $(window.location.hash);
        if (target.length) {
            target.addClass('show');
            $('html, body').animate({
                scrollTop: target.offset().top - 100
            }, 500);
        }
    }
});
</script>

<style>
/* Enhanced dropdown menu fixes */
.dropdown-menu {
    display: none !important;
    position: absolute !important;
    z-index: 1000 !important;
    min-width: 10rem !important;
    padding: 0.5rem 0 !important;
    margin: 0 !important;
    font-size: 1rem !important;
    color: #212529 !important;
    text-align: left !important;
    list-style: none !important;
    background-color: #fff !important;
    background-clip: padding-box !important;
    border: 1px solid rgba(0,0,0,.15) !important;
    border-radius: 0.375rem !important;
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,.175) !important;
}

.dropdown-menu.show {
    display: block !important;
}

.dropdown-menu-end {
    right: 0 !important;
    left: auto !important;
}

.dropdown-item {
    display: block !important;
    width: 100% !important;
    padding: 0.25rem 1rem !important;
    clear: both !important;
    font-weight: 400 !important;
    color: #212529 !important;
    text-align: inherit !important;
    text-decoration: none !important;
    white-space: nowrap !important;
    background-color: transparent !important;
    border: 0 !important;
    cursor: pointer !important;
}

.dropdown-item:hover,
.dropdown-item:focus {
    color: #1e2125 !important;
    background-color: #e9ecef !important;
}

.dropdown-item.active,
.dropdown-item:active {
    color: #fff !important;
    text-decoration: none !important;
    background-color: #0d6efd !important;
}

/* Ensure dropdown buttons are clickable */
[data-bs-toggle="dropdown"] {
    cursor: pointer !important;
    pointer-events: auto !important;
}
</style>

<script>
// Simple dropdown fix - just make it work!
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Simple dropdown fix starting...');
    
    // Simple function to toggle dropdown
    function toggleDropdown(button, menu) {
        const isVisible = menu.style.display === 'block';
        
        // Close all other dropdowns
        document.querySelectorAll('.dropdown-menu').forEach(m => {
            m.style.display = 'none';
        });
        
        // Toggle current dropdown
        menu.style.display = isVisible ? 'none' : 'block';
        console.log(`Dropdown ${isVisible ? 'closed' : 'opened'}`);
    }
    
    // Setup notification dropdown
    const notificationBtn = document.getElementById('notificationsDropdown');
    const notificationMenu = notificationBtn?.nextElementSibling;
    
    if (notificationBtn && notificationMenu) {
        console.log('✅ Setting up notification dropdown');
        notificationBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(notificationBtn, notificationMenu);
        });
    }
    
    // Setup user dropdown
    const userBtn = document.getElementById('userDropdown');
    const userMenu = userBtn?.nextElementSibling;
    
    if (userBtn && userMenu) {
        console.log('✅ Setting up user dropdown');
        userBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleDropdown(userBtn, userMenu);
        });
    }
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.relative')) {
            document.querySelectorAll('.dropdown-menu').forEach(menu => {
                menu.style.display = 'none';
            });
        }
    });
    
    // Add simple CSS
    const style = document.createElement('style');
    style.textContent = `
        .dropdown-menu {
            display: none !important;
            position: absolute !important;
            z-index: 1000 !important;
            background: white !important;
            border: 1px solid #ddd !important;
            border-radius: 8px !important;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15) !important;
            min-width: 200px !important;
        }
        
        .dropdown-menu-end {
            right: 0 !important;
            left: auto !important;
        }
        
        [data-bs-toggle="dropdown"] {
            cursor: pointer !important;
        }
        
        .dropdown-menu a {
            display: block !important;
            padding: 8px 16px !important;
            color: #333 !important;
            text-decoration: none !important;
        }
        
        .dropdown-menu a:hover {
            background-color: #f5f5f5 !important;
        }
    `;
    document.head.appendChild(style);
    
    console.log('🎉 Simple dropdown fix complete!');
});
</script>

</div> <!-- Close container -->

<?php include __DIR__ . '/../views/footer.php'; ?>
