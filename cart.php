<?php
require_once 'includes/init.php';

// step 1: access control - clients or freelancers-as-buyers
// allow: role == client
// allow: role == freelancer and they do NOT own any service currently in the cart
// deny others (redirect to login)
if (!is_logged_in()) {
    set_flash_message('Please login to view cart.', 'warning');
    header('Location: login.php');
    exit;
}

$role = current_role();
$user_id = current_user_id();
if ($role === 'Client') {
    // allowed
} elseif ($role === 'Freelancer') {
    // If there are items in the cart, ensure none belong to this freelancer
    if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $service) {
            if (method_exists($service, 'getFreelancerId') && $service->getFreelancerId() == $user_id) {
                set_flash_message('You cannot purchase your own service. Remove it from the cart to continue.', 'error');
                header('Location: browse-services.php');
                exit;
            }
        }
    }
} else {
    set_flash_message('Please login as a client or freelancer to view the cart.', 'error');
    header('Location: login.php');
    exit;
}

// step 2: initialize cart
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// step 3: handle remove from cart action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_service_id'])) {
    $remove_id = trim($_POST['remove_service_id']);
    if (preg_match('/^\d{10}$/', $remove_id) && array_key_exists($remove_id, $_SESSION['cart'])) {
        unset($_SESSION['cart'][$remove_id]);
        set_flash_message('Service removed from cart.', 'success');
        header('Location: cart.php');
        exit;
    }
}

// step 4: handle checkout validation
$checkout_errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proceed_checkout'])) {
    // check if cart is empty
    if (empty($_SESSION['cart'])) {
        set_flash_message('Your cart is empty. Please add services before checkout.', 'error');
        header('Location: browse-services.php');
        exit;
    }

    // verify all services in cart are still active
    $pdo = db_connect();
    $services_to_remove = [];

    foreach ($_SESSION['cart'] as $service_id => $service) {
        $stmt = $pdo->prepare('SELECT status, title FROM services WHERE service_id = :service_id');
        $stmt->execute([':service_id' => $service_id]);
        $db_service = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$db_service || $db_service['status'] !== 'Active') {
            $services_to_remove[$service_id] = $service->getTitle();
        }
    }

    // remove inactive services and show warnings
    if (!empty($services_to_remove)) {
        foreach ($services_to_remove as $sid => $title) {
            unset($_SESSION['cart'][$sid]);
            $checkout_errors[] = "Service '" . htmlspecialchars($title) . "' is no longer available and has been removed.";
        }

        // if cart is now empty after removing inactive services
        if (empty($_SESSION['cart'])) {
            set_flash_message('All services in your cart are no longer available.', 'error');
            header('Location: browse-services.php');
            exit;
        }
    }

    // if no errors, proceed to checkout
    if (empty($checkout_errors)) {
        // additional validation: freelancers acting as buyers must not have their own services in cart
        if (current_role() === 'Freelancer') {
            $uid = current_user_id();
            foreach ($_SESSION['cart'] as $sid => $svc) {
                if (method_exists($svc, 'getFreelancerId') && $svc->getFreelancerId() == $uid) {
                    set_flash_message('You cannot checkout a service you own. Please remove it from your cart.', 'error');
                    header('Location: cart.php');
                    exit;
                }
            }
        }

        header('Location: checkout.php');
        exit;
    }
}

// step 5: get flash message
$flash = get_flash_message();

// step 6: calculate cart totals
$cart_subtotal = 0;
$cart_fees = 0;
foreach ($_SESSION['cart'] as $service) {
    $cart_subtotal += $service->getPrice();
    $cart_fees += $service->calculateServiceFee();
}

