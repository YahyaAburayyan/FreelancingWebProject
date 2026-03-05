<?php
require_once 'includes/init.php';

// access control
if (!is_logged_in()) {
    $_SESSION['flash_message'] = 'Please login to view your services.';
    $_SESSION['flash_type'] = 'warning';
    header('Location: login.php');
    exit;
}

if (current_role() !== 'Freelancer') {
    $_SESSION['flash_message'] = 'Only freelancers can access this page.';
    $_SESSION['flash_type'] = 'error';
    header('Location: index.php');
    exit;
}

// database connection
$pdo = db_connect();

// handle status toggle (activate/deactivate)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    $toggle_service_id = trim($_POST['service_id'] ?? '');
    $new_status = trim($_POST['new_status'] ?? '');
    
    if (!empty($toggle_service_id) && in_array($new_status, ['Active', 'Inactive'])) {
        // verify ownership
        $stmt = $pdo->prepare('SELECT freelancer_id, featured_status FROM services WHERE service_id = :service_id');
        $stmt->execute([':service_id' => $toggle_service_id]);
        $svc_check = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($svc_check && $svc_check['freelancer_id'] === current_user_id()) {
            // if deactivating a featured service, auto-unfeature it
            $new_featured = $svc_check['featured_status'];
            if ($new_status === 'Inactive' && $svc_check['featured_status'] === 'Yes') {
                $new_featured = 'No';
            }
            
            $stmt = $pdo->prepare(
                'UPDATE services SET status = :status, featured_status = :featured 
                 WHERE service_id = :service_id AND freelancer_id = :freelancer_id'
            );
            $stmt->execute([
                ':status' => $new_status,
                ':featured' => $new_featured,
                ':service_id' => $toggle_service_id,
                ':freelancer_id' => current_user_id()
            ]);
            
            $action_text = $new_status === 'Active' ? 'activated' : 'deactivated';
            $_SESSION['flash_message'] = "Service {$action_text} successfully.";
            $_SESSION['flash_type'] = 'success';
        }
    }
    
    // Redirect to prevent form resubmission
    header('Location: my-services.php');
    exit;
}

// sorting parameters
$allowed_sort_columns = [
    'title' => 'title',
    'category' => 'category',
    'price' => 'price',
    'status' => 'status',
    'featured' => 'featured_status',
    'created' => 'created_date'
];

$sort = isset($_GET['sort']) && array_key_exists($_GET['sort'], $allowed_sort_columns) 
        ? $_GET['sort'] 
        : 'created';

$order = isset($_GET['order']) && in_array(strtolower($_GET['order']), ['asc', 'desc']) 
         ? strtolower($_GET['order']) 
         : 'desc';

$sort_column = $allowed_sort_columns[$sort];
$sort_direction = strtoupper($order);

// fetch freelancer's services
$stmt = $pdo->prepare(
    "SELECT service_id, title, category, subcategory, price, status, featured_status, image_1, created_date 
     FROM services 
     WHERE freelancer_id = :freelancer_id 
     ORDER BY {$sort_column} {$sort_direction}"
);
$stmt->execute([':freelancer_id' => current_user_id()]);
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper function to generate sort URL
function sort_url($column, $current_sort, $current_order) {
    $new_order = ($column === $current_sort && $current_order === 'asc') ? 'desc' : 'asc';
    return "my-services.php?sort={$column}&order={$new_order}";
}

// Helper function to get sort class
function sort_class($column, $current_sort, $current_order) {
    if ($column !== $current_sort) {
        return 'sortable';
    }
    return 'sortable sort-' . $current_order;
}

// count statistics
$total_services = count($services);
$active_services = 0;
$featured_services = 0;

foreach ($services as $svc) {
    if ($svc['status'] === 'Active') {
        $active_services++;
    }
    if ($svc['featured_status'] === 'Yes') {
        $featured_services++;
    }
}

