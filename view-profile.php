<?php
require_once 'includes/init.php';

// step 1: validate user id
$profile_user_id = isset($_GET['id']) ? trim($_GET['id']) : null;

// validate: must be 10-digit numeric string
if (!$profile_user_id || !preg_match('/^\d{10}$/', $profile_user_id)) {
    $_SESSION['flash_message'] = 'Invalid user ID.';
    $_SESSION['flash_type'] = 'error';
    header('Location: browse-services.php');
    exit;
}

// step 2: fetch user data
$pdo = db_connect();

$sql = 'SELECT user_id, first_name, last_name, email, country, city, role, status,
               profile_photo, rating, registration_date, professional_title, bio, skills
        FROM users 
        WHERE user_id = :user_id 
        LIMIT 1';
$stmt = $pdo->prepare($sql);
$stmt->execute([':user_id' => $profile_user_id]);
$profile_user = $stmt->fetch(PDO::FETCH_ASSOC);

// user not found
if (!$profile_user) {
    $_SESSION['flash_message'] = 'User not found.';
    $_SESSION['flash_type'] = 'error';
    header('Location: browse-services.php');
    exit;
}

// Check if user is active
if ($profile_user['status'] !== 'Active') {
    $_SESSION['flash_message'] = 'This profile is not available.';
    $_SESSION['flash_type'] = 'error';
    header('Location: browse-services.php');
    exit;
}

// step 3: prepare display data
$full_name = trim($profile_user['first_name'] . ' ' . $profile_user['last_name']);
$initials = strtoupper(substr($profile_user['first_name'], 0, 1) . substr($profile_user['last_name'], 0, 1));
$member_since = date('F Y', strtotime($profile_user['registration_date']));
$location = '';
if (!empty($profile_user['city']) && !empty($profile_user['country'])) {
    $location = $profile_user['city'] . ', ' . $profile_user['country'];
}
$has_photo = !empty($profile_user['profile_photo']) && file_exists($profile_user['profile_photo']);
$is_freelancer = ($profile_user['role'] === 'Freelancer');

// Check if viewing own profile
$is_own_profile = is_logged_in() && current_user_id() === $profile_user_id;

// step 4: fetch freelancer's services (if freelancer)
$services = [];
if ($is_freelancer) {
    $sql_services = 'SELECT service_id, title, category, subcategory, price, delivery_time, 
                            image_1, featured_status, created_date
                     FROM services 
                     WHERE freelancer_id = :freelancer_id 
                     AND status = :status
                     ORDER BY featured_status DESC, created_date DESC
                     LIMIT 6';
    $stmt_services = $pdo->prepare($sql_services);
    $stmt_services->execute([
        ':freelancer_id' => $profile_user_id,
        ':status' => 'Active'
    ]);
    $services = $stmt_services->fetchAll(PDO::FETCH_ASSOC);
}

// parse skills into array
$skills_array = [];
if (!empty($profile_user['skills'])) {
    $skills_array = array_map('trim', explode(',', $profile_user['skills']));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($full_name); ?> - GitLancerHub</title>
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
                <?php if ($is_freelancer): ?>
                    <a href="browse-services.php">Freelancers</a>
                <?php else: ?>
                    <span>Users</span>
                <?php endif; ?>
                <span class="breadcrumb-separator">›</span>
                <span class="breadcrumb-current"><?php echo htmlspecialchars($full_name); ?></span>
            </nav>
            
            <!-- Profile Header Card -->
            <div class="profile-view-card">
                <div class="profile-view-header">
                    <div class="profile-view-avatar">
                        <?php if ($has_photo): ?>
                            <img src="<?php echo htmlspecialchars($profile_user['profile_photo']); ?>" alt="<?php echo htmlspecialchars($full_name); ?>">
                        <?php else: ?>
                            <span class="profile-view-initials"><?php echo $initials; ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="profile-view-info">
                        <h1 class="profile-view-name"><?php echo htmlspecialchars($full_name); ?></h1>
                        
                        <?php if ($is_freelancer && !empty($profile_user['professional_title'])): ?>
                            <p class="profile-view-title"><?php echo htmlspecialchars($profile_user['professional_title']); ?></p>
                        <?php endif; ?>
                        
                        <div class="profile-view-meta">
                            <span class="profile-role-badge profile-role-<?php echo strtolower($profile_user['role']); ?>">
                                <?php echo htmlspecialchars($profile_user['role']); ?>
                            </span>
                            
                            <?php if ($location): ?>
                                <span class="profile-view-location">📍 <?php echo htmlspecialchars($location); ?></span>
                            <?php endif; ?>
                            
                            <span class="profile-view-member">Member since <?php echo $member_since; ?></span>
                        </div>
                        
                        <?php if ($is_own_profile): ?>
                            <a href="profile.php" class="btn btn-secondary btn-sm" style="margin-top: 15px;">Edit My Profile</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Bio Section (Freelancer Only) -->
            <?php if ($is_freelancer && !empty($profile_user['bio'])): ?>
                <div class="profile-section">
                    <h2 class="profile-section-title">About</h2>
                    <div class="profile-bio">
                        <?php echo nl2br(htmlspecialchars($profile_user['bio'])); ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Skills Section (Freelancer Only) -->
            <?php if ($is_freelancer && !empty($skills_array)): ?>
                <div class="profile-section">
                    <h2 class="profile-section-title">Skills</h2>
                    <div class="profile-skills">
                        <?php foreach ($skills_array as $skill): ?>
                            <span class="skill-tag"><?php echo htmlspecialchars($skill); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Services Section (Freelancer Only) -->
            <?php if ($is_freelancer && !empty($services)): ?>
                <div class="profile-section">
                    <h2 class="profile-section-title"><?php echo htmlspecialchars($profile_user['first_name']); ?>'s Services</h2>
                    <div class="profile-services-grid">
                        <?php foreach ($services as $service): ?>
                            <a href="service-details.php?id=<?php echo htmlspecialchars($service['service_id']); ?>" class="recent-card">
                                <div class="recent-card-image">
                                    <?php if (!empty($service['image_1']) && file_exists($service['image_1'])): ?>
                                        <img src="<?php echo htmlspecialchars($service['image_1']); ?>" alt="<?php echo htmlspecialchars($service['title']); ?>">
                                    <?php else: ?>
                                        <div class="recent-card-placeholder">📷</div>
                                    <?php endif; ?>
                                    <?php if ($service['featured_status'] === 'Yes'): ?>
                                        <span class="badge-featured-sm">★</span>
                                    <?php endif; ?>
                                </div>
                                <div class="recent-card-body">
                                    <h4 class="recent-card-title"><?php echo htmlspecialchars(mb_strimwidth($service['title'], 0, 50, '...')); ?></h4>
                                    <span class="recent-card-price">$<?php echo number_format((float)$service['price'], 2); ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php elseif ($is_freelancer): ?>
                <div class="profile-section">
                    <h2 class="profile-section-title"><?php echo htmlspecialchars($profile_user['first_name']); ?>'s Services</h2>
                    <div class="empty-state-sm">
                        <p>This freelancer hasn't published any services yet.</p>
                    </div>
                </div>
            <?php endif; ?>
            
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
