<?php
require_once 'includes/init.php';

// Redirect logged-in users to index.php
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

// Predefined lists for dropdowns
$countries = [
    'United States', 'Canada', 'United Kingdom', 'Germany', 'France',
    'Australia', 'India', 'Japan', 'Brazil', 'Mexico', 'Spain', 'Italy',
    'Netherlands', 'Sweden', 'Switzerland', 'Singapore', 'South Korea',
    'United Arab Emirates', 'Egypt', 'South Africa'
];

$cities = [
    'New York', 'Los Angeles', 'Chicago', 'Houston', 'Phoenix',
    'Toronto', 'Vancouver', 'Montreal', 'London', 'Manchester',
    'Berlin', 'Munich', 'Paris', 'Lyon', 'Sydney', 'Melbourne',
    'Mumbai', 'Delhi', 'Bangalore', 'Tokyo', 'Osaka', 'São Paulo',
    'Mexico City', 'Madrid', 'Barcelona', 'Rome', 'Milan',
    'Amsterdam', 'Stockholm', 'Zurich', 'Singapore', 'Seoul',
    'Dubai', 'Cairo', 'Cape Town', 'Johannesburg'
];

// Initialize variables
$errors = [];
$success_message = '';
$form_data = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'country' => '',
    'city' => '',
    'role' => '',
    'bio' => '',
    'age_verified' => false
];

// validate full name: 2-50 chars, letters and spaces only, at least 2 words
function validate_full_name($name) {
    $name = trim($name);
    $errors = [];
    
    if (empty($name)) {
        $errors[] = 'Full Name is required.';
        return $errors;
    }
    
    if (strlen($name) < 2 || strlen($name) > 50) {
        $errors[] = 'Full Name must be between 2 and 50 characters.';
    }
    
    if (!preg_match('/^[a-zA-Z\s]+$/', $name)) {
        $errors[] = 'Full Name must contain only letters and spaces.';
    }
    
    $words = preg_split('/\s+/', $name);
    $words = array_filter($words, function($w) { return strlen(trim($w)) > 0; });
    if (count($words) < 2) {
        $errors[] = 'Full Name must contain at least 2 words (first and last name).';
    }
    
    return $errors;
}

// validate email format
function validate_email_format($email) {
    $email = trim($email);
    if (empty($email)) {
        return ['Email is required.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['Please enter a valid email address.'];
    }
    return [];
}

// check if email is unique in database
function is_email_unique($email, $pdo) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
    $stmt->execute([':email' => $email]);
    // if the count equal to zero then there is no matches 
    return $stmt->fetchColumn() == 0;
}

