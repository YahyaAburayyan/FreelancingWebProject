<?php
// Load Service class BEFORE session starts
require_once __DIR__ . '/classes/Service.php';

// Start session safely (only if not already started)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php.inc';
require_once __DIR__ . '/upload_helpers.php';

/**
 * Polyfills for mbstring functions if the extension is missing on the host.
 */
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null)
    {
        return strlen($string);
    }
}

if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth($str, $start, $width, $trimmarker = '', $encoding = null)
    {
        if (strlen($str) <= $width)
            return $str;
        $markerLen = strlen($trimmarker);
        if ($width <= $markerLen)
            return substr($trimmarker, 0, $width);
        return substr($str, $start, $width - $markerLen) . $trimmarker;
    }
}

// ===== SESSION TIMEOUT (24 hours) =====
define('SESSION_TIMEOUT', 86400);

//If session is inactive for more than 24 hours, destroy session and redirect to login
function check_session_timeout()
{
    if (is_logged_in()) {
        if (isset($_SESSION['last_activity'])) {
            $inactive_time = time() - $_SESSION['last_activity'];
            if ($inactive_time > SESSION_TIMEOUT) {
                // Session expired - destroy and redirect
                $was_logged_in = true;
                session_unset();
                session_destroy();
                session_start();
                $_SESSION['flash_message'] = 'Session expired. Please login again.';
                $_SESSION['flash_type'] = 'warning';
                header('Location: login.php');
                exit;
            }
        }
        // Update last activity time
        $_SESSION['last_activity'] = time();
    }
}

// Run timeout check on every request
check_session_timeout();

// Get the current user's role returns: 'Guest', 'Client', or 'Freelancer'
function current_role()
{
    if (isset($_SESSION['is_logged_in']) && $_SESSION['is_logged_in'] === true) {
        return $_SESSION['role'] ?? 'Guest';
    }
    return 'Guest';
}

// Check if user is logged in returns true if is_logged_in flag is set and true
function is_logged_in()
{
    return isset($_SESSION['is_logged_in']) && $_SESSION['is_logged_in'] === true;
}

// Get the current user's full name returns the full name from session or 'User Name' as fallback
function current_user_name()
{
    if (is_logged_in()) {
        $first = $_SESSION['first_name'] ?? '';
        $last = $_SESSION['last_name'] ?? '';
        $full = trim($first . ' ' . $last);
        return !empty($full) ? $full : 'User Name';
    }
    return 'User Name';
}

//Get current user's ID
function current_user_id()
{
    return $_SESSION['user_id'] ?? null;
}

//Get current user's profile photo path
function current_user_photo()
{
    return $_SESSION['profile_photo'] ?? null;
}

//Get the shopping cart item count returns count of items in cart or 0 if not set
function cart_count()
{
    return count($_SESSION['cart'] ?? []);
}

//Require user to be logged in, redirect to login if not
function require_login()
{
    if (!is_logged_in()) {
        $_SESSION['flash_message'] = 'Please login to access this page.';
        $_SESSION['flash_type'] = 'warning';
        header('Location: login.php');
        exit;
    }
}

//Require user to have a specific role
function require_role($allowed_roles)
{
    require_login();

    if (!is_array($allowed_roles)) {
        $allowed_roles = [$allowed_roles];
    }

    if (!in_array(current_role(), $allowed_roles)) {
        $_SESSION['flash_message'] = 'You do not have permission to access this page.';
        $_SESSION['flash_type'] = 'error';
        header('Location: index.php');
        exit;
    }
}

//Set a flash message to display on next page load
function set_flash_message($message, $type = 'info')
{
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

//Get and clear flash message returns array with 'message' and 'type' keys, or null if no message
function get_flash_message()
{
    if (isset($_SESSION['flash_message'])) {
        $flash = [
            'message' => $_SESSION['flash_message'],
            'type' => $_SESSION['flash_type'] ?? 'info'
        ];
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return $flash;
    }
    return null;
}

//Get current user's initials (first letter of first name + first letter of last name) used as fallback when profile photo is not available
function current_user_initials()
{
    if (is_logged_in()) {
        $first = $_SESSION['first_name'] ?? '';
        $last = $_SESSION['last_name'] ?? '';
        $initials = '';
        if (!empty($first)) {
            $initials .= strtoupper(substr($first, 0, 1));
        }
        if (!empty($last)) {
            $initials .= strtoupper(substr($last, 0, 1));
        }
        return !empty($initials) ? $initials : 'U';
    }
    return 'U';
}

//Check if current page is active for navigation highlighting compares the current PHP file name with the provided filename
function active_class($filename)
{
    $current = basename($_SERVER['PHP_SELF']);
    return ($current === $filename) ? 'active' : '';
}
?>