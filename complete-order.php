<?php
require_once 'includes/init.php';

// Require login
if (!is_logged_in()) {
    set_flash_message('Please login to complete an order.', 'warning');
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

// Allow only logged in Clients or Freelancers (acting as buyers) to proceed to order completion.
// Ownership check (order.client_id === current user) is enforced after fetching the order below.
if ($role !== 'Client' && $role !== 'Freelancer') {
    set_flash_message('Only clients can mark orders as completed.', 'error');
    header('Location: my-orders.php');
    exit;
}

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

if ($order['client_id'] !== $user_id) {
    set_flash_message('Access denied. You are not authorized to complete this order.', 'error');
    header('Location: my-orders.php');
    exit;
}

// Check if order can be completed
if ($order['status'] !== 'Delivered') {
    set_flash_message('Only orders with "Delivered" status can be marked as completed. Current status: ' . $order['status'], 'error');
    header('Location: order-details.php?id=' . urlencode($order_id));
    exit;
}

$errors = [];

// Check if a review already exists for this order (prevents double reviews)
$stmt = $pdo->prepare("SELECT review_id FROM reviews WHERE order_id = :order_id");
$stmt->execute([':order_id' => $order_id]);
$existing_review_id = $stmt->fetchColumn();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate confirmation checkbox
    if (!isset($_POST['confirm_complete']) || $_POST['confirm_complete'] !== '1') {
        $errors['confirm'] = 'You must confirm the completion by checking the box.';
    }
    
    // Review fields (optional)
    $rating = isset($_POST['rating']) && $_POST['rating'] !== '' ? (int)$_POST['rating'] : null;
    $comment = trim($_POST['comment'] ?? '');

    // If user tries to leave a review, rating must be 1-5
    if ($rating !== null) {
        if ($rating < 1 || $rating > 5) {
            $errors['rating'] = 'Rating must be between 1 and 5.';
        }
        if (strlen($comment) > 1000) {
            $errors['comment'] = 'Comment must be 1000 characters or less.';
        }
        // prevent review if already reviewed
        if (!empty($existing_review_id)) {
            $errors['review'] = 'You already left a review for this order.';
        }
    }

    // Re-validate order status (in case it changed)
    $stmt = $pdo->prepare("SELECT status FROM orders WHERE order_id = :order_id FOR UPDATE");
    $stmt->execute([':order_id' => $order_id]);
    $current_status = $stmt->fetchColumn();
    
    if ($current_status !== 'Delivered') {
        $errors['status'] = 'This order can no longer be marked as completed. Status has changed to: ' . $current_status;
    }
    
    // Process completion if no errors
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Update order status to Completed
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET status = 'Completed',
                    completion_date = NOW()
                WHERE order_id = :order_id AND status = 'Delivered'
            ");
            $stmt->execute([':order_id' => $order_id]);
            // Insert review (only if rating provided)
            if ($rating !== null) {
                $stmt = $pdo->prepare("
                    INSERT INTO reviews (order_id, service_id, freelancer_id, reviewer_id, rating, comment)
                    VALUES (:order_id, :service_id, :freelancer_id, :reviewer_id, :rating, :comment)
                ");
                $stmt->execute([
                    ':order_id'      => $order_id,
                    ':service_id'    => $order['service_id'],
                    ':freelancer_id' => $order['freelancer_id'],
                    ':reviewer_id'   => $user_id,
                    ':rating'        => $rating,
                    ':comment'       => $comment !== '' ? $comment : null,
                ]);

                // Optional: update freelancer average rating in users table
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET rating = (
                        SELECT IFNULL(AVG(rating), 0)
                        FROM reviews
                        WHERE freelancer_id = :fid
                    )
                    WHERE user_id = :fid
                ");
                $stmt->execute([':fid' => $order['freelancer_id']]);
            }

            $pdo->commit();
            
            set_flash_message('Order #' . $order_id . ' has been marked as completed! Thank you for your business.', 'success');
            header('Location: order-details.php?id=' . urlencode($order_id));
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors['system'] = 'An error occurred while completing the order. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Order #<?php echo htmlspecialchars($order_id); ?> - GitLancerHub</title>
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
                <span class="breadcrumb-current">Complete Order</span>
            </nav>
            
            <h1>Complete Order</h1>
            
            <div class="complete-order-container">
                <!-- Confirmation Banner -->
                <div class="info-banner info-banner-success">
                    <div class="info-icon">✓</div>
                    <div class="info-content">
                        <h3>Are you sure you want to mark this order as completed?</h3>
                        <p>This action cannot be undone. Once completed, the payment will be released to the freelancer.</p>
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
                            <span class="summary-value"><?php echo htmlspecialchars($order['freelancer_first_name'] . ' ' . $order['freelancer_last_name']); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Order Date</span>
                            <span class="summary-value"><?php echo date('M d, Y', strtotime($order['order_date'])); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Total Price</span>
                            <span class="summary-value price">$<?php echo number_format($order['price'] * 1.05, 2); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Status</span>
                            <span class="status-badge status-delivered"><?php echo htmlspecialchars($order['status']); ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Completion Form -->
                <form method="POST" action="" class="complete-form">
                    <div class="form-section">
                        <div class="form-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="confirm_complete" value="1" <?php echo isset($_POST['confirm_complete']) ? 'checked' : ''; ?>>
                                <span class="checkbox-text">I confirm that I have reviewed the delivered work and am satisfied with the result. I understand that marking this order as completed is final and cannot be undone.</span>
                            </label>
                            <?php if (isset($errors['confirm'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['confirm']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <!-- Review Section (optional) -->
                    <div class="form-section">
                        <h3 class="section-title">Leave a Review (Optional)</h3>
                                                
                        <?php if (isset($errors['review'])): ?>
                            <span class="field-error"><?php echo htmlspecialchars($errors['review']); ?></span>
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label class="form-label">Rating</label>
                            <div class="rating-input">
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <label class="rating-option">
                                        <input type="radio" name="rating" value="<?php echo $i; ?>"
                                            <?php echo (isset($_POST['rating']) && (int)$_POST['rating'] === $i) ? 'checked' : ''; ?>>
                                        <span><?php echo $i; ?> ★</span>
                                    </label>
                                <?php endfor; ?>
                            </div>
                            <?php if (isset($errors['rating'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['rating']); ?></span>
                            <?php endif; ?>
                        </div>
                            
                        <div class="form-group">
                            <label class="form-label" for="comment">Comment (optional)</label>
                            <textarea id="comment" name="comment" class="form-control" rows="4"
                                placeholder="Share your experience..."><?php echo htmlspecialchars($_POST['comment'] ?? ''); ?></textarea>
                            <?php if (isset($errors['comment'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['comment']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="order-details.php?id=<?php echo urlencode($order_id); ?>" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-success">Submit Review</button>
                    </div>
                </form>
            </div>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
