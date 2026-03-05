<?php
require_once 'includes/init.php';

// ACCESS CONTROL: Redirect if not logged in
if (!is_logged_in()) {
    $_SESSION['flash_message'] = 'Please login to access your profile.';
    $_SESSION['flash_type'] = 'warning';
    header('Location: login.php');
    exit;
}

// Predefined lists for dropdowns (same as signup.php)
$countries = [
    'United States', 'Canada', 'United Kingdom', 'Germany', 'France',
    'Australia', 'India', 'Japan', 'Brazil', 'Mexico', 'Spain', 'Italy',
    'Netherlands', 'Sweden', 'Switzerland', 'Singapore', 'South Korea',
    'United Arab Emirates', 'Egypt', 'South Africa', 'Palestine'
];

$cities = [
    'New York', 'Los Angeles', 'Chicago', 'Houston', 'Phoenix',
    'Toronto', 'Vancouver', 'Montreal', 'London', 'Manchester',
    'Berlin', 'Munich', 'Paris', 'Lyon', 'Sydney', 'Melbourne',
    'Mumbai', 'Delhi', 'Bangalore', 'Tokyo', 'Osaka', 'São Paulo',
    'Mexico City', 'Madrid', 'Barcelona', 'Rome', 'Milan',
    'Amsterdam', 'Stockholm', 'Zurich', 'Singapore', 'Seoul',
    'Dubai', 'Cairo', 'Cape Town', 'Johannesburg', 'Ramallah', 'Nablus',
    'Gaza', 'Jerusalem', 'Bethlehem', 'Hebron'
];

// Initialize variables
$errors = [];
$success_message = '';
$user_id = $_SESSION['user_id'];

// Database connection
$pdo = db_connect();

// fetch user data from database
function fetch_user_data($pdo, $user_id) {
    $sql = 'SELECT user_id, first_name, last_name, email, phone, country, city, 
                   role, status, profile_photo, rating, registration_date,
                   professional_title, bio, skills, years_experience
            FROM users 
            WHERE user_id = :user_id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// fetch freelancer statistics
function fetch_freelancer_stats($pdo, $user_id) {
    $stats = [
        'total_services' => 0,
        'active_services' => 0,
        'featured_services' => 0,
        'completed_orders' => 0
    ];
    
    // Total services
    $sql = 'SELECT COUNT(*) FROM services WHERE freelancer_id = :user_id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $user_id]);
    $stats['total_services'] = (int)$stmt->fetchColumn();
    
    // Active services
    $sql = 'SELECT COUNT(*) FROM services WHERE freelancer_id = :user_id AND status = :status';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $user_id, ':status' => 'Active']);
    $stats['active_services'] = (int)$stmt->fetchColumn();
    
    // Featured services
    $sql = 'SELECT COUNT(*) FROM services WHERE freelancer_id = :user_id AND featured_status = :featured';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $user_id, ':featured' => 'Yes']);
    $stats['featured_services'] = (int)$stmt->fetchColumn();
    
    // Completed orders
    $sql = 'SELECT COUNT(*) FROM orders WHERE freelancer_id = :user_id AND status = :status';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $user_id, ':status' => 'Completed']);
    $stats['completed_orders'] = (int)$stmt->fetchColumn();
    
    return $stats;
}

// validate email format
function validate_email_format_profile($email) {
    $email = trim($email);
    if (empty($email)) {
        return ['Email is required.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['Please enter a valid email address.'];
    }
    return [];
}

// check if email is unique (excluding current user)
function is_email_unique_except_self($email, $pdo, $user_id) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email AND user_id != :user_id');
    $stmt->execute([':email' => $email, ':user_id' => $user_id]);
    return $stmt->fetchColumn() == 0;
}

// validate password strength
function validate_password_strength($password) {
    $errors = [];
    
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least 1 uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least 1 lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least 1 number.';
    }
    if (!preg_match('/[!@#$%^&*()_+\-=\[\]{};\'":\\|,.<>\/?`~]/', $password)) {
        $errors[] = 'Password must contain at least 1 special character.';
    }
    
    return $errors;
}

