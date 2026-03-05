<?php
require_once 'includes/init.php';

// step 1: access control - clients only
$role = current_role();
if (!is_logged_in()) {
    set_flash_message('Please login to checkout.', 'warning');
    header('Location: login.php?redirect=' . urlencode('cart.php'));
    exit;
}

// Allow Clients, and allow Freelancers when they are acting as buyers
// but prevent Freelancers from checking out services they own.
$user_id = current_user_id();
if ($role === 'Client') {
    // allowed
} elseif ($role === 'Freelancer') {
    // Cart must be checked below for owner conflicts; pre-check here as well
    if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
        set_flash_message('Your cart is empty. Please add services before checkout.', 'error');
        header('Location: browse-services.php');
        exit;
    }
 
    foreach ($_SESSION['cart'] as $service) {
        if (method_exists($service, 'getFreelancerId') && $service->getFreelancerId() == $user_id) {
            set_flash_message('You cannot purchase your own service. Remove it from the cart to continue.', 'error');
            header('Location: cart.php');
            exit;
        }
    }
} else {
    set_flash_message('Only clients or freelancers can place orders.', 'error');
    header('Location: index.php');
    exit;
}

// step 2: validate cart is not empty
if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    set_flash_message('Your cart is empty. Please add services before checkout.', 'error');
    header('Location: browse-services.php');
    exit;
}

// step 3: verify all services are still active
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

// remove inactive services
if (!empty($services_to_remove)) {
    foreach ($services_to_remove as $sid => $title) {
        unset($_SESSION['cart'][$sid]);
        set_flash_message("Service '" . htmlspecialchars($title) . "' is no longer available and has been removed.", 'warning');
    }
    
    if (empty($_SESSION['cart'])) {
        set_flash_message('All services in your cart are no longer available.', 'error');
        header('Location: browse-services.php');
        exit;
    }
    
    header('Location: checkout.php');
    exit;
}

// step 4: initialize checkout session
if (!isset($_SESSION['checkout'])) {
    $_SESSION['checkout'] = [
        'step' => 1,
        'requirements' => [],
        'payment' => [],
        'files' => []
    ];
}

// Current step (default to 1)
$current_step = isset($_GET['step']) ? (int)$_GET['step'] : ($_SESSION['checkout']['step'] ?? 1);
$current_step = max(1, min(3, $current_step));

// step 5: initialize variables
$errors = [];
$payment_methods = ['Credit Card', 'PayPal', 'Bank Transfer'];
$allowed_file_types = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain', 'application/zip', 'application/x-zip-compressed', 'image/jpeg', 'image/png'];
$allowed_extensions = ['pdf', 'doc', 'docx', 'txt', 'zip', 'jpg', 'jpeg', 'png'];
$max_file_size = 10 * 1024 * 1024; // 10MB
$max_files_per_service = 3;

// Calculate totals
$cart_subtotal = 0;
$cart_fees = 0;
$service_count = count($_SESSION['cart']);
foreach ($_SESSION['cart'] as $service) {
    $cart_subtotal += $service->getPrice();
    $cart_fees += $service->calculateServiceFee();
}
$cart_total = $cart_subtotal + $cart_fees;

