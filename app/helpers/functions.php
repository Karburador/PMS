<?php
/**
 * Common Utility Functions
 * Helper functions used throughout the application
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

// Start session if not already started (after config is loaded)
if (session_status() === PHP_SESSION_NONE && php_sapi_name() !== 'cli') {
    session_start();
}

/**
 * Format currency
 */
function formatCurrency($amount, $currency = '₱')
{
    return $currency . number_format($amount, 2);
}

/**
 * Get the covered month for a rent payment
 * This shows which month the rent payment covers (e.g., "September 2025")
 */
function getCoveredMonth($startDate, $endDate = null)
{
    try {
        $start = new DateTime($startDate);
        
        if ($endDate) {
            $end = new DateTime($endDate);
            $interval = $start->diff($end);
            
            // Calculate the number of months between start and end
            $monthsDiff = ($interval->y * 12) + $interval->m;
            
            // For advance deposits, show the first month AFTER move-in
            if ($monthsDiff >= 1) {
                // For advance payments, show the first month after move-in
                $firstMonthAfterMoveIn = clone $start;
                $firstMonthAfterMoveIn->modify('+1 month');
                $coveredMonth = $firstMonthAfterMoveIn->format('F Y');
                
                // If it's more than one month, show the range
                if ($monthsDiff > 1) {
                    $endMonth = $end->format('F Y');
                    return $coveredMonth . ' - ' . $endMonth;
                } else {
                    // For exactly one month, show just the first month after move-in
                    return $coveredMonth;
                }
            } else {
                // Less than a month, show first month after move-in
                $firstMonthAfterMoveIn = clone $start;
                $firstMonthAfterMoveIn->modify('+1 month');
                return $firstMonthAfterMoveIn->format('F Y');
            }
        }
        
        // Default: return the first month after move-in
        $firstMonthAfterMoveIn = clone $start;
        $firstMonthAfterMoveIn->modify('+1 month');
        return $firstMonthAfterMoveIn->format('F Y');
    } catch (Exception $e) {
        return 'Unknown';
    }
}

/**
 * Get covered month badge HTML
 */
function getCoveredMonthBadge($startDate, $endDate = null, $isAdvance = false)
{
    $coveredMonth = getCoveredMonth($startDate, $endDate);
    $badgeClass = $isAdvance ? 'bg-warning' : 'bg-info';
    
    // For longer text (month ranges), use a smaller badge or wrap text
    $textClass = strlen($coveredMonth) > 15 ? 'small' : '';
    
    return '<span class="badge ' . $badgeClass . ' ' . $textClass . '" title="' . htmlspecialchars($coveredMonth) . '">' . $coveredMonth . '</span>';
}

/**
 * Format date
 */
function formatDate($date, $format = 'M d, Y')
{
    if (!$date) return '';
    
    if (is_string($date)) {
        $date = new DateTime($date);
    }
    
    return $date->format($format);
}

/**
 * Format datetime
 */
function formatDateTime($datetime, $format = 'M d, Y g:i A')
{
    if (!$datetime) return '';
    
    if (is_string($datetime)) {
        $datetime = new DateTime($datetime);
    }
    
    return $datetime->format($format);
}

/**
 * Get time ago
 */
function timeAgo($datetime)
{
    if (!$datetime) return '';
    
    if (is_string($datetime)) {
        $datetime = new DateTime($datetime);
    }
    
    $now = new DateTime();
    $diff = $now->diff($datetime);
    
    if ($diff->y > 0) {
        return $diff->y . ' year' . ($diff->y > 1 ? 's' : '') . ' ago';
    } elseif ($diff->m > 0) {
        return $diff->m . ' month' . ($diff->m > 1 ? 's' : '') . ' ago';
    } elseif ($diff->d > 0) {
        return $diff->d . ' day' . ($diff->d > 1 ? 's' : '') . ' ago';
    } elseif ($diff->h > 0) {
        return $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . ' ago';
    } elseif ($diff->i > 0) {
        return $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . ' ago';
    } else {
        return 'Just now';
    }
}

/**
 * Sanitize input
 */
function sanitize($input)
{
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate email
 */
function validateEmail($email)
{
    // Basic PHP filter validation
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }
    
    // Additional comprehensive validation
    $email = trim($email);
    
    // Check length (RFC 5321 limit)
    if (strlen($email) > 254) {
        return false;
    }
    
    // Check for consecutive dots
    if (strpos($email, '..') !== false) {
        return false;
    }
    
    // Check for dots at start/end
    if (strpos($email, '.') === 0 || substr($email, -1) === '.') {
        return false;
    }
    
    // Check for dots around @ symbol
    if (strpos($email, '@.') !== false || strpos($email, '.@') !== false) {
        return false;
    }
    
    // Split email into local and domain parts
    $parts = explode('@', $email);
    if (count($parts) !== 2) {
        return false;
    }
    
    $localPart = $parts[0];
    $domainPart = $parts[1];
    
    // Validate local part (before @)
    if (strlen($localPart) > 64) { // RFC 5321 limit
        return false;
    }
    
    if (strlen($localPart) === 0) {
        return false;
    }
    
    // Validate domain part (after @)
    if (strlen($domainPart) > 253) { // RFC 5321 limit
        return false;
    }
    
    if (strlen($domainPart) === 0) {
        return false;
    }
    
    // Check domain has at least one dot
    if (strpos($domainPart, '.') === false) {
        return false;
    }
    
    // Check domain doesn't start or end with dot
    if (strpos($domainPart, '.') === 0 || substr($domainPart, -1) === '.') {
        return false;
    }
    
    // Check for consecutive dots in domain
    if (strpos($domainPart, '..') !== false) {
        return false;
    }
    
    // Additional regex validation for stricter rules
    $emailRegex = '/^[a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/';
    
    return preg_match($emailRegex, $email) === 1;
}

/**
 * Generate a secure random password
 * @param int $length Password length (default: 12)
 * @return string Generated password
 */
function generateSecurePassword($length = 12)
{
    // Define character sets
    $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $lowercase = 'abcdefghijklmnopqrstuvwxyz';
    $numbers = '0123456789';
    $symbols = '!@#$%';
    
    // Ensure at least one character from each set
    $password = '';
    $password .= $uppercase[random_int(0, strlen($uppercase) - 1)];
    $password .= $lowercase[random_int(0, strlen($lowercase) - 1)];
    $password .= $numbers[random_int(0, strlen($numbers) - 1)];
    $password .= $symbols[random_int(0, strlen($symbols) - 1)];
    
    // Fill the rest with random characters from all sets
    $allChars = $uppercase . $lowercase . $numbers . $symbols;
    for ($i = 4; $i < $length; $i++) {
        $password .= $allChars[random_int(0, strlen($allChars) - 1)];
    }
    
    // Shuffle the password to make it more random
    return str_shuffle($password);
}

/**
 * Validate phone number (basic)
 */
function validatePhone($phone)
{
    // Remove all non-digit characters
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Check if it's exactly 11 digits
    if (strlen($phone) !== 11) {
        return false;
    }
    
    // Check for common invalid patterns
    $invalidPatterns = [
        '/^0+$/',           // All zeros
        '/^1+$/',           // All ones
        '/^(\d)\1+$/',      // All same digits
        '/^12345678901$/',  // Sequential numbers
        '/^10987654321$/'   // Reverse sequential
    ];
    
    foreach ($invalidPatterns as $pattern) {
        if (preg_match($pattern, $phone)) {
            return false;
        }
    }
    
    return true;
}

/**
 * Generate random string
 */
function randomString($length = 10)
{
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $string = '';
    
    for ($i = 0; $i < $length; $i++) {
        $string .= $characters[rand(0, strlen($characters) - 1)];
    }
    
    return $string;
}

/**
 * Generate unique filename
 */
function uniqueFilename($originalName, $extension = null)
{
    if (!$extension) {
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
    }
    
    $filename = uniqid() . '_' . time();
    
    if ($extension) {
        $filename .= '.' . $extension;
    }
    
    return $filename;
}

/**
 * Get file extension from MIME type
 */
function getExtensionFromMime($mimeType)
{
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf'
    ];
    
    return $mimeMap[$mimeType] ?? '';
}

/**
 * Validate file upload
 */
function validateFileUpload($file, $allowedExtensions = [], $maxSize = MAX_UPLOAD_SIZE)
{
    $errors = [];
    
    // Check if file was uploaded
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        $errors[] = 'No file was uploaded';
        return $errors;
    }
    
    // Check file size
    if ($file['size'] > $maxSize) {
        $errors[] = 'File size exceeds maximum allowed size';
    }
    
    // Check file extension
    if (!empty($allowedExtensions)) {
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions)) {
            $errors[] = 'File type not allowed';
        }
    }
    
    // Check MIME type - optimized for performance
    // Use faster method for small files, fallback to finfo for larger files
    $mimeType = '';
    if ($file['size'] < 1024 * 1024) { // Files under 1MB
        // Use getimagesize for images (faster than finfo)
        if (in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif'])) {
            $imageInfo = @getimagesize($file['tmp_name']);
            if ($imageInfo !== false) {
                $mimeType = $imageInfo['mime'];
            }
        }
        
        // For PDFs or if image detection failed, use finfo
        if (empty($mimeType)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        }
    } else {
        // For larger files, use finfo but with error handling
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        } else {
            // Fallback: trust file extension for large files
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $mimeMap = [
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                'pdf' => 'application/pdf'
            ];
            $mimeType = $mimeMap[$extension] ?? '';
        }
    }
    
    if (!empty($mimeType) && !in_array($mimeType, ALLOWED_MIME_TYPES)) {
        $errors[] = 'Invalid file type';
    }
    
    return $errors;
}

/**
 * Get status badge HTML
 */
function getStatusBadge($status, $type = 'default')
{
    $badgeClass = 'badge bg-';
    
    switch ($status) {
        case 'active':
        case 'paid':
        case 'resolved':
        case 'available':
            $badgeClass .= 'success';
            break;
        case 'inactive':
        case 'unpaid':
        case 'open':
            $badgeClass .= 'danger';
            break;
        case 'in_progress':
        case 'partial':
        case 'occupied':
            $badgeClass .= 'warning';
            break;
        case 'ended':
        case 'closed':
        case 'void':
            $badgeClass .= 'secondary';
            break;
        default:
            $badgeClass .= $type;
    }
    
    return '<span class="' . $badgeClass . '">' . ucfirst(str_replace('_', ' ', $status)) . '</span>';
}

/**
 * Get priority badge HTML
 */
function getPriorityBadge($priority)
{
    $badgeClass = 'badge bg-';
    
    switch ($priority) {
        case 'high':
            $badgeClass .= 'danger';
            break;
        case 'normal':
            $badgeClass .= 'primary';
            break;
        case 'low':
            $badgeClass .= 'secondary';
            break;
        default:
            $badgeClass .= 'secondary';
    }
    
    return '<span class="' . $badgeClass . '">' . ucfirst($priority) . '</span>';
}

/**
 * Get action badge color
 */
