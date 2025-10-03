/**
 * eLease Custom JavaScript
 * Enhanced functionality and interactions
 */

// Global variables
let currentSearchTerm = '';
let currentPage = 1;
let itemsPerPage = 10;

// Document ready function
document.addEventListener('DOMContentLoaded', function() {
    initializeApp();
    
    // Additional mobile menu initialization for better compatibility
    setTimeout(function() {
        initializeMobileMenuFallback();
    }, 100);
});

/**
 * Initialize application
 */
function initializeApp() {
    // Initialize sidebar functionality
    initializeSidebar();
    
    // Initialize dropdowns
    initializeDropdowns();
    
    // Initialize search functionality
    initializeSearch();
    
    // Initialize table sorting
    initializeTableSorting();
    
    // Initialize file uploads
    initializeFileUploads();
    
    // Initialize modals
    initializeModals();
    
    // Initialize charts
    initializeCharts();
    
    // Initialize notifications
    initializeNotifications();
    
    // Initialize responsive features
    initializeResponsiveFeatures();
    
    // Initialize zoom prevention
    initializeZoomPrevention();
}

/**
 * Initialize sidebar functionality - Simplified and Reliable
 */
function initializeSidebar() {
    console.log('Initializing sidebar navigation...');
    
    // Get all sidebar links (both .nav-link and regular <a> tags)
    const sidebarLinks = document.querySelectorAll('.sidebar a[href]');
    
    console.log('Found', sidebarLinks.length, 'sidebar links');
    
    sidebarLinks.forEach((link, index) => {
        // Remove any existing event listeners that might interfere
        link.replaceWith(link.cloneNode(true));
        
        // Get the fresh reference after replacement
        const freshLink = document.querySelectorAll('.sidebar a[href]')[index];
        
        // Ensure proper styling
        freshLink.style.cursor = 'pointer';
        freshLink.style.textDecoration = 'none';
        freshLink.style.display = 'block';
        
        // Add simple click handler for debugging
        freshLink.addEventListener('click', function(e) {
            const href = this.getAttribute('href');
            console.log('Sidebar link clicked:', href);
            
            // Only prevent default for invalid links
            if (!href || href === '#' || href.startsWith('javascript:')) {
                e.preventDefault();
                console.warn('Prevented navigation for invalid link:', href);
                return false;
            }
            
            // Allow normal navigation for valid links
            console.log('Allowing navigation to:', href);
            return true;
        });
        
        // Add hover effects
        freshLink.addEventListener('mouseenter', function() {
            this.style.backgroundColor = 'rgba(13, 110, 253, 0.1)';
            this.style.color = '#0d6efd';
        });
        
        freshLink.addEventListener('mouseleave', function() {
            this.style.backgroundColor = '';
            this.style.color = '';
        });
    });
    
    // Initialize mobile sidebar toggle
    initializeMobileSidebar();
    
    console.log('Sidebar initialization complete');
}

/**
 * Fallback mobile menu initialization for better compatibility
 */
function initializeMobileMenuFallback() {
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sidebar');
    
    if (sidebarToggle && sidebar) {
        // Remove any existing event listeners
        const newToggle = sidebarToggle.cloneNode(true);
        sidebarToggle.parentNode.replaceChild(newToggle, sidebarToggle);
        
        // Add click event
        newToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            if (sidebar.classList.contains('-translate-x-full')) {
                sidebar.classList.remove('-translate-x-full');
                sidebar.classList.add('translate-x-0');
                document.body.style.overflow = 'hidden';
            } else {
                sidebar.classList.add('-translate-x-full');
                sidebar.classList.remove('translate-x-0');
                document.body.style.overflow = '';
            }
        });
        
        console.log('Mobile menu fallback initialized');
    }
}

/**
 * Initialize mobile sidebar functionality with enhanced mobile features
 */
