<?php
/**
 * eLease - Tenant Profile
 * Tenant page for viewing and updating profile information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require tenant access
requireTenant();

$pageTitle = 'My Profile';

// Get tenant information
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
        redirect('login.php');
    }
    
    // Get active lease
    $lease = $db->fetch("
        SELECT * FROM leases
        WHERE tenant_id = ? AND status = 'active'
        ORDER BY created_at DESC
        LIMIT 1
    ", [$tenant['id']]);
    
    // Fallback: if tenant record lacks unit but there is an active lease, hydrate unit details from the lease's unit
    if (($tenant['unit_code'] ?? '') === '' || empty($tenant['unit_id'])) {
        if ($lease && !empty($lease['unit_id'])) {
            $unitFromLease = $db->fetch("
                SELECT u.id AS unit_id, u.unit_code, u.monthly_rent
                FROM units u
                WHERE u.id = ?
                LIMIT 1
            ", [$lease['unit_id']]);
            if ($unitFromLease) {
                $tenant['unit_id'] = $tenant['unit_id'] ?? $unitFromLease['unit_id'];
                $tenant['unit_code'] = $tenant['unit_code'] ?? $unitFromLease['unit_code'];
                $tenant['monthly_rent'] = $tenant['monthly_rent'] ?? $unitFromLease['monthly_rent'];
            }
        }
    }
    
    // Data cleanup: if tenant has unit_id but no active lease, clear it
    if ($tenant['unit_id'] && !$lease) {
        $stmt = $db->prepare("UPDATE tenants SET unit_id = NULL WHERE id = ?");
        $stmt->execute([$tenant['id']]);
        $tenant['unit_id'] = null;
        $tenant['unit_code'] = null;
        $tenant['monthly_rent'] = null;
    }
    
    // Get companions
    $companions = $db->fetchAll("
        SELECT * FROM tenant_companions
        WHERE tenant_id = ?
        ORDER BY created_at ASC
    ", [$tenant['id']]);
    
} catch (Exception $e) {
    error_log('Tenant profile error: ' . $e->getMessage());
    setFlashMessage('error', 'Error loading profile data.');
}

include __DIR__ . '/../views/header.php';
?>

<div class="container mx-auto px-6 py-8">
<!-- Dashboard Header -->
<div class="mb-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                <i class="bi bi-person mr-2 text-blue-600"></i>My Profile
            </h1>
            <p class="mt-1 text-sm text-gray-600 flex items-center">
                <i class="bi bi-house-door mr-2"></i>
                Unit <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
            </p>
        </div>
        <div class="mt-2 sm:mt-0">
            <button type="button" onclick="refreshPage()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-clockwise mr-1"></i>Refresh
            </button>
        </div>
    </div>
</div>

<?php displayFlashMessage(); ?>
            
<!-- Profile Information -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                <i class="bi bi-person-badge mr-2 text-blue-600"></i>Personal Information
            </h6>
        </div>
        <div class="p-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Name</strong></label>
                    <p class="text-sm text-gray-900 py-2"><?php echo htmlspecialchars($tenant['tenant_name']); ?></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Email</strong></label>
                    <p class="text-sm text-gray-900 py-2"><?php echo htmlspecialchars($tenant['email']); ?></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Phone</strong></label>
                    <p class="text-sm text-gray-900 py-2"><?php echo htmlspecialchars($tenant['phone']); ?></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Unit</strong></label>
                    <p class="text-sm text-gray-900 py-2">
                        <?php echo htmlspecialchars($tenant['unit_code'] ?? 'Not Assigned'); ?>
                    </p>
                </div>
                <?php if (isset($tenant['emergency_contact_name'])): ?>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Emergency Contact</strong></label>
                        <p class="text-sm text-gray-900 py-2">
                            <?php echo htmlspecialchars($tenant['emergency_contact_name']); ?>
                            (<?php echo htmlspecialchars($tenant['emergency_contact_phone']); ?>)
                        </p>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="text-right mt-4">
                <small class="text-sm text-gray-500">Profile updates are managed by the administrator.</small>
            </div>
        </div>
    </div>
</div>
            
<!-- Lease Information -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                <i class="bi bi-file-earmark-text mr-2 text-blue-600"></i>Lease Information
            </h6>
        </div>
        <div class="p-4">
            <?php if ($lease): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Start Date</strong></label>
                        <p class="text-sm text-gray-900 py-2"><?php echo formatDate($lease['start_date']); ?></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Monthly Rent</strong></label>
                        <p class="text-sm text-gray-900 py-2"><?php echo formatCurrency($lease['rent_amount']); ?></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Advance Payment</strong></label>
                        <p class="text-sm text-gray-900 py-2">
                            <?php echo formatCurrency($lease['advance_amount']); ?>
                            <?php if ($lease['advance_amount'] > 0): ?>
                                <?php 
                                // Calculate which month is covered by advance payment
                                $moveInDate = new DateTime($lease['start_date']);
                                $firstMonthAfterMoveIn = clone $moveInDate;
                                $firstMonthAfterMoveIn->modify('+1 month');
                                $coveredMonth = $firstMonthAfterMoveIn->format('F Y');
                                ?>
                                <br><span class="text-xs text-green-600">
                                    <i class="bi bi-calendar-check mr-1"></i>
                                    Covers: <strong><?php echo htmlspecialchars($coveredMonth); ?></strong>
                                </span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Security Deposit</strong></label>
                        <p class="text-sm text-gray-900 py-2"><?php echo formatCurrency($lease['deposit_amount']); ?></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Initial Water Reading</strong></label>
                        <p class="text-sm text-gray-900 py-2"><?php echo $lease['initial_water_reading']; ?> units</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1"><strong>Last Water Reading</strong></label>
                        <p class="text-sm text-gray-900 py-2"><?php echo $lease['last_water_reading']; ?> units</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-8">
                    <i class="bi bi-exclamation-triangle text-yellow-400 text-4xl"></i>
                    <h6 class="mt-3 text-sm font-medium text-gray-900">No Active Lease</h6>
                    <p class="text-sm text-gray-500">Please contact your administrator.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
            
<!-- Household Companions -->
<div class="mb-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-200">
            <h6 class="text-sm font-semibold text-gray-900 flex items-center">
                <i class="bi bi-people mr-2 text-blue-600"></i>Household Companions
            </h6>
        </div>
        <div class="p-4">
            <?php if (!empty($companions)): ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200" id="companionsTable">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Relationship</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID Number</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($companions as $companion): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($companion['full_name']); ?></td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                            <?php echo htmlspecialchars($companion['relationship']); ?>
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500">
                                        <?php if ($companion['government_id_no']): ?>
                                            <?php echo htmlspecialchars($companion['government_id_no']); ?>
                                        <?php else: ?>
                                            <span class="text-gray-400">Not provided</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-8">
                    <i class="bi bi-people text-gray-400 text-4xl"></i>
                    <h6 class="mt-3 text-sm font-medium text-gray-900">No Companions</h6>
                    <p class="text-sm text-gray-500">No household companions registered.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
/* White background and clean layout */
body {
    background-color: #f8f9fa;
}

