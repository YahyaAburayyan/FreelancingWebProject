<?php
require_once 'init.php';
//Get current user role
$role = current_role();
?>
<nav class="sidebar-nav" role="navigation" aria-label="Main navigation">
    <ul class="nav-list">
        <?php if ($role === 'Guest'): ?>
            <!-- Guest Navigation -->
            <li><a href="index.php" class="nav-link <?php echo active_class('index.php'); ?>">Home</a></li>
            <li><a href="browse-services.php" class="nav-link <?php echo active_class('browse-services.php'); ?>">Browse Services</a></li>
            <li><a href="login.php" class="nav-link <?php echo active_class('login.php'); ?>">Login</a></li>
            <li><a href="signup.php" class="nav-link <?php echo active_class('signup.php'); ?>">Register</a></li>

        <?php elseif ($role === 'Client'): ?>
            <!-- Client Navigation -->
            <li><a href="index.php" class="nav-link <?php echo active_class('index.php'); ?>">Home</a></li>
            <li><a href="browse-services.php" class="nav-link <?php echo active_class('browse-services.php'); ?>">Browse Services</a></li>
            <li><a href="cart.php" class="nav-link <?php echo active_class('cart.php'); ?>">Shopping Cart</a></li>
            <li><a href="my-orders.php" class="nav-link <?php echo active_class('my-orders.php'); ?>">My Orders</a></li>
            <li><a href="profile.php" class="nav-link <?php echo active_class('profile.php'); ?>">My Profile</a></li>
            <li><a href="logout.php" class="nav-link">Logout</a></li>

        <?php elseif ($role === 'Freelancer'): ?>
            <!-- Freelancer Navigation -->
            <li><a href="index.php" class="nav-link <?php echo active_class('index.php'); ?>">Home</a></li>
            <li><a href="browse-services.php" class="nav-link <?php echo active_class('browse-services.php'); ?>">Browse Services</a></li>
            <li><a href="my-services.php" class="nav-link <?php echo active_class('my-services.php'); ?>">My Services</a></li>
            <li><a href="create-service.php" class="nav-link <?php echo active_class('create-service.php'); ?>">Create New Service</a></li>
            <li><a href="my-orders.php" class="nav-link <?php echo active_class('my-orders.php'); ?>">My Orders</a></li>
            <li><a href="profile.php" class="nav-link <?php echo active_class('profile.php'); ?>">My Profile</a></li>
            <li><a href="logout.php" class="nav-link">Logout</a></li>
        <?php endif; ?>
    </ul>
</nav>