function initializeMobileSidebar() {
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarClose = document.getElementById('sidebarClose');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    
    // Mobile toggle button with haptic feedback
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleSidebar();
            
            // Haptic feedback on supported devices
            if (navigator.vibrate) {
                navigator.vibrate(50);
            }
        });
    }
    
    // Close button with haptic feedback
    if (sidebarClose && sidebar) {
        sidebarClose.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            closeSidebar();
            
            // Haptic feedback
            if (navigator.vibrate) {
                navigator.vibrate(30);
            }
        });
    }
    
    // Overlay click to close
    if (sidebarOverlay && sidebar) {
        sidebarOverlay.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            closeSidebar();
        });
    }
    
    // Close on escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar && !sidebar.classList.contains('-translate-x-full')) {
            closeSidebar();
        }
    });
    
    // Initialize swipe gestures
    initializeSwipeGestures();
    
    // Initialize touch optimizations
    initializeTouchOptimizations();
}

/**
 * Toggle sidebar open/closed
 */
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    
    if (sidebar.classList.contains('-translate-x-full')) {
        openSidebar();
    } else {
        closeSidebar();
    }
}

/**
 * Open sidebar
 */
function openSidebar() {
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.remove('-translate-x-full');
    sidebar.classList.add('translate-x-0');
    
    if (sidebarOverlay) {
        sidebarOverlay.classList.remove('hidden');
    }

    // Prevent body scroll when sidebar is open
    document.body.style.overflow = 'hidden';
}

/**
 * Close sidebar
 */
function closeSidebar() {
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.add('-translate-x-full');
    sidebar.classList.remove('translate-x-0');
    
    if (sidebarOverlay) {
        sidebarOverlay.classList.add('hidden');
    }

    // Restore body scroll
    document.body.style.overflow = '';
}

/**
 * Initialize swipe gestures for mobile sidebar
 */
function initializeSwipeGestures() {
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    
    if (!sidebar) return;
    
    let startX = 0;
    let startY = 0;
    let currentX = 0;
    let isDragging = false;
    let swipeThreshold = 50; // Minimum distance for swipe
    
    // Touch start
    document.addEventListener('touchstart', function(e) {
        startX = e.touches[0].clientX;
        startY = e.touches[0].clientY;
        isDragging = false;
    }, { passive: true });
    
    // Touch move
    document.addEventListener('touchmove', function(e) {
        if (!startX || !startY) return;
        
        currentX = e.touches[0].clientX;
        const currentY = e.touches[0].clientY;
        
        const diffX = Math.abs(currentX - startX);
        const diffY = Math.abs(currentY - startY);
        
        // Determine if this is a horizontal swipe
        if (diffX > diffY && diffX > 10) {
            isDragging = true;
            e.preventDefault(); // Prevent scrolling during horizontal swipe
        }
        
        // Swipe right to open sidebar (from left edge)
        if (isDragging && currentX > startX && startX < 50) {
            const progress = Math.min((currentX - startX) / 200, 1);
            sidebar.style.transform = `translateX(${-100 + (progress * 100)}%)`;
        }
        
        // Swipe left to close sidebar
        if (isDragging && currentX < startX && !sidebar.classList.contains('-translate-x-full')) {
            const progress = Math.min((startX - currentX) / 200, 1);
            sidebar.style.transform = `translateX(${-progress * 100}%)`;
        }
    }, { passive: false });
    
    // Touch end
    document.addEventListener('touchend', function(e) {
        if (!isDragging) return;
        
        const diffX = currentX - startX;
        
        // Swipe right to open
        if (diffX > swipeThreshold && startX < 50) {
            openSidebar();
        }
        // Swipe left to close
        else if (diffX < -swipeThreshold && !sidebar.classList.contains('-translate-x-full')) {
            closeSidebar();
        }
        // Snap back to original position
        else {
            if (sidebar.classList.contains('-translate-x-full')) {
                sidebar.style.transform = 'translateX(-100%)';
            } else {
                sidebar.style.transform = 'translateX(0)';
            }
        }
        
        // Reset
        startX = 0;
        startY = 0;
        currentX = 0;
        isDragging = false;
    }, { passive: true });
}

/**
 * Initialize touch optimizations
 */