// validate password strength
function validate_password($password) {
    $errors = [];
    
    if (empty($password)) {
        $errors[] = 'Password is required.';
        return $errors;
    }
    // pass lenght 
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    // containgn one upper case at least 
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
function validate_phone($phone) {
    $phone = trim($phone);
    if (empty($phone)) {
        return ['Phone Number is required.'];
    }
    if (!preg_match('/^\d{10}$/', $phone)) {
        return ['Phone Number must be exactly 10 digits.'];
    }
    return [];
}

// generate unique 10-digit user ID , with validating the is do not exisit on the data base
function generate_unique_user_id($pdo) {
    $max_attempts = 100;
    $attempts = 0;
    
    do {
        // genarate random integer (id here) between this range
        $id = strval(random_int(1000000000, 9999999999));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE user_id = :id');
        $stmt->execute([':id' => $id]);
        $exists = $stmt->fetchColumn() > 0;
        $attempts++;
    } while ($exists && $attempts < $max_attempts);
    
    if ($exists) {
        throw new Exception('Unable to generate unique user ID.');
    }
    return $id;
}

// split full name into first_name and last_name
function split_full_name($name) {
    $words = preg_split('/\s+/', trim($name));
    $words = array_filter($words, function($w) { return strlen(trim($w)) > 0; });
    $words = array_values($words);
    
    $first_name = $words[0];
    $last_name = implode(' ', array_slice($words, 1));
    
    return ['first_name' => $first_name, 'last_name' => $last_name];
}

// process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // read and trim inputs
    $form_data['full_name'] = trim($_POST['full_name'] ?? '');
    $form_data['email'] = trim($_POST['email'] ?? '');
    $form_data['phone'] = trim($_POST['phone'] ?? '');
    $form_data['country'] = trim($_POST['country'] ?? '');
    $form_data['city'] = trim($_POST['city'] ?? '');
    $form_data['role'] = trim($_POST['role'] ?? '');
    $form_data['bio'] = trim($_POST['bio'] ?? '');
    $form_data['age_verified'] = isset($_POST['age_verified']);
    
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // validate full name
    $name_errors = validate_full_name($form_data['full_name']);
    if (!empty($name_errors)) {
        $errors['full_name'] = $name_errors;
    }
    
    // validate email
    $email_errors = validate_email_format($form_data['email']);
    if (!empty($email_errors)) {
        $errors['email'] = $email_errors;
    }
    
    // validate password
    $password_errors = validate_password($password);
    if (!empty($password_errors)) {
        $errors['password'] = $password_errors;
    }
    
    // validate confirm password
    if (empty($confirm_password)) {
        $errors['confirm_password'] = ['Confirm Password is required.'];
    } elseif ($password !== $confirm_password) {
        $errors['confirm_password'] = ['Passwords do not match.'];
    }
    
    // validate phone
    $phone_errors = validate_phone($form_data['phone']);
    if (!empty($phone_errors)) {
        $errors['phone'] = $phone_errors;
    }
    
    // Validate Country
    if (empty($form_data['country'])) {
        $errors['country'] = ['Country is required.'];
    } elseif (!in_array($form_data['country'], $countries)) {
        $errors['country'] = ['Please select a valid country.'];
    }
    
    // Validate City
    if (empty($form_data['city'])) {
        $errors['city'] = ['City is required.'];
    } elseif (!in_array($form_data['city'], $cities)) {
        $errors['city'] = ['Please select a valid city.'];
    }
    
    // Validate Role
    if (empty($form_data['role'])) {
        $errors['role'] = ['Account Type is required.'];
    } elseif (!in_array($form_data['role'], ['Client', 'Freelancer'])) {
        $errors['role'] = ['Please select a valid account type.'];
    }
    
    // Validate Bio (required for Freelancer only) max = 500 chars 
    if ($form_data['role'] === 'Freelancer' && empty($form_data['bio'])) {
        $errors['bio'] = ['Bio is required for Freelancers.'];
    }
    if (!empty($form_data['bio']) && strlen($form_data['bio']) > 500) {
        $errors['bio'] = ['Bio must not exceed 500 characters.'];
    }
    
    // Validate Age Verification
    if (!$form_data['age_verified']) {
        $errors['age_verified'] = ['You must confirm that you are 18+ years old.'];
    }
    

    // we have finished the checking for the errors on the local , so now we move to the db validations , if no errors above


    // Database validations 
    if (empty($errors['email'])) {
        try {
            $pdo = db_connect();
            if (!is_email_unique($form_data['email'], $pdo)) {
                $errors['email'] = ['This email is already registered.'];
            }
        } catch (Exception $e) {
            $errors['database'] = ['Database connection error. Please try again later.'];
        }
    }
    
    // If no errors, create the user
    if (empty($errors)) {
        try {
            $pdo = db_connect();
            
            // Generate unique user ID
            $user_id = generate_unique_user_id($pdo);
            
            // Split full name
            $name_parts = split_full_name($form_data['full_name']);
            
            // Hash password
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert user
            $sql = 'INSERT INTO users (user_id, first_name, last_name, email, password, phone, country, city, role, status, profile_photo, rating)
                    VALUES (:user_id, :first_name, :last_name, :email, :password, :phone, :country, :city, :role, :status, :profile_photo, :rating)';
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user_id' => $user_id,
                ':first_name' => $name_parts['first_name'],
                ':last_name' => $name_parts['last_name'],
                ':email' => $form_data['email'],
                ':password' => $password_hash,
                ':phone' => $form_data['phone'],
                ':country' => $form_data['country'],
                ':city' => $form_data['city'],
                ':role' => $form_data['role'],
                ':status' => 'Active',
                ':profile_photo' => null,
                ':rating' => ($form_data['role'] === 'Freelancer') ? 0.00 : null
            ]);
            
            $success_message = 'Account created successfully! Please login.';
            
            // Clear form data on success
            $form_data = [
                'full_name' => '',
                'email' => '',
                'phone' => '',
                'country' => '',
                'city' => '',
                'role' => '',
                'bio' => '',
                'age_verified' => false
            ];
            
        } catch (Exception $e) {
            $errors['database'] = ['An error occurred while creating your account. Please try again.'];
        }
    }
}

