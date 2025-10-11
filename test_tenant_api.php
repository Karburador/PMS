<?php
/**
 * Test Tenant Details API
 * This script tests the get_tenant_details.php API to see what data is returned
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/app/helpers/functions.php';

// Check authentication
if (!isLoggedIn()) {
    die('Please login first');
}

if (!isAdmin()) {
    die('Admin access required');
}

echo "<h2>Tenant Details API Test</h2>";

// Get tenant ID from URL
$tenantId = $_GET['id'] ?? '';

if (!$tenantId) {
    echo "<p>Please provide a tenant ID: <a href='?id=1'>Test with ID 1</a></p>";
    exit;
}

echo "<h3>Testing API for Tenant ID: {$tenantId}</h3>";

// Test the API endpoint
$apiUrl = "http://localhost/PMS/api/get_tenant_details.php?id={$tenantId}";

echo "<p><strong>API URL:</strong> {$apiUrl}</p>";

// Make the API call
$context = stream_context_create([
    'http' => [
        'method' => 'GET',
        'header' => [
            'Cookie: ' . session_name() . '=' . session_id()
        ]
    ]
]);

$response = file_get_contents($apiUrl, false, $context);

if ($response === false) {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
    echo "<strong>❌ API Call Failed!</strong><br>";
    echo "Could not fetch data from the API.";
    echo "</div>";
    exit;
}

echo "<h3>Raw API Response:</h3>";
echo "<pre style='background: #f8f9fa; padding: 15px; border-radius: 4px; border: 1px solid #dee2e6; max-height: 400px; overflow-y: auto;'>";
echo htmlspecialchars($response);
echo "</pre>";

// Try to decode JSON
$data = json_decode($response, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
    echo "<strong>❌ Invalid JSON Response!</strong><br>";
    echo "JSON Error: " . json_last_error_msg();
    echo "</div>";
    exit;
}

echo "<h3>Parsed Data:</h3>";

if (isset($data['success']) && $data['success']) {
    echo "<div style='color: green; padding: 10px; border: 1px solid green; background: #e6ffe6;'>";
    echo "<strong>✅ API Success!</strong>";
    echo "</div>";
    
    $tenantData = $data['data'];
    
    echo "<h4>Tenant Information:</h4>";
    echo "<ul>";
    echo "<li><strong>ID:</strong> " . ($tenantData['tenant']['id'] ?? 'Not set') . "</li>";
    echo "<li><strong>Name:</strong> " . ($tenantData['tenant']['name'] ?? 'Not set') . "</li>";
    echo "<li><strong>Email:</strong> " . ($tenantData['tenant']['email'] ?? 'Not set') . "</li>";
    echo "<li><strong>Phone:</strong> " . ($tenantData['tenant']['phone'] ?? 'Not set') . "</li>";
    echo "</ul>";
    
    echo "<h4>Application Details:</h4>";
    if (!empty($tenantData['applicationDetails'])) {
        echo "<ul>";
        foreach ($tenantData['applicationDetails'] as $key => $value) {
            echo "<li><strong>{$key}:</strong> " . ($value ?: 'Not provided') . "</li>";
        }
        echo "</ul>";
    } else {
        echo "<p style='color: orange;'>No application details found</p>";
    }
    
    echo "<h4>Current Lease:</h4>";
    if (!empty($tenantData['currentLease'])) {
        echo "<ul>";
        foreach ($tenantData['currentLease'] as $key => $value) {
            echo "<li><strong>{$key}:</strong> " . ($value ?: 'Not set') . "</li>";
        }
        echo "</ul>";
    } else {
        echo "<p style='color: orange;'>No current lease found</p>";
    }
    
    echo "<h4>Financial Summary:</h4>";
    if (!empty($tenantData['financialSummary'])) {
        echo "<ul>";
        foreach ($tenantData['financialSummary'] as $key => $value) {
            echo "<li><strong>{$key}:</strong> " . ($value ?: 'Not set') . "</li>";
        }
        echo "</ul>";
    } else {
        echo "<p style='color: orange;'>No financial summary found</p>";
    }
    
} else {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; background: #ffe6e6;'>";
    echo "<strong>❌ API Error!</strong><br>";
    echo "Error: " . ($data['error'] ?? 'Unknown error');
    echo "</div>";
}

echo "<h3>Database Check:</h3>";

try {
    $db = Database::getInstance();
    
    // Check if tenant exists
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM tenants WHERE id = ?");
    $stmt->execute([$tenantId]);
    $tenantCount = $stmt->fetch()['count'];
    
    echo "<p><strong>Tenant exists in database:</strong> " . ($tenantCount > 0 ? 'Yes' : 'No') . "</p>";
    
    // Check application details
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM tenant_application_details WHERE tenant_id = ?");
    $stmt->execute([$tenantId]);
    $appDetailsCount = $stmt->fetch()['count'];
    
    echo "<p><strong>Application details exist:</strong> " . ($appDetailsCount > 0 ? 'Yes' : 'No') . "</p>";
    
    if ($appDetailsCount > 0) {
        $stmt = $db->prepare("SELECT * FROM tenant_application_details WHERE tenant_id = ?");
        $stmt->execute([$tenantId]);
        $appDetails = $stmt->fetch();
        
        echo "<h4>Application Details from Database:</h4>";
        echo "<ul>";
        foreach ($appDetails as $key => $value) {
            echo "<li><strong>{$key}:</strong> " . ($value ?: 'Not provided') . "</li>";
        }
        echo "</ul>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Database error: " . $e->getMessage() . "</p>";
}

echo "<h3>Next Steps:</h3>";
echo "<ul>";
echo "<li>If API returns empty data, check the database queries</li>";
echo "<li>If tenant has no application details, they need to be added</li>";
echo "<li>If API fails, check authentication and permissions</li>";
echo "</ul>";
?>
