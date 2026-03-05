<?php
require_once 'includes/init.php';

// step 1: validate service id
$service_id = isset($_GET['id']) ? trim($_GET['id']) : null;

// validate: must be 10-digit numeric string
if (!$service_id || !preg_match('/^\d{10}$/', $service_id)) {
    $_SESSION['flash_message'] = 'Invalid service ID.';
    $_SESSION['flash_type'] = 'error';
    header('Location: browse-services.php');
    exit;
}

// step 2: database connection & fetch service
$pdo = db_connect();

// fetch service details
$sql = 'SELECT * FROM services WHERE service_id = :service_id LIMIT 1';
$stmt = $pdo->prepare($sql);
$stmt->execute([':service_id' => $service_id]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

// service not found
if (!$service) {
    $_SESSION['flash_message'] = 'Service not found.';
    $_SESSION['flash_type'] = 'error';
    header('Location: browse-services.php');
    exit;
}

// fetch reviews for this service
$stmt = $pdo->prepare("
    SELECT r.rating, r.comment, r.created_at,
           u.first_name, u.last_name
    FROM reviews r
    JOIN users u ON r.reviewer_id = u.user_id
    WHERE r.service_id = :sid
    ORDER BY r.created_at DESC
");
$stmt->execute([':sid' => $service_id]);
$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// summary
$stmt = $pdo->prepare("SELECT COUNT(*), IFNULL(AVG(rating),0) FROM reviews WHERE service_id = :sid");
$stmt->execute([':sid' => $service_id]);
$row = $stmt->fetch(PDO::FETCH_NUM);
$review_count = $row[0] ?? 0;
$avg_rating = $row[1] ?? 0;
// list($review_count, $avg_rating) = $stmt->fetch(PDO::FETCH_NUM);

// step 3: access control - active status check
$is_owner = is_logged_in() && current_user_id() === $service['freelancer_id'];
$is_active = ($service['status'] === 'Active');

// business rule: only active services are publicly visible
// Exception: Owner freelancer can view their own inactive/draft services
if (!$is_active && !$is_owner) {
    $_SESSION['flash_message'] = 'This service is no longer available.';
    $_SESSION['flash_type'] = 'error';
    header('Location: browse-services.php');
    exit;
}

// step 4: fetch freelancer (seller) info
$sql_freelancer = 'SELECT user_id, first_name, last_name, profile_photo, city, country, professional_title, registration_date 
                   FROM users WHERE user_id = :freelancer_id LIMIT 1';
$stmt_freelancer = $pdo->prepare($sql_freelancer);
$stmt_freelancer->execute([':freelancer_id' => $service['freelancer_id']]);
$freelancer = $stmt_freelancer->fetch(PDO::FETCH_ASSOC);

$freelancer_name = $freelancer ? trim($freelancer['first_name'] . ' ' . $freelancer['last_name']) : 'Unknown Seller';
$freelancer_photo = ($freelancer && !empty($freelancer['profile_photo']) && file_exists($freelancer['profile_photo']))
    ? $freelancer['profile_photo']
    : null;
$freelancer_initials = $freelancer
    ? strtoupper(substr($freelancer['first_name'] ?? '', 0, 1) . substr($freelancer['last_name'] ?? '', 0, 1))
    : 'UN';
$freelancer_location = '';
if ($freelancer && !empty($freelancer['city']) && !empty($freelancer['country'])) {
    $freelancer_location = $freelancer['city'] . ', ' . $freelancer['country'];
}
// Robustness: ensure $freelancer is not false before array access
$freelancer_title = $freelancer ? ($freelancer['professional_title'] ?? null) : null;
$freelancer_member_since = ($freelancer && !empty($freelancer['registration_date']))
    ? date('M Y', strtotime($freelancer['registration_date']))
    : null;

// step 5: cart status check & role determination
$already_in_cart = false;

// initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Check if already in cart (new format uses service_id as key)
if (array_key_exists($service_id, $_SESSION['cart'])) {
    $already_in_cart = true;
}

// Determine if user can purchase (Clients AND Freelancers who are not the service owner)
$user_role = current_role();
$can_purchase = ($user_role === 'Client' || ($user_role === 'Freelancer' && !$is_owner));

// get flash message if redirected back from cart-add.php
$flash = get_flash_message();

// step 6: recently viewed cookie management
// per spec: comma-separated, max 4 items, 30 days
$cookie_name = 'recently_viewed';
$max_recent = 4;                      // max 4 service IDs
$cookie_expiry = 30 * 24 * 60 * 60;   // 30 days

// Read cookie and split into array
$recently_viewed = [];
if (isset($_COOKIE[$cookie_name])) {
    $cookie_value = $_COOKIE[$cookie_name];
    $ids_array = explode(',', $cookie_value);
    // Sanitize: only keep valid 10-digit numeric IDs
    foreach ($ids_array as $id) {
        $id = trim($id);
        if (preg_match('/^\d{10}$/', $id)) {
            $recently_viewed[] = $id;
        }
    }
}

// update recently viewed:
// 1. remove current service ID if exists
// 2. add current service ID to the END (most recent)
// 3. if more than 4, remove oldest (first item)
// Compatibility: Use traditional closure instead of arrow function
$recently_viewed = array_values(array_filter($recently_viewed, function ($id) use ($service_id) {
    return $id !== $service_id;
}));
$recently_viewed[] = $service_id; // Add to end
if (count($recently_viewed) > $max_recent) {
    array_shift($recently_viewed); // Remove oldest (first)
}

// Join array and update cookie
setcookie($cookie_name, implode(',', $recently_viewed), time() + $cookie_expiry, '/');

// step 7: fetch recently viewed services (exclude current, for display)
$recent_services = [];
// Compatibility: Use traditional closure instead of arrow function
$recent_ids_for_query = array_filter($recently_viewed, function ($id) use ($service_id) {
    return $id !== $service_id;
});

if (!empty($recent_ids_for_query)) {
    $placeholders = [];
    $params = [':status' => 'Active'];
    $i = 0;
    foreach ($recent_ids_for_query as $rid) {
        $placeholder = ':rid' . $i;
        $placeholders[] = $placeholder;
        $params[$placeholder] = $rid;
        $i++;
    }

    $sql_recent = 'SELECT s.service_id, s.title, s.price, s.image_1, s.category, s.featured_status,
                          u.first_name, u.last_name, u.profile_photo
                   FROM services s
                   JOIN users u ON s.freelancer_id = u.user_id
                   WHERE s.service_id IN (' . implode(',', $placeholders) . ')
                   AND s.status = :status
                   LIMIT 4';

    $stmt_recent = $pdo->prepare($sql_recent);
    $stmt_recent->execute($params);
    $recent_services = $stmt_recent->fetchAll(PDO::FETCH_ASSOC);
}

// step 8: build gallery images array
$images = [];
if (!empty($service['image_1']) && file_exists(__DIR__ . '/' . $service['image_1'])) {
    $images[1] = $service['image_1'];
}
if (!empty($service['image_2']) && file_exists(__DIR__ . '/' . $service['image_2'])) {
    $images[2] = $service['image_2'];
}
if (!empty($service['image_3']) && file_exists(__DIR__ . '/' . $service['image_3'])) {
    $images[3] = $service['image_3'];
}

// step 9: determine booking card behavior
$show_edit_link = false;

if ($is_owner) {
    $show_edit_link = true;
    $can_purchase = false; // owner can't buy own service
}

// if service is inactive, disable purchase
if (!$is_active) {
    $can_purchase = false;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($service['title']); ?> - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <?php include 'includes/header.php'; ?>

    <div class="page">
        <?php include 'includes/nav.php'; ?>

        <main id="main-content" class="main-content">
            <!-- Breadcrumb Navigation -->
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <a href="index.php">Home</a>
                <span class="breadcrumb-separator">›</span>
                <a href="browse-services.php">Browse Services</a>
                <span class="breadcrumb-separator">›</span>
                <a
                    href="browse-services.php?category=<?php echo urlencode($service['category']); ?>"><?php echo htmlspecialchars($service['category']); ?></a>
                <span class="breadcrumb-separator">›</span>
                <span
                    class="breadcrumb-current"><?php echo htmlspecialchars(mb_strimwidth($service['title'], 0, 40, '...')); ?></span>
            </nav>

            <!-- Flash Messages / Cart Notifications -->
            <?php if ($flash): ?>
                <div class="message-<?php echo htmlspecialchars($flash['type']); ?>">
                    <p><?php echo htmlspecialchars($flash['message']); ?></p>
                </div>
            <?php endif; ?>

            <!-- Inactive Service Notice (Owner Only) -->
            <?php if ($is_owner && !$is_active): ?>
                <div class="message-warning">
                    <p><strong>⚠️ Notice:</strong> This service is currently inactive and not visible to clients. <a
                            href="edit-service.php?id=<?php echo htmlspecialchars($service_id); ?>">Edit to publish</a>.</p>
                </div>
            <?php endif; ?>

            <!-- Main Service Details Layout (65% / 35%) -->
            <div class="service-details-layout">
                <!-- Left Column (65%): Gallery + Content -->
                <div class="service-main">

                    <!-- Service Gallery with CSS :target switching -->
                    <div class="service-gallery">
                        <?php if (!empty($images)): ?>
                            <!-- Main Image Display Area -->
                            <div class="gallery-main-wrapper">
                                <?php foreach ($images as $idx => $img_path): ?>
                                    <div id="img<?php echo $idx; ?>"
                                        class="gallery-main-image <?php echo $idx === 1 ? 'gallery-default' : ''; ?>">
                                        <img src="<?php echo htmlspecialchars($img_path); ?>"
                                            alt="<?php echo htmlspecialchars($service['title']); ?> - Image <?php echo $idx; ?>">
                                    </div>
                                <?php endforeach; ?>
                                <?php if ($service['featured_status'] === 'Yes'): ?>
                                    <span class="badge-featured-gallery">★ Featured</span>
                                <?php endif; ?>
                            </div>

                            <!-- Thumbnails (only show if more than 1 image) -->
                            <?php if (count($images) > 1): ?>
                                <div class="gallery-thumbs">
                                    <?php foreach ($images as $idx => $img_path): ?>
                                        <a href="#img<?php echo $idx; ?>" class="thumb">
                                            <img src="<?php echo htmlspecialchars($img_path); ?>"
                                                alt="Thumbnail <?php echo $idx; ?>">
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="gallery-main-wrapper">
                                <div class="gallery-placeholder">
                                    <span>📷</span>
                                    <p>No Image Available</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Service Title & Category Badge -->
                    <div class="service-header">
                        <h1 class="service-details-title"><?php echo htmlspecialchars($service['title']); ?></h1>

                        <div class="service-meta-badges">
                            <span class="category-breadcrumb">
                                <?php echo htmlspecialchars($service['category']); ?> ›
                                <?php echo htmlspecialchars($service['subcategory']); ?>
                            </span>
                            <?php if ($service['featured_status'] === 'Yes'): ?>
                                <span class="badge-featured">★ Featured</span>
                            <?php endif; ?>
                            <?php if (!$is_active): ?>
                                <span class="badge-inactive">Inactive</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Service Description -->
                    <div class="service-section">
                        <h3 class="service-section-title">About This Service</h3>
                        <div class="service-description">
                            <?php echo nl2br(htmlspecialchars($service['description'])); ?>
                        </div>
                    </div>

                    <div class="service-section service-reviews">
                        <h3 class="service-section-title">Reviews</h3>

                        <p class="reviews-summary">
                            <?php echo (int) $review_count; ?>
                            review<?php echo ((int) $review_count !== 1 ? 's' : ''); ?>
                            • Average <?php echo number_format((float) $avg_rating, 1); ?>/5
                        </p>

                        <?php if (empty($reviews)): ?>
                            <div class="reviews-empty">No reviews yet.</div>
                        <?php else: ?>
                            <div class="reviews-list">
                                <?php foreach ($reviews as $r): ?>
                                    <div class="review-card">
                                        <div class="review-header">
                                            <span class="reviewer-name">
                                                <?php echo htmlspecialchars($r['first_name'] . ' ' . $r['last_name']); ?>
                                            </span>
                                            <span
                                                class="review-rating"><?php echo str_repeat('★', (int) $r['rating']); ?></span>
                                            <span
                                                class="review-date"><?php echo date('M d, Y', strtotime($r['created_at'])); ?></span>
                                        </div>
                                        <?php if (!empty($r['comment'])): ?>
                                            <div class="review-comment"><?php echo nl2br(htmlspecialchars($r['comment'])); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>


                    <!-- Freelancer Info Card -->
                    <div class="service-section">
                        <h3 class="service-section-title">About the Seller</h3>
                        <div class="seller-card">
                            <div class="seller-avatar-lg">
                                <?php if ($freelancer_photo): ?>
                                    <img src="<?php echo htmlspecialchars($freelancer_photo); ?>"
                                        alt="<?php echo htmlspecialchars($freelancer_name); ?>">
                                <?php else: ?>
                                    <span class="seller-initials-lg"><?php echo $freelancer_initials; ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="seller-info">
                                <h3 class="seller-name-lg">
                                    <a
                                        href="view-profile.php?id=<?php echo htmlspecialchars($service['freelancer_id']); ?>"><?php echo htmlspecialchars($freelancer_name); ?></a>
                                </h3>
                                <?php if ($freelancer_title): ?>
                                    <p class="seller-title"><?php echo htmlspecialchars($freelancer_title); ?></p>
                                <?php endif; ?>
                                <?php if ($freelancer_member_since): ?>
                                    <p class="seller-member-since">Member since <?php echo $freelancer_member_since; ?></p>
                                <?php endif; ?>
                                <?php if ($freelancer_location): ?>
                                    <p class="seller-location">📍 <?php echo htmlspecialchars($freelancer_location); ?></p>
                                <?php endif; ?>
                                <a href="view-profile.php?id=<?php echo htmlspecialchars($service['freelancer_id']); ?>"
                                    class="seller-profile-link">View Profile →</a>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Right Column (35%): Booking Card (Sticky) -->
                <aside class="service-sidebar">
                    <div class="booking-card">
                        <span class="booking-price-label">Starting at</span>
                        <div class="booking-price">
                            $<?php echo number_format((float) $service['price'], 2); ?>
                        </div>

                        <div class="booking-meta">
                            <div class="booking-meta-item">
                                <span class="booking-meta-icon">
                                    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <circle cx="12" cy="12" r="10"></circle>
                                        <path d="M12 6v6l4 2"></path>
                                    </svg>
                                </span>
                                <span><?php echo (int) $service['delivery_time']; ?>
                                    day<?php echo $service['delivery_time'] != 1 ? 's' : ''; ?> delivery</span>
                            </div>
                            <div class="booking-meta-item">
                                <span class="booking-meta-icon">
                                    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path
                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15">
                                        </path>
                                    </svg>
                                </span>
                                <span><?php echo (int) $service['revisions_included']; ?>
                                    revision<?php echo $service['revisions_included'] != 1 ? 's' : ''; ?>
                                    included</span>
                            </div>
                        </div>

                        <!-- Contact Freelancer -->
                        <a href="view-profile.php?id=<?php echo htmlspecialchars($service['freelancer_id']); ?>"
                            class="btn btn-outline btn-full booking-contact">
                            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z">
                                </path>
                            </svg>
                            Contact Freelancer
                        </a>

                        <div class="booking-actions">
                            <?php if ($user_role === 'Guest'): ?>
                                <!-- Guest: Show Login to Order button -->
                                <a href="login.php?redirect=<?php echo urlencode('service-details.php?id=' . $service_id); ?>"
                                    class="btn btn-primary btn-full">Login to Order</a>

                            <?php elseif ($show_edit_link): ?>
                                <!-- Owner Freelancer: Show Edit Service -->
                                <a href="edit-service.php?service_id=<?php echo htmlspecialchars($service_id); ?>"
                                    class="btn btn-primary btn-full">Edit Service</a>

                            <?php elseif ($can_purchase && $is_active): ?>
                                <!-- Client or Freelancer (non-owner): Show Add to Cart and Order Now -->
                                <?php if ($already_in_cart): ?>
                                    <span class="btn btn-full btn-in-cart">✓ In Cart</span>
                                    <a href="cart.php" class="btn btn-primary btn-full">View Cart</a>
                                <?php else: ?>
                                    <form method="POST" action="cart-add.php">
                                        <input type="hidden" name="service_id"
                                            value="<?php echo htmlspecialchars($service_id); ?>">
                                        <button type="submit" class="btn btn-secondary btn-full">Add to Cart</button>
                                    </form>
                                    <form method="POST" action="cart-add.php">
                                        <input type="hidden" name="service_id"
                                            value="<?php echo htmlspecialchars($service_id); ?>">
                                        <input type="hidden" name="redirect_to_checkout" value="1">
                                        <button type="submit" class="btn btn-primary btn-full">Order Now</button>
                                    </form>
                                <?php endif; ?>

                            <?php elseif (!$is_active && $is_owner): ?>
                                <!-- Owner viewing inactive service -->
                                <p class="booking-message">This service is inactive and cannot be ordered.</p>
                                <a href="edit-service.php?id=<?php echo htmlspecialchars($service_id); ?>"
                                    class="btn btn-primary btn-full">Edit Service</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </aside>
            </div>

            <!-- Recently Viewed Services Section -->
            <?php if (!empty($recent_services)): ?>
                <section class="recently-viewed-section">
                    <h2 class="section-title">Recently Viewed</h2>
                    <div class="recent-grid">
                        <?php foreach ($recent_services as $recent): ?>
                            <a href="service-details.php?id=<?php echo htmlspecialchars($recent['service_id']); ?>"
                                class="recent-card">
                                <div class="recent-card-image">
                                    <?php if (!empty($recent['image_1']) && file_exists($recent['image_1'])): ?>
                                        <img src="<?php echo htmlspecialchars($recent['image_1']); ?>"
                                            alt="<?php echo htmlspecialchars($recent['title']); ?>">
                                    <?php else: ?>
                                        <div class="recent-card-placeholder">📷</div>
                                    <?php endif; ?>
                                    <?php if ($recent['featured_status'] === 'Yes'): ?>
                                        <span class="badge-featured-sm">★</span>
                                    <?php endif; ?>
                                </div>
                                <div class="recent-card-body">
                                    <h4 class="recent-card-title">
                                        <?php echo htmlspecialchars(mb_strimwidth($recent['title'], 0, 45, '...')); ?>
                                    </h4>
                                    <span
                                        class="recent-card-price">$<?php echo number_format((float) $recent['price'], 2); ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

        </main>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>

</html>