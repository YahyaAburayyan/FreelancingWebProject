<?php
require_once 'includes/init.php';

// access control
if (!is_logged_in()) {
    $_SESSION['flash_message'] = 'Please login to create a service.';
    $_SESSION['flash_type'] = 'warning';
    header('Location: login.php');
    exit;
}

if (current_role() !== 'Freelancer') {
    $_SESSION['flash_message'] = 'Only freelancers can create services.';
    $_SESSION['flash_type'] = 'error';
    header('Location: index.php');
    exit;
}

// categories and subcategories
$categories_subcategories = [
    'Web Development' => [
        'Frontend Development',
        'Backend Development',
        'Full Stack Development',
        'WordPress Development',
        'E-commerce Development',
        'Web Application Development'
    ],
    'Graphic Design' => [
        'Logo Design',
        'Brand Identity',
        'Print Design',
        'Packaging Design',
        'Illustration',
        'UI/UX Design'
    ],
    'Writing & Translation' => [
        'Content Writing',
        'Copywriting',
        'Technical Writing',
        'Translation',
        'Proofreading',
        'Creative Writing'
    ],
    'Digital Marketing' => [
        'SEO Services',
        'Social Media Marketing',
        'Email Marketing',
        'PPC Advertising',
        'Content Marketing',
        'Influencer Marketing'
    ],
    'Video & Animation' => [
        'Video Editing',
        'Animation',
        'Motion Graphics',
        'Explainer Videos',
        'Product Videos',
        '3D Animation'
    ],
    'Music & Audio' => [
        'Music Production',
        'Voice Over',
        'Audio Editing',
        'Podcast Editing',
        'Sound Design',
        'Mixing & Mastering'
    ],
    'Business Consulting' => [
        'Business Strategy',
        'Financial Consulting',
        'HR Consulting',
        'Marketing Consulting',
        'Operations Consulting',
        'Legal Consulting'
    ],
    'Tutoring & Education' => [
        'Academic Tutoring',
        'Language Teaching',
        'Test Preparation',
        'Skill Training',
        'Online Courses',
        'Career Coaching'
    ]
];

// database connection
$pdo = db_connect();

// initialize session storage
if (!isset($_SESSION['create_service'])) {
    $_SESSION['create_service'] = [
        'step1' => [],
        'images' => [],
        'main_image' => 0,
        'completed_step' => 0
    ];
}

// helper functions

// generate unique 10-digit service ID
function generate_unique_service_id($pdo) {
    $max_attempts = 100;
    $attempts = 0;
    
    do {
        $id = strval(random_int(1000000000, 9999999999));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE service_id = :id');
        $stmt->execute([':id' => $id]);
        $exists = $stmt->fetchColumn() > 0;
        $attempts++;
    } while ($exists && $attempts < $max_attempts);
    
    if ($exists) {
        throw new Exception('Unable to generate unique service ID.');
    }
    return $id;
}


// get temp upload directory for current user
function get_temp_upload_dir() {
    $user_id = current_user_id();
    $session_id = session_id();
    return 'uploads/tmp/create_service_' . $user_id . '_' . substr($session_id, 0, 8);
}