/* Sidebar styling */
.sidebar {
    background-color: #ffffff !important;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
}

.sidebar .nav-link {
    color: #495057;
    padding: 0.75rem 1rem;
    border-radius: 0.375rem;
    margin-bottom: 0.25rem;
    transition: all 0.2s;
}

.sidebar .nav-link:hover {
    color: #4e73df;
    background-color: #f8f9fc;
}

.sidebar .nav-link.active {
    color: #4e73df;
    background-color: #eef2ff;
    font-weight: 600;
}

/* Card styling */
.card {
    border: none;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15) !important;
    border-radius: 0.5rem;
}

.card-header {
    background-color: #ffffff;
    border-bottom: 1px solid #e3e6f0;
    padding: 1rem 1.25rem;
}

.card-header h6 {
    font-size: 1.1rem;
    font-weight: 700;
    color: inherit;
    margin: 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Form styling */
.form-control-plaintext {
    padding: 0.375rem 0;
    font-size: 1rem;
}

/* Table styling */
.table thead th {
    background-color: #f8f9fc;
    border-bottom: 2px solid #dee2e6;
    font-weight: 600;
    color: #495057;
    text-transform: uppercase;
    font-size: 0.85rem;
    letter-spacing: 0.5px;
}

.table td {
    vertical-align: middle;
}

/* Badge styling */
.badge {
    font-size: 0.75rem;
    font-weight: 600;
    padding: 0.5em 0.75em;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .sidebar {
        position: fixed;
        top: 0;
        bottom: 0;
        left: 0;
        z-index: 100;
        padding: 48px 0 0;
        box-shadow: inset -1px 0 0 rgba(0, 0, 0, .1);
    }
    
    .card-header h6 {
        font-size: 1rem;
    }
}

/* Dropdown menu fixes */
.dropdown-menu {
    display: none;
    position: absolute;
    z-index: 1000;
    min-width: 10rem;
    padding: 0.5rem 0;
    margin: 0;
    font-size: 1rem;
    color: #212529;
    text-align: left;
    list-style: none;
    background-color: #fff;
    background-clip: padding-box;
    border: 1px solid rgba(0,0,0,.15);
    border-radius: 0.375rem;
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,.175);
}

.dropdown-menu.show {
    display: block;
}

.dropdown-menu-end {
    right: 0;
    left: auto;
}

.dropdown-item {
    display: block;
    width: 100%;
    padding: 0.25rem 1rem;
    clear: both;
    font-weight: 400;
    color: #212529;
    text-align: inherit;
    text-decoration: none;
    white-space: nowrap;
    background-color: transparent;
    border: 0;
}

.dropdown-item:hover,
.dropdown-item:focus {
    color: #1e2125;
    background-color: #e9ecef;
}

.dropdown-item.active,
.dropdown-item:active {
    color: #fff;
    text-decoration: none;
    background-color: #0d6efd;
}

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

<script>
// Refresh page function
function refreshPage() {
    location.reload();
}

// Auto-refresh every 5 minutes
setInterval(function() {
    console.log('Page refresh interval reached');
}, 300000);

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