function initializeTouchOptimizations() {
    // Add touch-friendly classes to interactive elements
    const interactiveElements = document.querySelectorAll('button, .btn, .nav-link, a');
    
    interactiveElements.forEach(element => {
        // Add touch class for styling
        element.classList.add('touch-friendly');
        
        // Add touch feedback
        element.addEventListener('touchstart', function() {
            this.classList.add('touch-active');
        }, { passive: true });
        
        element.addEventListener('touchend', function() {
            setTimeout(() => {
                this.classList.remove('touch-active');
            }, 150);
        }, { passive: true });
    });
    
    // Prevent zoom on double tap for interactive elements
    let lastTouchEnd = 0;
    document.addEventListener('touchend', function(e) {
        const now = (new Date()).getTime();
        if (now - lastTouchEnd <= 300) {
            e.preventDefault();
        }
        lastTouchEnd = now;
    }, false);
    
    // Add swipe indicator for first-time users
    showSwipeIndicator();
}

/**
 * Show swipe indicator for new users
 */
function showSwipeIndicator() {
    // Only show if user hasn't seen it before
    if (localStorage.getItem('swipeIndicatorShown')) {
        return;
    }
    
    // Show indicator after 2 seconds
    setTimeout(() => {
        const indicator = document.createElement('div');
        indicator.className = 'swipe-indicator';
        indicator.innerHTML = '<div class="text-xs text-blue-600 mt-2">Swipe right to open menu</div>';
        
        document.body.appendChild(indicator);
        
        // Remove after 5 seconds
        setTimeout(() => {
            if (indicator.parentNode) {
                indicator.parentNode.removeChild(indicator);
            }
            localStorage.setItem('swipeIndicatorShown', 'true');
        }, 5000);
    }, 2000);
}

/**
 * Initialize search functionality
 */
function initializeSearch() {
    const searchInputs = document.querySelectorAll('.search-input');
    
    searchInputs.forEach(input => {
        input.addEventListener('input', debounce(function() {
            const searchTerm = this.value.toLowerCase();
            const tableId = this.dataset.table;
            
            if (tableId) {
                filterTable(tableId, searchTerm);
            }
        }, 300));
    });
}

/**
 * Filter table rows based on search term
 */
function filterTable(tableId, searchTerm) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const rows = table.querySelectorAll('tbody tr');
    let visibleCount = 0;
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        const isVisible = text.includes(searchTerm);
        
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleCount++;
    });
    
    // Update "no results" message
    updateNoResultsMessage(tableId, visibleCount);
}

/**
 * Update "no results" message
 */
function updateNoResultsMessage(tableId, visibleCount) {
    let noResultsRow = document.querySelector(`#${tableId} .no-results-row`);
    
    if (visibleCount === 0) {
        if (!noResultsRow) {
            const tbody = document.querySelector(`#${tableId} tbody`);
            noResultsRow = document.createElement('tr');
            noResultsRow.className = 'no-results-row';
            noResultsRow.innerHTML = `
                <td colspan="100%" class="text-center text-muted py-4">
                    <i class="bi bi-search me-2"></i>No results found
                </td>
            `;
            tbody.appendChild(noResultsRow);
        }
    } else if (noResultsRow) {
        noResultsRow.remove();
    }
}

/**
 * Initialize table sorting
 */
function initializeTableSorting() {
    const sortableHeaders = document.querySelectorAll('.sortable');
    
    sortableHeaders.forEach(header => {
        header.addEventListener('click', function() {
            const tableId = this.closest('table').id;
            const columnIndex = Array.from(this.parentElement.children).indexOf(this);
            const sortDirection = this.dataset.sort === 'asc' ? 'desc' : 'asc';
            
            // Update sort indicators
            document.querySelectorAll(`#${tableId} .sortable`).forEach(h => {
                h.dataset.sort = '';
                h.innerHTML = h.innerHTML.replace(/[↑↓]/, '');
            });
            
            this.dataset.sort = sortDirection;
            this.innerHTML += sortDirection === 'asc' ? ' ↑' : ' ↓';
            
            // Sort table
            sortTable(tableId, columnIndex, sortDirection);
        });
    });
}

/**
 * Sort table by column
 */
