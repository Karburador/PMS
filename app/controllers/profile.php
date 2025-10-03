<?php
/**
 * eLease - User Profile
 * Page for users to view and edit their profile information
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require authentication
requireAuth();

$pageTitle = 'My Profile';

// Get user information
try {
    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    
    if (!$user) {
        setFlashMessage('error', 'User not found.');
        redirect('login.php');
    }
} catch (Exception $e) {
    setFlashMessage('error', 'Failed to load user information.');
    redirect('login.php');
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'update_profile' && !isAdmin()) {
            setFlashMessage('error', 'Only admin can update profile information.');
            header('Location: profile.php');
            exit;
        }
        switch ($_POST['action']) {
            case 'update_profile':
                $name = trim($_POST['name'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                
                if (empty($name)) {
                    setFlashMessage('error', 'Name is required.');
                } elseif (!validatePhone($phone)) {
                    setFlashMessage('error', 'Please enter a valid phone number.');
                } else {
                    try {
                        $db = Database::getInstance();
                        $stmt = $db->prepare("UPDATE users SET name = ?, phone = ? WHERE id = ?");
                        $stmt->execute([$name, $phone, $_SESSION['user_id']]);
                        
                        // Update session
                        $_SESSION['user_name'] = $name;
                        
                        logAction($_SESSION['user_id'], 'update', 'users', $_SESSION['user_id'], 'Profile updated');
                        setFlashMessage('success', 'Profile updated successfully.');
                        
                        header('Location: profile.php');
                        exit;
                    } catch (Exception $e) {
                        setFlashMessage('error', 'Failed to update profile: ' . $e->getMessage());
                    }
                }
                break;
                
            case 'change_password':
                $currentPassword = $_POST['current_password'] ?? '';
                $newPassword = $_POST['new_password'] ?? '';
                $confirmPassword = $_POST['confirm_password'] ?? '';
                
                if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
                    setFlashMessage('error', 'All password fields are required.');
                } elseif ($newPassword !== $confirmPassword) {
                    setFlashMessage('error', 'New passwords do not match.');
                } elseif (!password_verify($currentPassword, $user['password_hash'])) {
                    setFlashMessage('error', 'Current password is incorrect.');
                } else {
                    $passwordErrors = validatePassword($newPassword);
                    if (!empty($passwordErrors)) {
                        setFlashMessage('error', 'Password validation failed: ' . implode(', ', $passwordErrors));
                    } else {
                        try {
                            $db = Database::getInstance();
                            $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                            $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                            $stmt->execute([$newPasswordHash, $_SESSION['user_id']]);
                            
                            logAction($_SESSION['user_id'], 'update', 'users', $_SESSION['user_id'], 'Password changed');
                            setFlashMessage('success', 'Password changed successfully.');
                            
                            header('Location: profile.php');
                            exit;
                        } catch (Exception $e) {
                            setFlashMessage('error', 'Failed to change password: ' . $e->getMessage());
                        }
                    }
                }
                break;
        }
    }
}

include __DIR__ . '/../views/header.php';
?>
        <!-- Page Header -->
        <div class="bg-white border-b border-gray-200 px-4 py-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                        <i class="bi bi-person-circle mr-3 text-primary-600"></i>
                        My Profile
                    </h1>
                    <p class="mt-1 text-sm text-gray-600">Manage your account information and security settings</p>
                </div>
            </div>
        </div>
        
        <!-- Flash Messages -->
        <div class="px-4 py-2">
            <?php displayFlashMessage(); ?>
        </div>
        
        <!-- Main Content -->
        <div class="px-4 pb-4">
            <div class="max-w-4xl mx-auto">
                <!-- Profile Information -->
                <div class="bg-white border border-gray-200 mb-4">
                    <div class="border-b border-gray-200 px-4 py-3">
                        <h2 class="text-lg font-medium text-gray-900">Profile Information</h2>
                    </div>
                    <div class="p-4">
                        <form method="POST">
                            <input type="hidden" name="action" value="update_profile">
                            <?php echo getCsrfTokenField(); ?>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Full Name *</label>
                                    <input type="text" class="w-full px-3 py-2 border border-gray-300 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500" id="name" name="name"
                                           value="<?php echo htmlspecialchars($user['name']); ?>" <?php echo isAdmin() ? '' : 'readonly'; ?> required>
                                </div>
                                <div>
                                    <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email Address</label>
                                    <input type="email" class="w-full px-3 py-2 border border-gray-300 bg-gray-50 text-gray-500" id="email" 
                                           value="<?php echo htmlspecialchars($user['email']); ?>" readonly>
                                    <p class="mt-1 text-xs text-gray-500">Email cannot be changed</p>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Phone Number</label>
                                    <input type="tel" class="w-full px-3 py-2 border border-gray-300 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500" id="phone" name="phone"
                                           value="<?php echo htmlspecialchars($user['phone']); ?>" <?php echo isAdmin() ? '' : 'readonly'; ?>>
                                </div>
                                <div>
                                    <label for="role" class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                                    <input type="text" class="w-full px-3 py-2 border border-gray-300 bg-gray-50 text-gray-500" id="role" 
                                           value="<?php echo ucfirst(htmlspecialchars($user['role'])); ?>" readonly>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label for="created_at" class="block text-sm font-medium text-gray-700 mb-1">Member Since</label>
                                    <input type="text" class="w-full px-3 py-2 border border-gray-300 bg-gray-50 text-gray-500" id="created_at" 
                                           value="<?php echo formatDateTime($user['created_at']); ?>" readonly>
                                </div>
                                <div>
                                    <label for="last_updated" class="block text-sm font-medium text-gray-700 mb-1">Last Updated</label>
                                    <input type="text" class="w-full px-3 py-2 border border-gray-300 bg-gray-50 text-gray-500" id="last_updated" 
                                           value="<?php echo formatDateTime($user['updated_at']); ?>" readonly>
                                </div>
                            </div>
                            
                            <div class="flex justify-end">
                                <?php if (isAdmin()): ?>
                                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium hover:bg-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-500">
                                    Update Profile
                                </button>
                                <?php else: ?>
                                <div class="text-center">
                                    <p class="text-sm text-gray-500">Profile changes are managed by the administrator.</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Change Password -->
                <div class="bg-white border border-gray-200 mb-4">
                    <div class="border-b border-gray-200 px-4 py-3">
                        <h2 class="text-lg font-medium text-gray-900">Change Password</h2>
                    </div>
                    <div class="p-4">
                        <form method="POST">
                            <input type="hidden" name="action" value="change_password">
                            <?php echo getCsrfTokenField(); ?>
                            
                            <div class="mb-3">
                                <label for="current_password" class="block text-sm font-medium text-gray-700 mb-1">Current Password *</label>
                                <input type="password" class="w-full px-3 py-2 border border-gray-300 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500" id="current_password" 
                                       name="current_password" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="new_password" class="block text-sm font-medium text-gray-700 mb-1">New Password *</label>
                                <input type="password" class="w-full px-3 py-2 border border-gray-300 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500" id="new_password" 
                                       name="new_password" required>
                                <p class="mt-1 text-xs text-gray-500">
                                    Must be at least <?php echo PASSWORD_MIN_LENGTH; ?> characters with uppercase, lowercase, and number
                                </p>
                            </div>
                            
                            <div class="mb-4">
                                <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password *</label>
                                <input type="password" class="w-full px-3 py-2 border border-gray-300 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500" id="confirm_password" 
                                       name="confirm_password" required>
                            </div>
                            
                            <div class="flex justify-end">
                                <button type="submit" class="px-4 py-2 bg-orange-600 text-white text-sm font-medium hover:bg-orange-700 focus:outline-none focus:ring-1 focus:ring-orange-500">
                                    Change Password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Additional Information for Admin Users -->
            <?php if (isAdmin()): ?>
                <div class="max-w-4xl mx-auto mt-4">
                    <div class="bg-white border border-gray-200">
                        <div class="border-b border-gray-200 px-4 py-3">
                            <h2 class="text-lg font-medium text-gray-900">Administrator Information</h2>
                        </div>
                        <div class="p-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div class="space-y-2">
                                    <div>
                                        <p class="font-medium text-gray-900">Role</p>
                                        <p class="text-sm text-gray-600">System Administrator</p>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-900">Permissions</p>
                                        <p class="text-sm text-gray-600">Full system access</p>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-900">Last Login</p>
                                        <p class="text-sm text-gray-600"><?php echo formatDateTime(date('Y-m-d H:i:s')); ?></p>
                                    </div>
                                </div>
                                <div class="space-y-2">
                                    <div>
                                        <p class="font-medium text-gray-900">System Access</p>
                                        <p class="text-sm text-gray-600">All modules</p>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-900">User Management</p>
                                        <p class="text-sm text-gray-600">Create, edit, delete users</p>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-900">System Logs</p>
                                        <p class="text-sm text-gray-600">View all activity logs</p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="flex flex-col sm:flex-row gap-2 justify-center">
                                <a href="admin_dashboard.php" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium hover:bg-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-500">
                                    Go to Dashboard
                                </a>
                                <a href="logs.php" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium hover:bg-gray-50 focus:outline-none focus:ring-1 focus:ring-blue-500">
                                    View System Logs
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

<script>
// Password visibility toggle
document.addEventListener('DOMContentLoaded', function() {
    const passwordFields = document.querySelectorAll('input[type="password"]');
    
    passwordFields.forEach(field => {
        const toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'absolute inset-y-0 right-0 flex items-center justify-center w-10 h-full text-gray-400 hover:text-primary-600 focus:outline-none transition-colors';
        toggleBtn.innerHTML = '<i class="bi bi-eye"></i>';
        
        const wrapper = document.createElement('div');
        wrapper.className = 'relative';
        field.parentNode.insertBefore(wrapper, field);
        wrapper.appendChild(field);
        wrapper.appendChild(toggleBtn);
        
        // Add padding to field for button space
        field.classList.add('pr-10');
        
        toggleBtn.addEventListener('click', function() {
            const type = field.getAttribute('type') === 'password' ? 'text' : 'password';
            field.setAttribute('type', type);
            this.innerHTML = type === 'password' ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
        });
    });
});
</script>

<?php include __DIR__ . '/../views/footer.php'; ?>
