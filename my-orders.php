<?php
require_once 'includes/init.php';

// Require login
if (!is_logged_in()) {
    set_flash_message('Please login to view your orders.', 'warning');
    header('Location: login.php');
    exit;
}

$pdo = db_connect();
$user_id = current_user_id();
$role = current_role();

// Get filter from query string
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : 'All';
$valid_statuses = ['All', 'Pending', 'In Progress', 'Delivered', 'Completed', 'Revision Requested', 'Cancelled'];
if (!in_array($status_filter, $valid_statuses)) {
    $status_filter = 'All';
}

// Build query to fetch orders where the user is either the client or the freelancer
// Join both client and freelancer user records so we can determine the "other party" for each order
$base_query = "SELECT o.*, 
                      fu.first_name AS freelancer_first_name, fu.last_name AS freelancer_last_name, fu.profile_photo AS freelancer_photo,
                      cu.first_name AS client_first_name, cu.last_name AS client_last_name, cu.profile_photo AS client_photo
               FROM orders o
               LEFT JOIN users fu ON o.freelancer_id = fu.user_id
               LEFT JOIN users cu ON o.client_id = cu.user_id
               WHERE (o.client_id = :user_id OR o.freelancer_id = :user_id)";

// Add status filter if not "All"
if ($status_filter !== 'All') {
    $base_query .= " AND o.status = :status";
}

$base_query .= " ORDER BY o.order_date DESC";

$stmt = $pdo->prepare($base_query);
$params = [':user_id' => $user_id];
if ($status_filter !== 'All') {
    $params[':status'] = $status_filter;
}
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get flash message
$flash = get_flash_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <h1>My Orders</h1>
            
            <?php if ($flash): ?>
                <div class="message-<?php echo $flash['type'] === 'error' ? 'warning' : $flash['type']; ?>">
                    <p><?php echo htmlspecialchars($flash['message']); ?></p>
                </div>
            <?php endif; ?>
            
            <!-- Filter Section -->
            <div class="orders-filter-panel">
                <form method="GET" action="my-orders.php" class="orders-filter-form">
                    <div class="filter-group">
                        <label for="status">Filter by Status:</label>
                        <select name="status" id="status" class="filter-select">
                            <?php foreach ($valid_statuses as $status): ?>
                                <option value="<?php echo htmlspecialchars($status); ?>" <?php echo $status_filter === $status ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($status); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Apply Filter</button>
                    <?php if ($status_filter !== 'All'): ?>
                        <a href="my-orders.php" class="btn btn-sm btn-secondary">Clear Filter</a>
                    <?php endif; ?>
                </form>
            </div>
            
            <?php if (empty($orders)): ?>
                <!-- Empty State -->
                <div class="empty-state">
                    <div class="empty-state-icon">📦</div>
                    <h2>No Orders Found</h2>
                    <?php if ($status_filter !== 'All'): ?>
                        <p>You have no orders with status "<?php echo htmlspecialchars($status_filter); ?>".</p>
                        <a href="my-orders.php" class="btn btn-outline">View All Orders</a>
                    <?php else: ?>
                        <p><?php echo $role === 'Client' ? 'You haven\'t placed any orders yet.' : 'You haven\'t received any orders yet.'; ?></p>
                        <?php if ($role === 'Client'): ?>
                            <a href="browse-services.php" class="btn btn-primary">Browse Services</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <!-- Orders Table -->
                <div class="table-container">
                    <table class="orders-table">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Service</th>
                                <th>Other Party</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Order Date</th>
                                <th>Expected Delivery</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td class="order-id-cell">
                                        <a href="order-details.php?id=<?php echo urlencode($order['order_id']); ?>" class="order-id-link">
                                            #<?php echo htmlspecialchars($order['order_id']); ?>
                                        </a>
                                    </td>
                                    <td class="service-title-cell">
                                        <span class="service-title-text"><?php echo htmlspecialchars($order['service_title']); ?></span>
                                    </td>
                                    <td class="other-party-cell">
                                        <?php
                                        if ($order['client_id'] == $user_id) {
                                            // current user is the client, so other party is freelancer
                                            $other_name = trim(($order['freelancer_first_name'] ?? '') . ' ' . ($order['freelancer_last_name'] ?? ''));
                                        } else {
                                            // current user is the freelancer, so other party is client
                                            $other_name = trim(($order['client_first_name'] ?? '') . ' ' . ($order['client_last_name'] ?? ''));
                                        }
                                        echo htmlspecialchars($other_name);
                                        ?>
                                    </td>
                                    <td class="price-cell">
                                        $<?php echo number_format($order['price'], 2); ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order['status'])); ?>">
                                            <?php echo htmlspecialchars($order['status']); ?>
                                        </span>
                                    </td>
                                    <td class="date-cell">
                                        <?php echo date('M d, Y', strtotime($order['order_date'])); ?>
                                    </td>
                                    <td class="date-cell">
                                        <?php echo date('M d, Y', strtotime($order['expected_delivery'])); ?>
                                    </td>
                                    <td class="actions-cell">
                                        <a href="order-details.php?id=<?php echo urlencode($order['order_id']); ?>" class="action-btn action-view">View Details</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
