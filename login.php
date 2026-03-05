<?php
require_once 'includes/init.php';

// lockout constants
define('MAX_LOGIN_ATTEMPTS', 5);
define('ATTEMPT_WINDOW_MINUTES', 15);
define('LOCKOUT_DURATION_MINUTES', 30);

// helper functions for login attempts

// get login attempt record for an email
function get_login_attempts($pdo, $email) {
    $stmt = $pdo->prepare('SELECT attempt_count, first_attempt_at, locked_until FROM login_attempts WHERE email = :email');
    $stmt->execute([':email' => $email]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// check if account is currently locked
// returns: false if not locked, or minutes remaining if locked
function check_lockout($pdo, $email) {
    $record = get_login_attempts($pdo, $email);
    
    if ($record && $record['locked_until']) {
        $locked_until = strtotime($record['locked_until']);
        $now = time();
        
        if ($locked_until > $now) {
            // Still locked - return minutes remaining
            return ceil(($locked_until - $now) / 60);
        }
    }
    
    return false;
}

// record a failed login attempt
// returns: array with 'locked' (bool), 'attempts_remaining' (int or null), 'lock_minutes' (int or null)
function record_failed_attempt($pdo, $email) {
    $record = get_login_attempts($pdo, $email);
    $now = date('Y-m-d H:i:s');
    $window_start = date('Y-m-d H:i:s', strtotime("-" . ATTEMPT_WINDOW_MINUTES . " minutes"));
    
    if (!$record) {
        // First failed attempt - create new record
        $stmt = $pdo->prepare('INSERT INTO login_attempts (email, attempt_count, first_attempt_at, locked_until) 
                               VALUES (:email, 1, :first_attempt, NULL)');
        $stmt->execute([':email' => $email, ':first_attempt' => $now]);
        return ['locked' => false, 'attempts_remaining' => null, 'lock_minutes' => null];
    }
    
    // Check if currently locked
    if ($record['locked_until']) {
        $locked_until = strtotime($record['locked_until']);
        if ($locked_until > time()) {
            $minutes = ceil(($locked_until - time()) / 60);
            return ['locked' => true, 'attempts_remaining' => null, 'lock_minutes' => $minutes];
        }
    }
    
    // Check if window expired - reset if so
    if ($record['first_attempt_at'] && strtotime($record['first_attempt_at']) < strtotime($window_start)) {
        $stmt = $pdo->prepare('UPDATE login_attempts SET attempt_count = 1, first_attempt_at = :first_attempt, locked_until = NULL 
                               WHERE email = :email');
        $stmt->execute([':email' => $email, ':first_attempt' => $now]);
        return ['locked' => false, 'attempts_remaining' => null, 'lock_minutes' => null];
    }
    
    // Increment attempt count within window
    $new_count = $record['attempt_count'] + 1;
    
    if ($new_count >= MAX_LOGIN_ATTEMPTS) {
        // Lock the account
        $lock_until = date('Y-m-d H:i:s', strtotime("+" . LOCKOUT_DURATION_MINUTES . " minutes"));
        $stmt = $pdo->prepare('UPDATE login_attempts SET attempt_count = :count, locked_until = :lock_until WHERE email = :email');
        $stmt->execute([':email' => $email, ':count' => $new_count, ':lock_until' => $lock_until]);
        return ['locked' => true, 'attempts_remaining' => 0, 'lock_minutes' => LOCKOUT_DURATION_MINUTES];
    }
    
    // Update count
    $stmt = $pdo->prepare('UPDATE login_attempts SET attempt_count = :count WHERE email = :email');
    $stmt->execute([':email' => $email, ':count' => $new_count]);
    
    // Show remaining attempts after 3rd failure
    $remaining = ($new_count >= 3) ? (MAX_LOGIN_ATTEMPTS - $new_count) : null;
    return ['locked' => false, 'attempts_remaining' => $remaining, 'lock_minutes' => null];
}

// clear login attempts on successful login
function clear_login_attempts($pdo, $email) {
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE email = :email');
    $stmt->execute([':email' => $email]);
}

// redirect if already logged in
if (is_logged_in()) {
    $role = current_role();
    if ($role === 'Client') {
        header('Location: browse-services.php');
    } else {
        header('Location: my-services.php');
    }
    exit;
}

// initialize variables
$errors = [];
$email = '';
$flash = get_flash_message();

// process login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Validate required fields
    if (empty($email)) {
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    
    if (empty($password)) {
        $errors['password'] = 'Password is required.';
    }
    
    // If no validation errors, attempt login
    if (empty($errors)) {
        try {
            $pdo = db_connect();
            
            // Check if account is locked first
            $lock_minutes = check_lockout($pdo, $email);
            if ($lock_minutes !== false) {
                $errors['general'] = "Account temporarily locked. Please try again in {$lock_minutes} minutes.";
            } else {
                // Fetch user by email
                $stmt = $pdo->prepare('SELECT user_id, first_name, last_name, email, password, role, status, profile_photo 
                                       FROM users WHERE email = :email LIMIT 1');
                $stmt->execute([':email' => $email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$user || !password_verify($password, $user['password'])) {
                    // Invalid credentials - record failed attempt
                    $attempt_result = record_failed_attempt($pdo, $email);
                    
                    if ($attempt_result['locked']) {
                        $errors['general'] = "Account temporarily locked. Please try again in {$attempt_result['lock_minutes']} minutes.";
                    } else {
                        $errors['general'] = 'Invalid email or password.';
                        if ($attempt_result['attempts_remaining'] !== null) {
                            $errors['attempts'] = $attempt_result['attempts_remaining'] . ' attempt(s) remaining.';
                        }
                    }
                } else {
                    // Password is correct - check account status
                    if ($user['status'] !== 'Active') {
                        $errors['general'] = 'Account is inactive. Please contact support.';
                    } else {
                        // Successful login - clear failed attempts
                        clear_login_attempts($pdo, $email);
                        
                        // Preserve cart if exists
                        $cart = $_SESSION['cart'] ?? [];
                        
                        // Set session variables (DO NOT store password)
                        $_SESSION['is_logged_in'] = true;
                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['first_name'] = $user['first_name'];
                        $_SESSION['last_name'] = $user['last_name'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['profile_photo'] = $user['profile_photo'];
                        $_SESSION['last_activity'] = time();
                        
                        // Restore cart
                        $_SESSION['cart'] = $cart;
                        
                        // Redirect based on role
                        if ($user['role'] === 'Client') {
                            header('Location: browse-services.php');
                        } else {
                            header('Location: my-services.php');
                        }
                        exit;
                    }
                }
            }
        } catch (Exception $e) {
            $errors['general'] = 'An error occurred. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <div class="form-container form-container-sm">
                <h1>Login to Your Account</h1>
                
                <?php if ($flash): ?>
                    <div class="message-<?php echo $flash['type'] === 'success' ? 'success' : 'warning'; ?>">
                        <p><?php echo htmlspecialchars($flash['message']); ?></p>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($errors['general'])): ?>
                    <div class="error-summary">
                        <p><?php echo htmlspecialchars($errors['general']); ?></p>
                        <?php if (!empty($errors['attempts'])): ?>
                            <p class="attempts-warning"><?php echo htmlspecialchars($errors['attempts']); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="login.php" novalidate>
                    <div class="form-section">
                        <div class="form-group <?php echo isset($errors['email']) ? 'has-error' : ''; ?>">
                            <label for="email">Email <span class="required">*</span></label>
                            <input type="email" 
                                   id="email" 
                                   name="email" 
                                   value="<?php echo htmlspecialchars($email); ?>" 
                                   placeholder="Enter your email"
                                   class="<?php echo isset($errors['email']) ? 'input-error' : ''; ?>"
                                   required>
                            <?php if (isset($errors['email'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['email']); ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group <?php echo isset($errors['password']) ? 'has-error' : ''; ?>">
                            <label for="password">Password <span class="required">*</span></label>
                            <input type="password" 
                                   id="password" 
                                   name="password" 
                                   placeholder="Enter your password"
                                   class="<?php echo isset($errors['password']) ? 'input-error' : ''; ?>"
                                   required>
                            <?php if (isset($errors['password'])): ?>
                                <span class="field-error"><?php echo htmlspecialchars($errors['password']); ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group form-group-inline">
                            <label class="checkbox-label">
                                <input type="checkbox" name="remember_me" value="1">
                                <span class="checkbox-text">Remember me</span>
                            </label>
                            <a href="forgot-password.php" class="forgot-link">Forgot password?</a>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="index.php" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Login</button>
                    </div>
                    
                    <p class="form-footer-text">
                        Don't have an account? <a href="signup.php">Sign up</a>
                    </p>
                </form>
            </div>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
