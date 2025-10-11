<?php
/**
 * eLease - Tenant Lease Termination Request
 * Tenant page to request lease termination (sidebar entry)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'Lease Termination';

// Initialize vars and handle logic
try {
    $userId = $_SESSION['user_id'];
    $db = Database::getInstance();

    // Get tenant details
    $tenant = $db->fetch("
        SELECT t.*, u.unit_code, u.monthly_rent, user.name as tenant_name, user.email, user.phone
        FROM tenants t
        LEFT JOIN units u ON t.unit_id = u.id
        JOIN users user ON t.user_id = user.id
        WHERE t.user_id = ?
    ", [$userId]);

    if (!$tenant) {
        setFlashMessage('error', 'Tenant information not found.');
        redirect('../login.php');
    }

    // Get active lease
    $lease = $db->fetch("
        SELECT * FROM leases 
        WHERE tenant_id = ? AND status = 'active'
        ORDER BY created_at DESC 
        LIMIT 1
    ", [$tenant['id']]);

    // Existing pending request (if any)
    $pendingRequest = null;
    if ($lease) {
        $pendingRequest = $db->fetch("
            SELECT id, preferred_end_date, requested_at, status, reason
            FROM lease_termination_requests
            WHERE lease_id = ? AND status = 'pending'
            ORDER BY requested_at DESC
            LIMIT 1
        ", [$lease['id']]);
    }

    // Handle submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_termination') {
        try {
            if (!$lease) {
                throw new Exception('No active lease found.');
            }

            // CSRF validation if available
            if (function_exists('verifyCsrfToken')) {
                if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
                    throw new Exception('Invalid CSRF token.');
                }
            }

            // Prevent duplicates
            $existing = $db->fetch("
                SELECT id FROM lease_termination_requests
                WHERE lease_id = ? AND status = 'pending' LIMIT 1
            ", [$lease['id']]);
            if ($existing) {
                setFlashMessage('warning', 'A termination request is already pending review.');
                redirect('tenant_termination_request.php');
                exit;
            }

            // Validate inputs
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($reason === '') {
                throw new Exception('Reason is required.');
            }
            $reason = mb_substr($reason, 0, 2000);

            $preferredRaw = trim((string)($_POST['preferred_end_date'] ?? ''));
            if ($preferredRaw === '') {
                throw new Exception('Preferred end date is required.');
            }
            $dt = DateTime::createFromFormat('Y-m-d', $preferredRaw);
            $valid = $dt && $dt->format('Y-m-d') === $preferredRaw;
            if (!$valid) {
                throw new Exception('Invalid preferred end date format.');
            }
            $preferredDate = $dt->format('Y-m-d');

            // Insert request
            $stmt = $db->prepare("
                INSERT INTO lease_termination_requests (lease_id, tenant_id, reason, preferred_end_date, status)
                VALUES (?, ?, ?, ?, 'pending')
            ");
            $stmt->execute([$lease['id'], $tenant['id'], $reason, $preferredDate]);

            setFlashMessage('success', 'Lease termination request submitted. We will notify you once reviewed.');
            redirect('tenant_termination_request.php');
            exit;
        } catch (Exception $e) {
            error_log('Lease termination request error: ' . $e->getMessage());
            setFlashMessage('error', $e->getMessage());
            redirect('tenant_termination_request.php');
            exit;
        }
    }

    // Recent requests history (optional overview)
    $requests = [];
    if ($lease) {
        $requests = $db->fetchAll("
            SELECT id, preferred_end_date, requested_at, status
            FROM lease_termination_requests
            WHERE lease_id = ?
            ORDER BY requested_at DESC
            LIMIT 10
        ", [$lease['id']]);
    }
} catch (Exception $e) {
    error_log('Tenant termination page error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading termination request page.');
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="container mx-auto px-4 py-4">
<!-- Dashboard Header -->
<div class="mb-3">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-lg font-bold text-gray-900 flex items-center">
                <i class="bi bi-x-circle mr-2 text-red-600 text-sm"></i>Lease Termination Request
            </h1>
            <p class="mt-1 text-xs text-gray-600 flex items-center">
                <i class="bi bi-house-door mr-1"></i>
                Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
            </p>
        </div>
        <div class="mt-2 sm:mt-0">
            <a href="<?php echo SITE_URL; ?>tenant_dashboard.php" class="inline-flex items-center px-2 py-1 border border-gray-300 rounded shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-left mr-1 text-xs"></i>Back to Dashboard
            </a>
        </div>
    </div>
</div>

<?php displayFlashMessage(); ?>

<!-- Termination Request Card -->
<div class="mb-3">
    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
        <div class="px-3 py-2 border-b border-gray-200">
            <h6 class="text-xs font-semibold text-gray-900 flex items-center">
                <i class="bi bi-file-earmark-text mr-1 text-blue-600 text-xs"></i>Request Details
            </h6>
        </div>
        <div class="p-3">
            <?php if (!$lease): ?>
                <div class="text-center py-4">
                    <i class="bi bi-exclamation-triangle text-yellow-400 text-2xl"></i>
                    <h5 class="mt-2 text-xs font-medium text-gray-900">No Active Lease</h5>
                    <p class="text-xs text-gray-500">You currently do not have an active lease. Termination request is not applicable.</p>
                </div>
            <?php else: ?>
                <?php if (!empty($pendingRequest)): ?>
                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-3">
                        <div class="flex items-start">
                            <i class="bi bi-hourglass-split text-yellow-600 mr-2 mt-0.5 text-xs"></i>
                            <div>
                                <strong class="text-xs font-semibold text-yellow-800">A termination request is currently pending review.</strong>
                                <div class="text-xs text-yellow-700 mt-1">
                                    Preferred end date: <span class="font-semibold"><?php echo formatDate($pendingRequest['preferred_end_date'] ?? null); ?></span>
                                    &nbsp;•&nbsp; Requested: <span class="font-semibold"><?php echo formatDateTime($pendingRequest['requested_at'] ?? null); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="text-xs text-gray-600">
                        You will be notified once the administrator processes your request.
                    </p>
                <?php else: ?>
                    <form method="POST" class="space-y-2">
                        <input type="hidden" name="action" value="request_termination">
                        <?php echo getCsrfTokenField(); ?>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div>
                                <label for="preferred_end_date" class="block text-xs font-medium text-gray-700 mb-1">Preferred End Date</label>
                                <input type="date"
                                       class="w-full px-2 py-1.5 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 text-xs"
                                       id="preferred_end_date"
                                       name="preferred_end_date"
                                       min="<?php echo date('Y-m-d'); ?>"
                                       required>
                            </div>
                        </div>
                        <div>
                            <label for="termination_reason" class="block text-xs font-medium text-gray-700 mb-1">Reason</label>
                            <textarea class="w-full px-2 py-1.5 border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 text-xs"
                                      id="termination_reason"
                                      name="reason"
                                      rows="3"
                                      placeholder="Briefly explain your reason..."
                                      required></textarea>
                        </div>

                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-2">
                            <div class="flex items-start">
                                <i class="bi bi-info-circle text-blue-600 mr-1 mt-0.5 text-xs"></i>
                                <p class="text-xs text-blue-800">
                                    Your request will be reviewed by the administrator. You will be notified once a decision is made.
                                </p>
                            </div>
                        </div>

                        <div class="pt-1">
                            <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                                <i class="bi bi-x-circle mr-1 text-xs"></i>Submit Request
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Requests History -->
<?php if (!empty($lease)): ?>
    <div class="mb-3">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-3 py-2 border-b border-gray-200">
                <h6 class="text-xs font-semibold text-gray-900 flex items-center">
                    <i class="bi bi-clock-history mr-1 text-blue-600 text-xs"></i>Recent Requests
                </h6>
            </div>
            <div class="p-3">
                <?php if (!empty($requests)): ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Requested At</th>
                                    <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Preferred End Date</th>
                                    <th class="px-2 py-1 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($requests as $req): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-2 py-1 whitespace-nowrap text-xs text-gray-500"><?php echo formatDateTime($req['requested_at']); ?></td>
                                        <td class="px-2 py-1 whitespace-nowrap text-xs text-gray-900"><?php echo formatDate($req['preferred_end_date']); ?></td>
                                        <td class="px-2 py-1 whitespace-nowrap"><?php echo getStatusBadge($req['status']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-xs text-gray-500">No termination requests yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>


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

<?php include __DIR__ . '/../app/views/footer.php'; ?>