<?php
require_once 'includes/init.php';

// Require login
if (!is_logged_in()) {
    set_flash_message('Please login to upload delivery.', 'warning');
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

// Only freelancers can upload deliveries
if ($role !== 'Freelancer') {
    set_flash_message('Only freelancers can upload deliveries.', 'error');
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

// Validate order exists and user is the freelancer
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

// Check if order status allows delivery
if (!in_array($order['status'], ['In Progress', 'Revision Requested'])) {
    set_flash_message('Delivery can only be uploaded for orders that are "In Progress" or "Revision Requested". Current status: ' . $order['status'], 'error');
    header('Location: order-details.php?id=' . urlencode($order_id));
    exit;
}

$errors = [];
$delivery_message = '';
$delivery_notes = '';

// File upload settings
$max_file_size = 50 * 1024 * 1024; // 50MB
$min_files = 1;
$max_files = 5;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate delivery message (required, 50-500 chars)
    $delivery_message = isset($_POST['delivery_message']) ? trim($_POST['delivery_message']) : '';
    if (empty($delivery_message)) {
        $errors['delivery_message'] = 'Delivery message is required.';
    } elseif (mb_strlen($delivery_message) < 50) {
        $errors['delivery_message'] = 'Delivery message must be at least 50 characters.';
    } elseif (mb_strlen($delivery_message) > 500) {
        $errors['delivery_message'] = 'Delivery message must not exceed 500 characters.';
    }

    // Validate optional notes (up to 500 chars)
    $delivery_notes = isset($_POST['delivery_notes']) ? trim($_POST['delivery_notes']) : '';
    if (!empty($delivery_notes) && mb_strlen($delivery_notes) > 500) {
        $errors['delivery_notes'] = 'Additional notes must not exceed 500 characters.';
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
            // Validate each file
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
            for ($i = 0; $i < count($_FILES['delivery_files']['name']); $i++) {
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

                $upload_res = upload_file_generic($single_file, 'orders', $order_id . '/deliverables', 'deliverable', 50 * 1024 * 1024);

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

            // Update order status to Delivered
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET status = 'Delivered',
                    deliverable_notes = :notes
                WHERE order_id = :order_id
            ");
            $stmt->execute([
                ':order_id' => $order_id,
                ':notes' => $delivery_message . ($delivery_notes ? "\n\nNotes: " . $delivery_notes : '')
            ]);

            // If this was a revision response, update the revision request
            if ($order['status'] === 'Revision Requested') {
                $stmt = $pdo->prepare("
                    UPDATE revision_requests 
                    SET request_status = 'Accepted',
                        response_date = NOW(),
                        freelancer_response = :response
                    WHERE order_id = :order_id AND request_status = 'Pending'
                    ORDER BY request_date DESC
                    LIMIT 1
                ");
                $stmt->execute([
                    ':order_id' => $order_id,
                    ':response' => 'Revision accepted. New delivery uploaded.'
                ]);
            }

            $pdo->commit();

            set_flash_message('Delivery uploaded successfully! The client has been notified.', 'success');
            header('Location: order-details.php?id=' . urlencode($order_id));
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors['system'] = 'An error occurred while uploading delivery. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Delivery - Order #<?php echo htmlspecialchars($order_id); ?> - GitLancerHub</title>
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
                <span class="breadcrumb-current">Upload Delivery</span>
            </nav>

            <h1>Upload Delivery</h1>

            <div class="delivery-upload-container">
                <!-- Order Info Summary -->
                <div class="order-summary-card compact">
                    <div class="order-summary-header">
                        <span class="order-id">#<?php echo htmlspecialchars($order_id); ?></span>
                        <span
                            class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order['status'])); ?>">
                            <?php echo htmlspecialchars($order['status']); ?>
                        </span>
                    </div>
                    <h3><?php echo htmlspecialchars($order['service_title']); ?></h3>
                    <p class="client-info">Client:
                        <?php echo htmlspecialchars($order['client_first_name'] . ' ' . $order['client_last_name']); ?>
                    </p>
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

                <!-- Upload Form -->
                <form method="POST" action="" enctype="multipart/form-data" class="delivery-form">
                    <div class="form-section">
                        <h3 class="form-section-title">Delivery Information</h3>

                        <div class="form-group <?php echo isset($errors['delivery_message']) ? 'has-error' : ''; ?>">
                            <label for="delivery_message">Delivery Message <span class="required">*</span></label>
                            <textarea name="delivery_message" id="delivery_message" rows="5" minlength="50"
                                maxlength="500" required
                                placeholder="Describe what you've delivered and any important information the client should know..."><?php echo htmlspecialchars($delivery_message); ?></textarea>
                            <span class="field-hint">50-500 characters required</span>
                            <?php if (isset($errors['delivery_message'])): ?>
                                <span
                                    class="field-error"><?php echo htmlspecialchars($errors['delivery_message']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group <?php echo isset($errors['delivery_notes']) ? 'has-error' : ''; ?>">
                            <label for="delivery_notes">Additional Notes (Optional)</label>
                            <textarea name="delivery_notes" id="delivery_notes" rows="3" maxlength="500"
                                placeholder="Any additional notes or instructions for the client..."><?php echo htmlspecialchars($delivery_notes); ?></textarea>
                            <span class="field-hint">Maximum 500 characters</span>
                            <?php if (isset($errors['delivery_notes'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['delivery_notes']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3 class="form-section-title">Delivery Files</h3>

                        <div class="form-group <?php echo isset($errors['files']) ? 'has-error' : ''; ?>">
                            <label for="delivery_files">Upload Files <span class="required">*</span></label>
                            <div class="file-upload-area">
                                <input type="file" name="delivery_files[]" id="delivery_files" multiple required
                                    class="file-input">
                                <div class="file-upload-placeholder">
                                    <span class="upload-icon">📁</span>
                                    <span class="upload-text">Click to select files or drag and drop</span>
                                    <span class="upload-hint">1-5 files, max 50MB each, any format</span>
                                </div>
                            </div>
                            <?php if (isset($errors['files'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['files']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="file-requirements">
                            <h4>File Requirements:</h4>
                            <ul>
                                <li>Minimum 1 file, maximum 5 files</li>
                                <li>Maximum file size: 50MB per file</li>
                                <li>Any file format accepted</li>
                            </ul>
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="order-details.php?id=<?php echo urlencode($order_id); ?>"
                            class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Upload Delivery</button>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>

</html>