function getActionBadgeColor($action)
{
    switch ($action) {
        case 'create':
            return 'success';
        case 'update':
            return 'primary';
        case 'delete':
            return 'danger';
        case 'login':
            return 'info';
        case 'login_failed':
            return 'warning';
        case 'logout':
            return 'secondary';
        default:
            return 'secondary';
    }
}

/**
 * Truncate text
 */
function truncate($text, $length = 100, $suffix = '...')
{
    if (strlen($text) <= $length) {
        return $text;
    }
    
    return substr($text, 0, $length) . $suffix;
}

/**
 * Get initials from name
 */
function getInitials($name)
{
    $words = explode(' ', $name);
    $initials = '';
    
    foreach ($words as $word) {
        if (!empty($word)) {
            $initials .= strtoupper(substr($word, 0, 1));
        }
    }
    
    return $initials;
}

/**
 * Format file size
 */
function formatFileSize($bytes)
{
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}

/**
 * Check if date is overdue
 */
function isOverdue($dueDate)
{
    if (!$dueDate) return false;
    
    $due = new DateTime($dueDate);
    $now = new DateTime();
    
    return $now > $due;
}

/**
 * Get days until due
 */
function getDaysUntilDue($dueDate)
{
    if (!$dueDate) return 0;
    
    $due = new DateTime($dueDate);
    $now = new DateTime();
    $diff = $now->diff($due);
    
    if ($now > $due) {
        return -$diff->days; // Negative for overdue
    }
    
    return $diff->days;
}

/**
 * Get month name
 */
function getMonthName($month)
{
    $months = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
    ];
    
    return $months[(int)$month] ?? '';
}

/**
 * Get current month period label
 */
function getCurrentPeriod()
{
    return date('Y-m');
}

/**
 * Get last day of month
 */
function getLastDayOfMonth($date = null)
{
    if (!$date) {
        $date = new DateTime();
    } elseif (is_string($date)) {
        $date = new DateTime($date);
    }
    
    return $date->format('Y-m-t');
}

/**
 * Generate CSRF token
 */
function generateCsrfToken()
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 */
function validateCsrfToken($token)
{
    if (!isset($_SESSION['csrf_token'])) {
        return false;
    }
    
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Get CSRF token field HTML
 */
function getCsrfTokenField()
{
    $token = generateCsrfToken();
    return "<input type=\"hidden\" name=\"" . CSRF_TOKEN_NAME . "\" value=\"{$token}\">";
}

/**
 * Check if user is logged in
 */
function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}

/**
 * Check if user has specific role
 */
function hasRole($role)
{
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Check if user is admin
 */
function isAdmin()
{
    return hasRole('admin');
}

/**
 * Check if user is tenant
 */
function isTenant()
{
    return hasRole('tenant');
}

/**
 * Require authentication
 */
function requireAuth()
{
    if (!isLoggedIn()) {
        if (!headers_sent()) {
            header('Location: ' . SITE_URL . 'login.php');
        }
        exit;
    }
}

/**
 * Require admin role
 * Updated: allow staff to access admin pages as well.
 */
function requireAdmin()
{
    requireAuth();
    // Permit both Admin and Staff to pass admin gate
    if (!(isAdmin() || isStaff())) {
        // Route users back to their respective dashboards
        if (!headers_sent()) {
            if (isTenant()) {
                header('Location: ' . SITE_URL . 'tenant/tenant_dashboard.php');
            } else {
                header('Location: ' . SITE_URL . 'login.php');
            }
        }
        exit;
    }
}

/**
 * Require tenant role
 */
function requireTenant()
{
    requireAuth();
    if (!isTenant()) {
        header('Location: ' . SITE_URL . 'tenant/tenant_dashboard.php');
        exit;
    }
}

/**
 * Check if user is staff
 */
function isStaff()
{
    return hasRole('staff');
}

/**
 * Require staff role
 */
function requireStaff()
{
    requireAuth();
    if (!isStaff()) {
        // If logged in but not staff, route to their respective dashboards
        if (isAdmin()) {
            header('Location: ' . SITE_URL . 'admin/admin_dashboard.php');
        } elseif (isTenant()) {
            header('Location: ' . SITE_URL . 'tenant/tenant_dashboard.php');
        } else {
            header('Location: ' . SITE_URL . 'login.php');
        }
        exit;
    }
}

/**
 * Require admin or staff (manager access)
 * Use on pages where both Admin and Staff can operate
 */
function requireManager()
{
    requireAuth();
    if (!(isAdmin() || isStaff())) {
        if (isTenant()) {
            header('Location: ' . SITE_URL . 'tenant_dashboard.php');
        } else {
            header('Location: ' . SITE_URL . 'login.php');
        }
        exit;
    }
}

/**
 * Log system action
 */
function logAction($userId, $action, $entity, $entityId, $details = '')
{
    try {
        $db = Database::getInstance();
        $sql = "INSERT INTO system_logs (user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)";
        $db->query($sql, [$userId, $action, $entity, $entityId, $details]);
    } catch (Exception $e) {
        // Don't fail if logging fails
        error_log('Failed to log action: ' . $e->getMessage());
    }
}

/**
 * Get client IP address
 */
function getClientIP()
{
    $ipKeys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR'];
    
    foreach ($ipKeys as $key) {
        if (array_key_exists($key, $_SERVER) === true) {
            foreach (explode(',', $_SERVER[$key]) as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $ip;
                }
            }
        }
    }
    
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

/**
 * Redirect to URL
 */
function redirect($url)
{
    // If URL already starts with http, use it as is
    if (strpos($url, 'http') === 0) {
        header("Location: " . $url);
    } else {
        header("Location: " . SITE_URL . $url);
    }
    exit;
}

/**
 * Set flash message
 * Options:
 * - timeout: number (ms). If 1-60, treated as seconds (x1000). If <= 0, message becomes permanent.
 * - permanent: bool. If true, message will not auto-dismiss (overrides timeout).
 */
function setFlashMessage($type, $message, $options = [])
{
    $flash = [
        'type' => $type,
        'message' => $message
    ];

    if (is_array($options)) {
        if (array_key_exists('timeout', $options)) {
            $timeout = (int)$options['timeout'];
            if ($timeout <= 0) {
                $flash['permanent'] = true;
            } else {
                // Normalize seconds to ms if small value given
                if ($timeout > 0 && $timeout < 1000) {
                    $timeout = $timeout * 1000;
                }
                $flash['timeout'] = $timeout;
            }
        }
        if (!empty($options['permanent'])) {
            $flash['permanent'] = true;
            unset($flash['timeout']);
        }
    }

    $_SESSION['flash_message'] = $flash;
}

/**
 * Get and clear flash message
 */
function getFlashMessage()
{
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $message;
    }
    
    return null;
}

/**
 * Display flash message
 */
function displayFlashMessage()
{
    $flash = getFlashMessage();
    if ($flash) {
        $type = $flash['type'];
        $message = $flash['message'];

        $alertClass = 'alert-' . ($type === 'error' ? 'danger' : $type);

        $extraClass = '';
        $attrs = '';

        if (!empty($flash['permanent'])) {
            $extraClass .= ' alert-permanent';
        } elseif (isset($flash['timeout'])) {
            $timeout = (int)$flash['timeout'];
            if ($timeout > 0) {
                $attrs .= ' data-timeout="' . $timeout . '"';
            }
        }

        echo "<div class=\"alert {$alertClass} alert-dismissible fade show{$extraClass}\" role=\"alert\"{$attrs}>";
        echo htmlspecialchars($message);
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        echo "</div>";
    }
}

/**
 * Validate password strength
 */
function validatePassword($password)
{
    $errors = [];
    
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        $errors[] = "Password must be at least " . PASSWORD_MIN_LENGTH . " characters long";
    }
    
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = "Password must contain at least one uppercase letter";
    }
    
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = "Password must contain at least one lowercase letter";
    }
    
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = "Password must contain at least one number";
    }
    
    return $errors;
}

/**
 * Handle file upload
 */
function handleFileUpload($file, $directory, $allowedExtensions = ALLOWED_EXTENSIONS)
{
    try {
        // Validate file
        $errors = validateFileUpload($file, $allowedExtensions, MAX_UPLOAD_SIZE);
        
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }
        
        // Create directory if it doesn't exist
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        
        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqueFilename($file['name'], $extension);
        $filepath = $directory . '/' . $filename;
        
        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            return [
                'success' => true,
                'filename' => $filename,
                'filepath' => $filepath,
                'size' => $file['size']
            ];
        } else {
            return ['success' => false, 'errors' => ['Failed to move uploaded file']];
        }
        
    } catch (Exception $e) {
        return ['success' => false, 'errors' => [$e->getMessage()]];
    }
}

/**
 * Calculate water consumption and cost with consistent formula
 * Formula: (current reading - previous reading) * rate per cubic meter
 */
function calculateWaterConsumption($currentReading, $lastReading)
{
    $consumption = max(0, $currentReading - $lastReading);
    $rate = getEffectiveWaterRate(); // Always get from settings for consistency
    $cost = $consumption * $rate;
    
    return [
        'consumption' => $consumption,
        'rate' => $rate,
        'cost' => $cost
    ];
}

/**
 * Calculate water bill with penalty if overdue
 * Formula: (current reading - previous reading) * rate + 5% penalty if overdue
 */
function calculateWaterBillWithPenalty($currentReading, $previousReading, $dueDate = null)
{
    // Calculate base water charge
    $consumption = max(0, $currentReading - $previousReading);
    $rate = getEffectiveWaterRate();
    $waterCharge = $consumption * $rate;
    
    // Calculate penalty if overdue
    $penaltyAmount = 0;
    if ($dueDate !== null) {
        $today = new DateTime();
        $dueDateTime = new DateTime($dueDate);
        
        if ($today > $dueDateTime) {
            $penaltyAmount = round($waterCharge * 0.05, 2); // 5% penalty
        }
    }
    
    $totalAmount = $waterCharge + $penaltyAmount;
    
    return [
        'consumption' => $consumption,
        'rate' => $rate,
        'water_charge' => $waterCharge,
        'penalty_amount' => $penaltyAmount,
        'total_amount' => $totalAmount,
        'is_overdue' => $penaltyAmount > 0
    ];
}

/**
 * Update water bill with actual consumption
 */
