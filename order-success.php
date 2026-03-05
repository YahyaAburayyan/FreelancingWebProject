<?php
require_once 'includes/init.php';

// step 1: access control
// allow: clients or freelancers acting as buyers (who just placed orders)
if (!is_logged_in()) {
    header('Location: index.php');
    exit;
}

$role = current_role();
if ($role !== 'Client' && $role !== 'Freelancer') {
    header('Location: index.php');
    exit;
}

// Check if we have placed orders to display
if (!isset($_SESSION['placed_orders']) || empty($_SESSION['placed_orders'])) {
    set_flash_message('No recent orders found.', 'info');
    header('Location: my-orders.php');
    exit;
}

// Get placed orders from session
$placed_orders = $_SESSION['placed_orders'];
$transaction_id = $_SESSION['transaction_id'] ?? null;

// Calculate totals
$total_amount = 0;
foreach ($placed_orders as $order) {
    $total_amount += $order['total'];
}

// Clear the session data after displaying (one-time use)
// We keep it for this page load, but clear on next request
$clear_after_display = true;

// Get user name for greeting
$pdo = db_connect();
$user_id = current_user_id();
$user_stmt = $pdo->prepare('SELECT first_name, last_name FROM users WHERE user_id = :user_id');
$user_stmt->execute([':user_id' => $user_id]);
$user = $user_stmt->fetch(PDO::FETCH_ASSOC);
$user_name = $user ? $user['first_name'] : 'Customer';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Success - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <?php include 'includes/header.php'; ?>

    <div class="page">
        <?php include 'includes/nav.php'; ?>

        <main class="main-content">
            <!-- Success Banner (Full width, Green, White text) -->
            <div class="order-success-banner">
                <div class="order-success-icon">
                    <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" fill="#FFFFFF" stroke="none"></circle>
                        <path d="M9 12l2 2 4-4" stroke="#28A745" stroke-width="3" stroke-linecap="round"
                            stroke-linejoin="round"></path>
                    </svg>
                </div>
                <h1>Orders Placed Successfully!</h1>
                <p>You have placed <?php echo count($placed_orders); ?> orders</p>
                <div class="order-success-total">
                    Total: $<?php echo number_format($total_amount, 2); ?>
                </div>
            </div>

            <!-- Order Cards Container -->
            <div class="order-cards-container">
                <?php foreach ($placed_orders as $order): ?>
                    <div class="order-card-success">
                        <!-- Order ID -->
                        <div class="order-card-id">
                            Order #<?php echo htmlspecialchars($order['order_id']); ?>
                        </div>

                        <!-- Service Title -->
                        <div class="order-card-title">
                            <?php echo htmlspecialchars($order['service_title']); ?>
                        </div>

                        <!-- Freelancer Link -->
                        <div class="order-card-freelancer">
                            Freelancer: <a
                                href="view-profile.php?id=<?php echo urlencode($order['freelancer_id']); ?>"><?php echo htmlspecialchars($order['freelancer_name']); ?></a>
                        </div>

                        <!-- Status Badge -->
                        <div class="order-card-status">
                            Pending
                        </div>

                        <!-- Total Amount -->
                        <div class="order-card-total">
                            $<?php echo number_format($order['total'], 2); ?>
                        </div>

                        <!-- Expected Delivery -->
                        <div class="order-card-delivery">
                            Expected Delivery: <?php echo date('F j, Y', strtotime($order['expected_delivery'])); ?>
                        </div>

                        <!-- View Details Button -->
                        <a href="order-details.php?id=<?php echo urlencode($order['order_id']); ?>"
                            class="btn btn-primary btn-block">
                            View Order Details
                        </a>
                    </div>
                <?php endforeach; ?>

                <!-- Action Buttons -->
                <div class="order-success-actions">
                    <a href="my-orders.php" class="btn btn-primary btn-lg">View All Orders</a>
                    <a href="browse-services.php" class="btn btn-secondary btn-lg">Browse More Services</a>
                </div>
            </div>

        </main>
    </div>

    <?php include 'includes/footer.php'; ?>

    <?php
    // Clear session data after displaying
    if ($clear_after_display) {
        unset($_SESSION['placed_orders']);
        unset($_SESSION['transaction_id']);
    }
    ?>
</body>

</html>