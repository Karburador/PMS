<?php
/**
 * Export Invoices Functionality
 * Handles CSV export of invoices with filtering
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

// Handle export request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getInstance();
        
        // Build query based on filters
        $whereClause = '';
        $params = [];
        $conditions = [];
        
        $search = $_POST['search'] ?? '';
        $status = $_POST['status'] ?? '';
        $dateFrom = $_POST['date_from'] ?? '';
        $dateTo = $_POST['date_to'] ?? '';
        $amountMin = $_POST['amount_min'] ?? '';
        $amountMax = $_POST['amount_max'] ?? '';
        $propertyId = $_POST['property_id'] ?? '';
        
        if (!empty($search)) {
            $conditions[] = "(usr.name LIKE ? OR u.unit_code LIKE ? OR i.invoice_no LIKE ?)";
            $searchTerm = "%$search%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
        }
        
        if (!empty($status)) {
            $conditions[] = "i.status = ?";
            $params[] = $status;
        }
        
        if (!empty($dateFrom)) {
            $conditions[] = "DATE(i.created_at) >= ?";
            $params[] = $dateFrom;
        }
        
        if (!empty($dateTo)) {
            $conditions[] = "DATE(i.created_at) <= ?";
            $params[] = $dateTo;
        }
        
        if (!empty($amountMin)) {
            $conditions[] = "i.total_due >= ?";
            $params[] = floatval($amountMin);
        }
        
        if (!empty($amountMax)) {
            $conditions[] = "i.total_due <= ?";
            $params[] = floatval($amountMax);
        }
        
        if (!empty($propertyId)) {
            $conditions[] = "p.id = ?";
            $params[] = intval($propertyId);
        }
        
        if (!empty($conditions)) {
            $whereClause = "WHERE " . implode(" AND ", $conditions);
        }
        
        // Get invoices for export
        $sql = "
            SELECT
                i.invoice_no,
                i.status,
                i.total_due,
                i.due_date,
                i.created_at,
                usr.name as tenant_name,
                usr.email as tenant_email,
                u.unit_code,
                p.name as property_name,
                p.property_type,
                l.rent_amount,
                (SELECT COALESCE(SUM(pay.amount), 0) FROM payments pay WHERE pay.invoice_id = i.id) as paid_amount
            FROM invoices i
            JOIN leases l ON i.lease_id = l.id
            JOIN tenants t ON l.tenant_id = t.id
            JOIN users usr ON t.user_id = usr.id
            JOIN units u ON l.unit_id = u.id
            JOIN properties p ON u.property_id = p.id
            $whereClause
            ORDER BY i.created_at DESC
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $invoices = $stmt->fetchAll();
        
        // Set headers for CSV download
        $filename = 'invoices_export_' . date('Y-m-d_H-i-s') . '.csv';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Create CSV output
        $output = fopen('php://output', 'w');
        
        // CSV headers
        fputcsv($output, [
            'Invoice Number',
            'Tenant Name',
            'Tenant Email',
            'Property',
            'Property Type',
            'Unit Code',
            'Status',
            'Total Amount',
            'Paid Amount',
            'Outstanding Amount',
            'Due Date',
            'Created Date'
        ]);
        
        // CSV data
        foreach ($invoices as $invoice) {
            $outstanding = $invoice['total_due'] - $invoice['paid_amount'];
            fputcsv($output, [
                $invoice['invoice_no'],
                $invoice['tenant_name'],
                $invoice['tenant_email'],
                $invoice['property_name'],
                ucfirst($invoice['property_type']),
                $invoice['unit_code'],
                ucfirst($invoice['status']),
                number_format($invoice['total_due'], 2),
                number_format($invoice['paid_amount'], 2),
                number_format($outstanding, 2),
                $invoice['due_date'],
                $invoice['created_at']
            ]);
        }
        
        fclose($output);
        exit;
        
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to export invoices: ' . $e->getMessage());
        header('Location: invoices.php');
        exit;
    }
} else {
    header('Location: invoices.php');
    exit;
}
?>