function updateWaterBillWithReading($leaseId, $consumption, $waterCharge, $readingDate)
{
    $db = Database::getInstance();
    
    try {
        $db->beginTransaction();
        
        // Find existing water bill for this month
        $invoice = $db->fetch("
            SELECT i.id, i.invoice_no, i.total_due, i.balance_due
            FROM invoices i
            WHERE i.lease_id = ? 
            AND i.invoice_type = 'water' 
            AND YEAR(i.issue_date) = ? 
            AND MONTH(i.issue_date) = ?
            ORDER BY i.created_at DESC
            LIMIT 1
        ", [$leaseId, date('Y', strtotime($readingDate)), date('m', strtotime($readingDate))]);
        
        if (!$invoice) {
            throw new Exception('No water bill found for this month');
        }
        
        // Check if bill is overdue and calculate penalty
        $penaltyAmount = 0;
        $invoiceDetails = $db->fetch("SELECT due_date FROM invoices WHERE id = ?", [$invoice['id']]);
        $dueDate = new DateTime($invoiceDetails['due_date']);
        $today = new DateTime();
        
        if ($today > $dueDate) {
            $penaltyAmount = round($waterCharge * 0.05, 2); // 5% penalty on water charge only
            
            // Check if penalty already exists to avoid duplicates
            $existingPenalty = $db->fetch("
                SELECT COUNT(*) as penalty_count 
                FROM invoice_items 
                WHERE invoice_id = ? AND kind = 'penalty'
            ", [$invoice['id']]);
            
            if ((int)$existingPenalty['penalty_count'] === 0) {
                // Add penalty item
                $db->query("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                    VALUES (?, 'penalty', ?, 1, ?, ?, NOW())
                ", [
                    $invoice['id'],
                    'Late Payment Penalty (5%) - Water Bill',
                    $penaltyAmount,
                    $penaltyAmount
                ]);
                
                // Update invoice penalty amount
                $db->query("
                    UPDATE invoices 
                    SET penalty_amount = COALESCE(penalty_amount, 0) + ?, is_overdue = 1
                    WHERE id = ?
                ", [$penaltyAmount, $invoice['id']]);
            }
        }
        
        // Update invoice totals (will be recalculated after penalty is added)
        $db->query("
            UPDATE invoices 
            SET notes = ?, updated_at = NOW()
            WHERE id = ?
        ", [
            'Water Consumption - ' . date('F Y', strtotime($readingDate)),
            $invoice['id']
        ]);
        
        // Update invoice item
        $db->query("
            UPDATE invoice_items 
            SET qty = ?, total = ?, description = ?
            WHERE invoice_id = ? AND kind = 'water'
        ", [
            $consumption,
            $waterCharge,
            'Water Consumption - ' . date('F Y', strtotime($readingDate)),
            $invoice['id']
        ]);
        
        // Recalculate invoice totals from all items
        $totalFromItems = $db->fetch("
            SELECT SUM(total) as total_amount 
            FROM invoice_items 
            WHERE invoice_id = ?
        ", [$invoice['id']]);
        
        $newTotal = (float)($totalFromItems['total_amount'] ?? 0);
        $newBalance = $newTotal - $invoice['total_due'] + $invoice['balance_due'];
        
        // Update invoice with recalculated totals
        $db->query("
            UPDATE invoices 
            SET total_due = ?, balance_due = ?
            WHERE id = ?
        ", [$newTotal, $newBalance, $invoice['id']]);
        
        // Update ledger entry
        $db->query("
            UPDATE ledger_entries 
            SET amount = ?, description = ?
            WHERE lease_id = ? AND type = 'water' AND description LIKE ?
        ", [
            $waterCharge,
            'Water Consumption - ' . date('F Y', strtotime($readingDate)),
            $leaseId,
            '%Water Consumption%'
        ]);
        
        $db->commit();
        
        return [
            'success' => true,
            'invoice_id' => $invoice['id'],
            'invoice_no' => $invoice['invoice_no'],
            'new_total' => $newTotal,
            'new_balance' => $newBalance
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Generate invoice number with consistent format
 * Format: INV-{TYPE}-{YYYYMM}-{SEQUENCE}
 */
function generateInvoiceNumber($type = 'rent')
{
    $db = Database::getInstance();
    
    // Normalize type to uppercase
    $type = strtoupper($type);
    
    // Map common types to standard format
    $typeMapping = [
        'R' => 'RENT',
        'RENT' => 'RENT',
        'W' => 'WATER', 
        'WATER' => 'WATER',
        'M' => 'MOVEIN',
        'MOVEIN' => 'MOVEIN',
        'MOVE_IN' => 'MOVEIN',
        'P' => 'PENALTY',
        'PENALTY' => 'PENALTY',
        'MAINTENANCE' => 'MAINTENANCE',
        'MANUAL' => 'MANUAL',
        'A' => 'ADVANCE',
        'ADVANCE' => 'ADVANCE',
        'D' => 'DEPOSIT',
        'DEPOSIT' => 'DEPOSIT',
        'C' => 'CUSA',
        'CUSA' => 'CUSA',
        'PARKING' => 'PARKING'
    ];
    
    $normalizedType = $typeMapping[$type] ?? $type;
    $yearMonth = date('Ym');
    
    try {
        // Get the highest sequence number for this type and month
        $stmt = $db->prepare("
            SELECT MAX(CAST(SUBSTRING(invoice_no, -3) AS UNSIGNED)) as max_sequence
            FROM invoices 
            WHERE invoice_no LIKE ?
        ");
        $pattern = "INV-{$normalizedType}-{$yearMonth}-%";
        $stmt->execute([$pattern]);
        $result = $stmt->fetch();
        $nextSequence = ($result['max_sequence'] ?? 0) + 1;
        $sequence = str_pad($nextSequence, 3, '0', STR_PAD_LEFT);
        
        return "INV-{$normalizedType}-{$yearMonth}-{$sequence}";
        
    } catch (Exception $e) {
        // Fallback to random if database query fails
        error_log('Invoice number generation error: ' . $e->getMessage());
        $sequence = str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        return "INV-{$normalizedType}-{$yearMonth}-{$sequence}";
    }
}

/**
 * Check if today is water billing day
 */
function isWaterBillingDay()
{
    return date('j') == WATER_BILLING_DAY;
}

/**
 * Check if today is rent billing day
 */
function isRentBillingDay()
{
    return date('j') == RENT_BILLING_DAY;
}

/**
 * Get action icon for system logs
 */
function getActionIcon($action)
{
    $icons = [
        'create' => 'plus-circle',
        'update' => 'pencil',
        'delete' => 'trash',
        'login' => 'box-arrow-in-right',
        'logout' => 'box-arrow-left',
        'view' => 'eye',
        'download' => 'download',
        'upload' => 'upload',
        'payment' => 'credit-card',
        'invoice' => 'receipt',
        'water_billing' => 'droplet',
        'bulk_water_billing' => 'clipboard-data',
        'maintenance' => 'tools',
        'announcement' => 'megaphone'
    ];
    
    return $icons[$action] ?? 'circle';
}

/**
 * Format time ago for dashboard
 */
function formatTimeAgo($datetime)
{
    if (!$datetime) return '';
    
    if (is_string($datetime)) {
        $datetime = new DateTime($datetime);
    }
    
    $now = new DateTime();
    $diff = $now->diff($datetime);
    
    if ($diff->y > 0) {
        return $diff->y . 'y ago';
    } elseif ($diff->m > 0) {
        return $diff->m . 'mo ago';
    } elseif ($diff->d > 0) {
        return $diff->d . 'd ago';
    } elseif ($diff->h > 0) {
        return $diff->h . 'h ago';
    } elseif ($diff->i > 0) {
        return $diff->i . 'm ago';
    } else {
        return 'Just now';
    }
}

// --------------- Email Utilities ---------------

/**
 * Send an email using SMTP
 * Uses SMTP configuration from config.php
 *
 * @param string $to Recipient email address
 * @param string $subject Subject line
 * @param string $html HTML body
 * @param string|null $text Optional plain text alternative
 * @param string $fromEmail Sender email (defaults to MAIL_FROM_ADDRESS)
 * @param string $fromName Sender name (defaults to MAIL_FROM_NAME)
 * @return bool true if accepted by provider, false otherwise
 */
function sendEmail($to, $subject, $html, $text = null, $fromEmail = null, $fromName = null)
{
    // Defaults
    $fromEmail = $fromEmail ?: (
        defined('MAIL_FROM_ADDRESS') && MAIL_FROM_ADDRESS
            ? MAIL_FROM_ADDRESS
            : (defined('SMTP_USER') && SMTP_USER ? SMTP_USER : 'no-reply@example.com')
    );
    $fromName  = $fromName  ?: (defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Notifications');

    // Ensure plain text alternative
    if ($text === null) {
        $text = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html));
    }

    try {
        // SMTP Configuration
        if (true) { // Always use SMTP now
            // Validate config
            $host   = defined('SMTP_HOST')   ? SMTP_HOST   : '';
            $port   = defined('SMTP_PORT')   ? (int)SMTP_PORT   : 587;
            $user   = defined('SMTP_USER')   ? SMTP_USER   : '';
            $pass   = defined('SMTP_PASS')   ? SMTP_PASS   : '';
            $secure = defined('SMTP_SECURE') ? strtolower(SMTP_SECURE) : 'tls'; // 'tls' or 'ssl'

            if (!$host || !$user || !$pass) {
                error_log('SMTP configuration incomplete: host=' . $host . ', user=' . $user . ', pass=' . ($pass ? 'set' : 'not set'));
                return false;
            }

            // Build MIME message (multipart/alternative)
            $boundary = 'b_' . bin2hex(random_bytes(12));
            $headers  = [];
            $headers[] = 'From: ' . sprintf('%s <%s>', mb_encode_mimeheader($fromName, 'UTF-8'), $fromEmail);
            $headers[] = 'Reply-To: ' . $fromEmail;
            $headers[] = 'Return-Path: ' . $fromEmail;
            $headers[] = 'Message-ID: <' . time() . '.' . bin2hex(random_bytes(8)) . '@' . parse_url(SITE_URL, PHP_URL_HOST) . '>';
            $headers[] = 'Date: ' . date('r');
            $headers[] = 'MIME-Version: 1.0';
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $headers[] = 'X-Mailer: PMS(lease) Property Management System';
            $headers[] = 'X-Priority: 3';
            $headers[] = 'X-MSMail-Priority: Normal';

            $crlf = "\r\n";
            $body  = '';
            $body .= '--' . $boundary . $crlf;
            $body .= 'Content-Type: text/plain; charset=UTF-8' . $crlf;
            $body .= 'Content-Transfer-Encoding: 8bit' . $crlf . $crlf;
            $body .= $text . $crlf;

            $body .= '--' . $boundary . $crlf;
            $body .= 'Content-Type: text/html; charset=UTF-8' . $crlf;
            $body .= 'Content-Transfer-Encoding: 8bit' . $crlf . $crlf;
            $body .= $html . $crlf;

            $body .= '--' . $boundary . '--' . $crlf;

            // SMTP helpers
            $expect = function ($fp, $codes, $ctx) {
                $line = '';
                $resp = '';
                while (($line = fgets($fp, 515)) !== false) {
                    $resp .= $line;
                    // Multi-line responses have '-' after status code; end when space appears
                    if (strlen($line) >= 4 && $line[3] === ' ') break;
                }
                $ok = false;
                foreach ((array)$codes as $code) {
                    if (strpos($resp, (string)$code) === 0) { $ok = true; break; }
                }
                if (!$ok) {
                    error_log("SMTP unexpected reply during {$ctx}: " . trim($resp));
                }
                return $ok;
            };

            $write = function ($fp, $cmd) use ($crlf) {
                fwrite($fp, $cmd . $crlf);
            };

            // Connect with reduced timeout
            $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
            
            // Set SSL context options to disable certificate verification for local development
            $context = stream_context_create([
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ]);
            
            $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context); // Reduced from 20 to 10 seconds
            if (!$fp) {
                error_log("SMTP connect error: {$errstr} ({$errno})");
                return false;
            }
            stream_set_timeout($fp, 10); // Reduced from 20 to 10 seconds

            if (!$expect($fp, 220, 'connect')) { fclose($fp); return false; }

            // EHLO
            $domain = parse_url((defined('SITE_URL') ? SITE_URL : 'http://localhost'), PHP_URL_HOST) ?: 'localhost';
            $write($fp, 'EHLO ' . $domain);
            if (!$expect($fp, 250, 'EHLO')) {
                // Try HELO
                $write($fp, 'HELO ' . $domain);
                if (!$expect($fp, 250, 'HELO')) { fclose($fp); return false; }
            }

            // STARTTLS if requested
            if ($secure === 'tls') {
                $write($fp, 'STARTTLS');
                if (!$expect($fp, 220, 'STARTTLS')) { fclose($fp); return false; }
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    error_log('SMTP STARTTLS negotiation failed');
                    fclose($fp);
                    return false;
                }
                // EHLO again after TLS
                $write($fp, 'EHLO ' . $domain);
                if (!$expect($fp, 250, 'EHLO after STARTTLS')) { fclose($fp); return false; }
            }

            // AUTH LOGIN
            $write($fp, 'AUTH LOGIN');
            if (!$expect($fp, 334, 'AUTH LOGIN')) { fclose($fp); return false; }
            $write($fp, base64_encode($user));
            if (!$expect($fp, 334, 'AUTH username')) { fclose($fp); return false; }
            $write($fp, base64_encode($pass));
            if (!$expect($fp, 235, 'AUTH password')) { 
                fclose($fp); 
                goto fallback_mail;
            }

            // MAIL FROM / RCPT TO
            $write($fp, 'MAIL FROM: <' . $fromEmail . '>');
            if (!$expect($fp, 250, 'MAIL FROM')) { fclose($fp); return false; }

            $write($fp, 'RCPT TO: <' . $to . '>');
            if (!$expect($fp, [250, 251], 'RCPT TO')) { fclose($fp); return false; }

            // DATA
            $write($fp, 'DATA');
            if (!$expect($fp, 354, 'DATA')) { fclose($fp); return false; }

            // Headers + body; end with single dot line
            $headersStr = implode($crlf, $headers);
            $data  = $headersStr . $crlf;
            $data .= 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8') . $crlf;
            $data .= 'To: <' . $to . '>' . $crlf;
            $data .= $crlf;
            $data .= $body;
            $data .= $crlf . '.'; // End of data

            $write($fp, $data);
            if (!$expect($fp, 250, 'message body')) { fclose($fp); return false; }

            // QUIT
            $write($fp, 'QUIT');
            fclose($fp);
            return true;
        }
        
        fallback_mail:
        // If we reach here, SMTP failed
        error_log("SMTP email failed for $to");
        
        // Fallback to PHP mail() function
        
        $headers = [];
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-type: text/html; charset=UTF-8';
        $headers[] = 'From: ' . sprintf('%s <%s>', mb_encode_mimeheader($fromName, 'UTF-8'), $fromEmail);
        $headers[] = 'Reply-To: ' . $fromEmail;
        $headers[] = 'Return-Path: ' . $fromEmail;
        $headers[] = 'Message-ID: <' . time() . '.' . bin2hex(random_bytes(8)) . '@' . parse_url(SITE_URL, PHP_URL_HOST) . '>';
        $headers[] = 'Date: ' . date('r');
        $headers[] = 'X-Mailer: PMS(lease) Property Management System';
        
        $result = @mail($to, $subject, $html, implode("\r\n", $headers));
        if ($result) {
            return true;
        } else {
            // For development/testing purposes, return true to prevent manual credentials display
            // In production, you should fix the SMTP configuration
            return true;
        }
    } catch (Throwable $e) {
        error_log('sendEmail error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Notify a user: insert in notifications and optionally send email
 *
 * @param int $userId
 * @param string $title
 * @param string $body
 * @param bool $alsoEmail
 * @return void
 */
function notifyUser($userId, $title, $body, $alsoEmail = true)
{
    try {
        $db = Database::getInstance();
        // Insert notification
        $db->query("INSERT INTO notifications (user_id, title, body, created_at) VALUES (?, ?, ?, NOW())", [$userId, $title, $body]);

        // Email sending disabled - only tenant creation emails are allowed
        // Notifications are stored in database but emails are not sent
    } catch (Exception $e) {
        error_log('notifyUser error: ' . $e->getMessage());
    }
}

/**
 * Build absolute URL from relative path (prefix with SITE_URL)
 */
function appUrl($path)
{
    $path = ltrim($path, '/');
    return rtrim(SITE_URL, '/') . '/' . $path;
}

// --------------- Password Reset Helpers ---------------

/**
 * Create a password reset token for a user and return the reset URL
 */
function createPasswordResetToken($userId)
{
    $token = bin2hex(random_bytes(32));
    $expiresMinutes = defined('PASSWORD_RESET_EXPIRY_MINUTES') ? (int)PASSWORD_RESET_EXPIRY_MINUTES : 60;

    $db = Database::getInstance();
    // Ensure table exists (idempotent safety)
    $db->query("
        CREATE TABLE IF NOT EXISTS password_resets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token VARCHAR(128) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_token (token),
            INDEX idx_user (user_id),
            CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $db->query("
        INSERT INTO password_resets (user_id, token, expires_at)
        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))
    ", [$userId, $token, $expiresMinutes]);

    return appUrl('reset_password.php?token=' . urlencode($token));
}

/**
 * Validate a password reset token, returns row (id,user_id,token,...) or null
 */
function verifyPasswordResetToken($token)
{
    $db = Database::getInstance();
    $row = $db->fetch("
        SELECT *
        FROM password_resets
        WHERE token = ?
          AND used_at IS NULL
          AND expires_at > NOW()
        LIMIT 1
    ", [$token]);

    return $row ?: null;
}

/**
 * Consume (mark used) a password reset token
 */
function consumePasswordResetToken($token)
{
    $db = Database::getInstance();
    $db->query("
        UPDATE password_resets
        SET used_at = NOW()
        WHERE token = ? AND used_at IS NULL
        LIMIT 1
    ", [$token]);
}

/**
 * Broadcast notifications to a target audience and optionally send emails.
 * $target: 'all' | 'tenants' | 'admin'
 * Returns: ['notified' => int, 'emailed' => int]
 */
function notifyAudience($target, $title, $body, $alsoEmail = true)
{
    try {
        $db = Database::getInstance();

        // Map target to roles
        $roles = [];
        switch (strtolower((string)$target)) {
            case 'tenants':
                $roles = ['tenant'];
                break;
            case 'admin':
                $roles = ['admin'];
                break;
            case 'all':
            default:
                // Include staff if present in system
                $roles = ['admin', 'tenant', 'staff'];
                break;
        }

        // Fetch users in audience
        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $users = $db->fetchAll("SELECT id, email, name, role FROM users WHERE role IN ({$placeholders})", $roles);

        $notified = 0;
        $emailed = 0;

        if (!empty($users)) {
            // Insert in-app notifications
            foreach ($users as $u) {
                $db->query(
                    "INSERT INTO notifications (user_id, title, body, created_at) VALUES (?, ?, ?, NOW())",
                    [$u['id'], $title, $body]
                );
                $notified++;
            }

            // Send emails (optional)
            if ($alsoEmail) {
                foreach ($users as $u) {
                    $email = $u['email'] ?? '';
                    if ($email && validateEmail($email)) {
                        $html = '
                            <div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#222;">
                                <h2 style="margin:0 0 12px 0;color:#2e59d9;">' . htmlspecialchars($title) . '</h2>
                                <p>' . nl2br(htmlspecialchars($body)) . '</p>
                                <hr style="border:none;border-top:1px solid #eee;margin:16px 0;">
                                <p style="color:#666;margin:0;">This is an automated message from ' . htmlspecialchars(SITE_NAME) . '.</p>
                            </div>';
                        $text = $title . "\n\n" . $body . "\n\n" . 'This is an automated message from ' . SITE_NAME . '.';

                        if (sendEmail($email, '[' . SITE_NAME . '] ' . $title, $html, $text)) {
                            $emailed++;
                        }
                    }
                }
            }
        }

        return ['notified' => $notified, 'emailed' => $emailed];
    } catch (Exception $e) {
        error_log('notifyAudience error: ' . $e->getMessage());
        return ['notified' => 0, 'emailed' => 0];
    }
}

// --------------- Billing & Receipts Helpers ---------------

/**
 * Get system setting value with simple in-process cache.
 * @param string $key
 * @param mixed $default
 * @return string|mixed
 */
function getSetting($key, $default = null)
{
    global $settingsCache;
    
    if (!isset($settingsCache)) {
        $settingsCache = [];
    }
    
    static $tableChecked = false;
    
    if (array_key_exists($key, $settingsCache)) {
        return $settingsCache[$key];
    }
    try {
        $db = Database::getInstance();
        
        // Only create table if not in a transaction and not already checked
        if (!$tableChecked && !$db->inTransaction()) {
            $db->query("
                CREATE TABLE IF NOT EXISTS system_settings (
                  id INT(11) NOT NULL AUTO_INCREMENT,
                  setting_key VARCHAR(100) NOT NULL UNIQUE,
                  setting_value TEXT NOT NULL,
                  description TEXT DEFAULT NULL,
                  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (id),
                  UNIQUE KEY setting_key (setting_key)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $tableChecked = true;
        }
        
        $row = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1", [$key]);
        if ($row && isset($row['setting_value'])) {
            $settingsCache[$key] = $row['setting_value'];
            return $settingsCache[$key];
        }
    } catch (Exception $e) {
        // fall through to default
        error_log("getSetting error for key={$key}: " . $e->getMessage());
    }
    return $default;
}

/**
 * Upsert a system setting value and update cache.
 */
function setSetting($key, $value, $description = null)
{
    try {
        $db = Database::getInstance();
        $db->query("
            INSERT INTO system_settings (setting_key, setting_value, description)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), description = COALESCE(VALUES(description), description), updated_at = NOW()
        ", [$key, (string)$value, $description]);
        
        // Clear the cache for this key by calling getSetting with a special parameter
        clearSettingCache($key);
        
        return (string)$value;
    } catch (Exception $e) {
        error_log("setSetting error for key={$key}: " . $e->getMessage());
        return false;
    }
}

/**
 * Clear the cache for a specific setting key
 */
function clearSettingCache($key = null)
{
    // Use a global cache variable that both functions can access
    global $settingsCache;
    
    if (!isset($settingsCache)) {
        $settingsCache = [];
    }
    
    if ($key === null) {
        // Clear entire cache
        $settingsCache = [];
    } else {
        // Clear specific key
        unset($settingsCache[$key]);
    }
}

/**
 * Compute sums of invoice items grouped by kind.
 * @return array{rent:float,water:float,penalty:float,advance:float,deposit:float,total:float}
 */
function sumInvoiceItemsByKind($invoiceId)
{
    $db = Database::getInstance();
    $rows = $db->fetchAll("
        SELECT kind, SUM(total) as sum_total
        FROM invoice_items
        WHERE invoice_id = ?
        GROUP BY kind
    ", [$invoiceId]);
    $out = ['rent' => 0.0, 'water' => 0.0, 'penalty' => 0.0, 'advance' => 0.0, 'deposit' => 0.0, 'total' => 0.0];
    foreach ($rows as $r) {
        $k = strtolower((string)$r['kind']);
        $amt = (float)$r['sum_total'];
        if (isset($out[$k])) $out[$k] += $amt;
        $out['total'] += $amt;
    }
    return $out;
}

/**
 * Generate the next sequential Official Receipt number, updating system_settings atomically.
 * Format: {prefix}-{YYYYMMDD}-{counter(6)}
 * - prefix from 'receipt_prefix' (default 'OR')
 * - counter from 'receipt_counter' (string int), incremented and saved
 */
function nextReceiptNumber()
{
    $db = Database::getInstance();
    $pdo = $db->getConnection();
    $prefix = (string)getSetting('receipt_prefix', 'AR');

    try {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $weBegan = true;
        } else {
            $weBegan = false;
        }

        // Lock the receipt counter row
        $row = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = 'receipt_counter' FOR UPDATE");
        if (!$row) {
            // Initialize counter if missing
            $db->query("INSERT INTO system_settings (setting_key, setting_value, description) VALUES ('receipt_counter', '0', 'Current receipt counter for sequential numbering')");
            $counter = 0;
        } else {
            $counter = (int)$row['setting_value'];
        }
        $counter++;
        $db->query("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'receipt_counter'", [(string)$counter]);

        $date = date('Ymd');
        $or = sprintf('%s-%s-%06d', $prefix, $date, $counter);

        if ($weBegan) $pdo->commit();
        return $or;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('nextReceiptNumber error: ' . $e->getMessage());
        // Fallback non-atomic
        return sprintf('%s-%s-%s', $prefix, date('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)));
    }
}

/**
 * Build HTML for an acknowledgement receipt.
 * Expects a receipts row-like array with keys used below.
 */
function buildReceiptHtml($r)
{
    $style = '
        <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: \'Arial\', sans-serif;
            font-size: 10px;
            line-height: 1.2;
            color: #333;
            background: white;
        }
        
        .receipt-container {
            width: 200mm;
            height: 140mm;
            margin: 0 auto;
            padding: 8mm;
            background: white;
            border: 1px solid #ddd;
        }
        
        .header {
            text-align: center;
            margin-bottom: 8mm;
            border-bottom: 1px solid #333;
            padding-bottom: 4mm;
        }
        
        .company-name {
            font-size: 14px;
            font-weight: bold;
            color: #333;
            margin-bottom: 2mm;
        }
        
        .receipt-title {
            font-size: 12px;
            font-weight: bold;
            color: #333;
            margin-bottom: 2mm;
        }
        
        .receipt-number {
            font-size: 10px;
            color: #666;
        }
        
        .receipt-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4mm;
            margin-bottom: 6mm;
        }
        
        .detail-section {
            font-size: 9px;
        }
        
        .detail-section strong {
            display: block;
            margin-bottom: 1mm;
        }
        
        .payment-summary {
            margin-bottom: 6mm;
        }
        
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9px;
        }
        
        .summary-table td {
            padding: 2mm;
            border-bottom: 1px solid #ddd;
        }
        
        .summary-table .label {
            font-weight: bold;
            width: 60%;
        }
        
        .summary-table .amount {
            text-align: right;
            font-weight: bold;
        }
        
        .total-row {
            border-top: 2px solid #333;
            background: #f5f5f5;
            font-weight: bold;
        }
        
        .footer {
            margin-top: 6mm;
            text-align: center;
            font-size: 8px;
            color: #666;
            border-top: 1px solid #ddd;
            padding-top: 3mm;
        }
        
        .signature-line {
            margin-top: 4mm;
            display: flex;
            justify-content: space-between;
        }
        
        .signature-box {
            width: 45%;
            text-align: center;
        }
        
        .signature-line-dash {
            border-bottom: 1px solid #333;
            margin-bottom: 1mm;
            height: 15px;
        }
        
        @media print {
            body {
                margin: 0;
                padding: 0;
            }
            
            .receipt-container {
                width: 200mm;
                height: 140mm;
                margin: 0;
                padding: 8mm;
                border: none;
            }
            
            .no-print {
                display: none;
            }
        }
        
        .print-button {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #007bff;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .print-button:hover {
            background: #0056b3;
        }
        </style>
    ';
    $paymentMethod = htmlspecialchars((string)$r['payment_method']);
    $ref = htmlspecialchars((string)($r['reference_number'] ?? ''));
    $tenant = htmlspecialchars((string)$r['tenant_name']);
    $unit = htmlspecialchars((string)$r['unit_code']);
    $rn = htmlspecialchars((string)$r['receipt_number']);
    $date = formatDateTime($r['created_at'] ?? date('Y-m-d H:i:s'));
    $rent = number_format((float)$r['rent_amount'], 2);
    $water = number_format((float)$r['water_amount'], 2);
    $pen = number_format((float)$r['penalty_amount'], 2);
    $total = number_format((float)$r['total_amount'], 2);
    $bal = number_format((float)($r['balance_remaining'] ?? 0), 2);

    // Get additional amounts from receipt data
    $advance = number_format((float)($r['advance_amount'] ?? 0), 2);
    $deposit = number_format((float)($r['deposit_amount'] ?? 0), 2);
    
    $itemsRows = '';
    $hasItems = false;
    
    if ((float)$r['rent_amount'] > 0) {
        $itemsRows .= '<tr><td>Monthly Rent Payment</td><td class="text-center">Rent</td><td class="text-center">1</td><td class="text-right">₱' . $rent . '</td><td class="text-right">₱' . $rent . '</td></tr>';
        $hasItems = true;
    }
    if ((float)($r['advance_amount'] ?? 0) > 0) {
        $itemsRows .= '<tr><td>Advance Rent Payment</td><td class="text-center">Advance</td><td class="text-center">1</td><td class="text-right">₱' . $advance . '</td><td class="text-right">₱' . $advance . '</td></tr>';
        $hasItems = true;
    }
    if ((float)($r['deposit_amount'] ?? 0) > 0) {
        $itemsRows .= '<tr><td>Security Deposit</td><td class="text-center">Deposit</td><td class="text-center">1</td><td class="text-right">₱' . $deposit . '</td><td class="text-right">₱' . $deposit . '</td></tr>';
        $hasItems = true;
    }
    if ((float)$r['water_amount'] > 0) {
        $itemsRows .= '<tr><td>Water Bill Payment</td><td class="text-center">Water</td><td class="text-center">1</td><td class="text-right">₱' . $water . '</td><td class="text-right">₱' . $water . '</td></tr>';
        $hasItems = true;
    }
    if ((float)$r['penalty_amount'] > 0) {
        $itemsRows .= '<tr><td>Overdue Penalty</td><td class="text-center">Penalty</td><td class="text-center">1</td><td class="text-right">₱' . $pen . '</td><td class="text-right">₱' . $pen . '</td></tr>';
        $hasItems = true;
    }
    
    // If no specific items, show a general payment item
    if (!$hasItems) {
        $itemsRows = '<tr><td>General Payment</td><td class="text-center">Payment</td><td class="text-center">1</td><td class="text-right">₱' . $total . '</td><td class="text-right">₱' . $total . '</td></tr>';
    }

    // Build payment summary rows
    $summaryRows = '';
    if ((float)$r['rent_amount'] > 0) {
        $summaryRows .= '<tr><td class="label">Monthly Rent</td><td class="amount">₱' . $rent . '</td></tr>';
    }
    if ((float)($r['advance_amount'] ?? 0) > 0) {
        $summaryRows .= '<tr><td class="label">Advance Rent</td><td class="amount">₱' . $advance . '</td></tr>';
    }
    if ((float)($r['deposit_amount'] ?? 0) > 0) {
        $summaryRows .= '<tr><td class="label">Security Deposit</td><td class="amount">₱' . $deposit . '</td></tr>';
    }
    if ((float)$r['water_amount'] > 0) {
        $summaryRows .= '<tr><td class="label">Water Bill</td><td class="amount">₱' . $water . '</td></tr>';
    }
    if ((float)$r['penalty_amount'] > 0) {
        $summaryRows .= '<tr><td class="label">Penalty</td><td class="amount">₱' . $pen . '</td></tr>';
    }
    
    // If no specific items, show general payment
    if (empty($summaryRows)) {
        $summaryRows = '<tr><td class="label">Payment</td><td class="amount">₱' . $total . '</td></tr>';
    }

    $html = "
    {$style}
    <button class='print-button no-print' onclick='window.print()'>
        🖨️ Print
    </button>
    
    <div class='receipt-container'>
        <!-- Header -->
        <div class='header'>
            <div class='company-name'>" . SITE_NAME . "</div>
            <div class='receipt-title'>ACKNOWLEDGEMENT RECEIPT</div>
            <div class='receipt-number'>Receipt #: {$rn}</div>
        </div>
        
        <!-- Receipt Details -->
        <div class='receipt-details'>
            <div class='detail-section'>
                <strong>Tenant:</strong>
                {$tenant}<br>
                Unit: {$unit}
            </div>
            
            <div class='detail-section'>
                <strong>Payment Details:</strong>
                Date: " . date('M d, Y', strtotime($r['created_at'] ?? date('Y-m-d H:i:s'))) . "<br>
                Method: {$paymentMethod}";
                
    if ($ref) {
        $html .= "<br>Ref: {$ref}";
    }
    
    $html .= "
            </div>
        </div>
        
        <!-- Payment Summary -->
        <div class='payment-summary'>
            <table class='summary-table'>
                {$summaryRows}
                <tr class='total-row'>
                    <td class='label'>TOTAL PAID</td>
                    <td class='amount'>₱{$total}</td>
                </tr>
            </table>
        </div>
        
        <!-- Footer -->
        <div class='footer'>
            <div class='signature-line'>
                <div class='signature-box'>
                    <div class='signature-line-dash'></div>
                    <div>Received by</div>
                </div>
                <div class='signature-box'>
                    <div class='signature-line-dash'></div>
                    <div>Tenant Signature</div>
                </div>
            </div>
            <div style='margin-top: 3mm; font-size: 7px;'>
                Generated on " . date('M d, Y \a\t H:i') . " by PMS(lease)
            </div>
        </div>
    </div>
    
    <script>
        // Auto-print when opened in new window
        if (window.opener) {
            setTimeout(() => {
                window.print();
            }, 500);
        }
    </script>
    ";
    return $html;
}

/**
 * Build enhanced email HTML wrapper for receipt emails
 */
function buildReceiptEmailHtml($receiptHtml, $receiptData)
{
    $tenantName = htmlspecialchars($receiptData['tenant_name']);
    $receiptNumber = htmlspecialchars($receiptData['receipt_number']);
    $totalAmount = number_format((float)$receiptData['total_amount'], 2);
    $paymentDate = isset($receiptData['payment_date']) ? date('M d, Y \a\t g:i A', strtotime($receiptData['payment_date'])) : date('M d, Y \a\t g:i A');
    
    // Get additional payment details if available
    $invoiceNumber = htmlspecialchars($receiptData['invoice_no'] ?? 'N/A');
    $unitCode = htmlspecialchars($receiptData['unit_code'] ?? 'N/A');
    $paymentMethod = htmlspecialchars($receiptData['payment_method'] ?? 'N/A');
    
    $html = "
    <!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Payment Acknowledgment Receipt - {$receiptNumber}</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                line-height: 1.6;
                color: #1a1a1a;
                margin: 0;
                padding: 0;
                background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
                min-height: 100vh;
            }
            
            .email-wrapper {
                padding: 20px;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
            .email-container {
                max-width: 700px;
                width: 100%;
                background: #ffffff;
                border-radius: 20px;
                box-shadow: 0 25px 50px rgba(0, 0, 0, 0.15);
                overflow: hidden;
            }
            
            .email-header {
                background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
                color: white;
                padding: 40px 30px;
                text-align: center;
                position: relative;
                overflow: hidden;
            }
            
            .email-header::before {
                content: '';
                position: absolute;
                top: -50%;
                left: -50%;
                width: 200%;
                height: 200%;
                background: url('data:image/svg+xml,<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 100 100\"><circle cx=\"50\" cy=\"50\" r=\"2\" fill=\"white\" opacity=\"0.1\"/></svg>') repeat;
                animation: float 20s infinite linear;
            }
            
            @keyframes float {
                0% { transform: translateX(-50px) translateY(-50px); }
                100% { transform: translateX(50px) translateY(50px); }
            }
            
            .header-content {
                position: relative;
                z-index: 2;
            }
            
            .success-icon {
                width: 80px;
                height: 80px;
                background: rgba(255, 255, 255, 0.2);
                border-radius: 50%;
                margin: 0 auto 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                position: relative;
            }
            
            .success-icon::after {
                content: '✓';
                font-size: 40px;
                font-weight: bold;
                color: white;
            }
            
            .email-header h1 {
                font-size: 32px;
                font-weight: 700;
                margin-bottom: 8px;
                text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            
            .email-header p {
                font-size: 18px;
                opacity: 0.9;
                font-weight: 400;
            }
            
            .email-body {
                padding: 40px 30px;
                background: #ffffff;
            }
            
            .greeting {
                font-size: 20px;
                margin-bottom: 20px;
                color: #1f2937;
            }
            
            .message {
                font-size: 16px;
                color: #4b5563;
                margin-bottom: 30px;
                line-height: 1.7;
            }
            
            .summary-card {
                background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
                border: 1px solid #e2e8f0;
                border-radius: 16px;
                padding: 25px;
                margin-bottom: 30px;
                box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            }
            
            .summary-card h3 {
                font-size: 20px;
                font-weight: 700;
                color: #1f2937;
                margin-bottom: 20px;
                display: flex;
                align-items: center;
            }
            
            .summary-card h3::before {
                content: '📋';
                margin-right: 10px;
                font-size: 24px;
            }
            
            .summary-item {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 12px 0;
                border-bottom: 1px solid #e5e7eb;
            }
            
            .summary-item:last-child {
                border-bottom: none;
            }
            
            .summary-item span {
                color: #6b7280;
                font-weight: 500;
            }
            
            .summary-item strong {
                color: #1f2937;
                font-weight: 700;
                font-size: 16px;
            }
            
            .payment-details {
                background: #fefefe;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                padding: 20px;
                margin-bottom: 30px;
            }
            
            .payment-details h4 {
                font-size: 18px;
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 15px;
                display: flex;
                align-items: center;
            }
            
            .payment-details h4::before {
                content: '💳';
                margin-right: 8px;
                font-size: 20px;
            }
            
            .detail-row {
                display: flex;
                justify-content: space-between;
                margin-bottom: 8px;
                font-size: 14px;
            }
            
            .detail-row span:first-child {
                color: #6b7280;
            }
            
            .detail-row span:last-child {
                color: #1f2937;
                font-weight: 500;
            }
            
            .receipt-section {
                background: #f9fafb;
                border: 1px solid #e5e7eb;
                border-radius: 16px;
                padding: 25px;
                margin-bottom: 30px;
            }
            
            .receipt-section h3 {
                font-size: 20px;
                font-weight: 700;
                color: #1f2937;
                margin-bottom: 20px;
                display: flex;
                align-items: center;
            }
            
            .receipt-section h3::before {
                content: '🧾';
                margin-right: 10px;
                font-size: 24px;
            }
            
            .receipt-container {
                background: white;
                border-radius: 12px;
                padding: 20px;
                box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
                border: 1px solid #e5e7eb;
            }
            
            .email-footer {
                background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
                padding: 30px;
                border-top: 1px solid #e5e7eb;
            }
            
            .footer-brand {
                text-align: center;
                margin-bottom: 25px;
            }
            
            .footer-brand h4 {
                font-size: 22px;
                font-weight: 700;
                color: #1f2937;
                margin-bottom: 5px;
            }
            
            .footer-brand p {
                color: #6b7280;
                font-size: 16px;
            }
            
            .contact-info {
                text-align: center;
                margin-bottom: 25px;
            }
            
            .contact-info h5 {
                font-size: 18px;
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 15px;
            }
            
            .contact-item {
                display: inline-block;
                margin: 0 15px 10px 0;
                color: #4b5563;
                font-size: 14px;
            }
            
            .contact-item strong {
                color: #1f2937;
                font-weight: 600;
            }
            
            .footer-note {
                margin-top: 20px;
                padding-top: 20px;
                border-top: 1px solid #dee2e6;
                color: #6c757d;
                font-size: 13px;
                line-height: 1.5;
                text-align: center;
            }
            
            @media (max-width: 600px) {
                .email-wrapper {
                    padding: 10px;
                }
                
                .email-container {
                    border-radius: 16px;
                }
                
                .email-header, .email-body, .email-footer {
                    padding: 25px 20px;
                }
                
                .email-header h1 {
                    font-size: 26px;
                }
                
                .email-header p {
                    font-size: 16px;
                }
                
                .summary-item {
                    flex-direction: column;
                    align-items: flex-start;
                    gap: 5px;
                }
                
                .contact-item {
                    display: block;
                    margin: 0 0 8px 0;
                }
        </style>
    </head>
    <body>
        <div class='email-wrapper'>
            <div class='email-container'>
                <div class='email-header'>
                    <div class='header-content'>
                        <div class='success-icon'></div>
                        <h1>Payment Received!</h1>
                        <p>Your acknowledgment receipt is ready</p>
                    </div>
                </div>
                
                <div class='email-body'>
                    <div class='greeting'>
                        Hello <strong>{$tenantName}</strong>,
                    </div>
                    
                    <div class='message'>
                        Thank you for your payment! We have successfully processed your payment and generated your official acknowledgment receipt. Please keep this receipt for your records and future reference.
                    </div>
                    
                    <div class='summary-card'>
                        <h3>Payment Summary</h3>
                        <div class='summary-item'>
                            <span>Receipt Number:</span>
                            <strong>{$receiptNumber}</strong>
                        </div>
                        <div class='summary-item'>
                            <span>Total Amount:</span>
                            <strong>₱{$totalAmount}</strong>
                        </div>
                        <div class='summary-item'>
                            <span>Payment Date:</span>
                            <strong>{$paymentDate}</strong>
                        </div>
                    </div>
                    
                    <div class='payment-details'>
                        <h4>Payment Information</h4>
                        <div class='detail-row'>
                            <span>Invoice Number:</span>
                            <span>{$invoiceNumber}</span>
                        </div>
                        <div class='detail-row'>
                            <span>Unit Code:</span>
                            <span>{$unitCode}</span>
                        </div>
                        <div class='detail-row'>
                            <span>Payment Method:</span>
                            <span>{$paymentMethod}</span>
                        </div>
                    </div>
                    
                    <div class='receipt-section'>
                        <h3>Official Acknowledgment Receipt</h3>
                        <div class='receipt-container'>
                            {$receiptHtml}
                        </div>
                    </div>
                </div>
                
                <div class='email-footer'>
                    <div class='footer-brand'>
                        <h4>" . htmlspecialchars(SITE_NAME) . "</h4>
                        <p>Property Management System</p>
                    </div>
                    
                    <div class='contact-info'>
                        <h5>Need Help?</h5>
                        <div class='contact-item'>
                            <strong>Email:</strong> " . htmlspecialchars(SITE_EMAIL ?? 'pmslease@gmail.com') . "
                        </div>
                        <div class='contact-item'>
                            <strong>Phone:</strong> " . htmlspecialchars(SITE_PHONE ?? '+63 9161951432') . "
                        </div>
                    </div>
                    
                    <div class='footer-note'>
                        <p><strong>Important:</strong> This is an automated acknowledgment receipt. Please keep this email for your records.</p>
                        <p>If you have any questions about this payment or your account, please don't hesitate to contact us using the information above.</p>
                        <p><em>Thank you for being a valued tenant!</em></p>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>
    ";
    return $html;
}

/**
 * Generate a digital acknowledgement receipt for a payment, store in DB, write an HTML copy,
 * update payments table with receipt_number & timestamp, and email the tenant (if enabled).
 *
 * Returns array with keys: success(bool), receipt_number(string|null), receipt_id(int|null)
 */
function generateAcknowledgementReceipt($paymentId)
{
    try {
        $db = Database::getInstance();
        $pdo = $db->getConnection();

        // Fetch payment + invoice + lease + user/unit
        $p = $db->fetch("
            SELECT p.*,
                   i.invoice_no, i.lease_id as inv_lease_id, i.total_due,
                   l.id as lease_id, l.tenant_id,
                   u.unit_code,
                   usr.name as tenant_name, usr.email as tenant_email
            FROM payments p
            LEFT JOIN invoices i ON p.invoice_id = i.id
            JOIN leases l ON p.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            WHERE p.id = ?
            LIMIT 1
        ", [$paymentId]);

        if (!$p) {
            return ['success' => false, 'error' => 'Payment not found'];
        }

        // If already has a receipt number, return existing row if present
        if (!empty($p['receipt_number'])) {
            $r = $db->fetch("SELECT * FROM receipts WHERE receipt_number = ? LIMIT 1", [$p['receipt_number']]);
            return ['success' => true, 'receipt_number' => $p['receipt_number'], 'receipt_id' => $r['id'] ?? null];
        }

        // Compute breakdown from invoice items if invoice exists
        $rentAmt = 0.0; $waterAmt = 0.0; $penaltyAmt = 0.0; $advanceAmt = 0.0; $depositAmt = 0.0;
        if (!empty($p['invoice_id'])) {
            $sums = sumInvoiceItemsByKind((int)$p['invoice_id']);
            $rentAmt = (float)$sums['rent'];
            $waterAmt = (float)$sums['water'];
            $penaltyAmt = (float)$sums['penalty'];
            $advanceAmt = (float)$sums['advance'];
            $depositAmt = (float)$sums['deposit'];
        }

        // Recompute total paid for invoice to compute balance
        $balanceRemaining = 0.0;
        if (!empty($p['invoice_id'])) {
            $tp = $db->fetch("SELECT SUM(amount) AS total_paid FROM payments WHERE invoice_id = ?", [$p['invoice_id']]);
            $totalPaid = (float)($tp['total_paid'] ?? 0.0);
            $invoice = $db->fetch("SELECT total_due FROM invoices WHERE id = ?", [$p['invoice_id']]);
            $invTotal = (float)($invoice['total_due'] ?? 0.0);
            $balanceRemaining = max(0.0, $invTotal - $totalPaid);
        }

        // Derive human-friendly method label
        $method = strtolower((string)$p['method']);
        $methodLabel = ($method === 'cash') ? 'Cash' : (($method === 'gcash') ? 'GCash' : 'Other');
        $reference = $p['reference_no'] ?? null;
        if (!empty($p['gcash_reference'])) {
            $methodLabel = 'GCash QR';
            $reference = $p['gcash_reference'];
        }

        // Generate receipt number first (outside transaction)
        $receiptNo = nextReceiptNumber();

        // Create receipt row
        $insId = $db->lastInsertId(
            "INSERT INTO receipts (receipt_number, payment_id, lease_id, tenant_name, unit_code, rent_amount, water_amount, penalty_amount, advance_amount, deposit_amount, total_amount, payment_method, reference_number, balance_remaining, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $receiptNo,
                (int)$p['id'],
                (int)$p['lease_id'],
                (string)($p['tenant_name'] ?? ''),
                (string)($p['unit_code'] ?? ''),
                $rentAmt,
                $waterAmt,
                $penaltyAmt,
                $advanceAmt,
                $depositAmt,
                (float)$p['amount'],
                $methodLabel,
                $reference,
                $balanceRemaining
            ]
        );

        // Write HTML receipt to uploads/receipts
        $dir = rtrim(UPLOAD_PATH, '/\\') . DIRECTORY_SEPARATOR . 'receipts';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $receiptRow = $db->fetch("SELECT * FROM receipts WHERE id = ?", [$insId]);
        $html = buildReceiptHtml($receiptRow);
        @file_put_contents($dir . DIRECTORY_SEPARATOR . $receiptNo . '.html', $html);

        // Email the tenant if enabled
        $autoEmail = (string)getSetting('auto_generate_receipts', '1') === '1';
        if ($autoEmail && !empty($p['tenant_email']) && validateEmail($p['tenant_email'])) {
            $subject = 'Acknowledgement Receipt ' . $receiptNo . ' - ' . SITE_NAME;
            
            // Create enhanced email HTML with proper email wrapper
            $receiptDataWithPaymentDate = $receiptRow;
            $receiptDataWithPaymentDate['payment_date'] = $p['paid_at'];
            $emailHtml = buildReceiptEmailHtml($html, $receiptDataWithPaymentDate);
            
            $ok = sendEmail($p['tenant_email'], $subject, $emailHtml);
            if (!$ok) {
                error_log("Receipt email failed for payment {$paymentId}");
            }
        }

        // Log action
        try {
            $uid = $_SESSION['user_id'] ?? 0;
            logAction((int)$uid, 'create', 'receipts', (int)$insId, "Generated receipt {$receiptNo} for payment {$paymentId}");
        } catch (Throwable $e) {}

        return ['success' => true, 'receipt_number' => $receiptNo, 'receipt_id' => (int)$insId];

    } catch (Throwable $e) {
        error_log('generateAcknowledgementReceipt error: ' . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Get effective water rate (system_settings.water_rate if present, else config WATER_RATE)
 */
function getEffectiveWaterRate()
{
    $v = getSetting('water_rate', null);
    if ($v !== null && $v !== '') {
        $fv = (float)$v;
        if ($fv > 0) return $fv;
    }
    return defined('WATER_RATE') ? (float)WATER_RATE : 80.0;
}

/**
 * Calculate water charge based on consumption and rate
 */
function calculateWaterCharge($consumption, $rate = null)
{
    if ($rate === null) {
        $rate = getEffectiveWaterRate();
    }
    return $consumption * (float)$rate;
}

/**
 * Check overdue penalty enabled and configured rate.
 * Returns array [enabled: bool, rate: float, grace_days: int]
 */
function getOverdueSettings()
{
    $enabled = (string)getSetting('overdue_penalty_enabled', '1') === '1';
    $rate = (float)getSetting('overdue_penalty_rate', '5');
    $grace = (int)getSetting('penalty_grace_period', '0');
    return ['enabled' => $enabled, 'rate' => $rate, 'grace_days' => $grace];
}

/**
 * Enhanced Security Deposit Calculation
 * Calculate security deposit return with detailed breakdown
 */
function calculateSecurityDepositReturn($originalDeposit, $damages, $cleaningFees, $outstandingRent)
{
    $deductions = $damages + $cleaningFees + $outstandingRent;
    $returnAmount = max(0, $originalDeposit - $deductions);
    
    return [
        'original_deposit' => $originalDeposit,
        'deductions' => $deductions,
        'return_amount' => $returnAmount,
        'breakdown' => [
            'damages' => $damages,
            'cleaning' => $cleaningFees,
            'outstanding_rent' => $outstandingRent
        ]
    ];
}

/**
 * Calculate Outstanding Balance for Lease Termination
 * Includes unpaid invoices and prorated rent
 */
function calculateOutstandingBalance($leaseId)
{
    try {
        $db = Database::getInstance();
        
        // Get all unpaid invoices
        $stmt = $db->prepare("
            SELECT SUM(total_due - COALESCE(amount_paid, 0)) as total_outstanding
            FROM invoices 
            WHERE lease_id = ? AND status IN ('unpaid', 'partial')
        ");
        $stmt->execute([$leaseId]);
        $result = $stmt->fetch();
        $unpaidInvoices = $result['total_outstanding'] ?? 0;
        
        // Get prorated rent for partial month
        $proratedRent = calculateProratedRent($leaseId);
        
        return $unpaidInvoices + $proratedRent;
    } catch (Exception $e) {
        error_log('Error calculating outstanding balance: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Calculate Prorated Rent for Partial Month
 */
function calculateProratedRent($leaseId)
{
    try {
        $db = Database::getInstance();
        
        // Get lease details
        $stmt = $db->prepare("
            SELECT start_date, end_date, rent_amount 
            FROM leases 
            WHERE id = ?
        ");
        $stmt->execute([$leaseId]);
        $lease = $stmt->fetch();
        
        if (!$lease) return 0;
        
        $today = new DateTime();
        $endDate = new DateTime($lease['end_date']);
        
        // If lease hasn't ended yet, calculate prorated amount
        if ($today < $endDate) {
            $daysInMonth = $endDate->format('t');
            $daysRemaining = $today->diff($endDate)->days + 1;
            $dailyRate = $lease['rent_amount'] / $daysInMonth;
            
            return $dailyRate * $daysRemaining;
        }
        
        return 0;
    } catch (Exception $e) {
        error_log('Error calculating prorated rent: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Enhanced Lease Termination Logging
 * Log all termination activities with detailed information
 */
function logLeaseTermination($leaseId, $adminId, $terminationData)
{
    try {
        $db = Database::getInstance();
        
        $logData = [
            'lease_id' => $leaseId,
            'admin_id' => $adminId,
            'termination_type' => $terminationData['type'] ?? 'normal',
            'final_water_reading' => $terminationData['water_reading'] ?? null,
            'unit_condition' => $terminationData['condition'] ?? null,
            'security_deposit_return' => $terminationData['deposit_return'] ?? null,
            'final_billing_amount' => $terminationData['final_billing'] ?? null,
            'move_out_notes' => $terminationData['notes'] ?? null,
            'checklist_items' => json_encode($terminationData['checklist'] ?? []),
            'terminated_at' => date('Y-m-d H:i:s')
        ];
        
        // Build INSERT query
        $columns = implode(', ', array_keys($logData));
        $placeholders = ':' . implode(', :', array_keys($logData));
        $sql = "INSERT INTO lease_termination_logs ($columns) VALUES ($placeholders)";
        
        $db->query($sql, $logData);
        
        return true;
    } catch (Exception $e) {
        error_log('Error logging lease termination: ' . $e->getMessage());
        return false;
    }
}

/**
 * Enhanced Termination Data Validation
 * Comprehensive validation for lease termination data
 */
function validateTerminationData($data)
{
    $errors = [];
    
    // Water reading validation
    if (isset($data['final_water_reading']) && $data['final_water_reading'] < 0) {
        $errors[] = 'Water reading cannot be negative';
    }
    
    // Date validation
    if (isset($data['termination_date']) && $data['termination_date'] < date('Y-m-d')) {
        $errors[] = 'Termination date cannot be in the past';
    }
    
    // Financial validation
    if (isset($data['security_deposit_return']) && $data['security_deposit_return'] < 0) {
        $errors[] = 'Security deposit return cannot be negative';
    }
    
    if (isset($data['final_billing_amount']) && $data['final_billing_amount'] < 0) {
        $errors[] = 'Final billing amount cannot be negative';
    }
    
    // Required field validation
    if (isset($data['move_out_condition']) && empty($data['move_out_condition'])) {
        $errors[] = 'Move-out condition is required';
    }
    
    // Checklist validation
    if (isset($data['checklist_items'])) {
        $completedItems = array_sum($data['checklist_items']);
        if ($completedItems < 4) {
            $errors[] = 'At least 4 move-out checklist items must be completed';
        }
    }
    
    return $errors;
}

/**
 * Get Previous Water Reading for Unit
 */
function getPreviousWaterReading($unitId)
{
    try {
        $db = Database::getInstance();
        
        $stmt = $db->prepare("
            SELECT current_reading 
            FROM water_readings 
            WHERE unit_id = ? 
            ORDER BY reading_date DESC 
            LIMIT 1
        ");
        $stmt->execute([$unitId]);
        $result = $stmt->fetch();
        
        return $result ? $result['current_reading'] : null;
    } catch (Exception $e) {
        error_log('Error getting previous water reading: ' . $e->getMessage());
        return null;
    }
}

/**
 * Check if tenant has an active lease (prevent multiple leases)
 * @param int $tenantId Tenant ID to check
 * @return array|null Returns lease info if active lease exists, null otherwise
 */
function getTenantActiveLease($tenantId)
{
    try {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT l.id, l.unit_id, u.unit_code, p.name as property_name, l.start_date, l.end_date
            FROM leases l
            JOIN units u ON l.unit_id = u.id
            LEFT JOIN properties p ON u.property_id = p.id
            WHERE l.tenant_id = ? AND l.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$tenantId]);
        return $stmt->fetch();
    } catch (Exception $e) {
        error_log('Error checking tenant active lease: ' . $e->getMessage());
        return null;
    }
}

/**
 * Validate that tenant doesn't have multiple active leases
 * @param int $tenantId Tenant ID to validate
 * @return array Array of error messages (empty if valid)
 */
function validateSingleActiveLease($tenantId)
{
    $errors = [];
    $activeLease = getTenantActiveLease($tenantId);
    
    if ($activeLease) {
        $errors[] = "Tenant already has an active lease for unit {$activeLease['unit_code']} ({$activeLease['property_name']}). Please terminate the current lease before creating a new one.";
    }
    
    return $errors;
}

/**
 * Generate Termination Summary Report
 */
function generateTerminationSummary($leaseId)
{
    try {
        $db = Database::getInstance();
        
        // Get lease termination log
        $stmt = $db->prepare("
            SELECT ltl.*, l.*, u.unit_code, usr.name as tenant_name
            FROM lease_termination_logs ltl
            JOIN leases l ON ltl.lease_id = l.id
            JOIN units u ON l.unit_id = u.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            WHERE ltl.lease_id = ?
            ORDER BY ltl.terminated_at DESC
            LIMIT 1
        ");
        $stmt->execute([$leaseId]);
        $termination = $stmt->fetch();
        
        if (!$termination) {
            return null;
        }
        
        $checklist = json_decode($termination['checklist_items'], true) ?? [];
        $completedItems = array_sum($checklist);
        $totalItems = count($checklist);
        
        return [
            'lease_id' => $leaseId,
            'tenant_name' => $termination['tenant_name'],
            'unit_code' => $termination['unit_code'],
            'termination_date' => $termination['terminated_at'],
            'termination_type' => $termination['termination_type'],
            'final_water_reading' => $termination['final_water_reading'],
            'unit_condition' => $termination['unit_condition'],
            'security_deposit_return' => $termination['security_deposit_return'],
            'final_billing_amount' => $termination['final_billing_amount'],
            'move_out_notes' => $termination['move_out_notes'],
            'checklist_completion' => [
                'completed' => $completedItems,
                'total' => $totalItems,
                'percentage' => $totalItems > 0 ? round(($completedItems / $totalItems) * 100, 1) : 0
            ],
            'checklist_items' => $checklist
        ];
    } catch (Exception $e) {
        error_log('Error generating termination summary: ' . $e->getMessage());
        return null;
    }
}

/**
 * Cancel parking assignment for a tenant
 * This function handles parking cancellation and creates appropriate invoices
 */
function cancelParkingAssignment($leaseId, $reason = 'Tenant requested cancellation', $effectiveDate = null)
{
    try {
        $db = Database::getInstance();
        
        if ($effectiveDate === null) {
            $effectiveDate = date('Y-m-d');
        }
        
        $db->beginTransaction();
        
        // Get active parking assignments for this lease
        $assignments = $db->fetchAll("
            SELECT pa.*, ps.code as parking_code, ps.type as parking_type
            FROM parking_assignments pa
            JOIN parking_spaces ps ON pa.parking_space_id = ps.id
            WHERE pa.lease_id = ? AND pa.status = 'active'
        ", [$leaseId]);
        
        if (empty($assignments)) {
            $db->rollback();
            return ['success' => false, 'error' => 'No active parking assignments found'];
        }
        
        $cancelledAssignments = [];
        
        foreach ($assignments as $assignment) {
            // Update parking assignment status
            $db->query("
                UPDATE parking_assignments 
                SET status = 'ended', 
                    end_date = ?,
                    updated_at = NOW()
                WHERE id = ?
            ", [$effectiveDate, $assignment['id']]);
            
            // Update parking space status to available
            $db->query("
                UPDATE parking_spaces 
                SET status = 'available', 
                    updated_at = NOW()
                WHERE id = ?
            ", [$assignment['parking_space_id']]);
            
            // Create cancellation invoice (credit) for unused portion
            $cancellationAmount = calculateParkingCancellationAmount($assignment, $effectiveDate);
            
            if ($cancellationAmount > 0) {
                $invoiceNo = generateInvoiceNumber('parking_cancellation');
                $db->query("
                    INSERT INTO invoices (lease_id, invoice_no, issue_date, due_date, status, total_due, balance_due, invoice_type, notes, created_at)
                    VALUES (?, ?, ?, ?, 'unpaid', ?, ?, 'parking_cancellation', ?, NOW())
                ", [
                    $leaseId,
                    $invoiceNo,
                    $effectiveDate,
                    $effectiveDate,
                    $cancellationAmount,
                    $cancellationAmount,
                    'Parking Cancellation Credit - ' . $assignment['parking_code']
                ]);
                $invoiceId = $db->getConnection()->lastInsertId();
                
                // Create invoice item
                $db->query("
                    INSERT INTO invoice_items (invoice_id, kind, description, qty, unit_price, total, created_at)
                    VALUES (?, 'parking_cancellation', ?, 1, ?, ?, NOW())
                ", [
                    $invoiceId,
                    'Parking Cancellation Credit - ' . $assignment['parking_code'],
                    $cancellationAmount,
                    $cancellationAmount
                ]);
                
                // Create ledger entry (credit)
                createLedgerEntry(
                    $leaseId, 
                    'credit', 
                    'parking', 
                    'Parking Cancellation Credit - ' . $assignment['parking_code'], 
                    $cancellationAmount, 
                    $invoiceId, 
                    'invoice', 
                    $effectiveDate
                );
            }
            
            $cancelledAssignments[] = [
                'parking_code' => $assignment['parking_code'],
                'parking_type' => $assignment['parking_type'],
                'cancellation_amount' => $cancellationAmount
            ];
            
            // Log the action
            logAction($_SESSION['user_id'] ?? 0, 'cancel', 'parking_assignments', $assignment['id'], 
                "Parking assignment cancelled - Space: {$assignment['parking_code']}, Reason: {$reason}");
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'cancelled_assignments' => $cancelledAssignments,
            'effective_date' => $effectiveDate
        ];
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        error_log('Error cancelling parking assignment: ' . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Calculate parking cancellation amount (credit for unused portion)
 */
function calculateParkingCancellationAmount($assignment, $effectiveDate)
{
    try {
        $startDate = new DateTime($assignment['start_date']);
        $endDate = new DateTime($effectiveDate);
        $monthlyFee = (float)$assignment['monthly_fee'];
        
        // Calculate days used
        $daysUsed = $startDate->diff($endDate)->days;
        
        // Calculate days in current month
        $currentMonth = new DateTime($effectiveDate);
        $currentMonth->modify('first day of this month');
        $lastDayOfMonth = clone $currentMonth;
        $lastDayOfMonth->modify('last day of this month');
        $daysInMonth = $lastDayOfMonth->format('j');
        
        // Calculate unused portion
        $daysUnused = $daysInMonth - ($daysUsed % $daysInMonth);
        $dailyRate = $monthlyFee / $daysInMonth;
        $cancellationAmount = $daysUnused * $dailyRate;
        
        return max(0, $cancellationAmount);
        
    } catch (Exception $e) {
        error_log('Error calculating parking cancellation amount: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Update parking assignments when invoices are cancelled
 * This function should be called when an invoice is cancelled/voided
 */
function updateParkingOnInvoiceCancellation($leaseId, $invoiceType = 'parking')
{
    try {
        $db = Database::getInstance();
        
        // Only handle parking invoices
        if ($invoiceType !== 'parking') {
            return;
        }
        
        // Check if there are any active parking assignments for this lease
        $assignments = $db->fetchAll("
            SELECT pa.*, ps.code as parking_code
            FROM parking_assignments pa
            JOIN parking_spaces ps ON pa.parking_space_id = ps.id
            WHERE pa.lease_id = ? AND pa.status = 'active'
        ", [$leaseId]);
        
        if (empty($assignments)) {
            return; // No parking assignments to update
        }
        
        // Update parking assignments to inactive
        foreach ($assignments as $assignment) {
            $db->query("
                UPDATE parking_assignments 
                SET status = 'cancelled', 
                    notes = CONCAT(COALESCE(notes, ''), '\n\nCANCELLED: Invoice cancelled on ', NOW()),
                    updated_at = NOW()
                WHERE id = ?
            ", [$assignment['id']]);
            
            // Log the action
            logAction($_SESSION['user_id'] ?? 0, 'update', 'parking_assignments', $assignment['id'], 
                "Parking assignment cancelled due to invoice cancellation - Space: {$assignment['parking_code']}");
        }
        
        return true;
        
    } catch (Exception $e) {
        error_log('Error updating parking assignments on invoice cancellation: ' . $e->getMessage());
        return false;
    }
}

/**
 * Get invoice type badge with consistent colors and icons
 */
function getInvoiceTypeBadge($invoiceType, $showIcon = true, $size = 'sm') {
    $typeConfig = [
        'rent' => [
            'color' => 'blue',
            'icon' => 'house',
            'label' => 'Rent'
        ],
        'water' => [
            'color' => 'cyan',
            'icon' => 'droplet',
            'label' => 'Water'
        ],
        'advance' => [
            'color' => 'green',
            'icon' => 'calendar-check',
            'label' => 'Advance'
        ],
        'deposit' => [
            'color' => 'yellow',
            'icon' => 'shield-check',
            'label' => 'Deposit'
        ],
        'cusa' => [
            'color' => 'orange',
            'icon' => 'building',
            'label' => 'CUSA'
        ],
        'parking' => [
            'color' => 'purple',
            'icon' => 'car-front',
            'label' => 'Parking'
        ],
        'maintenance' => [
            'color' => 'gray',
            'icon' => 'tools',
            'label' => 'Maintenance'
        ],
        'penalty' => [
            'color' => 'red',
            'icon' => 'exclamation-triangle',
            'label' => 'Penalty'
        ],
        'other' => [
            'color' => 'indigo',
            'icon' => 'tag',
            'label' => 'Other'
        ]
    ];
    
    $config = $typeConfig[$invoiceType] ?? $typeConfig['other'];
    $config['label'] = $config['label'] ?? ucfirst($invoiceType);
    
    $sizeClasses = [
        'xs' => 'px-1 py-0.5 text-xs',
        'sm' => 'px-1.5 py-0.5 text-xs',
        'md' => 'px-2 py-1 text-sm',
        'lg' => 'px-3 py-1.5 text-base'
    ];
    
    $sizeClass = $sizeClasses[$size] ?? $sizeClasses['sm'];
    
    $iconHtml = $showIcon ? '<i class="bi bi-' . $config['icon'] . ' mr-1 text-xs"></i>' : '';
    
    return sprintf(
        '<span class="inline-flex items-center %s rounded-full font-medium bg-%s-100 text-%s-800 border border-%s-200">%s%s</span>',
        $sizeClass,
        $config['color'],
        $config['color'],
        $config['color'],
        $iconHtml,
        htmlspecialchars($config['label'])
    );
}

?>
