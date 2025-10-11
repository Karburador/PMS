<?php
/**
 * eLease - Tenant FAQ
 * Frequently Asked Questions for Tenants
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Frequently Asked Questions';

include __DIR__ . '/../app/views/header.php';
?>

<div class="container mx-auto px-4 py-6" x-data="faqApp()">
    <!-- Dashboard Header -->
    <div class="mb-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                    <i class="bi bi-question-circle mr-2 text-blue-600"></i>Frequently Asked Questions
                </h1>
                <p class="mt-2 text-sm text-gray-600">Find answers to common questions and helpful information for tenants</p>
            </div>
        </div>
    </div>
    
    <?php displayFlashMessage(); ?>
            
    <!-- FAQ Search and Filters -->
    <div class="mb-6">
        <!-- Search Bar -->
        <div class="mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="p-4">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="bi bi-search text-gray-400"></i>
                        </div>
                        <input type="text" 
                               x-model="searchTerm"
                               @input="performSearch()"
                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm" 
                               placeholder="Search FAQ topics...">
                        <button x-show="searchTerm" 
                                @click="clearSearch()"
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600">
                            <i class="bi bi-x-circle"></i>
                        </button>
                    </div>
                    <div x-show="searchResults > 0" class="mt-2 text-sm text-gray-500">
                        <span x-text="searchResults"></span> results found
                    </div>
                </div>
            </div>
        </div>
        
        <!-- FAQ Categories -->
        <div class="mb-6">
            <div class="flex flex-wrap gap-2">
                <button type="button" 
                        @click="filterByCategory('all')"
                        :class="activeCategory === 'all' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300'"
                        class="inline-flex items-center px-4 py-2 border text-sm font-medium rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-grid-3x3-gap mr-2"></i>All Topics
                </button>
                <button type="button" 
                        @click="filterByCategory('account')"
                        :class="activeCategory === 'account' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300'"
                        class="inline-flex items-center px-4 py-2 border text-sm font-medium rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-person-circle mr-2"></i>Account & Login
                </button>
                <button type="button" 
                        @click="filterByCategory('payments')"
                        :class="activeCategory === 'payments' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300'"
                        class="inline-flex items-center px-4 py-2 border text-sm font-medium rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-credit-card mr-2"></i>Payments & Billing
                </button>
                <button type="button" 
                        @click="filterByCategory('maintenance')"
                        :class="activeCategory === 'maintenance' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300'"
                        class="inline-flex items-center px-4 py-2 border text-sm font-medium rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-tools mr-2"></i>Maintenance
                </button>
                <button type="button" 
                        @click="filterByCategory('lease')"
                        :class="activeCategory === 'lease' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300'"
                        class="inline-flex items-center px-4 py-2 border text-sm font-medium rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-file-earmark-text mr-2"></i>Lease & Rental
                </button>
                <button type="button" 
                        @click="filterByCategory('utilities')"
                        :class="activeCategory === 'utilities' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300'"
                        class="inline-flex items-center px-4 py-2 border text-sm font-medium rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-droplet mr-2"></i>Utilities
                </button>
                <button type="button" 
                        @click="filterByCategory('general')"
                        :class="activeCategory === 'general' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300'"
                        class="inline-flex items-center px-4 py-2 border text-sm font-medium rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                    <i class="bi bi-question-circle mr-2"></i>General
                </button>
            </div>
        </div>
            
        <!-- FAQ Accordion -->
        <div class="space-y-4" id="faqAccordion">
            
            <!-- Account & Login Category -->
            <div class="faq-item" data-category="account" x-show="shouldShow('account')">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <button @click="toggleFaq('faq1')" 
                            class="w-full text-left flex items-center justify-between p-4 hover:bg-gray-50 focus:outline-none focus:bg-gray-50 transition-colors">
                        <span class="flex items-center text-sm font-medium text-gray-900">
                            <i class="bi bi-person-circle mr-3 text-blue-600"></i>How do I log into my tenant account?
                        </span>
                        <i class="bi bi-chevron-down transition-transform duration-200" 
                           :class="{ 'rotate-180': openFaqs.faq1 }"></i>
                    </button>
                    <div x-show="openFaqs.faq1" 
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 transform scale-95"
                         x-transition:enter-end="opacity-100 transform scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 transform scale-100"
                         x-transition:leave-end="opacity-0 transform scale-95"
                         class="px-4 pb-4 text-sm text-gray-700 border-t border-gray-100">
                        <div class="pt-4">
                            <p class="mb-3">To log into your tenant account:</p>
                            <ol class="list-decimal list-inside space-y-2 mb-4">
                                <li>Go to the login page</li>
                                <li>Enter your email address (the one provided when your account was created)</li>
                                <li>Enter your password (sent to you via email when your account was created)</li>
                                <li>Click "Sign In"</li>
                            </ol>
                            <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                                <p class="text-sm"><strong>Note:</strong> All tenant accounts use secure auto-generated passwords that are sent via email. If you've forgotten your password, use the "Forgot Password" link on the login page.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="faq-item" data-category="account" x-show="shouldShow('account')">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <button @click="toggleFaq('faq2')" 
                            class="w-full text-left flex items-center justify-between p-4 hover:bg-gray-50 focus:outline-none focus:bg-gray-50 transition-colors">
                        <span class="flex items-center text-sm font-medium text-gray-900">
                            <i class="bi bi-key mr-3 text-blue-600"></i>How do I change my password?
                        </span>
                        <i class="bi bi-chevron-down transition-transform duration-200" 
                           :class="{ 'rotate-180': openFaqs.faq2 }"></i>
                    </button>
                    <div x-show="openFaqs.faq2" 
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 transform scale-95"
                         x-transition:enter-end="opacity-100 transform scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 transform scale-100"
                         x-transition:leave-end="opacity-0 transform scale-95"
                         class="px-4 pb-4 text-sm text-gray-700 border-t border-gray-100">
                        <div class="pt-4">
                            <p class="mb-3">To change your password:</p>
                            <ol class="list-decimal list-inside space-y-2 mb-4">
                                <li>Log into your account</li>
                                <li>Go to your Profile page</li>
                                <li>Click on "Change Password"</li>
                                <li>Enter your current password and new password</li>
                                <li>Click "Update Password"</li>
                            </ol>
                            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3">
                                <p class="text-sm">If you've forgotten your current password, you can use the "Forgot Password" option on the login page to reset it.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="faq-item" data-category="account" x-show="shouldShow('account')">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <button @click="toggleFaq('faq3')" 
                            class="w-full text-left flex items-center justify-between p-4 hover:bg-gray-50 focus:outline-none focus:bg-gray-50 transition-colors">
                        <span class="flex items-center text-sm font-medium text-gray-900">
                            <i class="bi bi-person-gear mr-3 text-blue-600"></i>How do I update my contact information?
                        </span>
                        <i class="bi bi-chevron-down transition-transform duration-200" 
                           :class="{ 'rotate-180': openFaqs.faq3 }"></i>
                    </button>
                    <div x-show="openFaqs.faq3" 
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 transform scale-95"
                         x-transition:enter-end="opacity-100 transform scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 transform scale-100"
                         x-transition:leave-end="opacity-0 transform scale-95"
                         class="px-4 pb-4 text-sm text-gray-700 border-t border-gray-100">
                        <div class="pt-4">
                            <p class="mb-3">Profile changes are managed by the administrator. To update your contact information:</p>
                            <ol class="list-decimal list-inside space-y-2 mb-4">
                                <li>Contact the property management office</li>
                                <li>Request the specific changes you need (phone number, emergency contact, etc.)</li>
                                <li>Provide any required documentation</li>
                                <li>The administrator will update your profile</li>
                                <li>Changes will be reflected in your Profile section</li>
                            </ol>
                            <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                                <p class="text-sm"><strong>Note:</strong> All profile changes including email address, phone number, and personal details require administrative approval and processing.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payments & Billing Category -->
            <div class="faq-item" data-category="payments" x-show="shouldShow('payments')">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <button @click="toggleFaq('faq4')" 
                            class="w-full text-left flex items-center justify-between p-4 hover:bg-gray-50 focus:outline-none focus:bg-gray-50 transition-colors">
                        <span class="flex items-center text-sm font-medium text-gray-900">
                            <i class="bi bi-credit-card mr-3 text-green-600"></i>How do I pay my rent and utilities?
                        </span>
                        <i class="bi bi-chevron-down transition-transform duration-200" 
                           :class="{ 'rotate-180': openFaqs.faq4 }"></i>
                    </button>
                    <div x-show="openFaqs.faq4" 
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 transform scale-95"
                         x-transition:enter-end="opacity-100 transform scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 transform scale-100"
                         x-transition:leave-end="opacity-0 transform scale-95"
                         class="px-4 pb-4 text-sm text-gray-700 border-t border-gray-100">
                        <div class="pt-4">
                            <p class="mb-3">Currently, the system supports the following payment methods:</p>
                            <ul class="list-disc list-inside space-y-2 mb-4">
                                <li><strong>Cash Payment:</strong> Visit the property management office during business hours (Monday-Friday, 9:00 AM - 5:00 PM)</li>
                                <li><strong>GCash Payment:</strong> Use the GCash QR code provided in the Make Payment section</li>
                            </ul>
                            <div class="bg-green-50 border border-green-200 rounded-lg p-3 mb-3">
                                <p class="text-sm"><strong>Important:</strong> After making any payment, please notify the administration with your transaction details. Payments will be reflected in your account within 24 hours after verification.</p>
                            </div>
                            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3">
                                <p class="text-sm"><strong>Note:</strong> The system currently displays payment instructions and outstanding invoices, but payments are recorded by administrative staff after verification.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
                
    <div class="faq-item" data-category="payments">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse5">
                    <span class="flex items-center">
                        <i class="bi bi-calendar-event mr-1 text-xs"></i>When is rent due each month?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse5" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p><strong>Rent invoices are typically generated on the 1st of each month.</strong></p>
                    <p>Key billing dates (as configured in the system):</p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li><strong>Rent Billing Day:</strong> 1st of each month</li>
                        <li><strong>Water Billing Day:</strong> 14th of each month (based on meter readings)</li>
                        <li><strong>Water Rate:</strong> ₱80.00 per cubic meter</li>
                    </ul>
                    <p class="mt-2"><strong>Note:</strong> Actual due dates and payment terms may vary based on your specific lease agreement. Check your invoices for exact due dates and payment terms.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="payments">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse6">
                    <span class="flex items-center">
                        <i class="bi bi-receipt mr-1 text-xs"></i>How do I view my invoices and payment history?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse6" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p>You can access your financial information through several sections:</p>
                    <ol class="list-decimal list-inside mt-1 space-y-1">
                        <li><strong>Dashboard:</strong> Shows recent invoices and payment summary</li>
                        <li><strong>My Invoices:</strong> Lists all invoices (paid, unpaid, partial) with details</li>
                        <li><strong>Make Payment:</strong> Shows outstanding invoices that need payment</li>
                        <li><strong>Payment History:</strong> Complete ledger of all payments made</li>
                    </ol>
                    <p class="mt-2"><strong>Available Features:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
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
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse7">
                    <span class="flex items-center">
                        <i class="bi bi-droplet mr-1 text-xs"></i>How is water billing calculated?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse7" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p>Water billing is calculated as follows:</p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li><strong>Rate:</strong> ₱80.00 per cubic meter</li>
                        <li><strong>Reading Date:</strong> 14th of each month</li>
                        <li><strong>Calculation:</strong> (Current Reading - Previous Reading) × ₱80.00</li>
                        <li><strong>Billing:</strong> Appears on your next monthly invoice</li>
                    </ul>
                    <p class="mt-2"><strong>Tips to reduce water costs:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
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
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse8">
                    <span class="flex items-center">
                        <i class="bi bi-tools mr-1 text-xs"></i>How do I submit a maintenance request?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse8" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p>To submit a maintenance request through the system:</p>
                    <ol class="list-decimal list-inside mt-1 space-y-1">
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
                    <p class="mt-2"><strong>After submission:</strong> You'll receive a confirmation and can track the status of your request in the same Maintenance section.</p>
                    <p class="mt-2"><strong>For true emergencies:</strong> Contact the office directly for immediate assistance.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="maintenance">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse9">
                    <span class="flex items-center">
                        <i class="bi bi-clock mr-1 text-xs"></i>How can I track my maintenance requests?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse9" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p>You can track your maintenance requests through the Maintenance section:</p>
                    <ol class="list-decimal list-inside mt-1 space-y-1">
                        <li>Go to the Maintenance section in your tenant portal</li>
                        <li>View all your submitted requests in the table</li>
                        <li>Check the status of each request (Open, In Progress, Completed, etc.)</li>
                        <li>See when each request was submitted</li>
                        <li>View any comments or updates from maintenance staff</li>
                    </ol>
                    <p class="mt-2"><strong>Request Statuses:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li><strong>Open:</strong> Request received and pending review</li>
                        <li><strong>In Progress:</strong> Work has begun on your request</li>
                        <li><strong>Completed:</strong> Issue has been resolved</li>
                    </ul>
                    <p class="mt-2"><strong>Priority Levels Available:</strong> Normal, High, Emergency</p>
                </div>
            </div>
        </div>
    </div>
                
    <!-- Lease & Rental Category -->
    <div class="faq-item" data-category="lease">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse10">
                    <span class="flex items-center">
                        <i class="bi bi-file-earmark-text mr-1 text-xs"></i>How do I request lease termination?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse10" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p>The system provides a dedicated lease termination request process:</p>
                    <ol class="list-decimal list-inside mt-1 space-y-1">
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
                    <p class="mt-2"><strong>After Submission:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li>Your request will be marked as "Pending" status</li>
                        <li>Only one pending request is allowed at a time</li>
                        <li>Property management will review and respond</li>
                        <li>You can view your request status in the same section</li>
                    </ul>
                    <p class="mt-2"><strong>Note:</strong> Check your lease agreement for required notice periods and terms.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="account">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse11">
                    <span class="flex items-center">
                        <i class="bi bi-people mr-1 text-xs"></i>How do I view or update my profile information?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse11" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p>You can view and manage your profile information in the Profile section:</p>
                    <p class="mt-2"><strong>Information Available:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li>Personal details (name, email, phone)</li>
                        <li>Unit assignment and rental information</li>
                        <li>Lease details (if active lease exists)</li>
                        <li>Companion information (people living with you)</li>
                    </ul>
                    <p class="mt-2"><strong>What You Can Do:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li>View your current unit and monthly rent</li>
                        <li>See lease start and end dates</li>
                        <li>Check companion details</li>
                        <li>View account status</li>
                    </ul>
                    <p class="mt-2"><strong>Note:</strong> For profile updates or changes, please contact the property management office as most profile changes require administrative approval.</p>
                </div>
            </div>
        </div>
    </div>
                
    <!-- General Category -->
    <div class="faq-item" data-category="general">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse12">
                    <span class="flex items-center">
                        <i class="bi bi-clock mr-1 text-xs"></i>What are the office hours?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse12" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p><strong>Property Management Office Hours:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li><strong>Monday - Friday:</strong> 8:00 AM - 5:00 PM</li>
                        <li><strong>Saturday:</strong> 9:00 AM - 1:00 PM</li>
                        <li><strong>Sunday:</strong> Closed</li>
                        <li><strong>Holidays:</strong> Closed</li>
                    </ul>
                    <p class="mt-2"><strong>Emergency Contact:</strong> For after-hours emergencies, call the emergency maintenance line provided in your lease agreement.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="general">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse13">
                    <span class="flex items-center">
                        <i class="bi bi-envelope mr-1 text-xs"></i>How do I contact property management?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse13" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p><strong>Contact Methods:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li><strong>Email:</strong> Use the contact form in your tenant portal</li>
                        <li><strong>Phone:</strong> Call during office hours</li>
                        <li><strong>In Person:</strong> Visit the office during business hours</li>
                        <li><strong>Maintenance:</strong> Submit requests through the online portal</li>
                    </ul>
                    <p class="mt-2"><strong>For fastest response:</strong> Use the online portal for non-emergency issues. This creates a ticket and ensures your request is tracked and addressed promptly.</p>
                </div>
            </div>
        </div>
    </div>
                
    <div class="faq-item" data-category="general">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse14">
                    <span class="flex items-center">
                        <i class="bi bi-shield-check mr-1 text-xs"></i>What security measures are in place?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse14" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p><strong>Security Features:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
                        <li>24/7 Security personnel</li>
                        <li>CCTV monitoring</li>
                        <li>Controlled access to building</li>
                        <li>Visitor registration system</li>
                        <li>Emergency communication systems</li>
                    </ul>
                    <p class="mt-2"><strong>Safety Tips:</strong></p>
                    <ul class="list-disc list-inside mt-1 space-y-1">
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
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <button class="w-full text-left flex items-center justify-between text-xs font-medium text-gray-900 hover:text-blue-600 focus:outline-none focus:text-blue-600" 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#collapse15">
                    <span class="flex items-center">
                        <i class="bi bi-question-circle mr-1 text-xs"></i>What if my question isn't answered here?
                    </span>
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
            </div>
            <div id="collapse15" class="collapse" data-bs-parent="#faqAccordion">
                <div class="px-3 py-2 text-xs text-gray-700">
                    <p>If you can't find the answer to your question:</p>
                    <ol class="list-decimal list-inside mt-1 space-y-1">
                        <li><strong>Contact Support:</strong> Reach out through your tenant portal</li>
                        <li><strong>Call the Office:</strong> Speak with a property manager during business hours</li>
                        <li><strong>Schedule a Meeting:</strong> Request an appointment for complex issues</li>
                        <li><strong>Check Your Lease:</strong> Many questions are answered in your lease agreement</li>
                    </ol>
                    <p class="mt-2">We're here to help! Don't hesitate to reach out with any questions or concerns.</p>
                </div>
            </div>
        </div>
    </div>
                
            </div>
            
            <!-- Contact Support Section -->
<div class="mt-8">
    <div class="bg-blue-600 rounded-lg shadow-sm">
        <div class="px-3 py-2">
            <h5 class="text-lg font-semibold text-white flex items-center">
                <i class="bi bi-headset mr-1 text-xs"></i>Still Need Help?
            </h5>
        </div>
        <div class="px-3 py-2 bg-white rounded-b-xl">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <h6 class="text-sm font-semibold text-gray-900 mb-2">Contact Property Management</h6>
                    <p class="text-sm text-gray-600 mb-3">Our team is here to assist you with any questions or concerns.</p>
                    <ul class="space-y-1 text-sm text-gray-600">
                        <li class="flex items-center">
                            <i class="bi bi-clock mr-1 text-xs text-blue-600"></i>Monday - Friday: 8:00 AM - 5:00 PM
                        </li>
                        <li class="flex items-center">
                            <i class="bi bi-clock mr-1 text-xs text-blue-600"></i>Saturday: 9:00 AM - 1:00 PM
                        </li>
                    </ul>
                </div>
                <div>
                    <h6 class="text-sm font-semibold text-gray-900 mb-2">Submit a Support Request</h6>
                    <p class="text-sm text-gray-600 mb-3">For non-emergency issues, submit a maintenance request through your tenant portal.</p>
                    <a href="<?php echo SITE_URL; ?>tenant_maintenance.php" class="inline-flex items-center px-4 py-2 border border-transparent text-xs font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="bi bi-plus-circle mr-1 text-xs"></i>Submit Maintenance Request
                            </a>
                        </div>
                    </div>
                </div>
    </div>
</div>


<!-- Alpine.js CDN -->
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>

<script>
function faqApp() {
    return {
        searchTerm: '',
        activeCategory: 'all',
        searchResults: 0,
        openFaqs: {
            faq1: false,
            faq2: false,
            faq3: false,
            faq4: false,
            faq5: false,
            faq6: false,
            faq7: false,
            faq8: false,
            faq9: false
        },
        
        init() {
            console.log('FAQ App initialized');
            
            // Auto-expand FAQ if URL has hash
            if (window.location.hash) {
                const targetId = window.location.hash.substring(1);
                if (this.openFaqs.hasOwnProperty(targetId)) {
                    this.openFaqs[targetId] = true;
                }
            }
            
            // Initialize with all FAQs visible
            this.filterByCategory('all');
        },
        
        toggleFaq(faqId) {
            this.openFaqs[faqId] = !this.openFaqs[faqId];
        },
        
        shouldShow(category) {
            // Always show if no search term and category matches
            if (!this.searchTerm && (this.activeCategory === 'all' || this.activeCategory === category)) {
                return true;
            }
            
            // If searching, check if this category should be visible
            if (this.searchTerm) {
                return this.activeCategory === 'all' || this.activeCategory === category;
            }
            
            return false;
        },
        
        performSearch() {
            if (!this.searchTerm) {
                this.searchResults = 0;
                this.filterByCategory(this.activeCategory);
                return;
            }
            
            const searchLower = this.searchTerm.toLowerCase();
            const faqItems = document.querySelectorAll('.faq-item');
            let visibleCount = 0;
            
            faqItems.forEach(item => {
                const text = item.textContent.toLowerCase();
                const category = item.dataset.category;
                
                if (this.activeCategory === 'all' || this.activeCategory === category) {
                    if (text.includes(searchLower)) {
                        item.style.display = 'block';
                        visibleCount++;
                    } else {
                        item.style.display = 'none';
                    }
                }
            });
            
            this.searchResults = visibleCount;
        },
        
        filterByCategory(category) {
            this.activeCategory = category;
            this.searchTerm = '';
            this.searchResults = 0;
            
            const faqItems = document.querySelectorAll('.faq-item');
            faqItems.forEach(item => {
                if (category === 'all' || item.dataset.category === category) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
            
            console.log('Filtered by category:', category);
        },
        
        clearSearch() {
            this.searchTerm = '';
            this.searchResults = 0;
            this.filterByCategory(this.activeCategory);
        }
    }
}
</script>

</div> <!-- Close container -->

<?php include __DIR__ . '/../app/views/footer.php'; ?>