// clean up temp upload directory
function cleanup_temp_uploads() {
    $temp_dir = get_temp_upload_dir();
    if (is_dir($temp_dir)) {
        $files = glob($temp_dir . '/*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($temp_dir);
    }
}

// clear create service session
function clear_create_service_session() {
    cleanup_temp_uploads();
    unset($_SESSION['create_service']);
}

// Error display helpers
function has_error($field, $errors) {
    return isset($errors[$field]) && !empty($errors[$field]);
}

function get_field_errors($field, $errors) {
    return has_error($field, $errors) ? $errors[$field] : [];
}

function get_all_errors($errors) {
    $all = [];
    foreach ($errors as $field => $messages) {
        if (is_array($messages)) {
            foreach ($messages as $msg) {
                $all[] = $msg;
            }
        } else {
            $all[] = $messages;
        }
    }
    return $all;
}

// determine current step
$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
$step = max(1, min(3, $step)); // Clamp to 1-3

// enforce step progression
$completed_step = $_SESSION['create_service']['completed_step'] ?? 0;

if ($step === 2 && $completed_step < 1) {
    header('Location: create-service.php?step=1');
    exit;
}

if ($step === 3 && $completed_step < 2) {
    header('Location: create-service.php?step=2');
    exit;
}

// handle cancel action
if (isset($_GET['action']) && $_GET['action'] === 'cancel') {
    clear_create_service_session();
    header('Location: my-services.php');
    exit;
}

// handle remove image (GET request)
if (isset($_GET['remove_image']) && $step === 2) {
    $image_to_remove = (int)$_GET['remove_image'];
    
    if (isset($_SESSION['create_service']['images'][$image_to_remove])) {
        // Delete the file if it exists
        $image_path = $_SESSION['create_service']['images'][$image_to_remove]['path'];
        if (file_exists($image_path)) {
            unlink($image_path);
        }
        
        // Remove from session
        unset($_SESSION['create_service']['images'][$image_to_remove]);
        
        // If removed image was the main image, reset main image
        if ($_SESSION['create_service']['main_image'] == $image_to_remove) {
            $remaining_images = $_SESSION['create_service']['images'];
            if (!empty($remaining_images)) {
                $_SESSION['create_service']['main_image'] = array_key_first($remaining_images);
            } else {
                $_SESSION['create_service']['main_image'] = 1;
            }
        }
    }
    
    header('Location: create-service.php?step=2');
    exit;
}

// initialize variables
$errors = [];
$success = false;
$created_service_id = null;

// process post requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // step 1 submission
    if (isset($_POST['step1_submit'])) {
        $form_data = [
            'title' => trim($_POST['title'] ?? ''),
            'category' => trim($_POST['category'] ?? ''),
            'subcategory' => trim($_POST['subcategory'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'delivery_time' => trim($_POST['delivery_time'] ?? ''),
            'revisions' => trim($_POST['revisions'] ?? ''),
            'price' => trim($_POST['price'] ?? '')
        ];
        
        // Validation
        // Title: 10-100 characters
        if (empty($form_data['title'])) {
            $errors['title'] = ['Service Title is required.'];
        } elseif (strlen($form_data['title']) < 10 || strlen($form_data['title']) > 100) {
            $errors['title'] = ['Service Title must be between 10 and 100 characters.'];
        }
        
        // Category: must be valid
        if (empty($form_data['category'])) {
            $errors['category'] = ['Category is required.'];
        } elseif (!array_key_exists($form_data['category'], $categories_subcategories)) {
            $errors['category'] = ['Please select a valid category.'];
        }
        
        // Subcategory: must be valid for the selected category
        if (empty($form_data['subcategory'])) {
            $errors['subcategory'] = ['Subcategory is required.'];
        } elseif (!empty($form_data['category']) && array_key_exists($form_data['category'], $categories_subcategories)) {
            if (!in_array($form_data['subcategory'], $categories_subcategories[$form_data['category']])) {
                $errors['subcategory'] = ['Please select a valid subcategory for the chosen category.'];
            }
        }
        
        // Description: 100-2000 characters
        if (empty($form_data['description'])) {
            $errors['description'] = ['Description is required.'];
        } elseif (strlen($form_data['description']) < 100 || strlen($form_data['description']) > 2000) {
            $errors['description'] = ['Description must be between 100 and 2000 characters.'];
        }
        
        // Delivery Time: integer 1-90
        if (empty($form_data['delivery_time'])) {
            $errors['delivery_time'] = ['Delivery Time is required.'];
        } elseif (!ctype_digit($form_data['delivery_time']) || (int)$form_data['delivery_time'] < 1 || (int)$form_data['delivery_time'] > 90) {
            $errors['delivery_time'] = ['Delivery Time must be between 1 and 90 days.'];
        }
        
        // Revisions: integer 0-999
        if ($form_data['revisions'] === '') {
            $errors['revisions'] = ['Revisions Included is required.'];
        } elseif (!ctype_digit($form_data['revisions']) || (int)$form_data['revisions'] < 0 || (int)$form_data['revisions'] > 999) {
            $errors['revisions'] = ['Revisions must be between 0 and 999.'];
        }
        
        // Price: numeric, 5-10000
        if (empty($form_data['price'])) {
            $errors['price'] = ['Price is required.'];
        } elseif (!is_numeric($form_data['price']) || (float)$form_data['price'] < 5 || (float)$form_data['price'] > 10000) {
            $errors['price'] = ['Price must be between $5 and $10,000.'];
        }
        
        // If no errors, save to session and redirect to step 2
        if (empty($errors)) {
            $_SESSION['create_service']['step1'] = $form_data;
            $_SESSION['create_service']['completed_step'] = 1;
            header('Location: create-service.php?step=2');
            exit;
        } else {
            // Keep form data for re-display
            $_SESSION['create_service']['step1'] = $form_data;
        }
    }
    
    // step 2 submission
    if (isset($_POST['step2_submit'])) {
        $temp_dir = get_temp_upload_dir();
        
        // Create temp directory if needed
        if (!is_dir($temp_dir)) {
            mkdir($temp_dir, 0755, true);
        }
        
        $uploaded_images = $_SESSION['create_service']['images'] ?? [];
        
        // Process each image upload
        for ($i = 1; $i <= 3; $i++) {
            $field_name = "image_$i";
            
            if (isset($_FILES[$field_name]) && $_FILES[$field_name]['error'] !== UPLOAD_ERR_NO_FILE) {
                // Use helper to validate and upload to temp
                $tempId = 'create_service_' . current_user_id() . '_' . substr(session_id(), 0, 8);
                $upload_res = upload_image($_FILES[$field_name], 'tmp', $tempId, "image_$i", 5 * 1024 * 1024, 800, 600);
                
                if ($upload_res['success']) {
                    $uploaded_images[$i] = [
                        'path' => $upload_res['path'],
                        'extension' => pathinfo($upload_res['path'], PATHINFO_EXTENSION)
                    ];
                } else {
                    $errors[$field_name] = $upload_res['errors'];
                }
            }
        }
        
        // Update session with uploaded images
        $_SESSION['create_service']['images'] = $uploaded_images;
        
        // Get main image selection
        $main_image = isset($_POST['main_image']) ? (int)$_POST['main_image'] : 1;
        $_SESSION['create_service']['main_image'] = $main_image;
        
        // Validate at least 1 image uploaded
        if (empty($uploaded_images)) {
            $errors['images'] = ['At least one service image is required.'];
        } elseif (!isset($uploaded_images[$main_image])) {
            // If selected main image doesn't exist, pick the first available
            $_SESSION['create_service']['main_image'] = array_key_first($uploaded_images);
        }
        
        // If no errors, proceed to step 3
        if (empty($errors)) {
            $_SESSION['create_service']['completed_step'] = 2;
            header('Location: create-service.php?step=3');
            exit;
        }
    }
    
    // step 2 back button
    if (isset($_POST['step2_back'])) {
        header('Location: create-service.php?step=1');
        exit;
    }
    
    // step 3 back button
    if (isset($_POST['step3_back'])) {
        header('Location: create-service.php?step=2');
        exit;
    }
    
    // step 3 publish or draft
    if (isset($_POST['publish_service']) || isset($_POST['save_draft'])) {
        $status = isset($_POST['publish_service']) ? 'Active' : 'Inactive';
        
        try {
            // generate unique service ID
            $service_id = generate_unique_service_id($pdo);
            
            // Create final directory
            $final_dir = 'uploads/services/' . $service_id;
            if (!is_dir($final_dir)) {
                mkdir($final_dir, 0755, true);
            }
            
            // Get session data
            $step1_data = $_SESSION['create_service']['step1'];
            $images = $_SESSION['create_service']['images'];
            $main_image_index = $_SESSION['create_service']['main_image'];
            
            // Move images to final location and determine image_1, image_2, image_3
            $image_paths = [null, null, null]; // image_1, image_2, image_3
            $image_index = 0;
            
            // First, move the main image as image_1
            if (isset($images[$main_image_index])) {
                $ext = $images[$main_image_index]['extension'];
                $final_filename = "image_1.$ext";
                $final_path = $final_dir . '/' . $final_filename;
                
                $srcPathFs  = __DIR__ . '/' . $images[$main_image_index]['path'];
                $destPathFs = __DIR__ . '/' . $final_path;

                if (rename($srcPathFs, $destPathFs)) {
                    $image_paths[0] = $final_path;
                }
                unset($images[$main_image_index]);
            }
            
            // Then move remaining images as image_2, image_3
            $remaining_index = 1;
            foreach ($images as $key => $img) {
                if ($remaining_index < 3) {
                    $ext = $img['extension'];
                    $final_filename = "image_" . ($remaining_index + 1) . ".$ext";
                    $final_path = $final_dir . '/' . $final_filename;
                    
                    $srcPathFs  = __DIR__ . '/' . $img['path'];
                    $destPathFs = __DIR__ . '/' . $final_path;

                    if (rename($srcPathFs, $destPathFs)) {
                        $image_paths[$remaining_index] = $final_path;
                    }
                    $remaining_index++;
                }
            }
            
            // Insert into database
            $sql = 'INSERT INTO services (
                        service_id, freelancer_id, title, category, subcategory, 
                        description, price, delivery_time, revisions_included,
                        image_1, image_2, image_3, status, featured_status
                    ) VALUES (
                        :service_id, :freelancer_id, :title, :category, :subcategory,
                        :description, :price, :delivery_time, :revisions_included,
                        :image_1, :image_2, :image_3, :status, :featured_status
                    )';
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':service_id' => $service_id,
                ':freelancer_id' => current_user_id(),
                ':title' => $step1_data['title'],
                ':category' => $step1_data['category'],
                ':subcategory' => $step1_data['subcategory'],
                ':description' => $step1_data['description'],
                ':price' => (float)$step1_data['price'],
                ':delivery_time' => (int)$step1_data['delivery_time'],
                ':revisions_included' => (int)$step1_data['revisions'],
                ':image_1' => $image_paths[0],
                ':image_2' => $image_paths[1],
                ':image_3' => $image_paths[2],
                ':status' => $status,
                ':featured_status' => 'No'
            ]);
            
            // Cleanup temp directory
            cleanup_temp_uploads();
            
            // Clear session
            $created_service_id = $service_id;
            unset($_SESSION['create_service']);
            
            $success = true;
            
        } catch (Exception $e) {
            $errors['database'] = ['An error occurred while creating the service. Please try again.'];
        }
    }
}

