<?php
/**
 * Simple API test to check if get_tenant_details.php is accessible
 */

echo "<h2>API Accessibility Test</h2>";

// Test if the file exists
$apiFile = __DIR__ . '/api/get_tenant_details.php';
echo "<p>API file path: " . $apiFile . "</p>";
echo "<p>File exists: " . (file_exists($apiFile) ? 'YES' : 'NO') . "</p>";

// Test if we can include it
echo "<p>Testing API file inclusion...</p>";
try {
    // Capture any output
    ob_start();
    include $apiFile;
    $output = ob_get_clean();
    echo "<p>API file inclusion: SUCCESS</p>";
    echo "<p>Output length: " . strlen($output) . " characters</p>";
} catch (Exception $e) {
    echo "<p>API file inclusion: FAILED - " . $e->getMessage() . "</p>";
}

// Test direct URL access
echo "<h3>Direct URL Test</h3>";
$baseUrl = 'http://localhost/PMS/';
$apiUrl = $baseUrl . 'api/get_tenant_details.php?id=1';

echo "<p>API URL: <a href='$apiUrl' target='_blank'>$apiUrl</a></p>";
echo "<p>Click the link above to test direct API access</p>";

// Test with curl if available
if (function_exists('curl_init')) {
    echo "<h3>cURL Test</h3>";
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    echo "<p>HTTP Status Code: $httpCode</p>";
    echo "<p>Response: " . htmlspecialchars(substr($response, 0, 200)) . "...</p>";
} else {
    echo "<p>cURL not available for testing</p>";
}