// Helper to check if a field has errors
function has_error($field, $errors) {
    return isset($errors[$field]) && !empty($errors[$field]);
}

// Helper to get error messages for a field
function get_field_errors($field, $errors) {
    if (has_error($field, $errors)) {
        return $errors[$field];
    }
    return [];
}

// Get all error messages as flat array for summary
function get_all_errors($errors) {
    $all = [];
    foreach ($errors as $field => $messages) {
        foreach ($messages as $msg) {
            $all[] = $msg;
        }
    }
    return $all;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Your Account - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- reddeiricting to the login page after 2 seconds -->
    <?php if (!empty($success_message)): ?>
    <meta http-equiv="refresh" content="2;url=login.php">
    <?php endif; ?>

</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <div class="form-container">
                <h1>Create Your Account</h1>
                <!-- if the account have been created -->
                <?php if (!empty($success_message)): ?>
                    <div class="message-success">
                        <p><?php echo htmlspecialchars($success_message); ?></p>
                        <p><small>Redirecting to login page...</small></p>
                    </div>
                <?php else: ?>
                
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
                    
                    <form method="POST" action="signup.php" novalidate>
                        
                        <!-- Personal Information Section -->
                        <div class="form-section">
                            <h2 class="form-section-title">Personal Information</h2>
                            
                            <div class="form-group <?php echo has_error('full_name', $errors) ? 'has-error' : ''; ?>">
                                <label for="full_name">Full Name <span class="required">*</span></label>
                                <input type="text" 
                                       id="full_name" 
                                       name="full_name" 
                                       value="<?php echo htmlspecialchars($form_data['full_name']); ?>" 
                                       placeholder="Enter your full name"
                                       class="<?php echo has_error('full_name', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <?php foreach (get_field_errors('full_name', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error('email', $errors) ? 'has-error' : ''; ?>">
                                <label for="email">Email <span class="required">*</span></label>
                                <input type="email" 
                                       id="email" 
                                       name="email" 
                                       value="<?php echo htmlspecialchars($form_data['email']); ?>" 
                                       placeholder="Enter your email address"
                                       class="<?php echo has_error('email', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <?php foreach (get_field_errors('email', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error('phone', $errors) ? 'has-error' : ''; ?>">
                                <label for="phone">Phone Number <span class="required">*</span></label>
                                <input type="tel" 
                                       id="phone" 
                                       name="phone" 
                                       value="<?php echo htmlspecialchars($form_data['phone']); ?>" 
                                       placeholder="Enter 10-digit phone number"
                                       class="<?php echo has_error('phone', $errors) ? 'input-error' : ''; ?>"
                                       maxlength="10"
                                       required>
                                <?php foreach (get_field_errors('phone', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group form-group-half <?php echo has_error('country', $errors) ? 'has-error' : ''; ?>">
                                    <label for="country">Country <span class="required">*</span></label>
                                    <select id="country" 
                                            name="country" 
                                            class="<?php echo has_error('country', $errors) ? 'input-error' : ''; ?>"
                                            required>
                                        <option value="">Select Country</option>
                                        <?php foreach ($countries as $country): ?>
                                            <option value="<?php echo htmlspecialchars($country); ?>" 
                                                    <?php echo $form_data['country'] === $country ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($country); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php foreach (get_field_errors('country', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="form-group form-group-half <?php echo has_error('city', $errors) ? 'has-error' : ''; ?>">
                                    <label for="city">City <span class="required">*</span></label>
                                    <select id="city" 
                                            name="city" 
                                            class="<?php echo has_error('city', $errors) ? 'input-error' : ''; ?>"
                                            required>
                                        <option value="">Select City</option>
                                        <?php foreach ($cities as $city): ?>
                                            <option value="<?php echo htmlspecialchars($city); ?>" 
                                                    <?php echo $form_data['city'] === $city ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($city); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php foreach (get_field_errors('city', $errors) as $err): ?>
                                        <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Account Security Section -->
                        <div class="form-section">
                            <h2 class="form-section-title">Account Security</h2>
                            
                            <div class="form-group <?php echo has_error('password', $errors) ? 'has-error' : ''; ?>">
                                <label for="password">Password <span class="required">*</span></label>
                                <input type="password" 
                                       id="password" 
                                       name="password" 
                                       placeholder="Create a strong password"
                                       class="<?php echo has_error('password', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <small class="field-hint">Min 8 characters with uppercase, lowercase, number, and special character</small>
                                <?php foreach (get_field_errors('password', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error('confirm_password', $errors) ? 'has-error' : ''; ?>">
                                <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                                <input type="password" 
                                       id="confirm_password" 
                                       name="confirm_password" 
                                       placeholder="Confirm your password"
                                       class="<?php echo has_error('confirm_password', $errors) ? 'input-error' : ''; ?>"
                                       required>
                                <?php foreach (get_field_errors('confirm_password', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Account Type Section -->
                        <div class="form-section">
                            <h2 class="form-section-title">Account Type</h2>
                            
                            <div class="form-group <?php echo has_error('role', $errors) ? 'has-error' : ''; ?>">
                                <label>I want to register as: <span class="required">*</span></label>
                                <div class="radio-group">
                                    <label class="radio-label">
                                        <input type="radio" 
                                               name="role" 
                                               value="Client" 
                                               <?php echo $form_data['role'] === 'Client' ? 'checked' : ''; ?>>
                                        <span class="radio-text">Client</span>
                                        <span class="radio-description">I want to hire freelancers for my projects</span>
                                    </label>
                                    <label class="radio-label">
                                        <input type="radio" 
                                               name="role" 
                                               value="Freelancer" 
                                               <?php echo $form_data['role'] === 'Freelancer' ? 'checked' : ''; ?>>
                                        <span class="radio-text">Freelancer</span>
                                        <span class="radio-description">I want to offer my services to clients</span>
                                    </label>
                                </div>
                                <?php foreach (get_field_errors('role', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error('bio', $errors) ? 'has-error' : ''; ?>">
                                <label for="bio">Bio / About <span class="required-freelancer">* Required for Freelancers</span></label>
                                <textarea id="bio" 
                                          name="bio" 
                                          rows="4" 
                                          placeholder="Tell us about yourself, your skills, and experience..."
                                          class="<?php echo has_error('bio', $errors) ? 'input-error' : ''; ?>"
                                          maxlength="500"><?php echo htmlspecialchars($form_data['bio']); ?></textarea>
                                <small class="field-hint">Max 500 characters</small>
                                <?php foreach (get_field_errors('bio', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-group <?php echo has_error('age_verified', $errors) ? 'has-error' : ''; ?>">
                                <label class="checkbox-label">
                                    <input type="checkbox" 
                                           name="age_verified" 
                                           value="1"
                                           <?php echo $form_data['age_verified'] ? 'checked' : ''; ?>>
                                    <span class="checkbox-text">I am 18+ years old <span class="required">*</span></span>
                                </label>
                                <?php foreach (get_field_errors('age_verified', $errors) as $err): ?>
                                    <span class="field-error"><?php echo htmlspecialchars($err); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="form-actions">
                            <a href="index.php" class="btn btn-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Create Account</button>
                        </div>
                        
                        <p class="form-footer-text">
                            Already have an account? <a href="login.php">Login</a>
                        </p>
                        
                        <p class="form-footer-text form-terms">
                            By creating an account, you agree to our 
                            <a href="terms.php">Terms of Service</a> and 
                            <a href="privacy.php">Privacy Policy</a>.
                        </p>
                    </form>
                    
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