function sortTable(tableId, columnIndex, direction) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));
    
    rows.sort((a, b) => {
        const aValue = a.children[columnIndex].textContent.trim();
        const bValue = b.children[columnIndex].textContent.trim();
        
        // Check if values are numeric
        const aNum = parseFloat(aValue.replace(/[^\d.-]/g, ''));
        const bNum = parseFloat(bValue.replace(/[^\d.-]/g, ''));
        
        if (!isNaN(aNum) && !isNaN(bNum)) {
            return direction === 'asc' ? aNum - bNum : bNum - aNum;
        }
        
        // String comparison
        if (direction === 'asc') {
            return aValue.localeCompare(bValue);
        } else {
            return bValue.localeCompare(aValue);
        }
    });
    
    // Reorder rows
    rows.forEach(row => tbody.appendChild(row));
}

/**
 * Initialize file uploads
 */
function initializeFileUploads() {
    const fileUploadAreas = document.querySelectorAll('.file-upload-area');
    
    fileUploadAreas.forEach(area => {
        const input = area.querySelector('input[type="file"]');
        const preview = area.querySelector('.file-preview');
        
        if (input && preview) {
            input.addEventListener('change', function() {
                handleFileSelect(this, preview);
            });
            
            // Drag and drop functionality
            area.addEventListener('dragover', function(e) {
                e.preventDefault();
                this.classList.add('dragover');
            });
            
            area.addEventListener('dragleave', function(e) {
                e.preventDefault();
                this.classList.remove('dragover');
            });
            
            area.addEventListener('drop', function(e) {
                e.preventDefault();
                this.classList.remove('dragover');
                
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    input.files = files;
                    handleFileSelect(input, preview);
                }
            });
        }
    });
}

/**
 * Handle file selection
 */
function handleFileSelect(input, preview) {
    const file = input.files[0];
    if (!file) return;
    
    // Validate file
    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'application/pdf'];
    if (!allowedTypes.includes(file.type)) {
        showAlert('Invalid file type. Please select an image or PDF.', 'danger');
        input.value = '';
        return;
    }
    
    // Show preview
    if (file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.innerHTML = `
                <img src="${e.target.result}" class="img-thumbnail" style="max-height: 100px;">
                <div class="mt-2">
                    <small class="text-muted">${file.name} (${formatFileSize(file.size)})</small>
                </div>
            `;
        };
        reader.readAsDataURL(file);
    } else {
        preview.innerHTML = `
            <i class="bi bi-file-pdf text-danger" style="font-size: 3rem;"></i>
            <div class="mt-2">
                <small class="text-muted">${file.name} (${formatFileSize(file.size)})</small>
            </div>
        `;
    }
}

/**
 * Initialize modals
 */
function initializeModals() {
    // Auto-focus first input in modals
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        modal.addEventListener('shown.bs.modal', function() {
            const firstInput = this.querySelector('input, select, textarea');
            if (firstInput) {
                firstInput.focus();
            }
        });
    });
    
    // Confirm delete modals
    const deleteButtons = document.querySelectorAll('[data-confirm-delete]');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            const message = this.dataset.confirmDelete || 'Are you sure you want to delete this item?';
            if (!confirm(message)) {
                e.preventDefault();
            }
        });
    });
}

/**
 * Initialize dropdowns
 */
function initializeDropdowns() {
    console.log('Initializing dropdowns...');
    
    // Ensure all dropdowns are working
    const dropdowns = document.querySelectorAll('.dropdown-toggle');
    dropdowns.forEach(dropdown => {
        console.log('Setting up dropdown:', dropdown.id);
        
        // Ensure dropdown is clickable
        dropdown.style.pointerEvents = 'auto';
        dropdown.style.cursor = 'pointer';
        
        // Add click handler
        dropdown.addEventListener('click', function(e) {
            console.log('Dropdown clicked:', this.id);
        });
    });
    
    // Ensure dropdown items are clickable
    const dropdownItems = document.querySelectorAll('.dropdown-item');
    dropdownItems.forEach(item => {
        console.log('Setting up dropdown item:', item.href, item.textContent.trim());
        
        // Ensure item is clickable
        item.style.pointerEvents = 'auto';
        item.style.cursor = 'pointer';
        
        // Add click handler
        item.addEventListener('click', function(e) {
            console.log('Dropdown item clicked:', this.href, this.textContent.trim());
            
            // Special handling for logout
            if (this.href && this.href.includes('logout')) {
                console.log('Logout link clicked, redirecting...');
                // Allow normal navigation
                return true;
            }
        });
    });
    
    console.log('Dropdown initialization complete');
}

