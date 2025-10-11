<?php
/**
 * Add Parking Spaces Controller
 * Handles adding new car and motorcycle parking spaces
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

// Require admin access
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getInstance();
        $pdo = $db->getConnection();
        
        $carCount = (int)($_POST['car_count'] ?? 0);
        $motorcycleCount = (int)($_POST['motorcycle_count'] ?? 0);
        
        if ($carCount <= 0 && $motorcycleCount <= 0) {
            setFlashMessage('error', 'Please specify at least one space to add.');
            redirect('parking.php');
        }
        
        $addedSpaces = [];
        
        // Get the highest existing numbers
        $stmt = $pdo->prepare("SELECT MAX(CAST(SUBSTRING(code, 4) AS UNSIGNED)) as max_num FROM parking_spaces WHERE type = 'car'");
        $stmt->execute();
        $carMax = $stmt->fetch()['max_num'] ?? 0;
        
        $stmt = $pdo->prepare("SELECT MAX(CAST(SUBSTRING(code, 3) AS UNSIGNED)) as max_num FROM parking_spaces WHERE type = 'motorcycle'");
        $stmt->execute();
        $mcMax = $stmt->fetch()['max_num'] ?? 0;
        
        // Add car spaces
        if ($carCount > 0) {
            for ($i = 1; $i <= $carCount; $i++) {
                $newNum = $carMax + $i;
                $code = 'CAR' . str_pad($newNum, 2, '0', STR_PAD_LEFT);
                $stmt = $pdo->prepare("INSERT INTO parking_spaces (code, type, status, notes) VALUES (?, 'car', 'available', 'Car parking space')");
                $stmt->execute([$code]);
                $addedSpaces[] = $code;
            }
        }
        
        // Add motorcycle spaces
        if ($motorcycleCount > 0) {
            for ($i = 1; $i <= $motorcycleCount; $i++) {
                $newNum = $mcMax + $i;
                $code = 'MC' . str_pad($newNum, 2, '0', STR_PAD_LEFT);
                $stmt = $pdo->prepare("INSERT INTO parking_spaces (code, type, status, notes) VALUES (?, 'motorcycle', 'available', 'Motorcycle parking space')");
                $stmt->execute([$code]);
                $addedSpaces[] = $code;
            }
        }
        
        $message = 'Successfully added ' . count($addedSpaces) . ' parking spaces: ' . implode(', ', $addedSpaces);
        setFlashMessage('success', $message);
        
        // Log the action
        logAction($_SESSION['user_id'], 'create', 'parking_spaces', null, "Added " . count($addedSpaces) . " parking spaces");
        
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to add parking spaces: ' . $e->getMessage());
    }
    
    redirect('parking.php');
} else {
    redirect('parking.php');
}
?>
