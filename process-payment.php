<?php
session_start();
include("basic/db_connect.php");
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ==========================================
// CHECK DATABASE CONNECTION
// ==========================================
if (!isset($conn) || !$conn) {
    die("Database connection failed!");
}

// ==========================================
// CHECK LOGIN
// ==========================================
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    die("<script>alert('Please login!'); window.location='login.php';</script>");
}

// ==========================================
// CHECK POST REQUEST
// ==========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: cart.php");
    exit();
}

// ==========================================
// GET AND VALIDATE INPUTS
// ==========================================
$order_id = intval($_POST['order_id'] ?? 0);
$payment_method = trim($_POST['payment_method'] ?? 'fpx');
$selected_bank = trim($_POST['selected_bank'] ?? '');
$payment_start_time = intval($_POST['payment_start_time'] ?? 0);

if ($order_id <= 0) {
    die("<script>alert('Invalid order ID!'); window.location='cart.php';</script>");
}

if ($payment_method === 'fpx' && empty($selected_bank)) {
    die("<script>alert('Please select a bank!'); window.history.back();</script>");
}

// ==========================================
// GET USER ID FROM SESSION
// ==========================================
$user_id = $_SESSION['user_id'] ?? '';
if (empty($user_id)) {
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
// FETCH ORDER FROM checkout_item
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

if ($order['status'] === 'completed' || $order['status'] === 'processing') {
    $redirect_bank = ($payment_method === 'cod') ? 'cod' : 'fpx_' . $selected_bank;
    header("Location: payment-success.php?order_id=" . $order_id . "&total=" . $order['tot_price'] . "&bank=" . urlencode($redirect_bank));
    exit();
}

// ==========================================
// CHECK FOR TIMEOUT (20 seconds)
// ==========================================
$current_time = time();
$time_taken = $current_time - $payment_start_time;
$is_timeout = false;

if ($payment_method === 'fpx' && $payment_start_time > 0 && $time_taken > 20) {
    $is_timeout = true;
    $payment_success = false;
    $error_msg = 'Payment session expired. You took ' . $time_taken . ' seconds (limit: 20 seconds). Please try again.';
}

// ==========================================
// PROCESS PAYMENT
// ==========================================
try {
    if (!$is_timeout) {
        if ($payment_method === 'cod') {
            $payment_success = true;
        } elseif ($selected_bank === 'test_fail') {
            $payment_success = false;
            $error_msg = 'Demo Mode: Payment intentionally failed for testing purposes. Please try again with a different bank.';
        } else {
            $payment_success = rand(1, 10) <= 9;
            if (!$payment_success) {
                $error_msg = 'Payment declined by bank. Please try again or use a different payment method.';
            }
        }
    }
    
    if ($payment_method === 'cod') {
        $payment_method_str = 'cod';
        $transaction_id = 'COD' . time() . $order_id;
    } else {
        $payment_method_str = 'fpx_' . $selected_bank;
        $transaction_id = 'TXN' . time() . $order_id;
    }
    
    if ($payment_success) {
        $total_amount = floatval($order['tot_price']);
        
        // UPDATE checkout_item
        $stmt = mysqli_prepare($conn, "UPDATE checkout_item SET status = 'processing' WHERE id_checkout = ?");
        if (!$stmt) {
            throw new Exception("Failed to prepare statement: " . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($stmt, "i", $order_id);
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Failed to update order: " . mysqli_stmt_error($stmt));
        }
        mysqli_stmt_close($stmt);
        
        // UPDATE payment table
        $payment_stmt = mysqli_prepare($conn, "
            UPDATE payment 
            SET payment_status = 'paid',
                payment_method = ?,
                transaction_id = ?,
                payment_date = NOW()
            WHERE id_checkout = ?
        ");
        if ($payment_stmt) {
            mysqli_stmt_bind_param($payment_stmt, "ssi", $payment_method_str, $transaction_id, $order_id);
            mysqli_stmt_execute($payment_stmt);
            mysqli_stmt_close($payment_stmt);
        }
        
        // FETCH CUSTOMER INFO
        $stmt = mysqli_prepare($conn, "SELECT * FROM customer_login WHERE id_cust = ?");
        mysqli_stmt_bind_param($stmt, "s", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $customer = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        
        // FETCH DELIVERY INFO
        $delivery_info = ['type' => 'asap', 'date' => null, 'time' => null, 'address' => ''];
        $delivery_stmt = mysqli_prepare($conn, "SELECT * FROM delivery WHERE id_checkout = ?");
        mysqli_stmt_bind_param($delivery_stmt, "i", $order_id);
        mysqli_stmt_execute($delivery_stmt);
        $delivery_result = mysqli_stmt_get_result($delivery_stmt);
        if ($delivery = mysqli_fetch_assoc($delivery_result)) {
            $delivery_info = [
                'type' => $delivery['delivery_type'] ?? 'asap',
                'date' => $delivery['delivery_date'],
                'time' => $delivery['delivery_time'],
                'address' => $delivery['delivery_address'] ?? ''
            ];
        }
        mysqli_stmt_close($delivery_stmt);
        
        // FETCH ORDER ITEMS
        $items_stmt = mysqli_prepare($conn, "
            SELECT cid.product_id, cid.quantity, cid.price, cid.subtotal, p.itemName
            FROM checkout_item_details cid
            LEFT JOIN products p ON cid.product_id = p.product_id
            WHERE cid.id_checkout = ?
        ");
        mysqli_stmt_bind_param($items_stmt, "i", $order_id);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        $order_items = [];
        while ($item = mysqli_fetch_assoc($items_result)) {
            $order_items[] = [
                'id' => $item['product_id'],
                'name' => $item['itemName'] ?? 'Unknown Product',
                'price' => floatval($item['price']),
                'qty' => intval($item['quantity'])
            ];
        }
        mysqli_stmt_close($items_stmt);
        
        // SAVE INFO FOR SUCCESS PAGE
        $_SESSION['current_order_id'] = $order_id;
        $_SESSION['delivery_info'] = $delivery_info;
        $_SESSION['order_items'] = $order_items;
        $_SESSION['order_totals'] = [
            'subtotal' => $total_amount - 10.00,
            'shipping' => 10.00,
            'total' => $total_amount
        ];
        $_SESSION['temp_checkout'] = [
            'name' => $customer['name_cust'] ?? 'Guest',
            'email' => $customer['email_cust'] ?? '',
            'phone' => $customer['no_cust'] ?? '',
            'address' => $delivery_info['address']
        ];
        
        // ✅ FIXED: Clear cart - FIRST delete from database, THEN unset session
        $cart_cleared = false;
        
        // Step 1: Get cart_id before unset
        $cart_id_to_delete = $_SESSION['cart_id'] ?? null;
        
        // Step 2: Delete from database if cart_id exists
        if (!empty($cart_id_to_delete)) {
            $clear_stmt = mysqli_prepare($conn, "DELETE FROM cart_items WHERE cart_id = ?");
            if ($clear_stmt) {
                mysqli_stmt_bind_param($clear_stmt, "i", $cart_id_to_delete);
                $delete_success = mysqli_stmt_execute($clear_stmt);
                
                if ($delete_success) {
                    $cart_cleared = true;
                    error_log("✅ Cart items deleted from database for cart_id: " . $cart_id_to_delete);
                } else {
                    error_log("❌ Failed to delete cart items: " . mysqli_stmt_error($clear_stmt));
                }
                mysqli_stmt_close($clear_stmt);
            } else {
                error_log("❌ Failed to prepare DELETE statement: " . mysqli_error($conn));
            }
        } else {
            error_log("⚠️ No cart_id found in session");
        }
        
        // Step 3: Clear session data
        unset($_SESSION['cart']);
        unset($_SESSION['cart_id']);
        
        // Step 4: Double-check - delete any remaining cart items for this user
        if (!$cart_cleared && !empty($user_id)) {
            $fallback_stmt = mysqli_prepare($conn, "
                DELETE FROM cart_items 
                WHERE cart_id IN (SELECT cart_id FROM cart WHERE id_cust = ?)
            ");
            if ($fallback_stmt) {
                mysqli_stmt_bind_param($fallback_stmt, "s", $user_id);
                mysqli_stmt_execute($fallback_stmt);
                mysqli_stmt_close($fallback_stmt);
                error_log("✅ Fallback: Deleted cart items for user: " . $user_id);
            }
        }
        
        // Redirect to success page
        header("Location: payment-success.php?order_id=" . $order_id . "&total=" . $total_amount . "&bank=" . urlencode($payment_method_str));
        exit();
        
    } else {
        // Payment failed - update BOTH tables
        $stmt = mysqli_prepare($conn, "UPDATE checkout_item SET status = 'cancelled' WHERE id_checkout = ?");
        mysqli_stmt_bind_param($stmt, "i", $order_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        $payment_stmt = mysqli_prepare($conn, "UPDATE payment SET payment_status = 'failed' WHERE id_checkout = ?");
        mysqli_stmt_bind_param($payment_stmt, "i", $order_id);
        mysqli_stmt_execute($payment_stmt);
        mysqli_stmt_close($payment_stmt);
        
        header("Location: payment-failed.php?order_id=" . $order_id . "&total=" . floatval($order['tot_price']) . "&bank=fpx_" . urlencode($selected_bank));
        exit();
    }
    
} catch (Exception $e) {
    error_log("Payment error: " . $e->getMessage());
    die("<script>alert('Payment processing failed: " . addslashes($e->getMessage()) . "'); window.location='payment-failed.php?order_id=" . $order_id . "&error=System error';</script>");
}
?>