/**
 * Initialize charts
 */
function initializeCharts() {
    // Occupancy Chart
    const occupancyCtx = document.getElementById('occupancyChart');
    if (occupancyCtx) {
        new Chart(occupancyCtx, {
            type: 'doughnut',
            data: {
                labels: ['Occupied', 'Available'],
                datasets: [{
                    data: [70, 30],
                    backgroundColor: ['#198754', '#6c757d'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }
    
    // Water Usage Chart
    const waterCtx = document.getElementById('waterChart');
    if (waterCtx) {
        new Chart(waterCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'Water Consumption (units)',
                    data: [120, 135, 110, 145, 130, 140],
                    borderColor: '#0d6efd',
                    backgroundColor: 'rgba(13, 110, 253, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Units'
                        }
                    }
                }
            }
        });
    }
    
    // Maintenance Status Chart
    const maintenanceCtx = document.getElementById('maintenanceChart');
    if (maintenanceCtx) {
        new Chart(maintenanceCtx, {
            type: 'bar',
            data: {
                labels: ['Open', 'In Progress', 'Resolved', 'Closed'],
                datasets: [{
                    label: 'Requests',
                    data: [15, 8, 25, 12],
                    backgroundColor: [
                        '#dc3545',
                        '#ffc107',
                        '#198754',
                        '#6c757d'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Count'
                        }
                    }
                }
            }
        });
    }
}

/**
 * Initialize notifications
 */
function initializeNotifications() {
    // Mark individual notification as read when clicked
    const notificationLinks = document.querySelectorAll('.notification-link');
    notificationLinks.forEach(link => {
        link.addEventListener('click', function() {
            const notificationId = this.dataset.notificationId;
            if (notificationId) {
                markNotificationAsRead(notificationId);
            }
        });
    });

    // "Mark all as read" from header dropdown
    const markAllBtn = document.getElementById('markAllNotificationsBtn');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', function(e) {
            e.preventDefault();
            fetch('mark_all_notifications_read.php', { method: 'POST' })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        // Remove bold from all dropdown notifications
                        document.querySelectorAll('.notification-link.fw-bold').forEach(el => el.classList.remove('fw-bold'));
                        // Update unread badge
                        const badge = document.querySelector('.notification-badge');
                        if (badge) {
                            badge.textContent = '0';
                            badge.style.display = 'none';
                        }
                    }
                })
                .catch(err => console.error('Error marking all notifications as read:', err));
        });
    }
}

/**
 * Mark notification as read
 */
function markNotificationAsRead(notificationId) {
    fetch('mark_notification_read.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            notification_id: notificationId
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update UI
            const notification = document.querySelector(`[data-notification-id="${notificationId}"]`);
            if (notification) {
                notification.classList.remove('fw-bold');
            }
            
            // Update unread count
            updateUnreadCount();
        }
    })
    .catch(error => {
        console.error('Error marking notification as read:', error);
    });
}

/**
 * Update unread notification count
 */
function updateUnreadCount() {
    const badge = document.querySelector('.notification-badge');
    if (badge) {
        const currentCount = parseInt(badge.textContent);
        if (currentCount > 0) {
            badge.textContent = currentCount - 1;
            if (currentCount - 1 === 0) {
                badge.style.display = 'none';
            }
        }
    }
}

/**
 * Show alert message
 */
