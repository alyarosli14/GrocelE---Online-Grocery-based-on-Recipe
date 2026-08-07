<?php
session_start();
include("basic/db_connect.php");

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check database connection
if (!isset($conn) || !$conn) {
    die("Database connection failed!");
}

// Check login
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    die("<script>alert('Please login!'); window.location='login.php';</script>");
}

// Check POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: cart.php");
    exit();
}

// Get and validate order_id
$order_id = intval($_POST['order_id'] ?? 0);
$selected_bank = trim($_POST['selected_bank'] ?? '');

if ($order_id <= 0) {
    die("<script>alert('Invalid order ID!'); window.location='cart.php';</script>");
}

if (empty($selected_bank)) {
    die("<script>alert('Please select a bank!'); window.history.back();</script>");
}

// ✅ Get user_id as STRING (VARCHAR like 'C001')
$user_id = $_SESSION['user_id'] ?? '';
if (empty($user_id)) {
    // Try to get from email
    $user_email = $_SESSION['email'] ?? '';
    if (!empty($user_email)) {
        $stmt = mysqli_prepare($conn, "SELECT id_cust FROM customer_login WHERE email_cust = ?");
        mysqli_stmt_bind_param($stmt, "s", $user_email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($row = mysqli_fetch_assoc($result)) {
            $user_id = $row['id_cust'];
            $_SESSION['user_id'] = $user_id;
        }
        mysqli_stmt_close($stmt);
    }
}

if (empty($user_id)) {
    die("<script>alert('Invalid user session!'); window.location='login.php';</script>");
}

// ==========================================
// FETCH ORDER FROM checkout_item TABLE
// ==========================================
$stmt = mysqli_prepare($conn, "SELECT * FROM checkout_item WHERE id_checkout = ? AND id_cust = ?");
mysqli_stmt_bind_param($stmt, "is", $order_id, $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$order = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$order) {
    die("<script>alert('Order not found!'); window.location='cart.php';</script>");
}

// Check if already paid/processed
if ($order['status'] === 'completed' || $order['status'] === 'processing') {
    header("Location: payment-success.php?order_id=" . $order_id . "&total=" . $order['tot_price'] . "&bank=" . urlencode($selected_bank));
    exit();
}

// ==========================================
// SIMULATE PAYMENT PROCESSING
// ==========================================
try {
    // Simulate payment success (90% success rate for demo)
    $payment_success = rand(1, 10) <= 9;
    
    if ($payment_success) {
        // ✅ Convert tot_price to float
        $total_amount = floatval($order['tot_price']);
        
        // ✅ FIXED: REMOVE payment_method - column tidak wujud dalam database
        // Hanya update status sahaja
        $stmt = mysqli_prepare($conn, "
            UPDATE checkout_item
            SET status = 'processing'
            WHERE id_checkout = ?
        ");
        
        if (!$stmt) {
            throw new Exception("Failed to prepare statement: " . mysqli_error($conn));
        }
        
        mysqli_stmt_bind_param($stmt, "i", $order_id);
        
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Failed to update order: " . mysqli_stmt_error($stmt));
        }
        
        mysqli_stmt_close($stmt);
        
        // ==========================================
        // FETCH CUSTOMER INFO FROM customer_login
        // ==========================================
        $stmt = mysqli_prepare($conn, "SELECT * FROM customer_login WHERE id_cust = ?");
        mysqli_stmt_bind_param($stmt, "s", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $customer = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        
        // ==========================================
        // FETCH ORDER ITEMS FROM checkout_item_details
        // ==========================================
        $items_stmt = mysqli_prepare($conn, "SELECT * FROM checkout_item_details WHERE id_checkout = ?");
        mysqli_stmt_bind_param($items_stmt, "i", $order_id);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        $order_items = [];
        
        while ($item = mysqli_fetch_assoc($items_result)) {
            $order_items[] = [
                'name' => $item['product_name'],
                'price' => floatval($item['price']),
                'qty' => intval($item['quantity'])
            ];
        }
        mysqli_stmt_close($items_stmt);
        
        // ==========================================
        // SAVE INFO FOR SUCCESS PAGE
        // ==========================================
        $_SESSION['current_order_id'] = $order_id;
        $_SESSION['delivery_info'] = [
            'type' => 'asap',
            'date' => null,
            'time' => null
        ];
        $_SESSION['order_items'] = $order_items;
        $_SESSION['order_totals'] = [
            'subtotal' => $total_amount - 10.00, // Assume shipping RM 10
            'shipping' => 10.00,
            'total' => $total_amount
        ];
        $_SESSION['temp_checkout'] = [
            'name' => $customer['name_cust'] ?? 'Guest',
            'email' => $customer['email_cust'] ?? '',
            'phone' => $customer['no_cust'] ?? '',
            'address' => $order['delivery_address'] ?? ''
        ];
        
        // Clear cart
        unset($_SESSION['cart']);
        
        // Redirect to success page
        header("Location: payment-success.php?order_id=" . $order_id . "&total=" . $total_amount . "&bank=" . urlencode($selected_bank));
        exit();
        
    } else {
        // Payment failed - update status to cancelled
        $stmt = mysqli_prepare($conn, "
            UPDATE checkout_item
            SET status = 'cancelled'
            WHERE id_checkout = ?
        ");
        mysqli_stmt_bind_param($stmt, "i", $order_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        header("Location: payment-failed.php?order_id=" . $order_id . "&total=" . floatval($order['tot_price']) . "&bank=" . urlencode($selected_bank));
        exit();
    }
    
} catch (Exception $e) {
    error_log("Payment error: " . $e->getMessage());
    die("<script>alert('Payment processing failed: " . addslashes($e->getMessage()) . "'); window.location='payment-failed.php?order_id=" . $order_id . "';</script>");
}
?>