<?php
require_once 'includes/init.php';

// require login
if (!is_logged_in()) {
    set_flash_message('Please login to request a revision.', 'warning');
    header('Location: login.php');
    exit;
}

// validate order ID
if (!isset($_GET['id']) || empty($_GET['id'])) {
    set_flash_message('Order not found.', 'error');
    header('Location: my-orders.php');
    exit;
}

$order_id = trim($_GET['id']);
$user_id = current_user_id();
$role = current_role();

// only clients can request revisions
if ($role !== 'Client') {
    set_flash_message('Only clients can request revisions.', 'error');
    header('Location: my-orders.php');
    exit;
}

$pdo = db_connect();

// fetch order
$stmt = $pdo->prepare("
    SELECT o.*, 
           s.title AS service_title,
           u.first_name AS freelancer_first_name,
           u.last_name AS freelancer_last_name
    FROM orders o
    JOIN services s ON o.service_id = s.service_id
    JOIN users u ON o.freelancer_id = u.user_id
    WHERE o.order_id = :order_id
");
$stmt->execute([':order_id' => $order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

// validate order exists and user is the client
if (!$order) {
    set_flash_message('Order not found.', 'error');
    header('Location: my-orders.php');
    exit;
}

if ($order['client_id'] !== $user_id) {
    set_flash_message('Access denied. You are not authorized to request revisions for this order.', 'error');
    header('Location: my-orders.php');
    exit;
}

// check if order status allows revision request
if ($order['status'] !== 'Delivered') {
    set_flash_message('Revisions can only be requested for orders with "Delivered" status. Current status: ' . $order['status'], 'error');
    header('Location: order-details.php?id=' . urlencode($order_id));
    exit;
}

// count used revisions (accepted + rejected)
$stmt = $pdo->prepare("
    SELECT COUNT(*) as total,
           SUM(CASE WHEN request_status = 'Accepted' THEN 1 ELSE 0 END) as accepted,
           SUM(CASE WHEN request_status = 'Rejected' THEN 1 ELSE 0 END) as rejected
    FROM revision_requests 
    WHERE order_id = :order_id
");
$stmt->execute([':order_id' => $order_id]);
$revision_stats = $stmt->fetch(PDO::FETCH_ASSOC);

$used_revisions = ($revision_stats['accepted'] ?? 0) + ($revision_stats['rejected'] ?? 0);
$revisions_included = $order['revisions_included'];
$unlimited_revisions = ($revisions_included == 999);
$revisions_remaining = $unlimited_revisions ? 'Unlimited' : max(0, $revisions_included - $used_revisions);

// check if revisions are available
if (!$unlimited_revisions && $used_revisions >= $revisions_included) {
    set_flash_message('You have used all ' . $revisions_included . ' revision requests for this order.', 'error');
    header('Location: order-details.php?id=' . urlencode($order_id));
    exit;
}

$errors = [];
$revision_description = '';

// handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // validate description (required, 50-500 chars)
    $revision_description = isset($_POST['revision_description']) ? trim($_POST['revision_description']) : '';
    if (empty($revision_description)) {
        $errors['description'] = 'Revision description is required.';
    } elseif (mb_strlen($revision_description) < 50) {
        $errors['description'] = 'Revision description must be at least 50 characters.';
    } elseif (mb_strlen($revision_description) > 500) {
        $errors['description'] = 'Revision description must not exceed 500 characters.';
    }
    
    // validate confirmation checkbox
    if (!isset($_POST['confirm_revision']) || $_POST['confirm_revision'] !== '1') {
        $errors['confirm'] = 'You must acknowledge that this request counts toward your revision limit.';
    }
    
    // re-validate order status and revision availability
    $stmt = $pdo->prepare("SELECT status FROM orders WHERE order_id = :order_id FOR UPDATE");
    $stmt->execute([':order_id' => $order_id]);
    $current_status = $stmt->fetchColumn();
    
    if ($current_status !== 'Delivered') {
        $errors['status'] = 'This order can no longer accept revision requests. Status has changed to: ' . $current_status;
    }
    
    // Process revision request if no errors
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Insert revision request
            $stmt = $pdo->prepare("
                INSERT INTO revision_requests 
                (order_id, revision_notes, request_status, request_date)
                VALUES (:order_id, :notes, 'Pending', NOW())
            ");
            $stmt->execute([
                ':order_id' => $order_id,
                ':notes' => $revision_description
            ]);
            
            // Update order status to Revision Requested
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET status = 'Revision Requested'
                WHERE order_id = :order_id AND status = 'Delivered'
            ");
            $stmt->execute([':order_id' => $order_id]);
            
            $pdo->commit();
            
            set_flash_message('Revision request submitted successfully! The freelancer has been notified.', 'success');
            header('Location: order-details.php?id=' . urlencode($order_id));
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors['system'] = 'An error occurred while submitting revision request. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Revision - Order #<?php echo htmlspecialchars($order_id); ?> - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <!-- Breadcrumb -->
            <nav class="breadcrumb">
                <a href="my-orders.php">My Orders</a>
                <span class="breadcrumb-separator">›</span>
                <a href="order-details.php?id=<?php echo urlencode($order_id); ?>">Order #<?php echo htmlspecialchars($order_id); ?></a>
                <span class="breadcrumb-separator">›</span>
                <span class="breadcrumb-current">Request Revision</span>
            </nav>
            
            <h1>Request Revision</h1>
            
            <div class="revision-request-container">
                <!-- Important Notice Section -->
                <div class="revision-important-notice">
                    <div class="notice-icon">⚠️</div>
                    <div class="notice-content">
                        <h3>IMPORTANT NOTICE</h3>
                        <p>This service includes <strong><?php echo $unlimited_revisions ? 'unlimited' : $revisions_included; ?> revision request<?php echo $revisions_included != 1 ? 's' : ''; ?></strong>.</p>
                        <ul class="notice-list">
                            <li><strong>ALL</strong> requests count (accepted + rejected)</li>
                            <li>Freelancer may reject if request is outside original scope</li>
                            <li>Rejected requests still count toward your limit</li>
                            <li>Be clear and specific</li>
                        </ul>
                        <div class="revision-counts">
                            <span class="revision-count">Revisions Used: <strong><?php echo $used_revisions; ?>/<?php echo $unlimited_revisions ? '∞' : $revisions_included; ?></strong></span>
                            <span class="revision-count">Revisions Remaining: <strong><?php echo $revisions_remaining; ?></strong></span>
                        </div>
                    </div>
                </div>
                
                <?php if (!empty($errors)): ?>
                <div class="error-summary">
                    <strong>Please fix the following errors:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
                
                <!-- Order Summary -->
                <div class="order-summary-card compact">
                    <div class="order-summary-header">
                        <span class="order-id">#<?php echo htmlspecialchars($order_id); ?></span>
                        <span class="status-badge status-delivered">Delivered</span>
                    </div>
                    <h3><?php echo htmlspecialchars($order['service_title']); ?></h3>
                    <p class="freelancer-info">Freelancer: <?php echo htmlspecialchars($order['freelancer_first_name'] . ' ' . $order['freelancer_last_name']); ?></p>
                </div>
                
                <!-- Revision Request Form -->
                <form method="POST" action="" class="revision-form">
                    <div class="form-section">
                        <h3 class="form-section-title">Revision Details</h3>
                        
                        <div class="form-group <?php echo isset($errors['description']) ? 'has-error' : ''; ?>">
                            <label for="revision_description">Revision Description <span class="required">(required)</span></label>
                            <textarea name="revision_description" id="revision_description" rows="6" minlength="50" maxlength="500" required placeholder="Please describe in detail what changes or improvements you would like the freelancer to make..."><?php echo htmlspecialchars($revision_description); ?></textarea>
                            <span class="field-hint">50-500 characters</span>
                            <div class="revision-guidance">
                                <p><strong>Be specific about what needs change:</strong></p>
                                <ul>
                                    <li>What element to modify</li>
                                    <li>How to modify it</li>
                                    <li>Why it needs changing</li>
                                </ul>
                            </div>
                            <?php if (isset($errors['description'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['description']); ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group confirm-checkbox-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="confirm_revision" value="1" <?php echo isset($_POST['confirm_revision']) ? 'checked' : ''; ?>>
                                <span class="checkbox-text">I understand this request will count toward my revision limit</span>
                            </label>
                            <?php if (isset($errors['confirm'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['confirm']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="order-details.php?id=<?php echo urlencode($order_id); ?>" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Submit Request</button>
                    </div>
                </form>
            </div>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
