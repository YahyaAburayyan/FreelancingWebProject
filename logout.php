<?php
require_once 'includes/init.php';

// Destroy session safely
session_unset();
session_destroy();

// Start new session for flash message
session_start();
$_SESSION['flash_message'] = 'Logged out successfully.';
$_SESSION['flash_type'] = 'success';

// Redirect to index
header('Location: index.php');
exit;
?>
