<?php
/**
 * Secure File Viewer
 * Handles viewing of uploaded files with proper access control
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin or staff access for payment proof files
if (!isLoggedIn()) {
    http_response_code(403);
    exit('Access denied');
}

$file = $_GET['file'] ?? '';
$type = $_GET['type'] ?? '';

if (empty($file) || empty($type)) {
    http_response_code(400);
    exit('Invalid parameters');
}

// Validate file type and access permissions
$allowedTypes = [
    'payment_proof' => ['admin', 'staff'],
    'receipt' => ['admin', 'staff', 'tenant'],
    'tenant_document' => ['admin', 'staff']
];

if (!isset($allowedTypes[$type])) {
    http_response_code(400);
    exit('Invalid file type');
}

// Check user permissions
$hasAccess = false;
$allowedRoles = $allowedTypes[$type];

if (in_array('admin', $allowedRoles) && isAdmin()) {
    $hasAccess = true;
} elseif (in_array('staff', $allowedRoles) && isStaff()) {
    $hasAccess = true;
} elseif (in_array('tenant', $allowedRoles) && isTenant()) {
    $hasAccess = true;
}

if (!$hasAccess) {
    http_response_code(403);
    exit('Access denied');
}

// Sanitize filename to prevent directory traversal
$file = basename($file);
if (empty($file) || strpos($file, '..') !== false) {
    http_response_code(400);
    exit('Invalid filename');
}

// Build file path based on type
$basePath = rtrim(UPLOAD_PATH, '/\\') . DIRECTORY_SEPARATOR;
switch ($type) {
    case 'payment_proof':
        $filePath = $basePath . 'payment_proofs' . DIRECTORY_SEPARATOR . $file;
        break;
    case 'receipt':
        $filePath = $basePath . 'receipts' . DIRECTORY_SEPARATOR . $file;
        break;
    case 'tenant_document':
        $filePath = $basePath . 'tenants' . DIRECTORY_SEPARATOR . $file;
        break;
    default:
        http_response_code(400);
        exit('Invalid file type');
}

// Check if file exists
if (!file_exists($filePath) || !is_file($filePath)) {
    http_response_code(404);
    exit('File not found');
}

// Get file info
$fileInfo = pathinfo($filePath);
$extension = strtolower($fileInfo['extension'] ?? '');

// Set appropriate content type
$contentTypes = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'pdf' => 'application/pdf',
    'txt' => 'text/plain',
    'html' => 'text/html'
];

$contentType = $contentTypes[$extension] ?? 'application/octet-stream';

// Set headers
header('Content-Type: ' . $contentType);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline; filename="' . $fileInfo['basename'] . '"');
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

// Output file
readfile($filePath);
exit;
?>