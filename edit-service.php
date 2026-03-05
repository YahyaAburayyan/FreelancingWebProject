<?php
require_once 'includes/init.php';

// access control
if (!is_logged_in()) {
    $_SESSION['flash_message'] = 'Please login to edit a service.';
    $_SESSION['flash_type'] = 'warning';
    header('Location: login.php');
    exit;
}
// only freelancers can edit their services
if (current_role() !== 'Freelancer') {
    $_SESSION['flash_message'] = 'Only freelancers can edit services.';
    $_SESSION['flash_type'] = 'error';
    header('Location: index.php');
    exit;
}

// get service id (accept both 'id' and 'service_id' for compatibility)
$service_id = isset($_GET['service_id']) ? trim($_GET['service_id']) : (isset($_GET['id']) ? trim($_GET['id']) : '');

if (empty($service_id)) {
    $_SESSION['flash_message'] = 'No service specified.';
    $_SESSION['flash_type'] = 'error';
    header('Location: my-services.php');
    exit;
}

// categories and subcategories (same as create-service.php)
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

// fetch service and verify ownership
$stmt = $pdo->prepare('SELECT * FROM services WHERE service_id = :service_id');
$stmt->execute([':service_id' => $service_id]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    $_SESSION['flash_message'] = 'Service not found.';
    $_SESSION['flash_type'] = 'error';
    header('Location: my-services.php');
    exit;
}

if ($service['freelancer_id'] !== current_user_id()) {
    $_SESSION['flash_message'] = 'You do not have permission to edit this service.';
    $_SESSION['flash_type'] = 'error';
    header('Location: my-services.php');
    exit;
}

// helper functions


// error display helpers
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

// initialize variables
$errors = [];
$success = false;

// form data - start with current service values
$form_data = [
    'title' => $service['title'],
    'category' => $service['category'],
    'subcategory' => $service['subcategory'],
    'description' => $service['description'],
    'delivery_time' => $service['delivery_time'],
    'revisions' => $service['revisions_included'],
    'price' => $service['price'],
    'status' => $service['status'],
    'featured_status' => $service['featured_status']
];

// Current image paths from DB
$current_images = [
    1 => $service['image_1'],
    2 => $service['image_2'],
    3 => $service['image_3']
];