// load form data for display
$step1_defaults = [
    'title' => '',
    'category' => '',
    'subcategory' => '',
    'description' => '',
    'delivery_time' => '',
    'revisions' => '',
    'price' => ''
];
$step1_data = array_merge($step1_defaults, $_SESSION['create_service']['step1'] ?? []);

$uploaded_images = $_SESSION['create_service']['images'] ?? [];
$main_image = $_SESSION['create_service']['main_image'] ?? 1;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Service - GitLancerHub</title>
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
                <a href="my-services.php">My Services</a>
                <span class="breadcrumb-separator">›</span>
                <span class="breadcrumb-current">Create New Service</span>
            </nav>
            
            <h1>Create New Service</h1>
            
            <?php if ($success && $created_service_id): ?>
                <!-- SUCCESS STATE -->
                <div class="service-created-success">
                    <div class="success-icon">✓</div>
                    <h2>Service created successfully!</h2>
                    <p class="service-id-display">Service ID: <strong><?php echo htmlspecialchars($created_service_id); ?></strong></p>
                    <div class="success-actions">
                        <a href="service-details.php?id=<?php echo htmlspecialchars($created_service_id); ?>" class="btn btn-primary">View Service</a>
                        <a href="create-service.php?step=1" class="btn btn-secondary">Create Another Service</a>
                    </div>
                </div>
            <?php else: ?>
                
                <!-- Step Indicator -->
                <div class="step-indicator">
                    <div class="step <?php echo $step === 1 ? 'step-active' : ($step > 1 ? 'step-completed' : 'step-inactive'); ?>">
                        <span class="step-number">1</span>
                        <span class="step-label">Basic Information</span>
                    </div>
                    <div class="step-line <?php echo $step > 1 ? 'step-line-completed' : ''; ?>"></div>
                    <div class="step <?php echo $step === 2 ? 'step-active' : ($step > 2 ? 'step-completed' : 'step-inactive'); ?>">
                        <span class="step-number">2</span>
                        <span class="step-label">Upload Images</span>
                    </div>
                    <div class="step-line <?php echo $step > 2 ? 'step-line-completed' : ''; ?>"></div>
                    <div class="step <?php echo $step === 3 ? 'step-active' : 'step-inactive'; ?>">
                        <span class="step-number">3</span>
                        <span class="step-label">Review & Confirm</span>
                    </div>
                </div>
                
                <?php if (!empty($errors)): ?>
                    <div class="error-summary">
                        <strong>Please fix the following errors:</strong>
                        <ul>
                            <?php foreach (get_all_errors($errors) as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                
                <?php if ($step === 1): ?>
                <!-- step 1: basic information -->
                <form method="POST" action="create-service.php?step=1" novalidate>
                    <div class="form-section">
                        <h2 class="form-section-title">Basic Information</h2>
                        
                        <div class="form-group <?php echo has_error('title', $errors) ? 'has-error' : ''; ?>">
                            <label for="title">Service Title <span class="required">*</span></label>
                            <input type="text" 
                                   id="title" 
                                   name="title" 
                                   value="<?php echo htmlspecialchars($step1_data['title']); ?>" 
                                   placeholder="e.g., I will create a professional WordPress website"
                                   maxlength="100"
                                   class="<?php echo has_error('title', $errors) ? 'input-error' : ''; ?>"
                                   required>
                            <small class="field-hint">10-100 characters. Start with "I will..."</small>
                            <?php foreach (get_field_errors('title', $errors) as $err): ?>
                                <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group form-group-half <?php echo has_error('category', $errors) ? 'has-error' : ''; ?>">
                                <label for="category">Category <span class="required">*</span></label>
                                <select id="category" 
                                        name="category" 
                                        class="<?php echo has_error('category', $errors) ? 'input-error' : ''; ?>"
                                        required>
                                    <option value="">Select Category</option>
                                    <?php foreach (array_keys($categories_subcategories) as $cat): ?>
                                        <option value="<?php echo htmlspecialchars($cat); ?>" 
                                                <?php echo $step1_data['category'] === $cat ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php foreach (get_field_errors('category', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group form-group-half <?php echo has_error('subcategory', $errors) ? 'has-error' : ''; ?>">
                                <label for="subcategory">Subcategory <span class="required">*</span></label>
                                <select id="subcategory" 
                                        name="subcategory" 
                                        class="<?php echo has_error('subcategory', $errors) ? 'input-error' : ''; ?>"
                                        required>
                                    <option value="">Select Subcategory</option>
                                    <?php foreach ($categories_subcategories as $cat => $subcats): ?>
                                        <optgroup label="<?php echo htmlspecialchars($cat); ?>">
                                            <?php foreach ($subcats as $subcat): ?>
                                                <option value="<?php echo htmlspecialchars($subcat); ?>"
                                                        <?php echo $step1_data['subcategory'] === $subcat ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($subcat); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                                <?php foreach (get_field_errors('subcategory', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <div class="form-group <?php echo has_error('description', $errors) ? 'has-error' : ''; ?>">
                            <label for="description">Description <span class="required">*</span></label>
                            <textarea id="description" 
                                      name="description" 
                                      rows="6" 
                                      placeholder="Describe your service in detail. What will you deliver? What makes your service unique?"
                                      maxlength="2000"
                                      class="<?php echo has_error('description', $errors) ? 'input-error' : ''; ?>"
                                      required><?php echo htmlspecialchars($step1_data['description']); ?></textarea>
                            <small class="field-hint">100-2000 characters</small>
                            <?php foreach (get_field_errors('description', $errors) as $err): ?>
                                <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h2 class="form-section-title">Pricing & Delivery</h2>
                        
                        <div class="form-row">
                            <div class="form-group form-group-third <?php echo has_error('delivery_time', $errors) ? 'has-error' : ''; ?>">
                                <label for="delivery_time">Delivery Time (days) <span class="required">*</span></label>
                                <input type="number" 
                                       id="delivery_time" 
                                       name="delivery_time" 
                                       value="<?php echo htmlspecialchars($step1_data['delivery_time']); ?>" 
                                       placeholder="e.g., 7"
                                       min="1" 
                                       max="90"
                                       class="<?php echo has_error('delivery_time', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <small class="field-hint">1-90 days</small>
                                <?php foreach (get_field_errors('delivery_time', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group form-group-third <?php echo has_error('revisions', $errors) ? 'has-error' : ''; ?>">
                                <label for="revisions">Revisions Included <span class="required">*</span></label>
                                <input type="number" 
                                       id="revisions" 
                                       name="revisions" 
                                       value="<?php echo htmlspecialchars($step1_data['revisions']); ?>" 
                                       placeholder="e.g., 3"
                                       min="0" 
                                       max="999"
                                       class="<?php echo has_error('revisions', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <small class="field-hint">0-999</small>
                                <?php foreach (get_field_errors('revisions', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group form-group-third <?php echo has_error('price', $errors) ? 'has-error' : ''; ?>">
                                <label for="price">Price ($) <span class="required">*</span></label>
                                <input type="number" 
                                       id="price" 
                                       name="price" 
                                       value="<?php echo htmlspecialchars($step1_data['price']); ?>" 
                                       placeholder="e.g., 50"
                                       min="5" 
                                       max="10000"
                                       step="0.01"
                                       class="<?php echo has_error('price', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <small class="field-hint">$5 - $10,000</small>
                                <?php foreach (get_field_errors('price', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="create-service.php?action=cancel" class="btn btn-secondary">Cancel</a>
                        <button type="submit" name="step1_submit" class="btn btn-primary">Continue to Step 2</button>
                    </div>
                </form>
                
                <?php elseif ($step === 2): ?>
                <!-- step 2: upload images -->
                <form method="POST" action="create-service.php?step=2" enctype="multipart/form-data" novalidate>
                    <div class="form-section">
                        <h2 class="form-section-title">Service Images</h2>
                        <p class="form-hint">Upload up to 3 images to showcase your service. At least 1 image is required.</p>
                        
                        <div class="image-upload-grid">
                            <?php for ($i = 1; $i <= 3; $i++): ?>
                                <div class="image-upload-item <?php echo has_error("image_$i", $errors) ? 'has-error' : ''; ?>">
                                    <label class="image-upload-label">
                                        Service Image <?php echo $i; ?> <?php echo $i === 1 ? '<span class="required">*</span>' : '(optional)'; ?>
                                    </label>
                                    
                                    <?php if (isset($uploaded_images[$i])): ?>
                                        <div class="image-preview-container">
                                            <?php if ($main_image == $i): ?>
                                                <span class="main-image-star"></span>
                                            <?php endif; ?>
                                            <a href="create-service.php?step=2&amp;remove_image=<?php echo $i; ?>" class="image-remove-btn" title="Remove image"></a>
                                            <img src="<?php echo htmlspecialchars($uploaded_images[$i]['path']); ?>" 
                                                 alt="Service Image <?php echo $i; ?>" 
                                                 class="image-preview-thumb">
                                            <span class="image-uploaded-badge">✓ Uploaded</span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="image-upload-area">
                                        <input type="file" 
                                               id="image_<?php echo $i; ?>" 
                                               name="image_<?php echo $i; ?>" 
                                               accept="image/jpeg,image/jpg,image/png"
                                               class="image-upload-input <?php echo has_error("image_$i", $errors) ? 'input-error' : ''; ?>">
                                        <div class="image-upload-placeholder">
                                            <span class="upload-icon">📷</span>
                                            <span class="upload-text"><?php echo isset($uploaded_images[$i]) ? 'Replace image' : 'Click to upload'; ?></span>
                                            <span class="upload-hint">JPG, JPEG, PNG • Max 5MB • Min 800x600</span>
                                        </div>
                                    </div>
                                    
                                    <?php foreach (get_field_errors("image_$i", $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endfor; ?>
                        </div>
                        
                        <?php if (has_error('images', $errors)): ?>
                            <?php foreach (get_field_errors('images', $errors) as $err): ?>
                                <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        
                        <?php if (!empty($uploaded_images)): ?>
                        <div class="main-image-selection">
                            <h3 class="form-subsection-title">Select Main Image</h3>
                            <p class="field-hint">The main image will be displayed as the primary image for your service.</p>
                            <div class="main-image-options">
                                <?php foreach ($uploaded_images as $idx => $img): ?>
                                    <label class="main-image-option">
                                        <input type="radio" 
                                               name="main_image" 
                                               value="<?php echo $idx; ?>"
                                               <?php echo $main_image == $idx ? 'checked' : ''; ?>>
                                        <img src="<?php echo htmlspecialchars($img['path']); ?>" 
                                             alt="Image <?php echo $idx; ?>"
                                             class="main-image-thumb">
                                        <span class="main-image-label">Image <?php echo $idx; ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="step2_back" class="btn btn-secondary">Back to Step 1</button>
                        <button type="submit" name="step2_submit" class="btn btn-primary">Continue to Step 3</button>
                    </div>
                </form>
                
                <?php elseif ($step === 3): ?>
                <!-- step 3: review & confirm -->
                <form method="POST" action="create-service.php?step=3" novalidate>
                    <div class="form-section">
                        <h2 class="form-section-title">Review Your Service</h2>
                        
                        <div class="review-grid">
                            <div class="review-item">
                                <span class="review-label">Service Title</span>
                                <span class="review-value"><?php echo htmlspecialchars($step1_data['title']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Category</span>
                                <span class="review-value"><?php echo htmlspecialchars($step1_data['category']); ?> › <?php echo htmlspecialchars($step1_data['subcategory']); ?></span>
                            </div>
                            <div class="review-item review-item-full">
                                <span class="review-label">Description</span>
                                <span class="review-value review-description"><?php echo nl2br(htmlspecialchars($step1_data['description'])); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Delivery Time</span>
                                <span class="review-value"><?php echo htmlspecialchars($step1_data['delivery_time']); ?> days</span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Revisions Included</span>
                                <span class="review-value"><?php echo htmlspecialchars($step1_data['revisions']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Price</span>
                                <span class="review-value review-price">$<?php echo number_format((float)$step1_data['price'], 2); ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h2 class="form-section-title">Service Images</h2>
                        <div class="review-images">
                            <?php 
                            $displayed_main = false;
                            foreach ($uploaded_images as $idx => $img): 
                                $is_main = ($idx == $main_image);
                            ?>
                                <div class="review-image-item <?php echo $is_main ? 'review-image-main' : ''; ?>">
                                    <img src="<?php echo htmlspecialchars($img['path']); ?>" 
                                         alt="Service Image <?php echo $idx; ?>">
                                    <?php if ($is_main): ?>
                                        <span class="main-image-badge">Main Image</span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="create-service.php?action=cancel" class="btn btn-outline-danger">Cancel</a>
                        <button type="submit" name="step3_back" class="btn btn-secondary">Back to Step 2</button>
                        <button type="submit" name="save_draft" class="btn btn-secondary">Save as Draft</button>
                        <button type="submit" name="publish_service" class="btn btn-primary">Publish Service</button>
                    </div>
                </form>
                <?php endif; ?>
                
            <?php endif; ?>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
