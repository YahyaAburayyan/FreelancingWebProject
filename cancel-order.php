<?php
require_once 'includes/init.php';

// Require login
if (!is_logged_in()) {
    set_flash_message('Please login to cancel an order.', 'warning');
    header('Location: login.php');
    exit;
}

// Validate order ID
if (!isset($_GET['id']) || empty($_GET['id'])) {
    set_flash_message('Order not found.', 'error');
    header('Location: my-orders.php');
    exit;
}

$order_id = trim($_GET['id']);
$user_id = current_user_id();
$role = current_role();

// Any logged-in user who is the owner (client) of the order can cancel it.
// Ownership validation happens below after fetching the order.

$pdo = db_connect();

// Fetch order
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

// Validate order exists and user is the client
if (!$order) {
    set_flash_message('Order not found.', 'error');
    header('Location: my-orders.php');
    exit;
}

// Validate user is the client of the order
if ($order['client_id'] !== $user_id) {
    set_flash_message('Access denied. You are not authorized to cancel this order.', 'error');
    header('Location: my-orders.php');
    exit;
}

// Check if order can be cancelled
if ($order['status'] !== 'Pending') {
    set_flash_message('Only orders with "Pending" status can be cancelled. Current status: ' . $order['status'], 'error');
    header('Location: order-details.php?id=' . urlencode($order_id));
    exit;
}

// Initialize error array and cancellation reason
$errors = [];
$cancellation_reason = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate confirmation checkbox
    if (!isset($_POST['confirm_cancel']) || $_POST['confirm_cancel'] !== '1') {
        $errors['confirm'] = 'You must confirm the cancellation by checking the box.';
    }

    // Get optional reason
    $cancellation_reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';
    if (!empty($cancellation_reason) && mb_strlen($cancellation_reason) > 500) {
        $errors['reason'] = 'Cancellation reason must not exceed 500 characters.';
    }

    // Re-validate order status (in case it changed)
    $stmt = $pdo->prepare("SELECT status FROM orders WHERE order_id = :order_id FOR UPDATE");
    $stmt->execute([':order_id' => $order_id]);
    $current_status = $stmt->fetchColumn();

    if ($current_status !== 'Pending') {
        $errors['status'] = 'This order can no longer be cancelled. Status has changed to: ' . $current_status;
    }

    // Process cancellation if no errors
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Update order status to Cancelled
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET status = 'Cancelled',
                    completion_date = NOW(),
                    deliverable_notes = :reason
                WHERE order_id = :order_id AND status = 'Pending'
            ");
            $stmt->execute([
                ':order_id' => $order_id,
                ':reason' => $cancellation_reason ?: 'Cancelled by client'
            ]);

            // Simulate refund processing (in real app, integrate with payment gateway)
            // For now, just log/update as needed

            $pdo->commit();

            set_flash_message('Order #' . $order_id . ' has been cancelled successfully. A refund will be processed.', 'success');
            header('Location: my-orders.php');
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors['system'] = 'An error occurred while cancelling the order. Please try again.';
        }
    }
}

// Calculate service fee
$service_fee = $order['price'] * 0.05;
$total_price = $order['price'] + $service_fee;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cancel Order #<?php echo htmlspecialchars($order_id); ?> - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <?php include 'includes/header.php'; ?>

    <div class="page">
        <?php include 'includes/nav.php'; ?>

        <main class="main-content">
            <!-- Breadcrumb -->
            <nav class="breadcrumb">
                <a href="my-orders.php">My Orders</a>
                <span class="breadcrumb-separator">›</span>
                <a href="order-details.php?id=<?php echo urlencode($order_id); ?>">Order
                    #<?php echo htmlspecialchars($order_id); ?></a>
                <span class="breadcrumb-separator">›</span>
                <span class="breadcrumb-current">Cancel Order</span>
            </nav>

            <h1>Cancel Order</h1>

            <div class="cancel-order-container">
                <!-- Warning Banner -->
                <div class="warning-banner">
                    <div class="warning-content">
                        <h3>Are you sure you want to cancel this order?</h3>
                        <p>This action cannot be undone. Once cancelled, the freelancer will be notified and any payment
                            will be refunded.</p>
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
                <div class="order-summary-card">
                    <h3>Order Details</h3>
                    <div class="order-summary-grid">
                        <div class="summary-item">
                            <span class="summary-label">Order ID</span>
                            <span class="summary-value">#<?php echo htmlspecialchars($order_id); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Service</span>
                            <span class="summary-value"><?php echo htmlspecialchars($order['service_title']); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Freelancer</span>
                            <span
                                class="summary-value"><?php echo htmlspecialchars($order['freelancer_first_name'] . ' ' . $order['freelancer_last_name']); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Order Date</span>
                            <span
                                class="summary-value"><?php echo date('M d, Y', strtotime($order['order_date'])); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Status</span>
                            <span
                                class="status-badge status-pending"><?php echo htmlspecialchars($order['status']); ?></span>
                        </div>
                    </div>
                    <div class="refund-info">
                        <h4>Refund Amount</h4>
                        <div class="refund-breakdown">
                            <div class="refund-row">
                                <span>Service Price</span>
                                <span>$<?php echo number_format($order['price'], 2); ?></span>
                            </div>
                            <div class="refund-row">
                                <span>Service Fee</span>
                                <span>$<?php echo number_format($service_fee, 2); ?></span>
                            </div>
                            <div class="refund-row refund-total">
                                <span>Total Refund</span>
                                <span>$<?php echo number_format($total_price, 2); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cancellation Form -->
                <form method="POST" action="" class="cancel-form">
                    <div class="form-section">
                        <div class="form-group">
                            <label for="reason">Cancellation Reason (Optional)</label>
                            <textarea name="reason" id="reason" rows="4" maxlength="500"
                                placeholder="Let us know why you're cancelling this order..."><?php echo htmlspecialchars($cancellation_reason); ?></textarea>
                            <span class="field-hint">Maximum 500 characters</span>
                            <?php if (isset($errors['reason'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['reason']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="confirm_cancel" value="1" <?php echo isset($_POST['confirm_cancel']) ? 'checked' : ''; ?>>
                                <span class="checkbox-text">I understand that cancelling this order is final and cannot
                                    be undone.</span>
                            </label>
                            <?php if (isset($errors['confirm'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['confirm']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="order-details.php?id=<?php echo urlencode($order_id); ?>"
                            class="btn btn-secondary">Keep Order</a>
                        <button type="submit" class="btn btn-danger">Cancel Order</button>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>

</html>