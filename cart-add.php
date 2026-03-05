<?php
require_once 'includes/init.php';


// step 1: validate request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // only accept POST requests
    header('Location: browse-services.php');
    exit;
}

// step 2: validate service id input
$service_id = isset($_POST['service_id']) ? trim($_POST['service_id']) : null;

// validate: must be 10-digit numeric string
if (!$service_id || !preg_match('/^\d{10}$/', $service_id)) {
    set_flash_message('Invalid service ID.', 'error');
    header('Location: browse-services.php');
    exit;
}

// build redirect URL for service details
$redirect_url = 'service-details.php?id=' . urlencode($service_id);

// step 3: check user authentication
if (!is_logged_in()) {
    // guest: redirect to login with message
    set_flash_message('Please login to add items to your cart.', 'warning');
    header('Location: login.php?redirect=' . urlencode($redirect_url));
    exit;
}

// step 4: check user role
$user_role = current_role();

// only clients and freelancers can add to cart (freelancers can buy from other freelancers)
if ($user_role !== 'Client' && $user_role !== 'Freelancer') {
    set_flash_message('Please login to add items to your cart.', 'error');
    header('Location: login.php?redirect=' . urlencode($redirect_url));
    exit;
}

// step 5: fetch service and freelancer from database
$pdo = db_connect();

$sql = 'SELECT s.service_id, s.freelancer_id, s.title, s.category, s.subcategory, 
               s.price, s.delivery_time, s.revisions_included, s.image_1, s.status,
               u.first_name, u.last_name
        FROM services s
        JOIN users u ON s.freelancer_id = u.user_id
        WHERE s.service_id = :service_id 
        LIMIT 1';

$stmt = $pdo->prepare($sql);
$stmt->execute([':service_id' => $service_id]);
$service_row = $stmt->fetch(PDO::FETCH_ASSOC);

// Check if service exists
if (!$service_row) {
    set_flash_message('Service not found.', 'error');
    header('Location: browse-services.php');
    exit;
}

// step 6: check service status
if ($service_row['status'] !== 'Active') {
    set_flash_message('This service is no longer available for purchase.', 'error');
    header('Location: ' . $redirect_url);
    exit;
}

// step 7: check if client is trying to buy own service
if ($service_row['freelancer_id'] === current_user_id()) {
    set_flash_message('You cannot add your own service to cart.', 'error');
    header('Location: ' . $redirect_url);
    exit;
}

// step 8: initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// step 9: check for duplicates
if (array_key_exists($service_id, $_SESSION['cart'])) {
    // service already in cart - don't add duplicate
    set_flash_message('Service already in cart', 'error');
    header('Location: ' . $redirect_url);
    exit;
}

// step 10: create service object and add to cart
// build freelancer name
$freelancer_name = trim($service_row['first_name'] . ' ' . $service_row['last_name']);

// Create Service object with all required parameters (price locked at this moment)
$service = new Service(
    $service_row['service_id'],
    $service_row['title'],
    $service_row['category'],
    $service_row['subcategory'],
    (float)$service_row['price'],
    (int)$service_row['delivery_time'],
    (int)$service_row['revisions_included'],
    $service_row['freelancer_id'],
    $freelancer_name,
    $service_row['image_1'],
    date('Y-m-d H:i:s')
);

// Store Service object in session cart (keyed by service_id to prevent duplicates)
$_SESSION['cart'][$service_id] = $service;

// step 11: set success message and redirect
// check if "Order Now" was clicked (redirect to checkout)
$redirect_to_checkout = isset($_POST['redirect_to_checkout']) && $_POST['redirect_to_checkout'] == '1';

if ($redirect_to_checkout) {
    // Order Now: go straight to checkout
    set_flash_message('Service added to cart!', 'success');
    header('Location: checkout.php');
    exit;
}

// Default: stay on service details page
set_flash_message('Service added to cart successfully!', 'success');
header('Location: ' . $redirect_url);
exit;