// validate phone number: exactly 10 digits
function validate_phone_number($phone) {
    $phone = trim($phone);
    if (empty($phone)) {
        return ['Phone Number is required.'];
    }
    if (!preg_match('/^\d{10}$/', $phone)) {
        return ['Phone Number must be exactly 10 digits.'];
    }
    return [];
}

// validate name: 2-50 alphabetic characters
function validate_name_field($name, $field_label) {
    $name = trim($name);
    $errors = [];
    
    if (empty($name)) {
        $errors[] = "$field_label is required.";
        return $errors;
    }
    
    if (strlen($name) < 2 || strlen($name) > 50) {
        $errors[] = "$field_label must be between 2 and 50 characters.";
    }
    
    if (!preg_match('/^[a-zA-Z\s]+$/', $name)) {
        $errors[] = "$field_label must contain only letters and spaces.";
    }
    
    return $errors;
}

// validate city: 2-50 characters
function validate_city_field($city) {
    $city = trim($city);
    if (empty($city)) {
        return ['City is required.'];
    }
    if (strlen($city) < 2 || strlen($city) > 50) {
        return ['City must be between 2 and 50 characters.'];
    }
    return [];
}





// Fetch current user data
$user_data = fetch_user_data($pdo, $user_id);

if (!$user_data) {
    $_SESSION['flash_message'] = 'User not found.';
    $_SESSION['flash_type'] = 'error';
    header('Location: login.php');
    exit;
}

// Initialize form data with current values
$form_data = [
    'email' => $user_data['email'],
    'first_name' => $user_data['first_name'],
    'last_name' => $user_data['last_name'],
    'phone' => $user_data['phone'],
    'country' => $user_data['country'],
    'city' => $user_data['city'],
    'professional_title' => $user_data['professional_title'] ?? '',
    'bio' => $user_data['bio'] ?? '',
    'skills' => $user_data['skills'] ?? '',
    'years_experience' => $user_data['years_experience'] ?? ''
];

$is_freelancer = ($user_data['role'] === 'Freelancer');
$freelancer_stats = null;

if ($is_freelancer) {
    $freelancer_stats = fetch_freelancer_stats($pdo, $user_id);
}

// Helper functions for error display
function has_error_profile($field, $errors) {
    return isset($errors[$field]) && !empty($errors[$field]);
}

function get_field_errors_profile($field, $errors) {
    return has_error_profile($field, $errors) ? $errors[$field] : [];
}

function get_all_errors_profile($errors) {
    $all = [];
    foreach ($errors as $field => $messages) {
        foreach ($messages as $msg) {
            $all[] = $msg;
        }
    }
    return $all;
}

