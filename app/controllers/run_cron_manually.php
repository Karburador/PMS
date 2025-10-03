<?php
/**
 * eLease - Manual Cron Job Runner
 * Web interface for running cron jobs manually (for testing)
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Run Cron Jobs Manually';

// Handle cron job execution
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $results = [];
    
    try {
        $db = Database::getInstance();
        
        switch ($action) {
            case 'rent_invoices':
                ob_start();
                include __DIR__ . '/cron_rent_invoices.php';
                $output = ob_get_clean();
                $results['rent_invoices'] = ['status' => 'success', 'output' => $output];
                break;
                
            case 'parking_condo_invoices':
                ob_start();
                include __DIR__ . '/cron_parking_condo_invoices.php';
                $output = ob_get_clean();
                $results['parking_condo_invoices'] = ['status' => 'success', 'output' => $output];
                break;
                
            case 'water_reminder':
                ob_start();
                include __DIR__ . '/cron_water_reminder.php';
                $output = ob_get_clean();
                $results['water_reminder'] = ['status' => 'success', 'output' => $output];
                break;
                
            case 'lease_expiration':
                ob_start();
                include __DIR__ . '/cron_lease_expiration.php';
                $output = ob_get_clean();
                $results['lease_expiration'] = ['status' => 'success', 'output' => $output];
                break;
                
            case 'all':
                ob_start();
                include __DIR__ . '/run_all_cron_jobs.php';
                $output = ob_get_clean();
                $results['all'] = ['status' => 'success', 'output' => $output];
                break;
                
            default:
                throw new Exception('Invalid action specified');
        }
        
        setFlashMessage('success', 'Cron job(s) executed successfully!');
        
    } catch (Exception $e) {
        setFlashMessage('error', 'Failed to execute cron job: ' . $e->getMessage());
        $results[$action] = ['status' => 'error', 'error' => $e->getMessage()];
    }
}

include __DIR__ . '/../views/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="bi bi-gear-fill mr-2"></i>Run Cron Jobs Manually
                </h1>
            </div>

            <?php if (isset($results)): ?>
                <div class="row mb-4">
                    <?php foreach ($results as $job => $result): ?>
                        <div class="col-12 mb-3">
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0"><?php echo ucfirst(str_replace('_', ' ', $job)); ?></h6>
                                    <span class="badge <?php echo $result['status'] === 'success' ? 'bg-success' : 'bg-danger'; ?>">
                                        <?php echo $result['status'] === 'success' ? 'Success' : 'Error'; ?>
                                    </span>
                                </div>
                                <div class="card-body">
                                    <?php if ($result['status'] === 'success'): ?>
                                        <pre class="mb-0" style="font-size: 0.875rem; background: #f8f9fa; padding: 1rem; border-radius: 0.375rem;"><?php echo htmlspecialchars($result['output']); ?></pre>
                                    <?php else: ?>
                                        <div class="text-danger">
                                            <strong>Error:</strong> <?php echo htmlspecialchars($result['error']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="card">
                        <div class="card-header">
                            <h6 class="mb-0">Individual Cron Jobs</h6>
                        </div>
                        <div class="card-body">
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="rent_invoices">
                                <button type="submit" class="btn btn-primary me-2 mb-2">
                                    <i class="bi bi-house-fill mr-1"></i>Run Rent Invoices
                                </button>
                            </form>
                            
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="parking_condo_invoices">
                                <button type="submit" class="btn btn-info me-2 mb-2">
                                    <i class="bi bi-car-front mr-1"></i>Run Parking & CUSA Invoices
                                </button>
                            </form>
                            
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="water_reminder">
                                <button type="submit" class="btn btn-warning me-2 mb-2">
                                    <i class="bi bi-droplet-fill mr-1"></i>Run Water Reminders
                                </button>
                            </form>
                            
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="lease_expiration">
                                <button type="submit" class="btn btn-secondary me-2 mb-2">
                                    <i class="bi bi-calendar-x-fill mr-1"></i>Run Lease Expiration
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6 mb-4">
                    <div class="card">
                        <div class="card-header">
                            <h6 class="mb-0">Run All Cron Jobs</h6>
                        </div>
                        <div class="card-body">
                            <p class="text-muted mb-3">Execute all cron jobs in sequence. This is useful for testing or running missed scheduled jobs.</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="all">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="bi bi-play-fill mr-2"></i>Run All Cron Jobs
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">Cron Job Information</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Rent Invoices</h6>
                            <ul class="list-unstyled text-muted">
                                <li>• Generates monthly rent invoices</li>
                                <li>• Includes water charges if applicable</li>
                                <li>• Includes overdue penalties</li>
                                <li>• Includes CUSA (Common Use Service Area) (₱1,000/month)</li>
                                <li>• Runs on payment anniversary day</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h6>Parking & CUSA Invoices</h6>
                            <ul class="list-unstyled text-muted">
                                <li>• Generates separate parking invoices</li>
                                <li>• Generates separate CUSA invoices</li>
                                <li>• Only for leases with parking assignments</li>
                                <li>• Runs on payment anniversary day</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>