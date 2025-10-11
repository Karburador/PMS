                </div> <!-- End of page content container -->
            </main>
            
            <!-- Footer -->
            <footer class="bg-white border-t border-gray-200 py-4">
                <div class="container mx-auto px-6">
                    <div class="text-center">
                        <span class="text-sm text-gray-500">
                        &copy; <?php echo date('Y'); ?> PMS(eLeaseHub). All rights reserved.
                        </span>
                    </div>
                </div>
            </footer>
        </div> <!-- End of main content area -->
    </div> <!-- End of flex layout -->
    
    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JavaScript -->
    <script src="<?php echo SITE_URL; ?>public/assets/js/app.js"></script>
    
    <!-- Global JavaScript Functions -->
    <script>
        
        // Confirm delete function
        function confirmDelete(message = 'Are you sure you want to delete this item?') {
            return confirm(message);
        }
        
        // Show/hide loading states
        function showLoading(element) {
            if (element) {
                element.disabled = true;
                element.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Loading...';
            }
        }
        
        function hideLoading(element, originalText) {
            if (element) {
                element.disabled = false;
                element.innerHTML = originalText;
            }
        }
        
        // Auto-hide alerts with longer duration and pause on hover
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
            alerts.forEach(function(alert) {
                const defaultMs = 12000; // 12 seconds default
                const ms = parseInt(alert.getAttribute('data-timeout') || defaultMs, 10);

                let removeTimer = setTimeout(() => removeAlert(alert), ms);

                alert.addEventListener('mouseenter', () => {
                    if (removeTimer) {
                        clearTimeout(removeTimer);
                        removeTimer = null;
                    }
                });

                alert.addEventListener('mouseleave', () => {
                    if (!removeTimer) {
                        // After hover, give user 5 more seconds
                        removeTimer = setTimeout(() => removeAlert(alert), 5000);
                    }
                });
            });

            function removeAlert(el) {
                if (el && el.parentNode) {
                    el.parentNode.removeChild(el);
                }
            }
        });
        
        // Initialize Bootstrap tooltips, popovers, and dropdowns
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize tooltips
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
            
            // Initialize popovers
            var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
            var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
                return new bootstrap.Popover(popoverTriggerEl);
            });
            
            // Initialize dropdowns
            var dropdownTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="dropdown"]'));
            var dropdownList = dropdownTriggerList.map(function (dropdownTriggerEl) {
                return new bootstrap.Dropdown(dropdownTriggerEl);
            });
            
            console.log('Bootstrap components initialized:', {
                tooltips: tooltipList.length,
                popovers: popoverList.length,
                dropdowns: dropdownList.length
            });
        });
    </script>
    
    <!-- Page-specific scripts -->
    <?php if (isset($pageScripts)): ?>
        <?php echo $pageScripts; ?>
    <?php endif; ?>
</body>
</html>
