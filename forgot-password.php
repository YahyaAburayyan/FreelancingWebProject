<?php
/**
 * Forgot Password - Placeholder Page
 * This feature is not required to be implemented.
 */

require_once 'includes/init.php';

// Redirect if already logged in
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <div class="form-container form-container-sm">
                <h1>Forgot Password</h1>
                
                <div class="form-section">
                    <p>Password recovery feature is coming soon.</p>
                    <p>Please contact support if you need assistance accessing your account.</p>
                </div>
                
                <div class="form-actions">
                    <a href="login.php" class="btn btn-primary btn-full">Back to Login</a>
                </div>
            </div>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