// get flash message
$flash = get_flash_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Services - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <!-- Breadcrumb -->
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <a href="index.php">Home</a>
                <span class="breadcrumb-separator">›</span>
                <span class="breadcrumb-current">My Services</span>
            </nav>
            
            <h1>My Services</h1>
            
            <?php if ($flash): ?>
                <div class="message-<?php echo htmlspecialchars($flash['type']); ?>">
                    <p><?php echo htmlspecialchars($flash['message']); ?></p>
                </div>
            <?php endif; ?>
            
            <!-- Statistics Cards -->
            <div class="stats-row">
                <div class="stat-card-inline">
                    <span class="stat-number"><?php echo $total_services; ?></span>
                    <span class="stat-label">Total Services</span>
                </div>
                <div class="stat-card-inline">
                    <span class="stat-number"><?php echo $active_services; ?></span>
                    <span class="stat-label">Active</span>
                </div>
                <div class="stat-card-inline <?php echo $featured_services >= 3 ? 'stat-card-featured-limit' : ''; ?>">
                    <span class="stat-number <?php echo $featured_services >= 3 ? 'stat-featured-limit' : ''; ?>"><?php echo $featured_services; ?>/3</span>
                    <span class="stat-label">Featured</span>
                </div>
                <div class="stat-card-inline stat-card-action">
                    <a href="create-service.php" class="btn btn-primary btn-sm">+ Create New Service</a>
                </div>
            </div>
            
            <?php if (empty($services)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">📦</div>
                    <h2>No Services Yet</h2>
                    <p>You haven't created any services yet. Start showcasing your skills!</p>
                    <a href="create-service.php" class="btn btn-primary">Create Your First Service</a>
                </div>
            <?php else: ?>
                <!-- Services Table -->
                <div class="table-container">
                    <table class="services-table">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th><a href="<?php echo sort_url('title', $sort, $order); ?>" class="<?php echo sort_class('title', $sort, $order); ?>">Service Title</a></th>
                                <th><a href="<?php echo sort_url('category', $sort, $order); ?>" class="<?php echo sort_class('category', $sort, $order); ?>">Category</a></th>
                                <th><a href="<?php echo sort_url('price', $sort, $order); ?>" class="<?php echo sort_class('price', $sort, $order); ?>">Price</a></th>
                                <th><a href="<?php echo sort_url('status', $sort, $order); ?>" class="<?php echo sort_class('status', $sort, $order); ?>">Status</a></th>
                                <th><a href="<?php echo sort_url('featured', $sort, $order); ?>" class="<?php echo sort_class('featured', $sort, $order); ?>">Featured</a></th>
                                <th><a href="<?php echo sort_url('created', $sort, $order); ?>" class="<?php echo sort_class('created', $sort, $order); ?>">Created Date</a></th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($services as $svc): ?>
                                <tr>
                                    <td class="image-cell">
                                        <?php if (!empty($svc['image_1']) && file_exists($svc['image_1'])): ?>
                                            <img src="<?php echo htmlspecialchars($svc['image_1']); ?>" 
                                                 alt="<?php echo htmlspecialchars($svc['title']); ?>" 
                                                 class="table-service-thumb">
                                        <?php else: ?>
                                            <div class="table-service-thumb-placeholder">
                                                <span>No Image</span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="service-title-cell">
                                        <a href="service-details.php?id=<?php echo htmlspecialchars($svc['service_id']); ?>" class="service-title-link">
                                            <?php echo htmlspecialchars($svc['title']); ?>
                                        </a>
                                        <span class="service-id-small">ID: <?php echo htmlspecialchars($svc['service_id']); ?></span>
                                    </td>
                                    <td>
                                        <span class="category-text"><?php echo htmlspecialchars($svc['category']); ?></span>
                                        <span class="subcategory-text"><?php echo htmlspecialchars($svc['subcategory']); ?></span>
                                    </td>
                                    <td class="price-cell">$<?php echo number_format((float)$svc['price'], 2); ?></td>
                                    <td>
                                        <?php if ($svc['status'] === 'Active'): ?>
                                            <span class="badge badge-active">Active</span>
                                        <?php else: ?>
                                            <span class="badge badge-inactive">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($svc['featured_status'] === 'Yes'): ?>
                                            <span class="badge badge-featured">★ Featured</span>
                                        <?php else: ?>
                                            <span class="badge badge-not-featured">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="date-cell"><?php echo date('M j, Y', strtotime($svc['created_date'])); ?></td>
                                    <td class="actions-cell">
                                        <a href="edit-service.php?service_id=<?php echo htmlspecialchars($svc['service_id']); ?>" 
                                           class="action-btn action-edit" title="Edit Service">Edit</a>
                                        <?php if ($svc['status'] === 'Active'): ?>
                                            <form method="POST" action="my-services.php" class="inline-form">
                                                <input type="hidden" name="service_id" value="<?php echo htmlspecialchars($svc['service_id']); ?>">
                                                <input type="hidden" name="new_status" value="Inactive">
                                                <button type="submit" name="toggle_status" class="action-btn action-deactivate" title="Deactivate Service">Deactivate</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" action="my-services.php" class="inline-form">
                                                <input type="hidden" name="service_id" value="<?php echo htmlspecialchars($svc['service_id']); ?>">
                                                <input type="hidden" name="new_status" value="Active">
                                                <button type="submit" name="toggle_status" class="action-btn action-activate" title="Activate Service">Activate</button>
                                            </form>
                                        <?php endif; ?>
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