// handle navigation between steps
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // step 1 submission: service requirements
    if (isset($_POST['submit_step1'])) {
        $all_valid = true;
        
        foreach ($_SESSION['cart'] as $service_id => $service) {
            // Service Requirements (required, 50-1000 chars)
            $req_field = 'requirements_' . $service_id;
            $requirements = isset($_POST[$req_field]) ? trim($_POST[$req_field]) : '';
            $_SESSION['checkout']['requirements'][$service_id]['requirements'] = $requirements;
            
            if (empty($requirements)) {
                $errors[$req_field] = 'Service requirements are required for "' . htmlspecialchars($service->getTitle()) . '".';
                $all_valid = false;
            } elseif (mb_strlen($requirements) < 50) {
                $errors[$req_field] = 'Requirements must be at least 50 characters for "' . htmlspecialchars($service->getTitle()) . '".';
                $all_valid = false;
            } elseif (mb_strlen($requirements) > 1000) {
                $errors[$req_field] = 'Requirements must not exceed 1000 characters for "' . htmlspecialchars($service->getTitle()) . '".';
                $all_valid = false;
            }
            
            // Special Instructions (optional, up to 500 chars)
            $inst_field = 'instructions_' . $service_id;
            $instructions = isset($_POST[$inst_field]) ? trim($_POST[$inst_field]) : '';
            $_SESSION['checkout']['requirements'][$service_id]['instructions'] = $instructions;
            
            if (!empty($instructions) && mb_strlen($instructions) > 500) {
                $errors[$inst_field] = 'Special instructions must not exceed 500 characters for "' . htmlspecialchars($service->getTitle()) . '".';
                $all_valid = false;
            }
            
            // Preferred Deadline (optional, must be >= delivery time from today)
            $deadline_field = 'deadline_' . $service_id;
            $deadline = isset($_POST[$deadline_field]) ? trim($_POST[$deadline_field]) : '';
            $_SESSION['checkout']['requirements'][$service_id]['deadline'] = $deadline;
            
            if (!empty($deadline)) {
                $deadline_date = strtotime($deadline);
                $min_delivery_date = strtotime('+' . $service->getDeliveryTime() . ' days');
                
                if ($deadline_date === false) {
                    $errors[$deadline_field] = 'Invalid date format for "' . htmlspecialchars($service->getTitle()) . '".';
                    $all_valid = false;
                } elseif ($deadline_date < $min_delivery_date) {
                    $errors[$deadline_field] = 'Deadline must be at least ' . $service->getDeliveryTime() . ' days from today for "' . htmlspecialchars($service->getTitle()) . '".';
                    $all_valid = false;
                }
            }
            
            // Handle file uploads (optional, up to 3 files, 10MB each)
            $file_field = 'files_' . $service_id;
            if (isset($_FILES[$file_field]) && !empty($_FILES[$file_field]['name'][0])) {
                $uploaded_files = [];
                $file_count = count($_FILES[$file_field]['name']);
                
                if ($file_count > $max_files_per_service) {
                    $errors[$file_field] = 'Maximum ' . $max_files_per_service . ' files allowed per service.';
                    $all_valid = false;
                } else {
                    for ($i = 0; $i < $file_count; $i++) {
                        if ($_FILES[$file_field]['error'][$i] === UPLOAD_ERR_OK) {
                            $file_name = $_FILES[$file_field]['name'][$i];
                            $file_size = $_FILES[$file_field]['size'][$i];
                            $file_tmp = $_FILES[$file_field]['tmp_name'][$i];
                            $file_type = $_FILES[$file_field]['type'][$i];
                            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                            
                            // Validate file size
                            if ($file_size > $max_file_size) {
                                $errors[$file_field] = 'File "' . htmlspecialchars($file_name) . '" exceeds 10MB limit.';
                                $all_valid = false;
                                continue;
                            }
                            
                            // Validate file type
                            if (!in_array($file_ext, $allowed_extensions)) {
                                $errors[$file_field] = 'File type "' . htmlspecialchars($file_ext) . '" not allowed. Allowed: PDF, DOC, DOCX, TXT, ZIP, JPG, PNG.';
                                $all_valid = false;
                                continue;
                            }
                            
                            // Store file info temporarily
                            $uploaded_files[] = [
                                'name' => $file_name,
                                'size' => $file_size,
                                'tmp_name' => $file_tmp,
                                'type' => $file_type,
                                'ext' => $file_ext
                            ];
                        }
                    }
                }
                
                // Move files to temp directory
                if (!empty($uploaded_files)) {
                    $temp_dir = 'uploads/tmp/checkout_' . session_id() . '_' . $service_id;
                    if (!is_dir($temp_dir)) {
                        mkdir($temp_dir, 0755, true);
                    }
                    
                    $_SESSION['checkout']['files'][$service_id] = [];
                    foreach ($uploaded_files as $file) {
                        $new_name = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
                        $dest_path = $temp_dir . '/' . $new_name;
                        
                        if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                            $_SESSION['checkout']['files'][$service_id][] = [
                                'original_name' => $file['name'],
                                'stored_name' => $new_name,
                                'path' => $dest_path,
                                'size' => $file['size'],
                                'type' => $file['type'],
                                'ext' => $file['ext']
                            ];
                        }
                    }
                }
            }
        }
        
        if ($all_valid) {
            $_SESSION['checkout']['step'] = 2;
            header('Location: checkout.php?step=2');
            exit;
        }
        
        $current_step = 1;
    }
    
    // step 2 submission: payment information
    elseif (isset($_POST['submit_step2'])) {
        // Payment Method
        $payment_method = isset($_POST['payment_method']) ? trim($_POST['payment_method']) : '';
        $_SESSION['checkout']['payment']['method'] = $payment_method;
        
        if (empty($payment_method) || !in_array($payment_method, $payment_methods)) {
            $errors['payment_method'] = 'Please select a valid payment method.';
        }
        
        // Credit Card fields (only if Credit Card selected)
        if ($payment_method === 'Credit Card') {
            // Card Number (16 digits)
            $card_number = isset($_POST['card_number']) ? preg_replace('/\D/', '', $_POST['card_number']) : '';
            $_SESSION['checkout']['payment']['card_number_masked'] = str_repeat('*', 12) . substr($card_number, -4);
            
            if (empty($card_number)) {
                $errors['card_number'] = 'Card number is required.';
            } elseif (strlen($card_number) !== 16) {
                $errors['card_number'] = 'Card number must be 16 digits.';
            }
            
            // Cardholder Name (2-100 alphabetic chars)
            $card_name = isset($_POST['card_name']) ? trim($_POST['card_name']) : '';
            $_SESSION['checkout']['payment']['card_name'] = $card_name;
            
            if (empty($card_name)) {
                $errors['card_name'] = 'Cardholder name is required.';
            } elseif (!preg_match('/^[a-zA-Z\s]{2,100}$/', $card_name)) {
                $errors['card_name'] = 'Cardholder name must be 2-100 alphabetic characters.';
            }
            
            // Expiration Date (MM/YY, must be future)
            $card_expiry = isset($_POST['card_expiry']) ? trim($_POST['card_expiry']) : '';
            $_SESSION['checkout']['payment']['card_expiry'] = $card_expiry;
            
            if (empty($card_expiry)) {
                $errors['card_expiry'] = 'Expiration date is required.';
            } elseif (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $card_expiry, $matches)) {
                $errors['card_expiry'] = 'Invalid expiration date format (MM/YY).';
            } else {
                $exp_month = (int)$matches[1];
                $exp_year = 2000 + (int)$matches[2];
                $exp_date = mktime(0, 0, 0, $exp_month + 1, 0, $exp_year);
                if ($exp_date < time()) {
                    $errors['card_expiry'] = 'Card has expired.';
                }
            }
            
            // CVV (3 digits)
            $card_cvv = isset($_POST['card_cvv']) ? trim($_POST['card_cvv']) : '';
            // Don't store CVV in session for security
            
            if (empty($card_cvv)) {
                $errors['card_cvv'] = 'CVV is required.';
            } elseif (!preg_match('/^\d{3}$/', $card_cvv)) {
                $errors['card_cvv'] = 'CVV must be 3 digits.';
            }
        }
        
        // Billing Address
        $billing_fields = [
            'billing_address1' => ['label' => 'Address Line 1', 'required' => true, 'max' => 200],
            'billing_address2' => ['label' => 'Address Line 2', 'required' => false, 'max' => 200],
            'billing_city' => ['label' => 'City', 'required' => true, 'max' => 100],
            'billing_state' => ['label' => 'State/Province', 'required' => true, 'max' => 100],
            'billing_postal' => ['label' => 'Postal Code', 'required' => true, 'max' => 20],
            'billing_country' => ['label' => 'Country', 'required' => true, 'max' => 100]
        ];
        
        foreach ($billing_fields as $field => $rules) {
            $value = isset($_POST[$field]) ? trim($_POST[$field]) : '';
            $_SESSION['checkout']['payment'][$field] = $value;
            
            if ($rules['required'] && empty($value)) {
                $errors[$field] = $rules['label'] . ' is required.';
            } elseif (!empty($value) && mb_strlen($value) > $rules['max']) {
                $errors[$field] = $rules['label'] . ' must not exceed ' . $rules['max'] . ' characters.';
            }
        }
        
        if (empty($errors)) {
            $_SESSION['checkout']['step'] = 3;
            header('Location: checkout.php?step=3');
            exit;
        }
        
        $current_step = 2;
    }
    
    // step 3 submission: place order
    elseif (isset($_POST['place_order'])) {
        // validate terms agreement
        if (!isset($_POST['agree_terms']) || $_POST['agree_terms'] !== '1') {
            $errors['agree_terms'] = 'You must agree to the Terms of Service and Privacy Policy.';
        }
        
        // verify all requirements are filled
        foreach ($_SESSION['cart'] as $service_id => $service) {
            if (empty($_SESSION['checkout']['requirements'][$service_id]['requirements'])) {
                $errors['requirements'] = 'Missing requirements for some services. Please go back and complete.';
                break;
            }
        }
        
        // verify payment info
        if (empty($_SESSION['checkout']['payment']['method'])) {
            $errors['payment'] = 'Payment information is incomplete. Please go back and complete.';
        }
        
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                
                $client_id = current_user_id();
                $order_ids = [];
                $transaction_id = 'TXN' . time() . str_pad(random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                // insert each service as a order
                foreach ($_SESSION['cart'] as $service_id => $service) {
                    // Generate unique 10-digit order ID
                    do {
                        $order_id = str_pad(random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
                        $check_stmt = $pdo->prepare('SELECT order_id FROM orders WHERE order_id = :order_id');
                        $check_stmt->execute([':order_id' => $order_id]);
                    } while ($check_stmt->fetch());
                    
                    // get requirements data
                    $requirements = $_SESSION['checkout']['requirements'][$service_id]['requirements'] ?? '';
                    $instructions = $_SESSION['checkout']['requirements'][$service_id]['instructions'] ?? '';
                    $deadline = $_SESSION['checkout']['requirements'][$service_id]['deadline'] ?? null;
                    
                    // calculate expected delivery date
                    $delivery_days = $service->getDeliveryTime();
                    if (!empty($deadline)) {
                        $expected_delivery = date('Y-m-d', strtotime($deadline));
                    } else {
                        $expected_delivery = date('Y-m-d', strtotime("+{$delivery_days} days"));
                    }
                    
                    // combine requirements and instructions
                    $full_requirements = $requirements;
                    if (!empty($instructions)) {
                        $full_requirements .= "\n\n--- Special Instructions ---\n" . $instructions;
                    }
                    
                    // insert order
                    $insert_stmt = $pdo->prepare('
                        INSERT INTO orders (
                            order_id, client_id, freelancer_id, service_id, service_title,
                            price, delivery_time, revisions_included, requirements,
                            status, payment_method, order_date, expected_delivery
                        ) VALUES (
                            :order_id, :client_id, :freelancer_id, :service_id, :service_title,
                            :price, :delivery_time, :revisions_included, :requirements,
                            :status, :payment_method, NOW(), :expected_delivery
                        )
                    ');
                    
                    $insert_stmt->execute([
                        ':order_id' => $order_id,
                        ':client_id' => $client_id,
                        ':freelancer_id' => $service->getFreelancerId(),
                        ':service_id' => $service_id,
                        ':service_title' => $service->getTitle(),
                        ':price' => $service->getPrice(),
                        ':delivery_time' => $service->getDeliveryTime(),
                        ':revisions_included' => $service->getRevisionsIncluded(),
                        ':requirements' => $full_requirements,
                        ':status' => 'Pending',
                        ':payment_method' => $_SESSION['checkout']['payment']['method'],
                        ':expected_delivery' => $expected_delivery
                    ]);
                    
                    // Handle file uploads for this order
                    if (!empty($_SESSION['checkout']['files'][$service_id])) {
                        $order_files_dir = 'uploads/orders/' . $order_id . '/requirements';
                        if (!is_dir($order_files_dir)) {
                            mkdir($order_files_dir, 0755, true);
                        }
                        
                        foreach ($_SESSION['checkout']['files'][$service_id] as $file) {
                            $new_path = $order_files_dir . '/' . $file['stored_name'];
                            
                            // Move from temp to permanent location
                            if (file_exists($file['path'])) {
                                rename($file['path'], $new_path);
                                
                                // Insert file record
                                $file_stmt = $pdo->prepare('
                                    INSERT INTO file_attachments (
                                        order_id, file_path, original_filename, file_size, file_type, upload_timestamp
                                    ) VALUES (
                                        :order_id, :file_path, :original_filename, :file_size, :file_type, NOW()
                                    )
                                ');
                                $file_stmt->execute([
                                    ':order_id' => $order_id,
                                    ':file_path' => $new_path,
                                    ':original_filename' => $file['original_name'],
                                    ':file_size' => $file['size'],
                                    ':file_type' => 'requirement'
                                ]);
                            }
                        }
                    }
                    
                    $order_ids[] = [
                        'order_id' => $order_id,
                        'service_title' => $service->getTitle(),
                        'freelancer_name' => $service->getFreelancerName(),
                        'freelancer_id' => $service->getFreelancerId(),
                        'price' => $service->getPrice(),
                        'fee' => $service->calculateServiceFee(),
                        'total' => $service->getTotalWithFee(),
                        'expected_delivery' => $expected_delivery
                    ];
                }
                
                $pdo->commit();
                
                // Store order IDs for success page
                $_SESSION['placed_orders'] = $order_ids;
                $_SESSION['transaction_id'] = $transaction_id;
                
                // Clean up temp files
                foreach ($_SESSION['cart'] as $service_id => $service) {
                    $temp_dir = 'uploads/tmp/checkout_' . session_id() . '_' . $service_id;
                    if (is_dir($temp_dir)) {
                        array_map('unlink', glob("$temp_dir/*"));
                        rmdir($temp_dir);
                    }
                }
                
                // Clear cart and checkout session (UC9.4 requirement)
                $_SESSION['cart'] = [];
                unset($_SESSION['checkout']);
                
                // Redirect to success page
                header('Location: order-success.php');
                exit;
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                $errors['database'] = 'An error occurred while placing your order. Please try again.';
                error_log('Checkout error: ' . $e->getMessage());
            }
        }
        
        $current_step = 3;
    }
    
    // navigation: back buttons
    elseif (isset($_POST['back_to_step1'])) {
        $_SESSION['checkout']['step'] = 1;
        header('Location: checkout.php?step=1');
        exit;
    }
    elseif (isset($_POST['back_to_step2'])) {
        $_SESSION['checkout']['step'] = 2;
        header('Location: checkout.php?step=2');
        exit;
    }
    elseif (isset($_POST['edit_cart'])) {
        header('Location: cart.php');
        exit;
    }
}

// Get flash message
$flash = get_flash_message();

// Get saved form data
$saved_requirements = $_SESSION['checkout']['requirements'] ?? [];
$saved_payment = $_SESSION['checkout']['payment'] ?? [];
$saved_files = $_SESSION['checkout']['files'] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Step <?php echo $current_step; ?> - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <h1>Checkout</h1>
            
            <!-- Progress Breadcrumb -->
            <nav class="checkout-progress" aria-label="Checkout progress">
                <!-- step 1 -->
                <?php if ($current_step > 1): ?>
                <button type="submit" form="checkout-form" name="back_to_step1" class="checkout-progress-step completed" title="Go back to Step 1">
                    <span class="step-number"></span>
                    <span class="step-label">Service Requirements</span>
                </button>
                <?php else: ?>
                <div class="checkout-progress-step <?php echo $current_step >= 1 ? 'active' : ''; ?>">
                    <span class="step-number">1</span>
                    <span class="step-label">Service Requirements</span>
                </div>
                <?php endif; ?>
                
                <div class="checkout-progress-line <?php echo $current_step > 1 ? 'active' : ''; ?>"></div>
                
                <?php if ($current_step > 2): ?>
                <button type="submit" form="checkout-form" name="back_to_step2" class="checkout-progress-step completed" title="Go back to Step 2">
                    <span class="step-number"></span>
                    <span class="step-label">Payment Information</span>
                </button>
                <?php elseif ($current_step == 2): ?>
                <div class="checkout-progress-step active">
                    <span class="step-number">2</span>
                    <span class="step-label">Payment Information</span>
                </div>
                <?php else: ?>
                <div class="checkout-progress-step">
                    <span class="step-number">2</span>
                    <span class="step-label">Payment Information</span>
                </div>
                <?php endif; ?>
                
                <div class="checkout-progress-line <?php echo $current_step > 2 ? 'active' : ''; ?>"></div>
                
                <div class="checkout-progress-step <?php echo $current_step >= 3 ? 'active' : ''; ?>">
                    <span class="step-number">3</span>
                    <span class="step-label">Review & Confirm</span>
                </div>
            </nav>
            
            <!-- Flash Messages -->
            <?php if ($flash): ?>
                <div class="message-<?php echo htmlspecialchars($flash['type']); ?>">
                    <p><?php echo htmlspecialchars($flash['message']); ?></p>
                </div>
            <?php endif; ?>
            
            <!-- Error Summary -->
            <?php if (!empty($errors)): ?>
                <div class="error-summary">
                    <p><strong>Please fix the following errors:</strong></p>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <!-- step 1: service requirements -->
            <?php if ($current_step === 1): ?>
            <form method="POST" action="" enctype="multipart/form-data" class="checkout-form">
                <div class="checkout-step-content">
                    <div class="checkout-step-header">
                        <h2>Step 1: Service Requirements</h2>
                        <p>Provide detailed requirements for each service to help freelancers deliver exactly what you need.</p>
                    </div>
                    
                    <?php foreach ($_SESSION['cart'] as $service_id => $service): ?>
                        <div class="checkout-service-card">
                            <div class="checkout-service-header">
                                <div class="checkout-service-thumb">
                                    <?php $img_path = $service->getMainImagePath(); ?>
                                    <!-- display service image -->
                                    <?php if (!empty($img_path) && file_exists($img_path)): ?>
                                        <img src="<?php echo htmlspecialchars($img_path); ?>" alt="<?php echo htmlspecialchars($service->getTitle()); ?>">
                                    <?php else: ?>
                                        <div class="thumb-placeholder">📷</div>
                                    <?php endif; ?>
                                </div>
                                <div class="checkout-service-info">
                                    <h3 class="checkout-service-title"><?php echo htmlspecialchars($service->getTitle()); ?></h3>
                                    <p class="checkout-service-meta">
                                        by <?php echo htmlspecialchars($service->getFreelancerName()); ?>
                                        <span class="meta-sep">•</span>
                                        <?php echo htmlspecialchars($service->getFormattedDelivery()); ?> delivery
                                    </p>
                                </div>
                                <div class="checkout-service-price">
                                    <?php echo htmlspecialchars($service->getFormattedPrice()); ?>
                                </div>
                            </div>
                            
                            <div class="checkout-service-fields">
                                <!-- Service Requirements (Required) -->
                                <div class="form-group">
                                    <label for="requirements_<?php echo $service_id; ?>" class="form-label">
                                        Service Requirements <span class="required">*</span>
                                    </label>
                                    <textarea 
                                        id="requirements_<?php echo $service_id; ?>"
                                        name="requirements_<?php echo $service_id; ?>"
                                        class="form-control <?php echo isset($errors['requirements_' . $service_id]) ? 'error' : ''; ?>"
                                        rows="4"
                                        placeholder="Describe what you need in detail. Include specifications, preferences, examples, and any references..."
                                        required
                                    ><?php echo htmlspecialchars($saved_requirements[$service_id]['requirements'] ?? ''); ?></textarea>
                                    <div class="field-hint">Required. 50-1000 characters.</div>
                                    <?php if (isset($errors['requirements_' . $service_id])): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($errors['requirements_' . $service_id]); ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Special Instructions (Optional) -->
                                <div class="form-group">
                                    <label for="instructions_<?php echo $service_id; ?>" class="form-label">
                                        Special Instructions <span class="optional-label">(Optional)</span>
                                    </label>
                                    <textarea 
                                        id="instructions_<?php echo $service_id; ?>"
                                        name="instructions_<?php echo $service_id; ?>"
                                        class="form-control <?php echo isset($errors['instructions_' . $service_id]) ? 'error' : ''; ?>"
                                        rows="2"
                                        placeholder="Any special instructions, communication preferences, or additional notes..."
                                    ><?php echo htmlspecialchars($saved_requirements[$service_id]['instructions'] ?? ''); ?></textarea>
                                    <div class="field-hint">Optional. Up to 500 characters.</div>
                                    <?php if (isset($errors['instructions_' . $service_id])): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($errors['instructions_' . $service_id]); ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="form-row">
                                    <!-- Preferred Deadline (Optional) -->
                                    <div class="form-group form-group-half">
                                        <label for="deadline_<?php echo $service_id; ?>" class="form-label">
                                            Preferred Deadline <span class="optional-label">(Optional)</span>
                                        </label>
                                        <input 
                                            type="date" 
                                            id="deadline_<?php echo $service_id; ?>"
                                            name="deadline_<?php echo $service_id; ?>"
                                            class="form-control <?php echo isset($errors['deadline_' . $service_id]) ? 'error' : ''; ?>"
                                            min="<?php echo date('Y-m-d', strtotime('+' . $service->getDeliveryTime() . ' days')); ?>"
                                            value="<?php echo htmlspecialchars($saved_requirements[$service_id]['deadline'] ?? ''); ?>"
                                        >
                                        <div class="field-hint">Must be at least <?php echo $service->getDeliveryTime(); ?> days from today.</div>
                                        <?php if (isset($errors['deadline_' . $service_id])): ?>
                                            <span class="field-error"><?php echo htmlspecialchars($errors['deadline_' . $service_id]); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Requirement Files (Optional) -->
                                    <div class="form-group form-group-half">
                                        <label for="files_<?php echo $service_id; ?>" class="form-label">
                                            Requirement Files <span class="optional-label">(Optional)</span>
                                        </label>
                                        <input 
                                            type="file" 
                                            id="files_<?php echo $service_id; ?>"
                                            name="files_<?php echo $service_id; ?>[]"
                                            class="form-control-file"
                                            multiple
                                            accept=".pdf,.doc,.docx,.txt,.zip,.jpg,.jpeg,.png"
                                        >
                                        <div class="field-hint">Up to 3 files, 10MB each. PDF, DOC, DOCX, TXT, ZIP, JPG, PNG.</div>
                                        <?php if (isset($errors['files_' . $service_id])): ?>
                                            <span class="field-error"><?php echo htmlspecialchars($errors['files_' . $service_id]); ?></span>
                                        <?php endif; ?>
                                        
                                        <!-- Show previously uploaded files -->
                                        <?php if (!empty($saved_files[$service_id])): ?>
                                            <div class="uploaded-files-list">
                                                <p class="uploaded-files-label">Previously uploaded:</p>
                                                <?php foreach ($saved_files[$service_id] as $file): ?>
                                                    <div class="uploaded-file-item">
                                                        <span class="file-icon">📄</span>
                                                        <span class="file-name"><?php echo htmlspecialchars($file['original_name']); ?></span>
                                                        <span class="file-size">(<?php echo number_format($file['size'] / 1024, 1); ?> KB)</span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <div class="checkout-step-actions">
                        <button type="submit" name="edit_cart" class="btn btn-secondary">
                            ← Edit Cart
                        </button>
                        <button type="submit" name="submit_step1" class="btn btn-primary">
                            Continue to Payment →
                        </button>
                    </div>
                </div>
            </form>
            <?php endif; ?>
            
            <!-- step 2: payment information -->
            <?php if ($current_step === 2): ?>
            <form method="POST" action="" class="checkout-form">
                <div class="checkout-step-content">
                    <div class="checkout-step-header">
                        <h2>Step 2: Payment Information</h2>
                        <p>Enter your payment details. This is a simulation - no real payment will be processed.</p>
                    </div>
                    
                    <!-- Payment Method Selection -->
                    <div class="checkout-payment-section">
                        <h3 class="section-subtitle">Payment Method</h3>
                        <div class="payment-methods">
                            <?php foreach ($payment_methods as $method): ?>
                                <label class="payment-option <?php echo ($saved_payment['method'] ?? 'Credit Card') === $method ? 'selected' : ''; ?>">
                                    <input type="radio" 
                                           name="payment_method" 
                                           value="<?php echo htmlspecialchars($method); ?>"
                                           <?php echo ($saved_payment['method'] ?? 'Credit Card') === $method ? 'checked' : ''; ?>>
                                    <span class="payment-option-icon">
                                        <?php if ($method === 'Credit Card'): ?>
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                                                <line x1="1" y1="10" x2="23" y2="10"></line>
                                            </svg>
                                        <?php elseif ($method === 'PayPal'): ?>
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                                <path d="M7.076 21.337H2.47a.641.641 0 0 1-.633-.74L4.944 3.72a.771.771 0 0 1 .762-.648h6.751c2.237 0 3.872.519 4.854 1.543 1.016 1.062 1.267 2.386.747 3.935-.55 1.537-1.528 2.668-2.917 3.372-1.392.706-3.108 1.065-5.103 1.065H8.127a.938.938 0 0 0-.926.79l-.909 5.75a.614.614 0 0 1-.608.52l-.608.07z"/>
                                            </svg>
                                        <?php else: ?>
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                                <line x1="3" y1="9" x2="21" y2="9"></line>
                                                <line x1="9" y1="21" x2="9" y2="9"></line>
                                            </svg>
                                        <?php endif; ?>
                                    </span>
                                    <span class="payment-option-label"><?php echo htmlspecialchars($method); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if (isset($errors['payment_method'])): ?>
                            <span class="field-error"><?php echo htmlspecialchars($errors['payment_method']); ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Credit Card Fields (shown for all methods, validated server-side) -->
                    <div id="credit-card-fields" class="checkout-payment-section credit-card-section">
                        <h3 class="section-subtitle">Card Details <span class="conditional-note">(Required only for Credit Card payment)</span></h3>
                        <div class="form-row">
                            <div class="form-group form-group-half">
                                <label for="card_number" class="form-label">Card Number <span class="required">*</span></label>
                                <input type="text" 
                                       id="card_number" 
                                       name="card_number" 
                                       class="form-control <?php echo isset($errors['card_number']) ? 'error' : ''; ?>"
                                       placeholder="1234 5678 9012 3456"
                                       maxlength="19"
                                       autocomplete="cc-number">
                                <?php if (isset($errors['card_number'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['card_number']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="form-group form-group-half">
                                <label for="card_name" class="form-label">Cardholder Name <span class="required">*</span></label>
                                <input type="text" 
                                       id="card_name" 
                                       name="card_name" 
                                       class="form-control <?php echo isset($errors['card_name']) ? 'error' : ''; ?>"
                                       placeholder="John Doe"
                                       value="<?php echo htmlspecialchars($saved_payment['card_name'] ?? ''); ?>"
                                       autocomplete="cc-name">
                                <?php if (isset($errors['card_name'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['card_name']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group form-group-third">
                                <label for="card_expiry" class="form-label">Expiration <span class="required">*</span></label>
                                <input type="text" 
                                       id="card_expiry" 
                                       name="card_expiry" 
                                       class="form-control <?php echo isset($errors['card_expiry']) ? 'error' : ''; ?>"
                                       placeholder="MM/YY"
                                       maxlength="5"
                                       value="<?php echo htmlspecialchars($saved_payment['card_expiry'] ?? ''); ?>"
                                       autocomplete="cc-exp">
                                <?php if (isset($errors['card_expiry'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['card_expiry']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="form-group form-group-third">
                                <label for="card_cvv" class="form-label">CVV <span class="required">*</span></label>
                                <input type="text" 
                                       id="card_cvv" 
                                       name="card_cvv" 
                                       class="form-control <?php echo isset($errors['card_cvv']) ? 'error' : ''; ?>"
                                       placeholder="123"
                                       maxlength="3"
                                       autocomplete="cc-csc">
                                <?php if (isset($errors['card_cvv'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['card_cvv']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <p class="security-note">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                            Your card details are secure. This is a simulation - no real payment will be processed.
                        </p>
                    </div>
                    
                    <!-- Billing Address -->
                    <div class="checkout-payment-section">
                        <h3 class="section-subtitle">Billing Address</h3>
                        <div class="form-group">
                            <label for="billing_address1" class="form-label">Address Line 1 <span class="required">*</span></label>
                            <input type="text" 
                                   id="billing_address1" 
                                   name="billing_address1" 
                                   class="form-control <?php echo isset($errors['billing_address1']) ? 'error' : ''; ?>"
                                   placeholder="123 Main Street"
                                   value="<?php echo htmlspecialchars($saved_payment['billing_address1'] ?? ''); ?>">
                            <?php if (isset($errors['billing_address1'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['billing_address1']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="billing_address2" class="form-label">Address Line 2 <span class="optional-label">(Optional)</span></label>
                            <input type="text" 
                                   id="billing_address2" 
                                   name="billing_address2" 
                                   class="form-control"
                                   placeholder="Apt, Suite, Unit, etc."
                                   value="<?php echo htmlspecialchars($saved_payment['billing_address2'] ?? ''); ?>">
                        </div>
                        <div class="form-row">
                            <div class="form-group form-group-half">
                                <label for="billing_city" class="form-label">City <span class="required">*</span></label>
                                <input type="text" 
                                       id="billing_city" 
                                       name="billing_city" 
                                       class="form-control <?php echo isset($errors['billing_city']) ? 'error' : ''; ?>"
                                       value="<?php echo htmlspecialchars($saved_payment['billing_city'] ?? ''); ?>">
                                <?php if (isset($errors['billing_city'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['billing_city']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="form-group form-group-half">
                                <label for="billing_state" class="form-label">State/Province <span class="required">*</span></label>
                                <input type="text" 
                                       id="billing_state" 
                                       name="billing_state" 
                                       class="form-control <?php echo isset($errors['billing_state']) ? 'error' : ''; ?>"
                                       value="<?php echo htmlspecialchars($saved_payment['billing_state'] ?? ''); ?>">
                                <?php if (isset($errors['billing_state'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['billing_state']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group form-group-half">
                                <label for="billing_postal" class="form-label">Postal Code <span class="required">*</span></label>
                                <input type="text" 
                                       id="billing_postal" 
                                       name="billing_postal" 
                                       class="form-control <?php echo isset($errors['billing_postal']) ? 'error' : ''; ?>"
                                       value="<?php echo htmlspecialchars($saved_payment['billing_postal'] ?? ''); ?>">
                                <?php if (isset($errors['billing_postal'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['billing_postal']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="form-group form-group-half">
                                <label for="billing_country" class="form-label">Country <span class="required">*</span></label>
                                <input type="text" 
                                       id="billing_country" 
                                       name="billing_country" 
                                       class="form-control <?php echo isset($errors['billing_country']) ? 'error' : ''; ?>"
                                       value="<?php echo htmlspecialchars($saved_payment['billing_country'] ?? ''); ?>">
                                <?php if (isset($errors['billing_country'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['billing_country']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="checkout-step-actions">
                        <button type="submit" name="back_to_step1" class="btn btn-secondary">
                            Back
                        </button>
                        <button type="submit" name="submit_step2" class="btn btn-primary">
                            Continue to Review
                        </button>
                    </div>
                </div>
            </form>
            <?php endif; ?>
            
            <!-- step 3: review and confirmation -->
            <?php if ($current_step === 3): ?>
            <form method="POST" action="" class="checkout-form">
                <div class="checkout-review-layout">
                    <!-- Main Content (Left, 65%) -->
                    <div class="checkout-review-main">
                        <div class="checkout-step-header">
                            <h2>Step 3: Review & Confirm</h2>
                            <p>Review your order details before placing your order.</p>
                        </div>
                        
                        <!-- Service Requirements Review -->
                        <div class="review-section">
                            <div class="review-section-header">
                                <h3>Service Requirements</h3>
                                <button type="submit" name="back_to_step1" class="btn btn-link">Edit</button>
                            </div>
                            
                            <?php foreach ($_SESSION['cart'] as $service_id => $service): ?>
                                <div class="review-service-card">
                                    <div class="review-service-header expanded">
                                        <div class="review-service-info">
                                            <h4><?php echo htmlspecialchars($service->getTitle()); ?></h4>
                                            <p>by <a href="view-profile.php?id=<?php echo urlencode($service->getFreelancerId()); ?>" target="_blank"><?php echo htmlspecialchars($service->getFreelancerName()); ?></a></p>
                                        </div>
                                        <div class="review-service-price">
                                            <?php echo htmlspecialchars($service->getFormattedPrice()); ?>
                                        </div>
                                    </div>
                                    <div class="review-service-details expanded">
                                        <div class="review-detail-item">
                                            <span class="detail-label">Requirements:</span>
                                            <p class="detail-value"><?php echo nl2br(htmlspecialchars($saved_requirements[$service_id]['requirements'] ?? '')); ?></p>
                                        </div>
                                        <?php if (!empty($saved_requirements[$service_id]['instructions'])): ?>
                                            <div class="review-detail-item">
                                                <span class="detail-label">Special Instructions:</span>
                                                <p class="detail-value"><?php echo nl2br(htmlspecialchars($saved_requirements[$service_id]['instructions'])); ?></p>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($saved_requirements[$service_id]['deadline'])): ?>
                                            <div class="review-detail-item">
                                                <span class="detail-label">Preferred Deadline:</span>
                                                <p class="detail-value"><?php echo date('F j, Y', strtotime($saved_requirements[$service_id]['deadline'])); ?></p>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($saved_files[$service_id])): ?>
                                            <div class="review-detail-item">
                                                <span class="detail-label">Uploaded Files:</span>
                                                <div class="review-files-horizontal">
                                                    <?php foreach ($saved_files[$service_id] as $file): ?>
                                                        <div class="review-file-card">
                                                            <span class="file-icon">
                                                                <?php
                                                                $icon_svg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>';
                                                                if (in_array($file['ext'], ['jpg', 'jpeg', 'png'])) {
                                                                    $icon_svg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>';
                                                                } elseif ($file['ext'] === 'pdf') {
                                                                    $icon_svg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#dc3545" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>';
                                                                } elseif ($file['ext'] === 'zip') {
                                                                    $icon_svg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#ffc107" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>';
                                                                }
                                                                echo $icon_svg;
                                                                ?>
                                                            </span>
                                                            <div class="file-info">
                                                                <a href="#" class="file-name" title="<?php echo htmlspecialchars($file['original_name']); ?>"><?php echo htmlspecialchars($file['original_name']); ?></a>
                                                                <span class="file-meta">
                                                                    <?php echo number_format($file['size'] / 1024, 1); ?> KB
                                                                    <span class="file-date">• <?php echo isset($file['uploaded_at']) ? date('M j, Y', strtotime($file['uploaded_at'])) : date('M j, Y'); ?></span>
                                                                </span>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="review-detail-item">
                                                <span class="detail-label">Uploaded Files:</span>
                                                <div class="empty-files-state">
                                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                                        <polyline points="14 2 14 8 20 8"></polyline>
                                                    </svg>
                                                    <span>No files uploaded</span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Payment Information Review -->
                        <div class="review-section">
                            <div class="review-section-header">
                                <h3>Payment Information</h3>
                                <button type="submit" name="back_to_step2" class="btn btn-link">Edit</button>
                            </div>
                            
                            <div class="review-payment-card">
                                <div class="review-detail-item">
                                    <span class="detail-label">Payment Method:</span>
                                    <p class="detail-value"><?php echo htmlspecialchars($saved_payment['method'] ?? ''); ?></p>
                                </div>
                                <?php if (($saved_payment['method'] ?? '') === 'Credit Card'): ?>
                                    <div class="review-detail-item">
                                        <span class="detail-label">Card:</span>
                                        <p class="detail-value"><?php echo htmlspecialchars($saved_payment['card_number_masked'] ?? ''); ?></p>
                                    </div>
                                    <div class="review-detail-item">
                                        <span class="detail-label">Cardholder:</span>
                                        <p class="detail-value"><?php echo htmlspecialchars($saved_payment['card_name'] ?? ''); ?></p>
                                    </div>
                                    <div class="review-detail-item">
                                        <span class="detail-label">Expires:</span>
                                        <p class="detail-value"><?php echo htmlspecialchars($saved_payment['card_expiry'] ?? ''); ?></p>
                                    </div>
                                <?php endif; ?>
                                <div class="review-detail-item">
                                    <span class="detail-label">Billing Address:</span>
                                    <p class="detail-value">
                                        <?php 
                                        $address_parts = [];
                                        if (!empty($saved_payment['billing_address1'])) $address_parts[] = $saved_payment['billing_address1'];
                                        if (!empty($saved_payment['billing_address2'])) $address_parts[] = $saved_payment['billing_address2'];
                                        if (!empty($saved_payment['billing_city'])) $address_parts[] = $saved_payment['billing_city'];
                                        if (!empty($saved_payment['billing_state'])) $address_parts[] = $saved_payment['billing_state'];
                                        if (!empty($saved_payment['billing_postal'])) $address_parts[] = $saved_payment['billing_postal'];
                                        if (!empty($saved_payment['billing_country'])) $address_parts[] = $saved_payment['billing_country'];
                                        echo htmlspecialchars(implode(', ', $address_parts));
                                        ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Terms Agreement -->
                        <div class="review-section">
                            <div class="terms-agreement <?php echo isset($errors['agree_terms']) ? 'has-error' : ''; ?>">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="agree_terms" value="1" id="agree_terms">
                                    <span class="checkbox-text">
                                        I agree to the <a href="terms.php" target="_blank">Terms of Service</a> 
                                        and <a href="privacy.php" target="_blank">Privacy Policy</a>. 
                                        I understand that payment is simulated for educational purposes.
                                    </span>
                                </label>
                                <?php if (isset($errors['agree_terms'])): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($errors['agree_terms']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="checkout-step-actions checkout-step-actions-mobile">
                            <a href="cart.php" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" name="back_to_step2" class="btn btn-secondary">
                                Edit Payment
                            </button>
                            <button type="submit" name="place_order" class="btn btn-success btn-place-order">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                                </svg>
                                Place Order
                            </button>
                        </div>
                    </div>
                    
                    <!-- Order Summary Sidebar (Right, 35%) -->
                    <aside class="checkout-review-sidebar">
                        <div class="order-summary-sticky">
                            <h2>Order Summary</h2>
                            <p class="order-count-note">You will place <strong><?php echo $service_count; ?> order<?php echo $service_count !== 1 ? 's' : ''; ?></strong></p>
                            <p class="order-count-subtitle">Each service creates a separate order</p>
                            
                            <!-- Service Cards -->
                            <div class="summary-service-cards">
                                <?php foreach ($_SESSION['cart'] as $service_id => $service): ?>
                                    <div class="summary-service-card">
                                        <div class="summary-card-check">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#28a745" stroke-width="3">
                                                <polyline points="20 6 9 17 4 12"></polyline>
                                            </svg>
                                        </div>
                                        <div class="summary-card-content">
                                            <h4><?php echo htmlspecialchars($service->getTitle()); ?></h4>
                                            <a href="view-profile.php?id=<?php echo urlencode($service->getFreelancerId()); ?>" class="summary-freelancer-link" target="_blank">
                                                <?php echo htmlspecialchars($service->getFreelancerName()); ?>
                                            </a>
                                            <div class="summary-card-pricing">
                                                <div class="pricing-row">
                                                    <span>Price:</span>
                                                    <span><?php echo htmlspecialchars($service->getFormattedPrice()); ?></span>
                                                </div>
                                                <div class="pricing-row">
                                                    <span>Service Fee:</span>
                                                    <span>$<?php echo number_format($service->calculateServiceFee(), 2); ?></span>
                                                </div>
                                                <div class="pricing-row pricing-total">
                                                    <span>Total:</span>
                                                    <span>$<?php echo number_format($service->getTotalWithFee(), 2); ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <!-- Grand Total -->
                            <div class="summary-grand-total">
                                <div class="summary-row">
                                    <span>Subtotal:</span>
                                    <span>$<?php echo number_format($cart_subtotal, 2); ?></span>
                                </div>
                                <div class="summary-row">
                                    <span>Service Fee (5%):</span>
                                    <span>$<?php echo number_format($cart_fees, 2); ?></span>
                                </div>
                                <div class="summary-row summary-row-grand">
                                    <span>Grand Total:</span>
                                    <span>$<?php echo number_format($cart_total, 2); ?></span>
                                </div>
                            </div>
                            
                            <!-- Place Order Button (Desktop) -->
                            <button type="submit" name="place_order" class="btn btn-success btn-place-order-sidebar">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                                </svg>
                                Place Order
                            </button>
                        </div>
                    </aside>
                </div>
            </form>
            <?php endif; ?>
            
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