// process post request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // get form data
    $form_data = [
        'title' => trim($_POST['title'] ?? ''),
        'category' => trim($_POST['category'] ?? ''),
        'subcategory' => trim($_POST['subcategory'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'delivery_time' => trim($_POST['delivery_time'] ?? ''),
        'revisions' => trim($_POST['revisions'] ?? ''),
        'price' => trim($_POST['price'] ?? ''),
        'status' => trim($_POST['status'] ?? 'Active'),
        'featured_status' => trim($_POST['featured_status'] ?? 'No')
    ];
    
    // validation
    
    // title: 10-100 characters
    if (empty($form_data['title'])) {
        $errors['title'] = ['Service Title is required.'];
    } elseif (strlen($form_data['title']) < 10 || strlen($form_data['title']) > 100) {
        $errors['title'] = ['Service Title must be between 10 and 100 characters.'];
    }
    
    // category: must be valid
    if (empty($form_data['category'])) {
        $errors['category'] = ['Category is required.'];
    } elseif (!array_key_exists($form_data['category'], $categories_subcategories)) {
        $errors['category'] = ['Please select a valid category.'];
    }
    
    // subcategory: must be valid for the selected category
    if (empty($form_data['subcategory'])) {
        $errors['subcategory'] = ['Subcategory is required.'];
    } elseif (!empty($form_data['category']) && array_key_exists($form_data['category'], $categories_subcategories)) {
        if (!in_array($form_data['subcategory'], $categories_subcategories[$form_data['category']])) {
            $errors['subcategory'] = ['Please select a valid subcategory for the chosen category.'];
        }
    }
    
    // description: 100-2000 characters
    if (empty($form_data['description'])) {
        $errors['description'] = ['Description is required.'];
    } elseif (strlen($form_data['description']) < 100 || strlen($form_data['description']) > 2000) {
        $errors['description'] = ['Description must be between 100 and 2000 characters.'];
    }
    
    // delivery time: integer 1-90
    if (empty($form_data['delivery_time'])) {
        $errors['delivery_time'] = ['Delivery Time is required.'];
    } elseif (!ctype_digit($form_data['delivery_time']) || (int)$form_data['delivery_time'] < 1 || (int)$form_data['delivery_time'] > 90) {
        $errors['delivery_time'] = ['Delivery Time must be between 1 and 90 days.'];
    }
    
    // revisions: integer 0-999
    if ($form_data['revisions'] === '') {
        $errors['revisions'] = ['Revisions Included is required.'];
    } elseif (!ctype_digit($form_data['revisions']) || (int)$form_data['revisions'] < 0 || (int)$form_data['revisions'] > 999) {
        $errors['revisions'] = ['Revisions must be between 0 and 999.'];
    }
    
    // price: numeric, 5-10000
    if (empty($form_data['price'])) {
        $errors['price'] = ['Price is required.'];
    } elseif (!is_numeric($form_data['price']) || (float)$form_data['price'] < 5 || (float)$form_data['price'] > 10000) {
        $errors['price'] = ['Price must be between $5 and $10,000.'];
    }
    
    // status: must be Active or Inactive
    if (!in_array($form_data['status'], ['Active', 'Inactive'])) {
        $errors['status'] = ['Status must be Active or Inactive.'];
    }
    
    // featured status: must be Yes or No
    if (!in_array($form_data['featured_status'], ['Yes', 'No'])) {
        $errors['featured_status'] = ['Featured Status must be Yes or No.'];
    }
    
    // featured/status business rules
    
    // rule 1: only active services can be featured
    if ($form_data['featured_status'] === 'Yes' && $form_data['status'] !== 'Active') {
        $errors['featured_status'] = ['Only active services can be featured. Please set status to Active first.'];
    }
    
    // rule 2: cannot exceed 3 featured services
    if ($form_data['featured_status'] === 'Yes' && $service['featured_status'] === 'No' && empty($errors['featured_status'])) {
        // count current featured services (excluding this one)
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM services 
             WHERE freelancer_id = :freelancer_id 
             AND featured_status = :featured 
             AND service_id != :service_id'
        );
        $stmt->execute([
            ':freelancer_id' => current_user_id(),
            ':featured' => 'Yes',
            ':service_id' => $service_id
        ]);
        $featured_count = (int)$stmt->fetchColumn();
        
        if ($featured_count >= 3) {
            $errors['featured_status'] = ['You already have 3 featured services. Unfeature one before featuring this service.'];
        }
    }
    
    // rule 3: if status is set to inactive and featured_status was yes, auto-unfeature
    // this happens after validation, during update - see below
    
    // image validation
    $uploaded_paths = [];
    for ($i = 1; $i <= 3; $i++) {
        $field_name = "image_$i";
        if (isset($_FILES[$field_name]) && $_FILES[$field_name]['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload_val = upload_image($_FILES[$field_name], 'services', $service_id, "image_$i", 5 * 1024 * 1024, 800, 600, ['image/jpeg', 'image/png']);
            if ($upload_val['success']) {
                 $uploaded_paths[$i] = $upload_val['path'];
            } else {
                 $errors[$field_name] = $upload_val['errors'];
            }
        }
    }
    
    // process update if no errors
    if (empty($errors)) {
        try {
            // determine final image paths
            $final_images = [
                1 => $current_images[1],
                2 => $current_images[2],
                3 => $current_images[3]
            ];
            
            // Create service directory if it doesn't exist
            $service_dir = 'uploads/services/' . $service_id;
            if (!is_dir($service_dir)) {
                mkdir($service_dir, 0755, true);
            }
            
            // Apply uploaded images
            foreach ($uploaded_paths as $i => $path) {
                $final_images[$i] = $path;
            }
            
            // Apply Rule 3: Auto-unfeature if setting to Inactive
            $final_featured = $form_data['featured_status'];
            if ($form_data['status'] === 'Inactive' && $service['featured_status'] === 'Yes') {
                $final_featured = 'No';
            }
            
            // Update database
            $sql = 'UPDATE services SET
                        title = :title,
                        category = :category,
                        subcategory = :subcategory,
                        description = :description,
                        price = :price,
                        delivery_time = :delivery_time,
                        revisions_included = :revisions,
                        status = :status,
                        featured_status = :featured,
                        image_1 = :image_1,
                        image_2 = :image_2,
                        image_3 = :image_3
                    WHERE service_id = :service_id 
                    AND freelancer_id = :freelancer_id';
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':title' => $form_data['title'],
                ':category' => $form_data['category'],
                ':subcategory' => $form_data['subcategory'],
                ':description' => $form_data['description'],
                ':price' => (float)$form_data['price'],
                ':delivery_time' => (int)$form_data['delivery_time'],
                ':revisions' => (int)$form_data['revisions'],
                ':status' => $form_data['status'],
                ':featured' => $final_featured,
                ':image_1' => $final_images[1],
                ':image_2' => $final_images[2],
                ':image_3' => $final_images[3],
                ':service_id' => $service_id,
                ':freelancer_id' => current_user_id()
            ]);
            
            // Update local data for display
            $form_data['featured_status'] = $final_featured;
            $current_images = $final_images;
            
            // Refresh service data
            $stmt = $pdo->prepare('SELECT * FROM services WHERE service_id = :service_id');
            $stmt->execute([':service_id' => $service_id]);
            $service = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $success = true;
            $_SESSION['flash_message'] = 'Service updated successfully.';
            $_SESSION['flash_type'] = 'success';
            
            // Redirect to my-services.php
            header('Location: my-services.php');
            exit;
            
        } catch (Exception $e) {
            $errors['database'] = ['An error occurred while updating the service. Please try again.'];
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Service - GitLancerHub</title>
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
                <span class="breadcrumb-current">Edit Service</span>
            </nav>
            
            <h1>Edit Service</h1>
            <!-- error summary -->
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
            
            <form method="POST" action="edit-service.php?service_id=<?php echo htmlspecialchars($service_id); ?>" enctype="multipart/form-data" novalidate>
                
                <!-- Basic Information Section -->
                <div class="form-section">
                    <h2 class="form-section-title">Basic Information</h2>
                    
                    <div class="form-group <?php echo has_error('title', $errors) ? 'has-error' : ''; ?>">
                        <label for="title">Service Title <span class="required">*</span></label>
                        <input type="text" 
                               id="title" 
                               name="title" 
                               value="<?php echo htmlspecialchars($form_data['title']); ?>" 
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
                                            <?php echo $form_data['category'] === $cat ? 'selected' : ''; ?>>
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
                                                    <?php echo $form_data['subcategory'] === $subcat ? 'selected' : ''; ?>>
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
                                  required><?php echo htmlspecialchars($form_data['description']); ?></textarea>
                        <small class="field-hint">100-2000 characters</small>
                        <?php foreach (get_field_errors('description', $errors) as $err): ?>
                            <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Pricing & Delivery Section -->
                <div class="form-section">
                    <h2 class="form-section-title">Pricing & Delivery</h2>
                    
                    <div class="form-row">
                        <div class="form-group form-group-third <?php echo has_error('delivery_time', $errors) ? 'has-error' : ''; ?>">
                            <label for="delivery_time">Delivery Time (days) <span class="required">*</span></label>
                            <input type="number" 
                                   id="delivery_time" 
                                   name="delivery_time" 
                                   value="<?php echo htmlspecialchars($form_data['delivery_time']); ?>" 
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
                                   value="<?php echo htmlspecialchars($form_data['revisions']); ?>" 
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
                                   value="<?php echo htmlspecialchars($form_data['price']); ?>" 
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
                
                <!-- Images Section -->
                <div class="form-section">
                    <h2 class="form-section-title">Service Images</h2>
                    <p class="form-hint">You can replace existing images by uploading new ones. Leave empty to keep current images.</p>
                    
                    <div class="image-upload-grid">
                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <div class="image-upload-item <?php echo has_error("image_$i", $errors) ? 'has-error' : ''; ?>">
                                <label class="image-upload-label">
                                    <?php if ($i === 1): ?>
                                        Current Image 1 (Main) <span class="required">*</span>
                                    <?php else: ?>
                                        Current Image <?php echo $i; ?> (optional)
                                    <?php endif; ?>
                                </label>
                                
                                <?php if (!empty($current_images[$i]) && file_exists($current_images[$i])): ?>
                                    <div class="current-image-preview">
                                        <?php if ($i === 1): ?>
                                            <span class="main-image-star"></span>
                                        <?php endif; ?>
                                        <img src="<?php echo htmlspecialchars($current_images[$i]); ?>" 
                                             alt="Current Image <?php echo $i; ?>" 
                                             class="current-image-thumb">
                                    </div>
                                <?php elseif ($i === 1): ?>
                                    <div class="current-image-preview no-image">
                                        <span>No image</span>
                                    </div>
                                <?php else: ?>
                                    <div class="current-image-preview no-image">
                                        <span>No image uploaded</span>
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
                                        <span class="upload-text">
                                            <?php echo (!empty($current_images[$i]) && file_exists($current_images[$i])) ? 'Replace Image' : 'Upload Image'; ?>
                                        </span>
                                        <span class="upload-hint">JPG, JPEG, PNG • Max 5MB • Min 800x600</span>
                                    </div>
                                </div>
                                
                                <?php foreach (get_field_errors("image_$i", $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
                
                <!-- Visibility Section (Status + Featured) -->
                <div class="form-section">
                    <h2 class="form-section-title">Visibility Settings</h2>
                    
                    <div class="form-row">
                        <div class="form-group form-group-half <?php echo has_error('status', $errors) ? 'has-error' : ''; ?>">
                            <label for="status">Service Status <span class="required">*</span></label>
                            <select id="status" 
                                    name="status" 
                                    class="<?php echo has_error('status', $errors) ? 'input-error' : ''; ?>"
                                    required>
                                <option value="Active" <?php echo $form_data['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                                <option value="Inactive" <?php echo $form_data['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                            <small class="field-hint">Active services are visible to clients. Inactive services are hidden.</small>
                            <?php foreach (get_field_errors('status', $errors) as $err): ?>
                                <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="form-group form-group-half <?php echo has_error('featured_status', $errors) ? 'has-error' : ''; ?>">
                            <label for="featured_status">Featured Status <span class="required">*</span></label>
                            <select id="featured_status" 
                                    name="featured_status" 
                                    class="<?php echo has_error('featured_status', $errors) ? 'input-error' : ''; ?>"
                                    required>
                                <option value="No" <?php echo $form_data['featured_status'] === 'No' ? 'selected' : ''; ?>>No</option>
                                <option value="Yes" <?php echo $form_data['featured_status'] === 'Yes' ? 'selected' : ''; ?>>Yes</option>
                            </select>
                            <small class="field-hint">Featured services are highlighted. Only active services can be featured. Max 3 per freelancer.</small>
                            <?php foreach (get_field_errors('featured_status', $errors) as $err): ?>
                                <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <?php if ($form_data['status'] === 'Inactive' && $service['featured_status'] === 'Yes'): ?>
                        <div class="message-warning">
                            <p><strong>Note:</strong> Setting status to Inactive will automatically remove the featured status from this service.</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Form Actions -->
                <div class="form-actions">
                    <button type="submit" name="save_draft" class="btn btn-secondary">Save as Draft</button>
                    <button type="submit" class="btn btn-primary">Update Service</button>
                </div>
                
            </form>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
