<?php
require_once 'includes/init.php';

// Require login
if (!is_logged_in()) {
    set_flash_message('Please login to respond to revision request.', 'warning');
    header('Location: login.php');
    exit;
}

// Validate order ID and revision ID
if (!isset($_GET['id']) || empty($_GET['id']) || !isset($_GET['rev']) || empty($_GET['rev'])) {
    set_flash_message('Invalid request.', 'error');
    header('Location: my-orders.php');
    exit;
}

$order_id = trim($_GET['id']);
$revision_id = (int) $_GET['rev'];
$user_id = current_user_id();
$role = current_role();

// Only freelancers can respond
if ($role !== 'Freelancer') {
    set_flash_message('Only freelancers can respond to revision requests.', 'error');
    header('Location: my-orders.php');
    exit;
}

$pdo = db_connect();

// Fetch order
$stmt = $pdo->prepare("
    SELECT o.*, 
           s.title AS service_title,
           u.first_name AS client_first_name,
           u.last_name AS client_last_name
    FROM orders o
    JOIN services s ON o.service_id = s.service_id
    JOIN users u ON o.client_id = u.user_id
    WHERE o.order_id = :order_id
");
$stmt->execute([':order_id' => $order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

// Validate order
if (!$order) {
    set_flash_message('Order not found.', 'error');
    header('Location: my-orders.php');
    exit;
}

if ($order['freelancer_id'] !== $user_id) {
    set_flash_message('Access denied. You are not the assigned freelancer for this order.', 'error');
    header('Location: my-orders.php');
    exit;
}

if ($order['status'] !== 'Revision Requested') {
    set_flash_message('This order does not have a pending revision request. Current status: ' . $order['status'], 'error');
    header('Location: order-details.php?id=' . urlencode($order_id));
    exit;
}

// Fetch the specific revision request
$stmt = $pdo->prepare("
    SELECT * FROM revision_requests 
    WHERE revision_id = :revision_id AND order_id = :order_id AND request_status = 'Pending'
");
$stmt->execute([
    ':revision_id' => $revision_id,
    ':order_id' => $order_id
]);
$revision = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$revision) {
    set_flash_message('Revision request not found or already responded.', 'error');
    header('Location: order-details.php?id=' . urlencode($order_id));
    exit;
}

$errors = [];
$rejection_reason = '';
$action = isset($_POST['action']) ? $_POST['action'] : '';

// File upload settings
$max_file_size = 50 * 1024 * 1024; // 50MB
$min_files = 1;
$max_files = 5;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Handle Accept & Upload
    if ($action === 'accept') {
        // Validate delivery message
        $delivery_message = isset($_POST['delivery_message']) ? trim($_POST['delivery_message']) : '';
        if (empty($delivery_message)) {
            $errors['delivery_message'] = 'Delivery message is required.';
        } elseif (mb_strlen($delivery_message) < 50) {
            $errors['delivery_message'] = 'Delivery message must be at least 50 characters.';
        } elseif (mb_strlen($delivery_message) > 500) {
            $errors['delivery_message'] = 'Delivery message must not exceed 500 characters.';
        }

        // Validate file uploads
        $uploaded_files = [];
        if (!isset($_FILES['delivery_files']) || empty($_FILES['delivery_files']['name'][0])) {
            $errors['files'] = 'At least one delivery file is required.';
        } else {
            $file_count = count(array_filter($_FILES['delivery_files']['name']));

            if ($file_count < $min_files) {
                $errors['files'] = 'At least ' . $min_files . ' file is required.';
            } elseif ($file_count > $max_files) {
                $errors['files'] = 'Maximum ' . $max_files . ' files allowed.';
            } else {
                for ($i = 0; $i < count($_FILES['delivery_files']['name']); $i++) {
                    if ($_FILES['delivery_files']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($_FILES['delivery_files']['error'][$i] !== UPLOAD_ERR_OK) {
                        $errors['files'] = 'Error uploading file: ' . $_FILES['delivery_files']['name'][$i];
                        break;
                    }

                    $file_size = $_FILES['delivery_files']['size'][$i];
                    if ($file_size > $max_file_size) {
                        $errors['files'] = 'File "' . htmlspecialchars($_FILES['delivery_files']['name'][$i]) . '" exceeds 50MB limit.';
                        break;
                    }

                    $uploaded_files[] = [
                        'name' => $_FILES['delivery_files']['name'][$i],
                        'tmp_name' => $_FILES['delivery_files']['tmp_name'][$i],
                        'size' => $file_size,
                        'type' => $_FILES['delivery_files']['type'][$i]
                    ];
                }
            }
        }

        // Process if no errors
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // Create delivery directory
                $delivery_dir = 'uploads/orders/' . $order_id . '/deliverables/';
                if (!is_dir($delivery_dir)) {
                    mkdir($delivery_dir, 0755, true);
                }

                // Process each file
                for ($i = 0; $i < count($_FILES['delivery_files']['name']); ++$i) {
                    if ($_FILES['delivery_files']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    // Construct a file array for the single file helper
                    $single_file = [
                        'name' => $_FILES['delivery_files']['name'][$i],
                        'type' => $_FILES['delivery_files']['type'][$i],
                        'tmp_name' => $_FILES['delivery_files']['tmp_name'][$i],
                        'error' => $_FILES['delivery_files']['error'][$i],
                        'size' => $_FILES['delivery_files']['size'][$i]
                    ];

                    $upload_res = upload_file_generic($single_file, 'orders', $order_id . '/deliverables', 'revision', 50 * 1024 * 1024);

                    if ($upload_res['success']) {
                        $stmt = $pdo->prepare("
                            INSERT INTO file_attachments 
                            (order_id, file_path, original_filename, file_size, file_type, upload_timestamp)
                            VALUES (:order_id, :file_path, :original_filename, :file_size, 'deliverable', NOW())
                        ");
                        $stmt->execute([
                            ':order_id' => $order_id,
                            ':file_path' => $upload_res['path'],
                            ':original_filename' => $upload_res['name'],
                            ':file_size' => $upload_res['size']
                        ]);
                    } else {
                        $errors['files'] = implode(' ', $upload_res['errors']);
                        throw new Exception("File upload failed.");
                    }
                }

                // Update revision request status
                $stmt = $pdo->prepare("
                    UPDATE revision_requests 
                    SET request_status = 'Accepted',
                        response_date = NOW(),
                        freelancer_response = :response
                    WHERE revision_id = :revision_id
                ");
                $stmt->execute([
                    ':revision_id' => $revision_id,
                    ':response' => 'Revision accepted. ' . $delivery_message
                ]);

                // Update order status to Delivered
                $stmt = $pdo->prepare("
                    UPDATE orders 
                    SET status = 'Delivered',
                        deliverable_notes = :notes
                    WHERE order_id = :order_id
                ");
                $stmt->execute([
                    ':order_id' => $order_id,
                    ':notes' => $delivery_message
                ]);

                $pdo->commit();

                set_flash_message('Revision accepted and new delivery uploaded! The client has been notified.', 'success');
                header('Location: order-details.php?id=' . urlencode($order_id));
                exit;

            } catch (Exception $e) {
                $pdo->rollBack();
                $errors['system'] = 'An error occurred while processing. Please try again.';
            }
        }
    }

    // Handle Reject
    elseif ($action === 'reject') {
        $rejection_reason = isset($_POST['rejection_reason']) ? trim($_POST['rejection_reason']) : '';

        if (empty($rejection_reason)) {
            $errors['rejection_reason'] = 'Rejection reason is required.';
        } elseif (mb_strlen($rejection_reason) < 50) {
            $errors['rejection_reason'] = 'Rejection reason must be at least 50 characters.';
        } elseif (mb_strlen($rejection_reason) > 500) {
            $errors['rejection_reason'] = 'Rejection reason must not exceed 500 characters.';
        }

        // Process if no errors
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // Update revision request status
                $stmt = $pdo->prepare("
                    UPDATE revision_requests 
                    SET request_status = 'Rejected',
                        response_date = NOW(),
                        freelancer_response = :response
                    WHERE revision_id = :revision_id
                ");
                $stmt->execute([
                    ':revision_id' => $revision_id,
                    ':response' => $rejection_reason
                ]);

                // Update order status back to Delivered
                $stmt = $pdo->prepare("
                    UPDATE orders 
                    SET status = 'Delivered'
                    WHERE order_id = :order_id
                ");
                $stmt->execute([':order_id' => $order_id]);

                $pdo->commit();

                set_flash_message('Revision request rejected. The client has been notified.', 'success');
                header('Location: order-details.php?id=' . urlencode($order_id));
                exit;

            } catch (Exception $e) {
                $pdo->rollBack();
                $errors['system'] = 'An error occurred while processing. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Respond to Revision - Order #<?php echo htmlspecialchars($order_id); ?> - GitLancerHub</title>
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
                <a href="order-details.php?id=<?php echo urlencode($order_id); ?>">Order
                    #<?php echo htmlspecialchars($order_id); ?></a>
                <span class="breadcrumb-separator">›</span>
                <span class="breadcrumb-current">Respond to Revision</span>
            </nav>

            <h1>Respond to Revision Request</h1>

            <div class="revision-response-container">
                <!-- Order Summary -->
                <div class="order-summary-card compact">
                    <div class="order-summary-header">
                        <span class="order-id">#<?php echo htmlspecialchars($order_id); ?></span>
                        <span class="status-badge status-revision-requested">Revision Requested</span>
                    </div>
                    <h3><?php echo htmlspecialchars($order['service_title']); ?></h3>
                    <p class="client-info">Client:
                        <?php echo htmlspecialchars($order['client_first_name'] . ' ' . $order['client_last_name']); ?>
                    </p>
                </div>

                <!-- Client's Revision Request -->
                <div class="revision-request-card pending-revision-card">
                    <div class="pending-revision-header">
                        <span class="pending-icon">⚠️</span>
                        <h3>NEW REVISION REQUEST</h3>
                    </div>
                    <div class="revision-request-content">
                        <p class="client-feedback-label"><strong>Client Feedback:</strong></p>
                        <div class="revision-description">
                            "<?php echo nl2br(htmlspecialchars($revision['revision_notes'])); ?>"
                        </div>
                        <p class="revision-date"><strong>Requested:</strong>
                            <?php echo date('M d, Y h:i A', strtotime($revision['request_date'])); ?></p>
                        <p class="revision-status-text"><strong>Status:</strong> NEW - Awaiting Your Response</p>
                        <?php
                        // Count used revisions for this order
                        $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM revision_requests WHERE order_id = :order_id AND request_status IN ('Accepted', 'Rejected')");
                        $stmt_count->execute([':order_id' => $order_id]);
                        $client_used_revisions = (int) $stmt_count->fetchColumn();
                        $revisions_included = $order['revisions_included'];
                        $unlimited = ($revisions_included == 999);
                        ?>
                        <p class="client-revisions-info"><strong>Client's Revisions:</strong>
                            <?php echo $client_used_revisions; ?>/<?php echo $unlimited ? '∞' : $revisions_included; ?>
                            used
                            <?php if (!$unlimited && $client_used_revisions == $revisions_included - 1): ?>
                                <span class="final-request-badge">(This is their
                                    <?php echo ($client_used_revisions + 1); ?>
                                    <?php echo ($client_used_revisions + 1 == 2) ? 'nd' : (($client_used_revisions + 1 == 3) ? 'rd' : 'th'); ?>
                                    and final request)</span>
                            <?php endif; ?>
                        </p>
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

                <!-- Response Options -->
                <div class="revision-response-options">

                    <!-- Accept & Upload Option -->
                    <div class="response-option response-option-accept">
                        <div class="response-option-header">
                            <span class="option-icon">✓</span>
                            <h3>Accept Revision & Upload Revised Work</h3>
                        </div>
                        <p>Make the requested changes and upload your revised delivery.</p>

                        <form method="POST" action="" enctype="multipart/form-data" class="accept-form">
                            <input type="hidden" name="action" value="accept">

                            <div
                                class="form-group <?php echo isset($errors['delivery_message']) ? 'has-error' : ''; ?>">
                                <label for="delivery_message">Delivery Message <span class="required">*</span></label>
                                <textarea name="delivery_message" id="delivery_message" rows="4" minlength="50"
                                    maxlength="500"
                                    placeholder="Describe the changes you made..."><?php echo isset($_POST['delivery_message']) ? htmlspecialchars($_POST['delivery_message']) : ''; ?></textarea>
                                <span class="field-hint">50-500 characters</span>
                                <?php if (isset($errors['delivery_message'])): ?>
                                    <span
                                        class="field-error"><?php echo htmlspecialchars($errors['delivery_message']); ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group <?php echo isset($errors['files']) ? 'has-error' : ''; ?>">
                                <label for="delivery_files">Upload Revised Files <span class="required">*</span></label>
                                <input type="file" name="delivery_files[]" id="delivery_files" multiple
                                    class="file-input">
                                <span class="field-hint">1-5 files, max 50MB each</span>
                                <?php if (isset($errors['files'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['files']); ?></span>
                                <?php endif; ?>
                            </div>

                            <button type="submit" class="btn btn-success">Accept & Upload Revision</button>
                        </form>
                    </div>

                    <!-- Reject Option -->
                    <div class="response-option response-option-reject">
                        <div class="response-option-header">
                            <span class="option-icon">✕</span>
                            <h3>REJECT REVISION REQUEST</h3>
                        </div>
                        <p>If the request is unreasonable or outside the original scope, you can reject it with a
                            reason.</p>

                        <form method="POST" action="" class="reject-form">
                            <input type="hidden" name="action" value="reject">

                            <div
                                class="form-group <?php echo isset($errors['rejection_reason']) ? 'has-error' : ''; ?>">
                                <label for="rejection_reason">Reason for rejection <span
                                        class="required">(required)</span></label>
                                <textarea name="rejection_reason" id="rejection_reason" rows="4" minlength="50"
                                    maxlength="500"
                                    placeholder="Explain why you are rejecting this revision request..."><?php echo htmlspecialchars($rejection_reason); ?></textarea>
                                <span class="field-hint">50-500 characters</span>
                                <?php if (isset($errors['rejection_reason'])): ?>
                                    <span
                                        class="field-error"><?php echo htmlspecialchars($errors['rejection_reason']); ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="rejection-examples">
                                <p><strong>Examples:</strong></p>
                                <ul>
                                    <li>Request outside original scope</li>
                                    <li>Work matches agreed specifications</li>
                                    <li>Additional work requires new order</li>
                                </ul>
                            </div>

                            <div class="reject-form-actions">
                                <button type="submit" class="btn btn-danger">Submit Rejection</button>
                            </div>
                        </form>
                    </div>

                </div>

                <div class="form-actions">
                    <a href="order-details.php?id=<?php echo urlencode($order_id); ?>"
                        class="btn btn-secondary">Cancel</a>
                </div>
            </div>
        </main>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>

</html>