function showAlert(message, type = 'info', duration = 12000) {
    const alertContainer = document.getElementById('alert-container') || createAlertContainer();

    const alert = document.createElement('div');
    alert.className = `alert alert-${type} alert-dismissible fade show`;

    // Honor duration: if <= 0, make it permanent; otherwise set data-timeout for consistency
    if (typeof duration === 'number' && duration > 0) {
        alert.setAttribute('data-timeout', String(duration));
    } else {
        alert.classList.add('alert-permanent');
    }

    alert.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;

    alertContainer.appendChild(alert);

    // Auto-dismiss with hover pause (mirrors includes/footer behavior)
    if (!alert.classList.contains('alert-permanent')) {
        const ms = parseInt(alert.getAttribute('data-timeout') || '12000', 10);
        let removeTimer = setTimeout(() => removeAlert(alert), ms);

        alert.addEventListener('mouseenter', () => {
            if (removeTimer) {
                clearTimeout(removeTimer);
                removeTimer = null;
            }
        });

        alert.addEventListener('mouseleave', () => {
            if (!removeTimer) {
                // Grace period after hover
                removeTimer = setTimeout(() => removeAlert(alert), 5000);
            }
        });
    }

    function removeAlert(el) {
        if (el && el.parentNode) {
            el.parentNode.removeChild(el);
        }
    }

    return alert;
}

/**
 * Create alert container
 */
function createAlertContainer() {
    const container = document.createElement('div');
    container.id = 'alert-container';
    container.className = 'position-fixed top-0 end-0 p-3';
    container.style.zIndex = '9999';
    document.body.appendChild(container);
    return container;
}

/**
 * Format file size
 */