// process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // read and trim inputs
    $form_data['email'] = trim($_POST['email'] ?? '');
    $form_data['first_name'] = trim($_POST['first_name'] ?? '');
    $form_data['last_name'] = trim($_POST['last_name'] ?? '');
    $form_data['phone'] = trim($_POST['phone'] ?? '');
    $form_data['country'] = trim($_POST['country'] ?? '');
    $form_data['city'] = trim($_POST['city'] ?? '');
    
    // Freelancer fields
    if ($is_freelancer) {
        $form_data['professional_title'] = trim($_POST['professional_title'] ?? '');
        $form_data['bio'] = trim($_POST['bio'] ?? '');
        $form_data['skills'] = trim($_POST['skills'] ?? '');
        $form_data['years_experience'] = trim($_POST['years_experience'] ?? '');
    }
    
    // Password fields (not preserved)
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // validation
    
    // Email validation
    $email_errors = validate_email_format_profile($form_data['email']);
    if (!empty($email_errors)) {
        $errors['email'] = $email_errors;
    } elseif (!is_email_unique_except_self($form_data['email'], $pdo, $user_id)) {
        $errors['email'] = ['This email is already in use by another account.'];
    }
    
    // First Name validation
    $first_name_errors = validate_name_field($form_data['first_name'], 'First Name');
    if (!empty($first_name_errors)) {
        $errors['first_name'] = $first_name_errors;
    }
    
    // Last Name validation
    $last_name_errors = validate_name_field($form_data['last_name'], 'Last Name');
    if (!empty($last_name_errors)) {
        $errors['last_name'] = $last_name_errors;
    }
    
    // Phone validation
    $phone_errors = validate_phone_number($form_data['phone']);
    if (!empty($phone_errors)) {
        $errors['phone'] = $phone_errors;
    }
    
    // Country validation
    if (empty($form_data['country'])) {
        $errors['country'] = ['Country is required.'];
    } elseif (!in_array($form_data['country'], $countries)) {
        $errors['country'] = ['Please select a valid country.'];
    }
    
    // City validation
    $city_errors = validate_city_field($form_data['city']);
    if (!empty($city_errors)) {
        $errors['city'] = $city_errors;
    }
    
    // Password change validation (only if user is trying to change password)
    $changing_password = !empty($new_password) || !empty($confirm_password);
    
    if ($changing_password) {
        // Current password is required when changing
        if (empty($current_password)) {
            $errors['current_password'] = ['Current password is required to change your password.'];
        } else {
            // Verify current password
            $stmt = $pdo->prepare('SELECT password FROM users WHERE user_id = :user_id');
            $stmt->execute([':user_id' => $user_id]);
            $stored_password = $stmt->fetchColumn();
            
            if (!password_verify($current_password, $stored_password)) {
                $errors['current_password'] = ['Current password is incorrect.'];
            }
        }
        
        // New password validation
        if (empty($new_password)) {
            $errors['new_password'] = ['New password is required.'];
        } else {
            $password_errors = validate_password_strength($new_password);
            if (!empty($password_errors)) {
                $errors['new_password'] = $password_errors;
            }
        }
        
        // Confirm password
        if (empty($confirm_password)) {
            $errors['confirm_password'] = ['Please confirm your new password.'];
        } elseif ($new_password !== $confirm_password) {
            $errors['confirm_password'] = ['Passwords do not match.'];
        }
    }
    
    // Freelancer professional fields validation
    if ($is_freelancer) {
        // Professional Title (required 10-100 chars)
        $title = $form_data['professional_title'];
        if (empty($title)) {
            $errors['professional_title'] = ['Professional Title is required.'];
        } elseif (strlen($title) < 10 || strlen($title) > 100) {
            $errors['professional_title'] = ['Professional Title must be between 10 and 100 characters.'];
        }
        
        // Bio (required 50-500 chars)
        $bio = $form_data['bio'];
        if (empty($bio)) {
            $errors['bio'] = ['Bio/Description is required.'];
        } elseif (strlen($bio) < 50 || strlen($bio) > 500) {
            $errors['bio'] = ['Bio/Description must be between 50 and 500 characters.'];
        }
        
        // Skills (optional, max 200 chars)
        $skills = $form_data['skills'];
        if (!empty($skills) && strlen($skills) > 200) {
            $errors['skills'] = ['Skills must not exceed 200 characters.'];
        }
        
        // Years of Experience (optional, 0-50)
        $years = $form_data['years_experience'];
        if ($years !== '' && $years !== null) {
            if (!is_numeric($years) || (int)$years < 0 || (int)$years > 50) {
                $errors['years_experience'] = ['Years of Experience must be a number between 0 and 50.'];
            }
        }
    }
    
    // Profile photo validation and upload (if uploaded)
    $photo_uploaded = isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE;
    $new_photo_path = null;
    
    if ($photo_uploaded) {
        $upload_res = upload_image($_FILES['profile_photo'], 'profiles', $user_id, 'profile_photo', 2 * 1024 * 1024, 300, 300);
        if ($upload_res['success']) {
            $new_photo_path = $upload_res['path'];
        } else {
            $errors['profile_photo'] = $upload_res['errors'];
        }
    }
    
    // update database if no errors
    if (empty($errors)) {
        try {
            if (empty($errors)) {
                // Build update query
                $update_fields = [
                    'email = :email',
                    'first_name = :first_name',
                    'last_name = :last_name',
                    'phone = :phone',
                    'country = :country',
                    'city = :city'
                ];
                
                $params = [
                    ':email' => $form_data['email'],
                    ':first_name' => $form_data['first_name'],
                    ':last_name' => $form_data['last_name'],
                    ':phone' => $form_data['phone'],
                    ':country' => $form_data['country'],
                    ':city' => $form_data['city'],
                    ':user_id' => $user_id
                ];
                
                // Add photo if uploaded
                if ($new_photo_path) {
                    $update_fields[] = 'profile_photo = :profile_photo';
                    $params[':profile_photo'] = $new_photo_path;
                }
                
                // Add password if changing
                if ($changing_password && empty($errors)) {
                    $update_fields[] = 'password = :password';
                    $params[':password'] = password_hash($new_password, PASSWORD_DEFAULT);
                }
                
                // Add freelancer fields
                if ($is_freelancer) {
                    $update_fields[] = 'professional_title = :professional_title';
                    $update_fields[] = 'bio = :bio';
                    $update_fields[] = 'skills = :skills';
                    $update_fields[] = 'years_experience = :years_experience';
                    
                    $params[':professional_title'] = $form_data['professional_title'];
                    $params[':bio'] = $form_data['bio'];
                    $params[':skills'] = !empty($form_data['skills']) ? $form_data['skills'] : null;
                    $params[':years_experience'] = ($form_data['years_experience'] !== '' && $form_data['years_experience'] !== null) 
                        ? (int)$form_data['years_experience'] 
                        : null;
                }
                
                $sql = 'UPDATE users SET ' . implode(', ', $update_fields) . ' WHERE user_id = :user_id';
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                
                // Update session variables
                $_SESSION['first_name'] = $form_data['first_name'];
                $_SESSION['last_name'] = $form_data['last_name'];
                $_SESSION['email'] = $form_data['email'];
                
                if ($new_photo_path) {
                    $_SESSION['profile_photo'] = $new_photo_path;
                }
                
                // Set success message
                $success_message = 'Your profile has been updated successfully!';
                
                // Refresh user data
                $user_data = fetch_user_data($pdo, $user_id);
                $form_data = [
                    'email' => $user_data['email'],
                    'first_name' => $user_data['first_name'],
                    'last_name' => $user_data['last_name'],
                    'phone' => $user_data['phone'],
                    'country' => $user_data['country'],
                    'city' => $user_data['city'],
                    'professional_title' => $user_data['professional_title'] ?? '',
                    'bio' => $user_data['bio'] ?? '',
                    'skills' => $user_data['skills'] ?? '',
                    'years_experience' => $user_data['years_experience'] ?? ''
                ];
            }
        } catch (Throwable $e) {
                error_log("PROFILE UPLOAD ERROR: ".$e->getMessage()." in ".$e->getFile().":".$e->getLine());
                $errors['database'] = ['Upload failed. Check server error log.'];
}

    }
}

