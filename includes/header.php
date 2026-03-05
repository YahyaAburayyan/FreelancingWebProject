<?php
require_once 'init.php';
// defined in a separate file to to included in all the pages instead of repeating the code
?>
<a href="#main-content" class="skip-link">Skip to main content</a>
<header class="header">
    <div class="header-container">
        <!-- Brand Logo and Title -->
        <div class="logo">
            <a href="index.php">
                <img src="assets/img/gitlancerhub-logo.png" alt="GitLancerHub logo" class="logo-img">
                <span>GitLancerHub</span>
            </a>
        </div>

        <!-- Search Bar , allowed for all users-->
        <form action="browse-services.php" method="GET" class="search-form">
            <input 
                type="text" 
                name="q" 
                placeholder="Search services…" 
                value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>">
            <button type="submit">Search</button>
        </form>

        <!-- Auth Area -->
        <div class="auth-area">
            <?php if (is_logged_in()): ?>
                <!-- Logged In User -->
                <div class="logged-in-area">
                    <!-- Cart Icon (for Clients and Freelancers who can purchase) -->
                    <?php if (current_role() === 'Client' || current_role() === 'Freelancer'): ?>
                        <a href="cart.php" class="cart-link" title="Shopping Cart">
                            <!-- Cart icon as svg -->
                            <svg class="cart-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                            <!-- Number of services in the cart -->
                            <?php $count = cart_count(); ?>
                            <?php if ($count > 0): ?>
                                <span class="cart-badge"><?php echo $count; ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>

                    <!-- Profile Card based on the role of the logged in user -->
                    <div class="profile-card profile-card-<?php echo strtolower(current_role()); ?>">
                        <a href="profile.php" class="profile-link">
                            <div class="profile-avatar">
                                <?php $photo = current_user_photo(); ?>
                                <?php if ($photo && file_exists($photo)): ?>
                                    <img src="<?php echo htmlspecialchars($photo); ?>" alt="Profile photo" class="profile-photo">
                                <?php else: ?>
                                    <span class="profile-initials"><?php echo htmlspecialchars(current_user_initials()); ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="profile-name"><?php echo htmlspecialchars(current_user_name()); ?></span>
                        </a>
                    </div>

                    <!-- Logout Link -->
                    <a href="logout.php" class="logout-link">Logout</a>
                </div>
                
            <?php else: ?>
                <!-- Guest Links -->
                <div class="guest-area">
                    <a href="login.php" class="btn-login">Login</a>
                    <a href="signup.php" class="btn-signup">Register</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</header>
