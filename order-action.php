<?php
require_once 'includes/init.php';

// require login
if (!is_logged_in()) {
    set_flash_message('Please login to perform this action.', 'warning');
    header('Location: login.php');
    exit;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash_message('Invalid request method.', 'error');
    header('Location: my-orders.php');
    exit;
}

// Validate required fields
if (!isset($_POST['order_id']) || empty($_POST['order_id']) || !isset($_POST['action']) || empty($_POST['action'])) {
    set_flash_message('Invalid request.', 'error');
    header('Location: my-orders.php');
    exit;
}

$order_id = trim($_POST['order_id']);
$action = trim($_POST['action']);
$user_id = current_user_id();
$role = current_role();

$pdo = db_connect();

// Fetch order
$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = :order_id");
$stmt->execute([':order_id' => $order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    set_flash_message('Order not found.', 'error');
    header('Location: my-orders.php');
    exit;
}

// Handle different actions
switch ($action) {
    
    case 'start_working':
        // Only freelancer can start working
        if ($role !== 'Freelancer' || $order['freelancer_id'] !== $user_id) {
            set_flash_message('Access denied. Only the assigned freelancer can start working on this order.', 'error');
            header('Location: my-orders.php');
            exit;
        }
        
        // Only pending orders can be started
        if ($order['status'] !== 'Pending') {
            set_flash_message('This order cannot be started. Current status: ' . $order['status'], 'error');
            header('Location: order-details.php?id=' . urlencode($order_id));
            exit;
        }
        
        // Update order status
        try {
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET status = 'In Progress'
                WHERE order_id = :order_id AND status = 'Pending'
            ");
            $stmt->execute([':order_id' => $order_id]);
            
            set_flash_message('You have started working on order #' . $order_id . '. The client has been notified.', 'success');
            header('Location: order-details.php?id=' . urlencode($order_id));
            exit;
            
        } catch (Exception $e) {
            set_flash_message('An error occurred. Please try again.', 'error');
            header('Location: order-details.php?id=' . urlencode($order_id));
            exit;
        }
        break;
    
    default:
        set_flash_message('Unknown action.', 'error');
        header('Location: my-orders.php');
        exit;
}