// Format registration date
$member_since = date('F Y', strtotime($user_data['registration_date']));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <h1>My Profile</h1>
            
            <?php if (!empty($success_message)): ?>
                <div class="message-success">
                    <p><?php echo htmlspecialchars($success_message); ?></p>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="error-summary">
                    <strong>Please fix the following errors:</strong>
                    <ul>
                        <?php foreach (get_all_errors_profile($errors) as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="profile.php" enctype="multipart/form-data" novalidate>
            <div class="profile-layout">
                <!-- LEFT COLUMN: Profile Card + Stats -->
                <div class="profile-left">
                    <!-- Profile Card -->
                    <div class="profile-card-large">
                        <label for="profile_photo" class="profile-avatar-upload" title="Click to change profile photo">
                            <div class="profile-avatar-large">
                                <?php 
                                $photo = $user_data['profile_photo'];
                                $photoFs = $photo ? __DIR__ . '/' . $photo : '';
                                if ($photo && file_exists($photoFs)):
 
                                ?>
                                    <img src="<?php echo htmlspecialchars($photo); ?>" alt="Profile photo" class="profile-photo-large">
                                <?php else: ?>
                                    <span class="profile-initials-large">
                                        <?php 
                                        echo strtoupper(substr($user_data['first_name'], 0, 1) . substr($user_data['last_name'], 0, 1)); 
                                        ?>
                                    </span>
                                <?php endif; ?>
                                <span class="profile-avatar-overlay">
                                    <span class="camera-icon">&#128247;</span>
                                    <span class="overlay-text">Change Photo</span>
                                </span>
                            </div>
                        </label>
                        
                        <!-- Hidden file input for profile photo -->
                        <input type="file" 
                               id="profile_photo" 
                               name="profile_photo" 
                               accept="image/jpeg,image/jpg,image/png"
                               class="<?php echo has_error_profile('profile_photo', $errors) ? 'input-error' : ''; ?>">
                        <p class="profile-photo-hint">Click photo to change (JPG/PNG, max 2MB)</p>
                        <?php if (has_error_profile('profile_photo', $errors)): ?>
                            <?php foreach (get_field_errors_profile('profile_photo', $errors) as $err): ?>
                                <p class="field-error" style="text-align: center;"><?php echo htmlspecialchars($err); ?></p>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        
                        <h2 class="profile-full-name">
                            <?php echo htmlspecialchars($user_data['first_name'] . ' ' . $user_data['last_name']); ?>
                        </h2>
                        
                        <span class="role-badge role-badge-<?php echo strtolower($user_data['role']); ?>">
                            <?php echo htmlspecialchars($user_data['role']); ?>
                        </span>
                        
                        <p class="profile-email-large"><?php echo htmlspecialchars($user_data['email']); ?></p>
                        
                        <p class="profile-member-since">Member since <?php echo $member_since; ?></p>
                    </div>
                    
                    <!-- Statistics Card (Freelancers Only) -->
                    <?php if ($is_freelancer && $freelancer_stats): ?>
                    <div class="stats-card">
                        <h3 class="stats-title">Statistics</h3>
                        <div class="stats-grid">
                            <div class="stat-card">
                                <span class="stat-number"><?php echo $freelancer_stats['total_services']; ?></span>
                                <span class="stat-label">Total Services</span>
                            </div>
                            <div class="stat-card stat-card-active">
                                <span class="stat-number"><?php echo $freelancer_stats['active_services']; ?></span>
                                <span class="stat-label">Active Services</span>
                            </div>
                            <div class="stat-card stat-card-featured <?php echo $freelancer_stats['featured_services'] >= 3 ? 'stat-card-featured-limit' : ''; ?>">
                                <span class="stat-number">
                                    <?php echo $freelancer_stats['featured_services']; ?>/3
                                </span>
                                <span class="stat-label">Featured Services</span>
                            </div>
                            <div class="stat-card">
                                <span class="stat-number"><?php echo $freelancer_stats['completed_orders']; ?></span>
                                <span class="stat-label">Completed Orders</span>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- RIGHT COLUMN: Edit Profile Form -->
                <div class="profile-right">
                        
                        <!-- Account Information Section -->
                        <div class="form-section">
                            <h2 class="form-section-title">Account Information</h2>
                            
                            <div class="form-group <?php echo has_error_profile('email', $errors) ? 'has-error' : ''; ?>">
                                <label for="email">Email <span class="required">*</span></label>
                                <input type="email" 
                                       id="email" 
                                       name="email" 
                                       value="<?php echo htmlspecialchars($form_data['email']); ?>" 
                                       placeholder="Enter your email address"
                                       class="<?php echo has_error_profile('email', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <?php foreach (get_field_errors_profile('email', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <h3 class="form-subsection-title">Change Password</h3>
                            <p class="form-hint">Leave blank if you don't want to change your password.</p>
                            
                            <div class="form-group <?php echo has_error_profile('current_password', $errors) ? 'has-error' : ''; ?>">
                                <label for="current_password">Current Password</label>
                                <input type="password" 
                                       id="current_password" 
                                       name="current_password" 
                                       placeholder="Enter current password"
                                       class="<?php echo has_error_profile('current_password', $errors) ? 'input-error' : ''; ?>">
                                <?php foreach (get_field_errors_profile('current_password', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group form-group-half <?php echo has_error_profile('new_password', $errors) ? 'has-error' : ''; ?>">
                                    <label for="new_password">New Password</label>
                                    <input type="password" 
                                           id="new_password" 
                                           name="new_password" 
                                           placeholder="Enter new password"
                                           class="<?php echo has_error_profile('new_password', $errors) ? 'input-error' : ''; ?>">
                                    <small class="field-hint">Min 8 characters with uppercase, lowercase, number, and special character</small>
                                    <?php foreach (get_field_errors_profile('new_password', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="form-group form-group-half <?php echo has_error_profile('confirm_password', $errors) ? 'has-error' : ''; ?>">
                                    <label for="confirm_password">Confirm New Password</label>
                                    <input type="password" 
                                           id="confirm_password" 
                                           name="confirm_password" 
                                           placeholder="Confirm new password"
                                           class="<?php echo has_error_profile('confirm_password', $errors) ? 'input-error' : ''; ?>">
                                    <?php foreach (get_field_errors_profile('confirm_password', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Personal Information Section -->
                        <div class="form-section">
                            <h2 class="form-section-title">Personal Information</h2>
                            
                            <div class="form-row">
                                <div class="form-group form-group-half <?php echo has_error_profile('first_name', $errors) ? 'has-error' : ''; ?>">
                                    <label for="first_name">First Name <span class="required">*</span></label>
                                    <input type="text" 
                                           id="first_name" 
                                           name="first_name" 
                                           value="<?php echo htmlspecialchars($form_data['first_name']); ?>" 
                                           placeholder="Enter your first name"
                                           class="<?php echo has_error_profile('first_name', $errors) ? 'input-error' : ''; ?>"
                                           required>
                                    <?php foreach (get_field_errors_profile('first_name', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="form-group form-group-half <?php echo has_error_profile('last_name', $errors) ? 'has-error' : ''; ?>">
                                    <label for="last_name">Last Name <span class="required">*</span></label>
                                    <input type="text" 
                                           id="last_name" 
                                           name="last_name" 
                                           value="<?php echo htmlspecialchars($form_data['last_name']); ?>" 
                                           placeholder="Enter your last name"
                                           class="<?php echo has_error_profile('last_name', $errors) ? 'input-error' : ''; ?>"
                                           required>
                                    <?php foreach (get_field_errors_profile('last_name', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <div class="form-group <?php echo has_error_profile('phone', $errors) ? 'has-error' : ''; ?>">
                                <label for="phone">Phone Number <span class="required">*</span></label>
                                <input type="tel" 
                                       id="phone" 
                                       name="phone" 
                                       value="<?php echo htmlspecialchars($form_data['phone']); ?>" 
                                       placeholder="Enter 10-digit phone number"
                                       class="<?php echo has_error_profile('phone', $errors) ? 'input-error' : ''; ?>"
                                       maxlength="10"
                                       required>
                                <?php foreach (get_field_errors_profile('phone', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group form-group-half <?php echo has_error_profile('country', $errors) ? 'has-error' : ''; ?>">
                                    <label for="country">Country <span class="required">*</span></label>
                                    <select id="country" 
                                            name="country" 
                                            class="<?php echo has_error_profile('country', $errors) ? 'input-error' : ''; ?>"
                                            required>
                                        <option value="">Select Country</option>
                                        <?php foreach ($countries as $country): ?>
                                            <option value="<?php echo htmlspecialchars($country); ?>" 
                                                    <?php echo $form_data['country'] === $country ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($country); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php foreach (get_field_errors_profile('country', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="form-group form-group-half <?php echo has_error_profile('city', $errors) ? 'has-error' : ''; ?>">
                                    <label for="city">City <span class="required">*</span></label>
                                    <select id="city" 
                                            name="city" 
                                            class="<?php echo has_error_profile('city', $errors) ? 'input-error' : ''; ?>"
                                            required>
                                        <option value="">Select City</option>
                                        <?php foreach ($cities as $city): ?>
                                            <option value="<?php echo htmlspecialchars($city); ?>" 
                                                    <?php echo $form_data['city'] === $city ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($city); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php foreach (get_field_errors_profile('city', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Professional Information Section (Freelancers Only) -->
                        <?php if ($is_freelancer): ?>
                        <div class="form-section">
                            <h2 class="form-section-title">Professional Information</h2>
                            
                            <div class="form-group <?php echo has_error_profile('professional_title', $errors) ? 'has-error' : ''; ?>">
                                <label for="professional_title">Professional Title <span class="required">*</span></label>
                                <input type="text" 
                                       id="professional_title" 
                                       name="professional_title" 
                                       value="<?php echo htmlspecialchars($form_data['professional_title']); ?>" 
                                       placeholder="e.g., Full-Stack Web Developer"
                                       class="<?php echo has_error_profile('professional_title', $errors) ? 'input-error' : ''; ?>"
                                       maxlength="100"
                                       required>
                                <small class="field-hint">10-100 characters</small>
                                <?php foreach (get_field_errors_profile('professional_title', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error_profile('bio', $errors) ? 'has-error' : ''; ?>">
                                <label for="bio">Bio / Description <span class="required">*</span></label>
                                <textarea id="bio" 
                                          name="bio" 
                                          rows="5" 
                                          placeholder="Tell clients about yourself, your experience, and expertise..."
                                          class="<?php echo has_error_profile('bio', $errors) ? 'input-error' : ''; ?>"
                                          maxlength="500"
                                          required><?php echo htmlspecialchars($form_data['bio']); ?></textarea>
                                <small class="field-hint">50-500 characters</small>
                                <?php foreach (get_field_errors_profile('bio', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error_profile('skills', $errors) ? 'has-error' : ''; ?>">
                                <label for="skills">Skills</label>
                                <input type="text" 
                                       id="skills" 
                                       name="skills" 
                                       value="<?php echo htmlspecialchars($form_data['skills']); ?>" 
                                       placeholder="e.g., PHP, MySQL, JavaScript, HTML, CSS"
                                       class="<?php echo has_error_profile('skills', $errors) ? 'input-error' : ''; ?>"
                                       maxlength="200">
                                <small class="field-hint">Comma-separated list of skills (max 200 characters)</small>
                                <?php foreach (get_field_errors_profile('skills', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error_profile('years_experience', $errors) ? 'has-error' : ''; ?>">
                                <label for="years_experience">Years of Experience</label>
                                <input type="number" 
                                       id="years_experience" 
                                       name="years_experience" 
                                       value="<?php echo htmlspecialchars($form_data['years_experience']); ?>" 
                                       placeholder="e.g., 5"
                                       class="<?php echo has_error_profile('years_experience', $errors) ? 'input-error' : ''; ?>"
                                       min="0" 
                                       max="50">
                                <small class="field-hint">Optional (0-50 years)</small>
                                <?php foreach (get_field_errors_profile('years_experience', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Form Actions -->
                        <div class="form-actions">
                            <a href="index.php" class="btn btn-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                </div>
            </div>
            </form>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
