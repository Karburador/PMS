<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Contractor Management';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_contractor':
                $name = trim($_POST['name'] ?? '');
                $company = trim($_POST['company'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $specialties = $_POST['specialties'] ?? [];
                $rating = (int)($_POST['rating'] ?? 5);
                $notes = trim($_POST['notes'] ?? '');
                
                if (empty($name) || empty($phone)) {
                    setFlashMessage('error', 'Name and phone are required.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("
                            INSERT INTO contractors (name, company, phone, email, specialties, rating, notes, created_at, updated_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                        ");
                        $stmt->execute([
                            $name, 
                            $company, 
                            $phone, 
                            $email, 
                            json_encode($specialties), 
                            $rating, 
                            $notes
                        ]);
                        
                        logAction($_SESSION['user_id'], 'create', 'contractors', $db->getConnection()->lastInsertId(), "Added contractor: $name");
                        
                        setFlashMessage('success', 'Contractor added successfully.');
                        header('Location: contractors.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to add contractor: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'update_contractor':
                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['name'] ?? '');
                $company = trim($_POST['company'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $specialties = $_POST['specialties'] ?? [];
                $rating = (int)($_POST['rating'] ?? 5);
                $notes = trim($_POST['notes'] ?? '');
                
                if ($id > 0 && !empty($name) && !empty($phone)) {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("
                            UPDATE contractors 
                            SET name = ?, company = ?, phone = ?, email = ?, specialties = ?, rating = ?, notes = ?, updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $name, $company, $phone, $email, 
                            json_encode($specialties), $rating, $notes, $id
                        ]);
                        
                        logAction($_SESSION['user_id'], 'update', 'contractors', $id, "Updated contractor: $name");
                        
                        setFlashMessage('success', 'Contractor updated successfully.');
                        header('Location: contractors.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update contractor: ' . $e->getMessage());
                    }
                } else {
                    setFlashMessage('error', 'Invalid contractor data.');
                }
                break;
                
            case 'delete_contractor':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id > 0) {
                    try {
                        $db = Database::getInstance();
                        
                        // Check if contractor has active assignments (skip check since contractor_id column doesn't exist in maintenance_requests)
                        $activeAssignments = 0;
                        
                        if ($activeAssignments > 0) {
                            setFlashMessage('error', 'Cannot delete contractor with active maintenance assignments.');
                        } else {
                            $stmt = $db->prepare("DELETE FROM contractors WHERE id = ?");
                            $stmt->execute([$id]);
                            
                            logAction($_SESSION['user_id'], 'delete', 'contractors', $id, "Deleted contractor");
                            
                            setFlashMessage('success', 'Contractor deleted successfully.');
                        }
                        header('Location: contractors.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to delete contractor: ' . $e->getMessage());
                    }
                } else {
                    setFlashMessage('error', 'Invalid contractor ID.');
                }
                break;
        }
    }
}

// Get contractors
try {
    $db = Database::getInstance();
    $search = $_GET['search'] ?? '';
    $specialty = $_GET['specialty'] ?? '';
    
    // Initialize search variable if not set
    if (!isset($search)) {
        $search = '';
    }
    
    $whereConditions = [];
    $params = [];
    
    if (!empty($search)) {
        $whereConditions[] = "(name LIKE ? OR company LIKE ? OR phone LIKE ? OR email LIKE ?)";
        $searchTerm = "%$search%";
        $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    }
    
    if (!empty($specialty)) {
        $whereConditions[] = "specialties LIKE ?";
        $params[] = '%"' . $specialty . '"%';
    }
    
    $whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    $sql = "SELECT * FROM contractors $whereClause ORDER BY name ASC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $contractors = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error = 'Failed to load contractors: ' . $e->getMessage();
    $contractors = [];
}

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
                        <i class="bi bi-people mr-2 text-primary-600"></i>
                        Contractor Management
                    </h1>
                    <p class="mt-1 text-xs text-gray-600">Manage contractors and service providers for maintenance tasks</p>
                </div>
                <div class="mt-2 lg:mt-0">
                    <button type="button" class="inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" data-bs-toggle="modal" data-bs-target="#addContractorModal">
                        <i class="bi bi-plus-circle mr-1"></i>Add Contractor
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
            <?php if (isset($error)): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-3">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="bi bi-exclamation-triangle text-red-400 text-sm"></i>
                        </div>
                        <div class="ml-2">
                            <p class="text-xs text-red-800"><?php echo htmlspecialchars($error); ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Search and Filters -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <!-- Header -->
                <div class="px-4 py-3 border-b border-gray-200 bg-white">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex items-center mb-2 lg:mb-0">
                            <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center mr-3">
                                <i class="bi bi-funnel text-primary-600 text-sm"></i>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Search & Filters</h3>
                                <p class="text-gray-600 text-xs">Find contractors by name, specialty, or other criteria</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Filter Form -->
                <div class="p-4">
                    <form method="GET" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-search mr-1"></i>Search
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-2 flex items-center pointer-events-none">
                                        <i class="bi bi-search text-gray-400 text-sm"></i>
                                    </div>
                                    <input type="text" class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="search" name="search" 
                                           placeholder="Search contractors..." value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">
                                    <i class="bi bi-tools mr-1"></i>Specialty
                                </label>
                                <select class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="specialty" name="specialty">
                                    <option value="">All Specialties</option>
                                    <option value="Plumbing" <?php echo $specialty === 'Plumbing' ? 'selected' : ''; ?>>Plumbing</option>
                                    <option value="Electrical" <?php echo $specialty === 'Electrical' ? 'selected' : ''; ?>>Electrical</option>
                                    <option value="HVAC" <?php echo $specialty === 'HVAC' ? 'selected' : ''; ?>>HVAC</option>
                                    <option value="Appliances" <?php echo $specialty === 'Appliances' ? 'selected' : ''; ?>>Appliances</option>
                                    <option value="Structural" <?php echo $specialty === 'Structural' ? 'selected' : ''; ?>>Structural</option>
                                    <option value="Security" <?php echo $specialty === 'Security' ? 'selected' : ''; ?>>Security</option>
                                    <option value="Other" <?php echo $specialty === 'Other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            
                            <div class="flex items-end">
                                <button type="submit" class="w-full inline-flex items-center justify-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200 transform hover:scale-105">
                                    <i class="bi bi-search mr-1"></i>Apply Filters
                                </button>
                            </div>
                        </div>
                        
                        <!-- Clear Filters Button -->
                        <div class="flex justify-end pt-3 border-t border-gray-200">
                            <a href="contractors.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200">
                                <i class="bi bi-x-circle mr-1"></i>Clear All Filters
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
            
        <!-- Contractors List -->
        <div class="px-4 mb-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">
                                <i class="bi bi-people text-primary-600 mr-2"></i>Contractors (<?php echo count($contractors); ?>)
                            </h3>
                        </div>
                    </div>
                </div>
                
                <div class="p-4">
                    <?php if (empty($contractors)): ?>
                        <div class="text-center py-6">
                            <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                <i class="bi bi-people text-lg text-gray-400"></i>
                            </div>
                            <h5 class="text-sm font-medium text-gray-900 mb-1">No Contractors</h5>
                            <p class="text-gray-500 mb-4 text-xs">
                                <?php if (!empty($search) || !empty($specialty)): ?>
                                    No contractors match your search criteria.
                                <?php else: ?>
                                    Add contractors to manage maintenance assignments.
                                <?php endif; ?>
                            </p>
                            <?php if (empty($search) && empty($specialty)): ?>
                                <button type="button" class="inline-flex items-center px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" data-bs-toggle="modal" data-bs-target="#addContractorModal">
                                    <i class="bi bi-plus-circle mr-1"></i>Add First Contractor
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            <?php foreach ($contractors as $contractor): ?>
                                <?php 
                                $specialties = json_decode($contractor['specialties'] ?? '[]', true);
                                $rating = (int)$contractor['rating'];
                                ?>
                                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow duration-200">
                                    <!-- Header with name and actions -->
                                    <div class="flex justify-between items-start mb-3">
                                        <div class="flex-1">
                                            <h3 class="text-base font-semibold text-gray-900 mb-1"><?php echo htmlspecialchars($contractor['name']); ?></h3>
                                            <?php if (!empty($contractor['company'])): ?>
                                                <p class="text-xs text-gray-600"><?php echo htmlspecialchars($contractor['company']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="relative">
                                            <button class="p-1.5 text-gray-400 hover:text-gray-600 focus:outline-none focus:ring-2 focus:ring-primary-500 rounded-lg" type="button" data-bs-toggle="dropdown">
                                                <i class="bi bi-three-dots-vertical text-sm"></i>
                                            </button>
                                            <ul class="dropdown-menu">
                                                <li><a class="dropdown-item" href="#" onclick="editContractor(<?php echo htmlspecialchars(json_encode($contractor)); ?>)">
                                                    <i class="bi bi-pencil me-2"></i>Edit
                                                </a></li>
                                                <li><a class="dropdown-item text-red-600" href="#" onclick="deleteContractor(<?php echo $contractor['id']; ?>)">
                                                    <i class="bi bi-trash me-2"></i>Delete
                                                </a></li>
                                            </ul>
                                        </div>
                                    </div>
                                    
                                    <!-- Rating -->
                                    <div class="mb-3">
                                        <div class="flex items-center">
                                            <div class="flex text-yellow-400">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="bi bi-star<?php echo $i <= $rating ? '-fill' : ''; ?> text-sm"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="ml-2 text-xs text-gray-600">(<?php echo $rating; ?>/5)</span>
                                        </div>
                                    </div>
                                    
                                    <!-- Contact Information -->
                                    <div class="mb-3 space-y-1">
                                        <div class="flex items-center text-xs text-gray-600">
                                            <i class="bi bi-telephone mr-1 text-gray-400 text-sm"></i>
                                            <?php echo htmlspecialchars($contractor['phone']); ?>
                                        </div>
                                        <?php if (!empty($contractor['email'])): ?>
                                            <div class="flex items-center text-xs text-gray-600">
                                                <i class="bi bi-envelope mr-1 text-gray-400 text-sm"></i>
                                                <?php echo htmlspecialchars($contractor['email']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Specialties -->
                                    <?php if (!empty($specialties)): ?>
                                        <div class="mb-3">
                                            <div class="flex flex-wrap gap-1">
                                                <?php foreach ($specialties as $specialty): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-primary-100 text-primary-800"><?php echo htmlspecialchars($specialty); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Notes -->
                                    <?php if (!empty($contractor['notes'])): ?>
                                        <div class="pt-3 border-t border-gray-200">
                                            <p class="text-xs text-gray-600"><?php echo htmlspecialchars($contractor['notes']); ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Add/Edit Contractor Modal -->
<div class="modal fade" id="addContractorModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-xl border-0 shadow-xl">
            <div class="modal-header bg-gradient-to-r from-primary-600 to-primary-800 text-white rounded-t-xl">
                <h5 class="modal-title text-base font-semibold">Add Contractor</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="contractorForm">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="add_contractor">
                    <input type="hidden" name="id" id="contractorId">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="name" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-person mr-1"></i>Name *
                            </label>
                            <input type="text" class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="name" name="name" required>
                        </div>
                        <div>
                            <label for="company" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-building mr-1"></i>Company
                            </label>
                            <input type="text" class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="company" name="company">
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="phone" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-telephone mr-1"></i>Phone *
                            </label>
                            <input type="tel" class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="phone" name="phone" required>
                        </div>
                        <div>
                            <label for="email" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-envelope mr-1"></i>Email
                            </label>
                            <input type="email" class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="email" name="email">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-xs font-medium text-gray-700 mb-2">
                            <i class="bi bi-tools mr-1"></i>Specialties
                        </label>
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-2">
                            <?php 
                            $specialtyOptions = ['Plumbing', 'Electrical', 'HVAC', 'Appliances', 'Structural', 'Security', 'Other'];
                            foreach ($specialtyOptions as $option): 
                            ?>
                                <div class="flex items-center">
                                    <input class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded" type="checkbox" name="specialties[]" value="<?php echo $option; ?>" id="specialty_<?php echo strtolower($option); ?>">
                                    <label class="ml-2 text-xs text-gray-700" for="specialty_<?php echo strtolower($option); ?>">
                                        <?php echo $option; ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="rating" class="block text-xs font-medium text-gray-700 mb-1">
                                <i class="bi bi-star mr-1"></i>Rating (1-5)
                            </label>
                            <select class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="rating" name="rating">
                                <option value="1">1 Star</option>
                                <option value="2">2 Stars</option>
                                <option value="3">3 Stars</option>
                                <option value="4">4 Stars</option>
                                <option value="5" selected>5 Stars</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="notes" class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="bi bi-sticky mr-1"></i>Notes
                        </label>
                        <textarea class="w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200" id="notes" name="notes" rows="2" placeholder="Additional notes about this contractor..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-gray-50 px-4 py-3 rounded-b-xl">
                    <div class="flex justify-end space-x-2">
                        <button type="button" class="px-3 py-1.5 border border-gray-300 rounded-lg shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="px-3 py-1.5 border border-transparent rounded-lg shadow-sm text-xs font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200">Save Contractor</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editContractor(contractor) {
    document.getElementById('contractorForm').action = '';
    document.querySelector('input[name="action"]').value = 'update_contractor';
    document.getElementById('contractorId').value = contractor.id;
    document.getElementById('name').value = contractor.name;
    document.getElementById('company').value = contractor.company || '';
    document.getElementById('phone').value = contractor.phone;
    document.getElementById('email').value = contractor.email || '';
    document.getElementById('rating').value = contractor.rating;
    document.getElementById('notes').value = contractor.notes || '';
    
    // Clear all checkboxes first
    document.querySelectorAll('input[name="specialties[]"]').forEach(cb => cb.checked = false);
    
    // Check the contractor's specialties
    const specialties = JSON.parse(contractor.specialties || '[]');
    specialties.forEach(specialty => {
        const checkbox = document.querySelector(`input[name="specialties[]"][value="${specialty}"]`);
        if (checkbox) checkbox.checked = true;
    });
    
    document.querySelector('.modal-title').textContent = 'Edit Contractor';
    new bootstrap.Modal(document.getElementById('addContractorModal')).show();
}

function deleteContractor(id) {
    if (confirm('Are you sure you want to delete this contractor?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_contractor">
            <input type="hidden" name="id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Reset form when modal is hidden
document.getElementById('addContractorModal').addEventListener('hidden.bs.modal', function() {
    document.getElementById('contractorForm').reset();
    document.querySelector('input[name="action"]').value = 'add_contractor';
    document.querySelector('.modal-title').textContent = 'Add Contractor';
});
</script>

<style>
.card-header {
    color: white;
}

/* Blue gradient for contractor cards */
.card.h-100 {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.card.h-100:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
}

.card.h-100 .card-title {
    color: white;
    font-weight: 600;
}

.card.h-100 .text-muted {
    color: rgba(255, 255, 255, 0.8) !important;
}

.card.h-100 .badge {
    background-color: rgba(255, 255, 255, 0.2) !important;
    color: white !important;
    border: 1px solid rgba(255, 255, 255, 0.3);
}

.card.h-100 .text-warning {
    color: #ffd700 !important;
}

.card.h-100 .dropdown .btn-outline-secondary {
    background-color: rgba(255, 255, 255, 0.1);
    border-color: rgba(255, 255, 255, 0.3);
    color: white;
}

.card.h-100 .dropdown .btn-outline-secondary:hover {
    background-color: rgba(255, 255, 255, 0.2);
    border-color: rgba(255, 255, 255, 0.5);
}

.card.h-100 .dropdown-menu {
    background-color: white;
    border: none;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
}

.card.h-100 .dropdown-item {
    color: #333;
}

.card.h-100 .dropdown-item:hover {
    background-color: #f8f9fa;
}

/* Mobile Optimization */
@media (max-width: 768px) {
    .btn-toolbar {
        flex-direction: column;
        gap: 0.5rem;
    }
    
    .btn-group {
        width: 100%;
    }
    
    .btn-group .btn {
        flex: 1;
    }
    
    .card-body {
        padding: 1rem;
    }
    
    .row.g-3 > [class*="col-"] {
        margin-bottom: 1rem;
    }
    
    .d-flex.justify-content-between {
        flex-direction: column;
        gap: 1rem;
    }
    
    .d-flex.justify-content-between .btn-toolbar {
        width: 100%;
    }
    
    .col-md-6.col-lg-4 {
        margin-bottom: 1rem;
    }
}

@media (max-width: 576px) {
    .container-fluid {
        padding: 0.5rem;
    }
    
    .card {
        margin-bottom: 1rem;
    }
    
    .modal-lg {
        max-width: 95%;
    }
    
    .row.g-3 {
        margin: 0;
    }
    
    .row.g-3 > [class*="col-"] {
        padding: 0.25rem;
    }
}

/* Touch-friendly buttons */
@media (hover: none) and (pointer: coarse) {
    .btn {
        min-height: 44px;
        min-width: 44px;
    }
    
    .form-control,
    .form-select {
        min-height: 44px;
    }
}
</style>

<?php include __DIR__ . '/../app/views/footer.php'; ?>

