<?php
/**
 * eLease - Reset Password
 * Handles password reset via emailed token
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if (isAdmin()) {
        redirect(SITE_URL . 'admin_dashboard.php');
    } elseif (isStaff()) {
        redirect(SITE_URL . 'staff_dashboard.php');
    } else {
        redirect(SITE_URL . 'tenant_dashboard.php');
    }
}

$token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
$error = '';
$message = '';

$tokenRow = null;
if ($token !== '') {
    try {
        $tokenRow = verifyPasswordResetToken($token);
    } catch (Exception $e) {
        $error = 'Invalid reset link. Please request a new password reset.';
    }
} else {
    $error = 'Invalid reset link. Please request a new password reset.';
}

// Handle submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenRow) {
    try {
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        // Basic validations
        $validationErrors = validatePassword($password);
        if ($password !== $confirm) {
            $validationErrors[] = 'Passwords do not match';
        }

        if (!empty($validationErrors)) {
            $error = implode(' | ', $validationErrors);
        } else {
            // Update password
            $db = Database::getInstance();
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $db->query("UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?", [$hash, (int)$tokenRow['user_id']]);
            // Consume token
            consumePasswordResetToken($token);
            $message = 'Your password has been reset successfully. You can now sign in with your new password.';
        }
    } catch (Exception $e) {
        $error = 'Failed to reset password. Please try again.';
        if (DEBUG_MODE) {
            $error .= ' Error: ' . $e->getMessage();
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - eLease</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container">
        <div class="row justify-content-center align-items-center min-vh-100">
            <div class="col-md-6 col-lg-4">
                <div class="text-center mb-4">
                    <i class="bi bi-house-door-fill display-1 text-primary"></i>
                    <h1 class="h3 mt-3">eLease</h1>
                    <p class="text-muted">Lease Management System</p>
                </div>

                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <h5 class="card-title text-center mb-4">Reset Password</h5>

                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="bi bi-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="bi bi-check-circle me-2"></i><?php echo htmlspecialchars($message); ?>
                            </div>
                            <div class="text-center mt-3">
                                <a href="login.php" class="btn btn-primary">
                                    <i class="bi bi-box-arrow-in-right me-1"></i>Go to Login
                                </a>
                            </div>
                        <?php elseif (!$tokenRow): ?>
                            <div class="alert alert-warning">
                                <i class="bi bi-info-circle me-2"></i>
                                The reset link is invalid or has expired. Please request a new password reset.
                            </div>
                            <div class="text-center mt-3">
                                <a href="forgot_password.php" class="btn btn-outline-primary">
                                    <i class="bi bi-envelope me-1"></i>Request New Reset
                                </a>
                            </div>
                        <?php else: ?>
                            <form method="POST" id="resetForm">
                                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                                <div class="mb-3">
                                    <label for="password" class="form-label">New Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                        <input type="password" class="form-control" id="password" name="password" required minlength="<?php echo (int)PASSWORD_MIN_LENGTH; ?>">
                                    </div>
                                    <small class="text-muted">At least <?php echo (int)PASSWORD_MIN_LENGTH; ?> characters, including upper and lower case letters and a number.</small>
                                </div>

                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirm Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                    </div>
                                </div>

                                <div class="d-grid">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-shield-lock me-2"></i>Reset Password
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>

                        <div class="text-center mt-3">
                            <a href="login.php" class="text-decoration-none">
                                <i class="bi bi-arrow-left me-1"></i>Back to Login
                            </a>
                        </div>
                    </div>
                </div>

                <div class="text-center mt-4">
                    <small class="text-muted">
                        &copy; <?php echo date('Y'); ?> eLease. All rights reserved.
                    </small>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Basic client validation
        document.getElementById('resetForm')?.addEventListener('submit', function(e) {
            const p = document.getElementById('password').value;
            const c = document.getElementById('confirm_password').value;
            if (!p || !c || p !== c) {
                e.preventDefault();
                alert('Passwords do not match.');
            }
        });
    </script>
</body>
</html>