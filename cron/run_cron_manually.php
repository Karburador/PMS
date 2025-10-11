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
                
            case 'water_penalty':
                ob_start();
                include __DIR__ . '/cron_water_penalty.php';
                $output = ob_get_clean();
                $results['water_penalty'] = ['status' => 'success', 'output' => $output];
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
    <!-- Page Header -->
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2">
            <i class="bi bi-gear-fill me-2 text-primary"></i>
            Run Cron Jobs Manually
        </h1>
        <div class="btn-toolbar mb-2 mb-md-0">
            <div class="btn-group me-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="location.reload()">
                    <i class="bi bi-arrow-clockwise me-1"></i>Refresh
                </button>
            </div>
        </div>
    </div>

    <?php displayFlashMessage(); ?>

    <!-- Results Section -->
    <?php if (isset($results)): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-check-circle-fill me-2"></i>
                            Execution Results
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php foreach ($results as $job => $result): ?>
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="mb-0">
                                        <i class="bi bi-<?php echo $job === 'rent_invoices' ? 'house-fill' : ($job === 'parking_condo_invoices' ? 'car-front-fill' : ($job === 'water_reminder' ? 'droplet-fill' : ($job === 'lease_expiration' ? 'calendar-x-fill' : 'play-fill'))); ?> me-2 text-<?php echo $job === 'rent_invoices' ? 'primary' : ($job === 'parking_condo_invoices' ? 'info' : ($job === 'water_reminder' ? 'info' : ($job === 'lease_expiration' ? 'warning' : 'success'))); ?>"></i>
                                        <?php echo ucfirst(str_replace('_', ' ', $job)); ?>
                                    </h6>
                                    <span class="badge bg-<?php echo $result['status'] === 'success' ? 'success' : 'danger'; ?>">
                                        <i class="bi bi-<?php echo $result['status'] === 'success' ? 'check-circle' : 'x-circle'; ?> me-1"></i>
                                        <?php echo $result['status'] === 'success' ? 'Success' : 'Error'; ?>
                                    </span>
                                </div>
                                <div class="bg-light p-3 rounded">
                                    <?php if ($result['status'] === 'success'): ?>
                                        <pre class="mb-0 small"><?php echo htmlspecialchars($result['output']); ?></pre>
                                    <?php else: ?>
                                        <div class="alert alert-danger mb-0">
                                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                                            <strong>Error:</strong> <?php echo htmlspecialchars($result['error']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Main Content -->
    <div class="row">
        <!-- Individual Cron Jobs -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-list-ul me-2"></i>
                        Individual Cron Jobs
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <!-- Rent Invoices -->
                        <div class="col-md-6">
                            <div class="card h-100 border-primary">
                                <div class="card-body text-center">
                                    <i class="bi bi-house-fill text-primary mb-3" style="font-size: 2rem;"></i>
                                    <h6 class="card-title">Rent Invoices</h6>
                                    <p class="card-text small text-muted">Generate monthly rent invoices with water charges and penalties</p>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="rent_invoices">
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <i class="bi bi-play-fill me-1"></i>Run Now
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Parking & CUSA -->
                        <div class="col-md-6">
                            <div class="card h-100 border-info">
                                <div class="card-body text-center">
                                    <i class="bi bi-car-front-fill text-info mb-3" style="font-size: 2rem;"></i>
                                    <h6 class="card-title">Parking & CUSA</h6>
                                    <p class="card-text small text-muted">Generate parking and CUSA invoices for active leases</p>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="parking_condo_invoices">
                                        <button type="submit" class="btn btn-info btn-sm">
                                            <i class="bi bi-play-fill me-1"></i>Run Now
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Water Reminders -->
                        <div class="col-md-6">
                            <div class="card h-100 border-info">
                                <div class="card-body text-center">
                                    <i class="bi bi-droplet-fill text-info mb-3" style="font-size: 2rem;"></i>
                                    <h6 class="card-title">Water Reminders</h6>
                                    <p class="card-text small text-muted">Send water reading reminders to tenants and staff</p>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="water_reminder">
                                        <button type="submit" class="btn btn-info btn-sm">
                                            <i class="bi bi-play-fill me-1"></i>Run Now
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Lease Expiration -->
                        <div class="col-md-6">
                            <div class="card h-100 border-warning">
                                <div class="card-body text-center">
                                    <i class="bi bi-calendar-x-fill text-warning mb-3" style="font-size: 2rem;"></i>
                                    <h6 class="card-title">Lease Expiration</h6>
                                    <p class="card-text small text-muted">Check for expired leases and send notifications</p>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="lease_expiration">
                                        <button type="submit" class="btn btn-warning btn-sm">
                                            <i class="bi bi-play-fill me-1"></i>Run Now
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Water Penalty -->
                        <div class="col-md-6">
                            <div class="card h-100 border-danger">
                                <div class="card-body text-center">
                                    <i class="bi bi-exclamation-triangle-fill text-danger mb-3" style="font-size: 2rem;"></i>
                                    <h6 class="card-title">Water Penalty</h6>
                                    <p class="card-text small text-muted">Apply 5% penalty to overdue water bills (runs on day 14)</p>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="water_penalty">
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <i class="bi bi-play-fill me-1"></i>Run Now
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Run All Jobs -->
        <div class="col-lg-4">
            <div class="card border-success">
                <div class="card-header bg-success text-white">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-play-fill me-2"></i>
                        Run All Jobs
                    </h5>
                </div>
                <div class="card-body text-center">
                    <i class="bi bi-lightning-fill text-success mb-3" style="font-size: 3rem;"></i>
                    <h6 class="card-title">Execute All Cron Jobs</h6>
                    <p class="card-text small text-muted mb-4">Run all cron jobs in sequence for testing or maintenance</p>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="all">
                        <button type="submit" class="btn btn-success btn-lg">
                            <i class="bi bi-play-fill me-2"></i>Run All Jobs
                        </button>
                    </form>
                </div>
            </div>

            <!-- System Information -->
            <div class="card mt-3">
                <div class="card-header">
                    <h6 class="card-title mb-0">
                        <i class="bi bi-info-circle me-2"></i>
                        System Information
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="border-end">
                                <div class="h5 mb-0 text-primary"><?php echo date('j'); ?></div>
                                <small class="text-muted">Day of Month</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="h5 mb-0 text-success"><?php echo date('H:i'); ?></div>
                            <small class="text-muted">Current Time</small>
                        </div>
                    </div>
                    <hr>
                    <div class="small text-muted">
                        <strong>Note:</strong> Cron jobs run based on configured schedules. Use this interface for testing and manual execution.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Job Descriptions -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-info-circle me-2"></i>
                        Cron Job Descriptions
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6 class="text-primary">
                                <i class="bi bi-house-fill me-2"></i>Rent Invoices
                            </h6>
                            <ul class="list-unstyled small">
                                <li><i class="bi bi-check text-success me-2"></i>Generates monthly rent invoices</li>
                                <li><i class="bi bi-check text-success me-2"></i>Includes water charges if applicable</li>
                                <li><i class="bi bi-check text-success me-2"></i>Applies overdue penalties</li>
                                <li><i class="bi bi-clock text-info me-2"></i>Runs on payment anniversary day</li>
                            </ul>

                            <h6 class="text-info mt-3">
                                <i class="bi bi-car-front-fill me-2"></i>Parking & CUSA
                            </h6>
                            <ul class="list-unstyled small">
                                <li><i class="bi bi-check text-success me-2"></i>Generates CUSA invoices (₱1,000/month)</li>
                                <li><i class="bi bi-check text-success me-2"></i>Generates parking invoices (if applicable)</li>
                                <li><i class="bi bi-info text-info me-2"></i>For all active leases</li>
                                <li><i class="bi bi-clock text-info me-2"></i>Runs on payment anniversary day</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h6 class="text-info">
                                <i class="bi bi-droplet-fill me-2"></i>Water Reminders
                            </h6>
                            <ul class="list-unstyled small">
                                <li><i class="bi bi-check text-success me-2"></i>Day 6: Notifies staff to read meters</li>
                                <li><i class="bi bi-check text-success me-2"></i>Day 13: Reminds tenants of due date</li>
                                <li><i class="bi bi-clock text-info me-2"></i>Runs on days 6 and 13 of each month</li>
                            </ul>

                            <h6 class="text-danger mt-3">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i>Water Penalty
                            </h6>
                            <ul class="list-unstyled small">
                                <li><i class="bi bi-check text-success me-2"></i>Applies 5% penalty to overdue water bills</li>
                                <li><i class="bi bi-check text-success me-2"></i>Notifies tenants of penalty application</li>
                                <li><i class="bi bi-clock text-danger me-2"></i>Runs on day 14 of each month</li>
                            </ul>

                            <h6 class="text-warning mt-3">
                                <i class="bi bi-calendar-x-fill me-2"></i>Lease Expiration
                            </h6>
                            <ul class="list-unstyled small">
                                <li><i class="bi bi-check text-success me-2"></i>Marks expired leases</li>
                                <li><i class="bi bi-check text-success me-2"></i>Sends notifications to tenants</li>
                                <li><i class="bi bi-check text-success me-2"></i>Reminds about upcoming expirations</li>
                                <li><i class="bi bi-clock text-info me-2"></i>Runs daily</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../views/footer.php'; ?>