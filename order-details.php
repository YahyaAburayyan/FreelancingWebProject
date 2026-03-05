<?php
require_once 'includes/init.php';

// Require login
if (!is_logged_in()) {
    set_flash_message('Please login to view order details.', 'warning');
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

$pdo = db_connect();

// Fetch order with all related info
$stmt = $pdo->prepare("
    SELECT o.*,
           s.category AS service_category,
           s.subcategory AS service_subcategory,
           s.description AS service_description,
           client.first_name AS client_first_name,
           client.last_name AS client_last_name,
           client.email AS client_email,
           client.profile_photo AS client_photo,
           freelancer.first_name AS freelancer_first_name,
           freelancer.last_name AS freelancer_last_name,
           freelancer.email AS freelancer_email,
           freelancer.profile_photo AS freelancer_photo
    FROM orders o
    JOIN services s ON o.service_id = s.service_id
    JOIN users client ON o.client_id = client.user_id
    JOIN users freelancer ON o.freelancer_id = freelancer.user_id
    WHERE o.order_id = :order_id
");
$stmt->execute([':order_id' => $order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

// Check if order exists and user is authorized
if (!$order) {
    set_flash_message('Order not found.', 'error');
    header('Location: my-orders.php');
    exit;
}

$is_client = ($order['client_id'] === $user_id);
$is_freelancer = ($order['freelancer_id'] === $user_id);

if (!$is_client && !$is_freelancer) {
    set_flash_message('Access denied. You are not authorized to view this order.', 'error');
    header('Location: my-orders.php');
    exit;
}

// Fetch requirement files
$stmt = $pdo->prepare("
    SELECT * FROM file_attachments 
    WHERE order_id = :order_id AND file_type = 'requirement'
    ORDER BY upload_timestamp ASC
");
$stmt->execute([':order_id' => $order_id]);
$requirement_files = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch delivery files
$stmt = $pdo->prepare("
    SELECT * FROM file_attachments 
    WHERE order_id = :order_id AND file_type = 'deliverable'
    ORDER BY upload_timestamp DESC
");
$stmt->execute([':order_id' => $order_id]);
$delivery_files = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch revision requests
$stmt = $pdo->prepare("
    SELECT * FROM revision_requests 
    WHERE order_id = :order_id
    ORDER BY request_date DESC
");
$stmt->execute([':order_id' => $order_id]);
$revision_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate revision statistics
$total_revisions_requested = count($revision_requests);
$revisions_accepted = 0;
$revisions_rejected = 0;
$revisions_pending = 0;

foreach ($revision_requests as $rev) {
    if ($rev['request_status'] === 'Accepted') {
        $revisions_accepted++;
    } elseif ($rev['request_status'] === 'Rejected') {
        $revisions_rejected++;
    } else {
        $revisions_pending++;
    }
}

// Used revisions = accepted + rejected (pending doesn't count yet)
$used_revisions = $revisions_accepted + $revisions_rejected;
$revisions_included = $order['revisions_included'];
$unlimited_revisions = ($revisions_included == 999);
$revisions_remaining = $unlimited_revisions ? 'Unlimited' : max(0, $revisions_included - $used_revisions);

// Check if more revisions are available
$can_request_revision = false;
if ($is_client && $order['status'] === 'Delivered') {
    if ($unlimited_revisions || $used_revisions < $revisions_included) {
        $can_request_revision = true;
    }
}

// Calculate service fee (5% of price)
$service_fee = $order['price'] * 0.05;
$total_price = $order['price'] + $service_fee;

// Get flash message
$flash = get_flash_message();

// Format dates
$order_date = date('M d, Y', strtotime($order['order_date']));
$expected_delivery = date('M d, Y', strtotime($order['expected_delivery']));
$completion_date = $order['completion_date'] ? date('M d, Y', strtotime($order['completion_date'])) : null;

// Helper function to format file size
function format_file_size($bytes)
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }
    return $bytes . ' bytes';
}

// Helper function to get file icon class based on extension
function get_file_icon_class($filename)
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $classes = [
        'pdf' => 'file-pdf',
        'doc' => 'file-doc',
        'docx' => 'file-doc',
        'txt' => 'file-doc',
        'zip' => 'file-zip',
        'rar' => 'file-zip',
        'jpg' => 'file-img',
        'jpeg' => 'file-img',
        'png' => 'file-img',
        'gif' => 'file-img'
    ];
    return $classes[$ext] ?? '';
}

// Helper function to get file icon text based on extension
function get_file_icon_text($filename)
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $texts = [
        'pdf' => 'PDF',
        'doc' => 'DOC',
        'docx' => 'DOC',
        'txt' => 'DOC',
        'zip' => 'ZIP',
        'rar' => 'ZIP',
        'jpg' => 'IMG',
        'jpeg' => 'IMG',
        'png' => 'IMG',
        'gif' => 'IMG'
    ];
    return $texts[$ext] ?? 'FILE';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order #<?php echo htmlspecialchars($order_id); ?> - GitLancerHub</title>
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
                <span class="breadcrumb-current">Order #<?php echo htmlspecialchars($order_id); ?></span>
            </nav>

            <h1>Order Details</h1>

            <?php if ($flash): ?>
                <div class="message-<?php echo $flash['type'] === 'error' ? 'warning' : $flash['type']; ?>">
                    <p><?php echo htmlspecialchars($flash['message']); ?></p>
                </div>
            <?php endif; ?>

            <?php
            // Check for pending revision to show alert for freelancer
            $pending_revision_alert = null;
            if ($is_freelancer && $order['status'] === 'Revision Requested') {
                foreach ($revision_requests as $rev) {
                    if ($rev['request_status'] === 'Pending') {
                        $pending_revision_alert = $rev;
                        break;
                    }
                }
            }
            ?>

            <?php if ($pending_revision_alert): ?>
                <!-- NEW REVISION REQUEST Alert Banner for Freelancer -->
                <div class="revision-alert-banner">
                    <div class="revision-alert-icon">⚠️</div>
                    <div class="revision-alert-content">
                        <h3>NEW REVISION REQUEST</h3>
                        <div class="revision-alert-details">
                            <p class="client-feedback"><strong>Client
                                    Feedback:</strong><br>"<?php echo htmlspecialchars(substr($pending_revision_alert['revision_notes'], 0, 150)) . (strlen($pending_revision_alert['revision_notes']) > 150 ? '...' : ''); ?>"
                            </p>
                            <p class="request-date"><strong>Requested:</strong>
                                <?php echo date('M d, Y h:i A', strtotime($pending_revision_alert['request_date'])); ?></p>
                            <p class="request-status"><strong>Status:</strong> NEW - Awaiting Your Response</p>
                            <p class="client-revisions"><strong>Client's Revisions:</strong>
                                <?php echo $used_revisions; ?>/<?php echo $unlimited_revisions ? '∞' : $revisions_included; ?>
                                used
                                <?php if (!$unlimited_revisions && $used_revisions == $revisions_included - 1): ?>
                                    <span class="final-request-note">(This is their
                                        <?php echo ($used_revisions + 1); ?>        <?php echo ($used_revisions + 1 == 2) ? 'nd' : (($used_revisions + 1 == 3) ? 'rd' : 'th'); ?>
                                        and final request)</span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="revision-alert-actions">
                            <a href="respond-revision.php?id=<?php echo urlencode($order_id); ?>&rev=<?php echo $pending_revision_alert['revision_id']; ?>"
                                class="btn btn-success">Accept & Upload Revision</a>
                            <a href="respond-revision.php?id=<?php echo urlencode($order_id); ?>&rev=<?php echo $pending_revision_alert['revision_id']; ?>"
                                class="btn btn-outline-danger">Reject Request</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="order-details-layout">
                <!-- Main Content -->
                <div class="order-details-main">

                    <!-- Order Header Card -->
                    <div class="order-header-card">
                        <div class="order-header-top">
                            <div class="order-id-display">
                                <span class="order-id-label">Order ID</span>
                                <span class="order-id-value">#<?php echo htmlspecialchars($order_id); ?></span>
                            </div>
                            <span
                                class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order['status'])); ?>">
                                <?php echo htmlspecialchars($order['status']); ?>
                            </span>
                        </div>
                        <div class="order-header-service">
                            <h2><?php echo htmlspecialchars($order['service_title']); ?></h2>
                            <div class="order-header-meta">
                                <span
                                    class="order-category"><?php echo htmlspecialchars($order['service_category']); ?></span>
                                <span class="meta-separator">•</span>
                                <span
                                    class="order-subcategory"><?php echo htmlspecialchars($order['service_subcategory']); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Order Timeline -->
                    <div class="order-timeline">
                        <!-- Step 1: Order Placed -->
                        <div class="timeline-item completed">
                            <div class="timeline-icon">✓</div>
                            <div class="timeline-line"></div>
                            <div class="timeline-content">
                                <span class="timeline-title">Order Placed</span>
                                <span class="timeline-date"><?php echo $order_date; ?></span>
                                <p class="timeline-desc">Order requirement submitted.</p>
                            </div>
                        </div>

                        <!-- Step 2: In Progress (Conditional) -->
                        <div
                            class="timeline-item <?php echo ($order['status'] !== 'Pending') ? 'completed' : 'active'; ?>">
                            <div class="timeline-icon">
                                <?php if ($order['status'] === 'Pending'): ?>
                                    <span style="font-size:12px">●</span>
                                <?php else: ?>
                                    ✓
                                <?php endif; ?>
                            </div>
                            <div class="timeline-line"></div>
                            <div class="timeline-content">
                                <span class="timeline-title">In Progress</span>
                                <?php if ($order['status'] !== 'Pending'): ?>
                                    <span class="timeline-date">Started</span>
                                    <p class="timeline-desc">Freelancer is working on your order.</p>
                                <?php else: ?>
                                    <p class="timeline-desc">Waiting for freelancer to start.</p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Step 3: Delivery -->
                        <div
                            class="timeline-item <?php echo (in_array($order['status'], ['Delivered', 'Completed', 'Revision Requested'])) ? 'completed' : ''; ?>">
                            <div class="timeline-icon">📦</div>
                            <div class="timeline-line"></div>
                            <div class="timeline-content">
                                <span class="timeline-title">Delivery</span>
                                <?php if (in_array($order['status'], ['Delivered', 'Completed', 'Revision Requested'])): ?>
                                    <span class="timeline-date">Delivered</span>
                                <?php else: ?>
                                    <span class="timeline-date">Expected: <?php echo $expected_delivery; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Step 4: Completion -->
                        <div class="timeline-item <?php echo ($order['status'] === 'Completed') ? 'completed' : ''; ?>">
                            <div class="timeline-icon">★</div>
                            <div class="timeline-content">
                                <span class="timeline-title">Order Completed</span>
                                <?php if ($completion_date): ?>
                                    <span class="timeline-date"><?php echo $completion_date; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Order Information Grid -->
                    <div class="order-info-card">
                        <h3 class="card-title">Order Information</h3>
                        <div class="order-info-grid">
                            <div class="info-item">
                                <span class="info-label">Order Date</span>
                                <span class="info-value"><?php echo $order_date; ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Expected Delivery</span>
                                <span class="info-value"><?php echo $expected_delivery; ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Delivery Time</span>
                                <span class="info-value"><?php echo $order['delivery_time']; ?>
                                    day<?php echo $order['delivery_time'] > 1 ? 's' : ''; ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Revisions Included</span>
                                <span
                                    class="info-value"><?php echo $unlimited_revisions ? 'Unlimited' : $revisions_included; ?></span>
                            </div>
                            <?php if ($completion_date): ?>
                                <div class="info-item">
                                    <span class="info-label">Completion Date</span>
                                    <span class="info-value"><?php echo $completion_date; ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Pricing Card -->
                    <div class="order-info-card">
                        <h3 class="card-title">Pricing Details</h3>
                        <div class="pricing-breakdown">
                            <div class="price-row">
                                <span class="price-label">Service Price</span>
                                <span class="price-value">$<?php echo number_format($order['price'], 2); ?></span>
                            </div>
                            <div class="price-row">
                                <span class="price-label">Service Fee (5%)</span>
                                <span class="price-value">$<?php echo number_format($service_fee, 2); ?></span>
                            </div>
                            <div class="price-row price-total">
                                <span class="price-label">Total</span>
                                <span class="price-value">$<?php echo number_format($total_price, 2); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Service Requirements -->
                    <div class="order-info-card">
                        <h3 class="card-title">Service Requirements</h3>
                        <div class="requirements-content">
                            <p><?php echo nl2br(htmlspecialchars($order['requirements'])); ?></p>
                        </div>

                        <?php if (!empty($order['deliverable_notes'])): ?>
                            <div class="instructions-section">
                                <h4>Special Instructions</h4>
                                <p><?php echo nl2br(htmlspecialchars($order['deliverable_notes'])); ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($requirement_files)): ?>
                            <div class="files-section">
                                <h4>Attached Files</h4>
                                <div class="files-list">
                                    <?php foreach ($requirement_files as $file): ?>
                                        <div class="file-item">
                                            <span
                                                class="file-icon <?php echo get_file_icon_class($file['original_filename']); ?>"><?php echo get_file_icon_text($file['original_filename']); ?></span>
                                            <div class="file-info">
                                                <a href="<?php echo htmlspecialchars($file['file_path']); ?>" class="file-name"
                                                    download>
                                                    <?php echo htmlspecialchars($file['original_filename']); ?>
                                                </a>
                                                <span
                                                    class="file-size"><?php echo format_file_size($file['file_size']); ?></span>
                                                <span
                                                    class="file-date"><?php echo date('M d, Y', strtotime($file['upload_timestamp'])); ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Delivery Files (if any) -->
                    <?php if (!empty($delivery_files)): ?>
                        <div class="order-info-card">
                            <h3 class="card-title">Delivery Files</h3>
                            <div class="files-list">
                                <?php foreach ($delivery_files as $file): ?>
                                    <div class="file-item">
                                        <span
                                            class="file-icon <?php echo get_file_icon_class($file['original_filename']); ?>"><?php echo get_file_icon_text($file['original_filename']); ?></span>
                                        <div class="file-info">
                                            <a href="<?php echo htmlspecialchars($file['file_path']); ?>" class="file-name"
                                                download>
                                                <?php echo htmlspecialchars($file['original_filename']); ?>
                                            </a>
                                            <span class="file-size"><?php echo format_file_size($file['file_size']); ?></span>
                                            <span
                                                class="file-date"><?php echo date('M d, Y', strtotime($file['upload_timestamp'])); ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Revision History -->
                    <?php if (!empty($revision_requests) || $can_request_revision): ?>
                        <div class="order-info-card revision-history-card">
                            <h3 class="card-title">Revision History</h3>

                            <!-- Revision Summary -->
                            <div class="revision-summary">
                                <div class="revision-stat">
                                    <span class="revision-stat-value"><?php echo $total_revisions_requested; ?></span>
                                    <span class="revision-stat-label">Total Requests</span>
                                </div>
                                <div class="revision-stat revision-stat-accepted">
                                    <span class="revision-stat-value"><?php echo $revisions_accepted; ?></span>
                                    <span class="revision-stat-label">Accepted</span>
                                </div>
                                <div class="revision-stat revision-stat-rejected">
                                    <span class="revision-stat-value"><?php echo $revisions_rejected; ?></span>
                                    <span class="revision-stat-label">Rejected</span>
                                </div>
                                <div class="revision-stat revision-stat-pending">
                                    <span class="revision-stat-value"><?php echo $revisions_pending; ?></span>
                                    <span class="revision-stat-label">Pending</span>
                                </div>
                                <div class="revision-stat revision-stat-remaining">
                                    <span class="revision-stat-value"><?php echo $revisions_remaining; ?></span>
                                    <span class="revision-stat-label">Remaining</span>
                                </div>
                            </div>

                            <?php if (!empty($revision_requests)): ?>
                                <!-- Revision History Table -->
                                <div class="revision-table-container">
                                    <table class="revision-history-table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Request Date</th>
                                                <th>Description</th>
                                                <th>Status</th>
                                                <th>Response</th>
                                                <th>Response Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $rev_number = count($revision_requests);
                                            foreach ($revision_requests as $rev):
                                                ?>
                                                <tr>
                                                    <td><?php echo $rev_number--; ?></td>
                                                    <td class="date-cell">
                                                        <?php echo date('M d, Y', strtotime($rev['request_date'])); ?></td>
                                                    <td class="description-cell">
                                                        <?php echo htmlspecialchars(substr($rev['revision_notes'], 0, 100)) . (strlen($rev['revision_notes']) > 100 ? '...' : ''); ?>
                                                    </td>
                                                    <td>
                                                        <span
                                                            class="revision-status revision-status-<?php echo strtolower($rev['request_status']); ?>">
                                                            <?php echo $rev['request_status'] === 'Pending' ? 'New' : htmlspecialchars($rev['request_status']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="response-cell">
                                                        <?php echo $rev['freelancer_response'] ? htmlspecialchars(substr($rev['freelancer_response'], 0, 100)) . (strlen($rev['freelancer_response']) > 100 ? '...' : '') : '-'; ?>
                                                    </td>
                                                    <td class="date-cell">
                                                        <?php echo $rev['response_date'] ? date('M d, Y', strtotime($rev['response_date'])) : '-'; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Cancelled Order Info -->
                    <?php if ($order['status'] === 'Cancelled' && !empty($order['deliverable_notes'])): ?>
                        <div class="order-info-card cancelled-info-card">
                            <h3 class="card-title">Cancellation Information</h3>
                            <div class="cancellation-details">
                                <p><strong>Cancellation Date:</strong> <?php echo $completion_date ?? 'N/A'; ?></p>
                                <p><strong>Reason:</strong>
                                    <?php echo nl2br(htmlspecialchars($order['deliverable_notes'])); ?></p>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>

                <!-- Sidebar -->
                <div class="order-details-sidebar">

                    <!-- Other Party Info -->
                    <div class="order-sidebar-card">
                        <h3 class="card-title"><?php echo $is_client ? 'Freelancer' : 'Client'; ?></h3>
                        <div class="party-info">
                            <div class="party-avatar">
                                <?php
                                $other_photo = $is_client ? $order['freelancer_photo'] : $order['client_photo'];
                                $other_name = $is_client
                                    ? $order['freelancer_first_name'] . ' ' . $order['freelancer_last_name']
                                    : $order['client_first_name'] . ' ' . $order['client_last_name'];
                                $other_initials = strtoupper(substr($is_client ? $order['freelancer_first_name'] : $order['client_first_name'], 0, 1) . substr($is_client ? $order['freelancer_last_name'] : $order['client_last_name'], 0, 1));
                                $other_user_id = $is_client ? $order['freelancer_id'] : $order['client_id'];
                                ?>
                                <?php if ($other_photo && file_exists($other_photo)): ?>
                                    <img src="<?php echo htmlspecialchars($other_photo); ?>" alt="Profile">
                                <?php else: ?>
                                    <span class="party-initials"><?php echo $other_initials; ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="party-details">
                                <span class="party-name"><?php echo htmlspecialchars($other_name); ?></span>
                                <a href="view-profile.php?id=<?php echo urlencode($other_user_id); ?>"
                                    class="view-profile-link">View Profile</a>
                            </div>
                        </div>
                    </div>

                    <!-- Available Actions -->
                    <div class="order-sidebar-card order-actions-card">
                        <h3 class="card-title">Actions</h3>
                        <div class="order-actions">

                            <?php if ($order['status'] === 'Pending'): ?>
                                <?php if ($is_client): ?>
                                    <!-- Client can cancel pending orders -->
                                    <a href="cancel-order.php?id=<?php echo urlencode($order_id); ?>"
                                        class="btn btn-full btn-danger">Cancel Order</a>
                                <?php elseif ($is_freelancer): ?>
                                    <!-- Freelancer can start working -->
                                    <form method="POST" action="order-action.php">
                                        <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order_id); ?>">
                                        <input type="hidden" name="action" value="start_working">
                                        <button type="submit" class="btn btn-full btn-primary">Start Working</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($order['status'] === 'In Progress' && $is_freelancer): ?>
                                <!-- Freelancer can upload delivery -->
                                <a href="upload-delivery.php?id=<?php echo urlencode($order_id); ?>"
                                    class="btn btn-full btn-primary">Upload Delivery</a>
                            <?php endif; ?>

                            <?php if ($order['status'] === 'Delivered' && $is_client): ?>
                                <!-- Client can mark as completed or request revision -->
                                <a href="complete-order.php?id=<?php echo urlencode($order_id); ?>"
                                    class="btn btn-full btn-success">Mark as Completed</a>
                                <?php if ($can_request_revision): ?>
                                    <a href="request-revision.php?id=<?php echo urlencode($order_id); ?>"
                                        class="btn btn-full btn-outline">Request Revision</a>
                                <?php else: ?>
                                    <p class="revision-limit-message">You have used all <?php echo $revisions_included; ?>
                                        revision requests for this order.</p>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($order['status'] === 'Revision Requested' && $is_freelancer): ?>
                                <?php
                                // Check for pending revision
                                $pending_revision = null;
                                foreach ($revision_requests as $rev) {
                                    if ($rev['request_status'] === 'Pending') {
                                        $pending_revision = $rev;
                                        break;
                                    }
                                }
                                ?>
                                <?php if ($pending_revision): ?>
                                    <a href="respond-revision.php?id=<?php echo urlencode($order_id); ?>&rev=<?php echo $pending_revision['revision_id']; ?>"
                                        class="btn btn-full btn-primary">Respond to Revision</a>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($order['status'] === 'Revision Requested' && $is_client): ?>
                                <p class="status-message">Waiting for freelancer response to your revision request.</p>
                            <?php endif; ?>

                            <?php if ($order['status'] === 'Completed'): ?>
                                <p class="status-message status-success">This order has been completed.</p>
                            <?php endif; ?>

                            <?php if ($order['status'] === 'Cancelled'): ?>
                                <p class="status-message status-cancelled">This order has been cancelled.</p>
                            <?php endif; ?>

                            <a href="my-orders.php" class="btn btn-full btn-secondary">Back to My Orders</a>
                        </div>
                    </div>

                </div>
            </div>
        </main>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>

</html>