// step 7: get recently viewed services (for empty cart)
$recent_services = [];
if (empty($_SESSION['cart'])) {
    $cookie_name = 'recently_viewed';
    if (isset($_COOKIE[$cookie_name])) {
        $cookie_value = $_COOKIE[$cookie_name];
        $ids_array = explode(',', $cookie_value);
        $recently_viewed = [];

        // sanitize: only keep valid 10-digit numeric IDs
        foreach ($ids_array as $id) {
            $id = trim($id);
            if (preg_match('/^\d{10}$/', $id)) {
                $recently_viewed[] = $id;
            }
        }

        if (!empty($recently_viewed)) {
            $pdo = db_connect();
            $placeholders = [];
            $params = [':status' => 'Active'];
            $i = 0;
            foreach ($recently_viewed as $rid) {
                $placeholder = ':rid' . $i;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $rid;
                $i++;
            }

            $sql = 'SELECT s.service_id, s.title, s.price, s.image_1, s.category, s.featured_status,
                           u.first_name, u.last_name, u.profile_photo
                    FROM services s
                    JOIN users u ON s.freelancer_id = u.user_id
                    WHERE s.service_id IN (' . implode(',', $placeholders) . ')
                    AND s.status = :status
                    LIMIT 4';

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $recent_services = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <?php include 'includes/header.php'; ?>

    <div class="page">
        <?php include 'includes/nav.php'; ?>

        <main id="main-content" class="main-content">
            <h1>Shopping Cart</h1>

            <!-- Flash Messages -->
            <?php if ($flash): ?>
                <div class="message-<?php echo htmlspecialchars($flash['type']); ?>">
                    <p><?php echo htmlspecialchars($flash['message']); ?></p>
                </div>
            <?php endif; ?>

            <!-- Checkout Validation Errors (inactive services removed) -->
            <?php if (!empty($checkout_errors)): ?>
                <div class="message-warning">
                    <?php foreach ($checkout_errors as $error): ?>
                        <p><?php echo $error; ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (empty($_SESSION['cart'])): ?>
                <!-- empty cart state -->
                <div class="cart-empty">
                    <div class="cart-empty-icon">
                        <svg width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="9" cy="21" r="1"></circle>
                            <circle cx="20" cy="21" r="1"></circle>
                            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                        </svg>
                    </div>
                    <h2 class="cart-empty-message">Your cart is empty</h2>
                    <p>Looks like you haven't added any services yet.</p>
                    <a href="browse-services.php" class="btn btn-primary">Browse Services</a>
                </div>

                <!-- recently viewed services -->
                <?php if (!empty($recent_services)): ?>
                    <section class="recently-viewed-section">
                        <h2 class="section-title">Recently Viewed Services</h2>
                        <div class="service-grid services-grid-4">
                            <?php foreach ($recent_services as $rs): ?>
                                <a href="service-details.php?id=<?php echo htmlspecialchars($rs['service_id']); ?>"
                                    class="service-card <?php echo $rs['featured_status'] === 'Yes' ? 'service-card-featured' : ''; ?>">
                                    <!-- Service Thumbnail -->
                                    <div class="service-thumb">
                                        <?php if (!empty($rs['image_1']) && file_exists($rs['image_1'])): ?>
                                            <img src="<?php echo htmlspecialchars($rs['image_1']); ?>"
                                                alt="<?php echo htmlspecialchars($rs['title']); ?>">
                                        <?php else: ?>
                                            <div class="service-thumb-placeholder"><span>No Image</span></div>
                                        <?php endif; ?>
                                        <?php if ($rs['featured_status'] === 'Yes'): ?>
                                            <span class="badge-featured-overlay">★ Featured</span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Service Body -->
                                    <div class="service-body">
                                        <h3 class="service-title"><?php echo htmlspecialchars($rs['title']); ?></h3>

                                        <div class="service-seller">
                                            <?php
                                            $seller_initials = strtoupper(substr($rs['first_name'], 0, 1) . substr($rs['last_name'], 0, 1));
                                            ?>
                                            <div class="seller-avatar">
                                                <?php if (!empty($rs['profile_photo']) && file_exists($rs['profile_photo'])): ?>
                                                    <img src="<?php echo htmlspecialchars($rs['profile_photo']); ?>" alt="">
                                                <?php else: ?>
                                                    <span class="seller-initials"><?php echo $seller_initials; ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <span
                                                class="seller-name"><?php echo htmlspecialchars($rs['first_name'] . ' ' . $rs['last_name']); ?></span>
                                        </div>

                                        <div class="service-meta-row">
                                            <span
                                                class="service-category-badge"><?php echo htmlspecialchars($rs['category']); ?></span>
                                        </div>

                                        <div class="service-footer">
                                            <div class="service-price">
                                                <span class="price-label">Starting at</span>
                                                <span
                                                    class="price-amount">$<?php echo number_format((float) $rs['price'], 2); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

            <?php else: ?>
                <!-- cart with items - table layout -->
                <div class="cart-page-layout">
                    <!-- main area: cart table -->
                    <div class="cart-table-wrapper">
                        <table class="cart-table">
                            <thead>
                                <tr>
                                    <th class="cart-th-image">Service</th>
                                    <th class="cart-th-details">Details</th>
                                    <th class="cart-th-freelancer">Freelancer</th>
                                    <th class="cart-th-delivery">Delivery</th>
                                    <th class="cart-th-revisions">Revisions</th>
                                    <th class="cart-th-price">Price</th>
                                    <th class="cart-th-action"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($_SESSION['cart'] as $service_id => $service): ?>
                                    <tr class="cart-row">
                                        <!-- Thumbnail -->
                                        <td class="cart-td-image">
                                            <a href="service-details.php?id=<?php echo htmlspecialchars($service_id); ?>"
                                                class="cart-thumb-link">
                                                <?php $img_path = $service->getMainImagePath(); ?>
                                                <?php if (!empty($img_path) && file_exists($img_path)): ?>
                                                    <img src="<?php echo htmlspecialchars($img_path); ?>"
                                                        alt="<?php echo htmlspecialchars($service->getTitle()); ?>"
                                                        class="cart-thumb">
                                                <?php else: ?>
                                                    <div class="cart-thumb-placeholder">📷</div>
                                                <?php endif; ?>
                                            </a>
                                        </td>

                                        <!-- Title + Category -->
                                        <td class="cart-td-details">
                                            <a href="service-details.php?id=<?php echo htmlspecialchars($service_id); ?>"
                                                class="cart-service-title">
                                                <?php echo htmlspecialchars($service->getTitle()); ?>
                                            </a>
                                            <span class="cart-service-category">
                                                <?php echo htmlspecialchars($service->getCategory()); ?>
                                            </span>
                                        </td>

                                        <!-- Freelancer -->
                                        <td class="cart-td-freelancer">
                                            <a href="browse-services.php?freelancer=<?php echo urlencode($service->getFreelancerId()); ?>"
                                                class="cart-freelancer-link">
                                                <?php echo htmlspecialchars($service->getFreelancerName()); ?>
                                            </a>
                                        </td>

                                        <!-- Delivery Time -->
                                        <td class="cart-td-delivery">
                                            <?php echo htmlspecialchars($service->getFormattedDelivery()); ?>
                                        </td>

                                        <!-- Revisions -->
                                        <td class="cart-td-revisions">
                                            <?php
                                            $revisions = $service->getRevisionsIncluded();
                                            echo $revisions == -1 ? 'Unlimited' : (int) $revisions;
                                            ?>
                                        </td>

                                        <!-- Price -->
                                        <td class="cart-td-price">
                                            <?php echo htmlspecialchars($service->getFormattedPrice()); ?>
                                        </td>

                                        <!-- Remove Button -->
                                        <td class="cart-td-action">
                                            <form method="POST" action="">
                                                <input type="hidden" name="remove_service_id"
                                                    value="<?php echo htmlspecialchars($service_id); ?>">
                                                <button type="submit" class="btn-remove-table" title="Remove from cart">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                        stroke="currentColor" stroke-width="2">
                                                        <line x1="18" y1="6" x2="6" y2="18"></line>
                                                        <line x1="6" y1="6" x2="18" y2="18"></line>
                                                    </svg>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Summary Sidebar -->
                    <aside class="cart-summary-sidebar">
                        <div class="order-summary">
                            <h2>Order Summary</h2>

                            <div class="summary-row">
                                <span>Subtotal (<?php echo cart_count(); ?>
                                    item<?php echo cart_count() !== 1 ? 's' : ''; ?>)</span>
                                <span>$<?php echo number_format($cart_subtotal, 2); ?></span>
                            </div>

                            <div class="summary-row">
                                <span>Service Fee (5%)</span>
                                <span>$<?php echo number_format($cart_fees, 2); ?></span>
                            </div>

                            <div class="summary-row summary-total">
                                <span>Total</span>
                                <span>$<?php echo number_format($cart_total, 2); ?></span>
                            </div>

                            <!-- Checkout Button -->
                            <form method="POST" action="">
                                <input type="hidden" name="proceed_checkout" value="1">
                                <button type="submit" class="btn btn-primary btn-checkout">
                                    Order Now
                                </button>
                            </form>

                            <!-- Continue Shopping -->
                            <a href="browse-services.php" class="btn btn-secondary btn-full">
                                Continue Shopping
                            </a>
                        </div>
                    </aside>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>

</html>