function formatFileSize(bytes) {
    if (bytes === 0) return '0 Bytes';
    
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

/**
 * Debounce function
 */
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func.apply(this, args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

/**
 * Format currency
 */
function formatCurrency(amount, currency = '₱') {
    return currency + parseFloat(amount).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

/**
 * Format date
 */
function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}

/**
 * Get time ago
 */
function getTimeAgo(dateString) {
    const date = new Date(dateString);
    const now = new Date();
    const diffInSeconds = Math.floor((now - date) / 1000);
    
    if (diffInSeconds < 60) return 'Just now';
    if (diffInSeconds < 3600) return Math.floor(diffInSeconds / 60) + ' minutes ago';
    if (diffInSeconds < 86400) return Math.floor(diffInSeconds / 3600) + ' hours ago';
    if (diffInSeconds < 2592000) return Math.floor(diffInSeconds / 86400) + ' days ago';
    if (diffInSeconds < 31536000) return Math.floor(diffInSeconds / 2592000) + ' months ago';
    return Math.floor(diffInSeconds / 31536000) + ' years ago';
}

/**
 * Export table to CSV
 */
function exportTableToCSV(tableId, filename = 'export.csv') {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const rows = table.querySelectorAll('tr');
    let csv = [];
    
    rows.forEach(row => {
        const cols = row.querySelectorAll('td, th');
        const rowData = [];
        
        cols.forEach(col => {
            // Remove HTML tags and get text content
            const text = col.textContent.replace(/"/g, '""');
            rowData.push(`"${text}"`);
        });
        
        csv.push(rowData.join(','));
    });
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    
    if (link.download !== undefined) {
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', filename);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}

/**
 * Print table
 */
function printTable(tableId) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
            <head>
                <title>Print</title>
                <style>
                    body { font-family: Arial, sans-serif; }
                    table { border-collapse: collapse; width: 100%; }
                    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                    th { background-color: #f2f2f2; }
                    @media print { body { margin: 0; } }
                </style>
            </head>
            <body>
                ${table.outerHTML}
            </body>
        </html>
    `);
    
    printWindow.document.close();
    printWindow.print();
}

/**
 * Validate form
 */
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return false;
    
    const inputs = form.querySelectorAll('input[required], select[required], textarea[required]');
    let isValid = true;
    
    inputs.forEach(input => {
        if (!input.value.trim()) {
            input.classList.add('is-invalid');
            isValid = false;
        } else {
            input.classList.remove('is-invalid');
        }
    });
    
    return isValid;
}

/**
 * Reset form
 */
function resetForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    
    form.reset();
    
    // Remove validation classes
    const inputs = form.querySelectorAll('.is-invalid, .is-valid');
    inputs.forEach(input => {
        input.classList.remove('is-invalid', 'is-valid');
    });
    
    // Clear file previews
    const previews = form.querySelectorAll('.file-preview');
    previews.forEach(preview => {
        preview.innerHTML = '';
    });
}

/**
 * Show loading state
 */
function showLoading(button) {
    const originalText = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<span class="loading-spinner"></span> Loading...';
    return originalText;
}

/**
 * Hide loading state
 */
function hideLoading(button, originalText) {
    button.disabled = false;
    button.innerHTML = originalText;
}

/**
 * Copy to clipboard
 */
function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(() => {
            showAlert('Copied to clipboard!', 'success', 2000);
        });
    } else {
        // Fallback for older browsers
        const textArea = document.createElement('textarea');
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
        showAlert('Copied to clipboard!', 'success', 2000);
    }
}

/**
  * Initialize responsive features
  */
 function initializeResponsiveFeatures() {
     // Handle window resize for responsive behavior
     window.addEventListener('resize', function() {
         const sidebar = document.getElementById('sidebar');
         const sidebarOverlay = document.getElementById('sidebarOverlay');
         
         // On desktop, ensure sidebar is visible
         if (window.innerWidth > 1024) {
             if (sidebar) {
                 sidebar.classList.remove('-translate-x-full');
                 sidebar.classList.add('translate-x-0');
             }
             if (sidebarOverlay) {
                 sidebarOverlay.classList.add('hidden');
             }
         }
         
         // Update table responsiveness
         updateTableResponsiveness();
     });
     
     // Initialize responsive behavior on load
     if (window.innerWidth <= 1024) {
         const sidebar = document.getElementById('sidebar');
         if (sidebar) {
             sidebar.classList.add('-translate-x-full');
             sidebar.classList.remove('translate-x-0');
         }
     }
     
     // Initialize table responsiveness
     updateTableResponsiveness();
     
     // Add scroll indicators to tables
     initializeTableScrollIndicators();
     
     // Improve form inputs on mobile
     improveMobileFormInputs();
 }
 
 /**
  * Update table responsiveness based on screen size
  */
 function updateTableResponsiveness() {
     const tables = document.querySelectorAll('.table-responsive');
     
     tables.forEach(function(tableContainer) {
         const table = tableContainer.querySelector('table');
         if (table && window.innerWidth <= 768) {
             // Add mobile-friendly classes
             table.classList.add('table-sm');
             
             // Hide less important columns on mobile
             const headers = table.querySelectorAll('th');
             const rows = table.querySelectorAll('tbody tr');
             
             headers.forEach(function(header, index) {
                 if (header.classList.contains('d-none-mobile')) {
                     rows.forEach(function(row) {
                         const cell = row.children[index];
                         if (cell) {
                             cell.classList.add('d-none');
                         }
                     });
                 }
             });
         }
     });
 }
 
 /**
  * Initialize table scroll indicators
  */
 function initializeTableScrollIndicators() {
     const tableContainers = document.querySelectorAll('.table-responsive');
     
     tableContainers.forEach(function(container) {
         function updateScrollIndicator() {
             const isScrollable = container.scrollWidth > container.clientWidth;
             container.classList.toggle('scrollable', isScrollable);
         }
         
         // Initial check
         updateScrollIndicator();
         
         // Update on scroll
         container.addEventListener('scroll', updateScrollIndicator);
         
         // Update on window resize
         window.addEventListener('resize', updateScrollIndicator);
     });
 }
 
 /**
  * Improve mobile form inputs
  */
 function improveMobileFormInputs() {
     // Prevent zoom on input focus for iOS
     const inputs = document.querySelectorAll('input, select, textarea');
     
     inputs.forEach(function(input) {
         if (input.type !== 'file' && input.type !== 'checkbox' && input.type !== 'radio') {
             // Ensure minimum font size to prevent zoom
             if (window.innerWidth <= 768) {
                 input.style.fontSize = '16px';
             }
         }
     });
     
     // Add touch-friendly styling
     const buttons = document.querySelectorAll('.btn');
     buttons.forEach(function(button) {
         if (window.innerWidth <= 768) {
             button.style.minHeight = '44px';
         }
     });
 }

/**
 * Initialize zoom prevention
 */
function initializeZoomPrevention() {
    // Prevent zoom on any element click
    document.addEventListener('click', function(e) {
        const navbar = document.querySelector('.navbar');
        const navbarBrand = document.querySelector('.navbar-brand');
        
        if (navbar) {
            navbar.style.transform = 'none';
            navbar.style.scale = '1';
            navbar.style.zoom = '1';
        }
        
        if (navbarBrand) {
            navbarBrand.style.fontSize = '1.5rem';
            navbarBrand.style.transform = 'none';
            navbarBrand.style.scale = '1';
            navbarBrand.style.zoom = '1';
        }
    });
    
    // Prevent zoom on window resize
    window.addEventListener('resize', function() {
        const navbar = document.querySelector('.navbar');
        const navbarBrand = document.querySelector('.navbar-brand');
        
        if (navbar) {
            navbar.style.transform = 'none';
            navbar.style.scale = '1';
            navbar.style.zoom = '1';
        }
        
        if (navbarBrand) {
            navbarBrand.style.fontSize = '1.5rem';
            navbarBrand.style.transform = 'none';
            navbarBrand.style.scale = '1';
            navbarBrand.style.zoom = '1';
        }
    });
    
    // Force navbar stability on page load
    setTimeout(function() {
        const navbar = document.querySelector('.navbar');
        const navbarBrand = document.querySelector('.navbar-brand');
        
        if (navbar) {
            navbar.style.transform = 'none';
            navbar.style.scale = '1';
            navbar.style.zoom = '1';
        }
        
        if (navbarBrand) {
            navbarBrand.style.fontSize = '1.5rem';
            navbarBrand.style.transform = 'none';
            navbarBrand.style.scale = '1';
            navbarBrand.style.zoom = '1';
        }
    }, 100);
}

/**
 * Initialize notification badges refresh
 */
function initializeNotificationBadges() {
    // Refresh notification badges every 30 seconds
    setInterval(function() {
        refreshNotificationBadges();
    }, 30000);
    
    // Also refresh when page becomes visible (user switches back to tab)
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            refreshNotificationBadges();
        }
    });
}

/**
 * Refresh notification badges via AJAX
 */
function refreshNotificationBadges() {
    // Only refresh if user is logged in
    if (typeof SITE_URL === 'undefined') {
        return;
    }
    
    fetch(SITE_URL + 'app/helpers/get_notification_counts.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                updateNotificationBadges(data.counts);
            }
        })
        .catch(error => {
            console.log('Failed to refresh notification badges:', error);
        });
}

/**
 * Update notification badges in the DOM
 */
function updateNotificationBadges(counts) {
    // Update individual badges
    updateBadge('pending_payments', counts.pending_payments, 'warning');
    updateBadge('overdue_invoices', counts.overdue_invoices, 'danger');
    updateBadge('open_maintenance', counts.open_maintenance, 'info');
    updateBadge('termination_requests', counts.termination_requests, 'warning');
    updateBadge('unread_notifications', counts.unread_notifications, 'danger');
    
    // Update total count in header
    const totalCount = counts.pending_payments + counts.overdue_invoices + counts.open_maintenance + counts.termination_requests + counts.unread_notifications;
    updateTotalBadge(totalCount);
}

/**
 * Update a specific badge
 */
function updateBadge(type, count, badgeType) {
    const badges = document.querySelectorAll(`[data-badge-type="${type}"]`);
    badges.forEach(badge => {
        if (count > 0) {
            badge.textContent = count;
            badge.style.display = 'inline-flex';
        } else {
            badge.style.display = 'none';
        }
    });
}

/**
 * Update total notification badge in header
 */
function updateTotalBadge(totalCount) {
    const totalBadge = document.querySelector('.sidebar .absolute.-top-1.-right-1');
    if (totalBadge) {
        if (totalCount > 0) {
            totalBadge.textContent = totalCount > 99 ? '99+' : totalCount;
            totalBadge.style.display = 'inline-flex';
        } else {
            totalBadge.style.display = 'none';
        }
    }
}

