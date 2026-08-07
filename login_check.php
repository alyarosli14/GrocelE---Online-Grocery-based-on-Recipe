<?php
session_start();
include("db_connect.php");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../login.php");
    exit();
}

$user_input = trim($_POST['user'] ?? '');
$pass_input = trim($_POST['pass'] ?? '');
$selected_role = trim($_POST['role'] ?? 'customer');

if (empty($user_input) || empty($pass_input)) {
    header("Location: ../login.php?error=empty");
    exit();
}

$user_data = null;
$db_role = null;

// Try login based on selected role
if ($selected_role === 'staff') {
    $sql = "SELECT id_staff, name_staff, email_staff, pass_staff FROM staff_login WHERE LOWER(email_staff) = LOWER(?)";
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $user_input);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (mysqli_num_rows($result) === 1) {
            $user_data = mysqli_fetch_assoc($result);
            $db_role = 'staff';
        }
        mysqli_stmt_close($stmt);
    }
} else {
    $sql = "SELECT id_cust, name_cust, email_cust, pass_cust FROM customer_login WHERE LOWER(email_cust) = LOWER(?)";
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $user_input);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (mysqli_num_rows($result) === 1) {
            $user_data = mysqli_fetch_assoc($result);
            $db_role = 'customer';
        }
        mysqli_stmt_close($stmt);
    }
}

if (!$user_data) {
    header("Location: ../login.php?error=invalid");
    exit();
}

// Verify password
$pass_col = ($selected_role === 'staff') ? 'pass_staff' : 'pass_cust';
$stored_password = $user_data[$pass_col];
$password_match = false;

if (password_verify($pass_input, $stored_password)) {
    $password_match = true;
} elseif ($pass_input === $stored_password) {
    $password_match = true;
}

if (!$password_match) {
    header("Location: ../login.php?error=invalid");
    exit();
}

if ($db_role !== $selected_role) {
    header("Location: ../login.php?error=role_mismatch");
    exit();
}

// Set session
$_SESSION['isLoggedIn'] = true;
$_SESSION['role'] = $db_role;

if ($selected_role === 'staff') {
    $_SESSION['user_id'] = $user_data['id_staff'];
    $_SESSION['name'] = $user_data['name_staff'];
    $_SESSION['email'] = $user_data['email_staff'];
} else {
    $_SESSION['user_id'] = $user_data['id_cust'];
    $_SESSION['name'] = $user_data['name_cust'];
    $_SESSION['email'] = $user_data['email_cust'];
}

// ==========================================
// LOAD CART FROM DATABASE (CUSTOMER ONLY)
// ==========================================
if ($selected_role === 'customer') {
    try {
        $stmt_cart = mysqli_prepare($conn, "SELECT cart_id FROM cart WHERE id_cust = ?");
        if ($stmt_cart) {
            mysqli_stmt_bind_param($stmt_cart, "s", $_SESSION['user_id']);
            mysqli_stmt_execute($stmt_cart);
            $result_cart = mysqli_stmt_get_result($stmt_cart);
            $cartData = mysqli_fetch_assoc($result_cart);
            mysqli_stmt_close($stmt_cart);
            
            if ($cartData) {
                $_SESSION['cart_id'] = $cartData['cart_id'];
                
                $stmt_items = mysqli_prepare($conn, "
                    SELECT ci.*, p.itemName, p.image 
                    FROM cart_items ci
                    INNER JOIN products p ON ci.product_id = p.product_id
                    WHERE ci.cart_id = ?
                ");
                
                if ($stmt_items) {
                    mysqli_stmt_bind_param($stmt_items, "i", $_SESSION['cart_id']);
                    mysqli_stmt_execute($stmt_items);
                    $result_items = mysqli_stmt_get_result($stmt_items);
                    
                    $_SESSION['cart'] = [];
                    while ($row = mysqli_fetch_assoc($result_items)) {
                        $cart_key = "product_{$row['product_id']}";
                        $_SESSION['cart'][$cart_key] = [
                            'id' => $row['product_id'],
                            'name' => $row['itemName'],
                            'price' => floatval($row['price']),
                            'image' => $row['image'] ?? 'img/placeholder.jpg',
                            'qty' => intval($row['quantity']),
                            'is_recipe' => false
                        ];
                    }
                    mysqli_stmt_close($stmt_items);
                }
            } else {
                $stmt_new = mysqli_prepare($conn, "INSERT INTO cart (id_cust) VALUES (?)");
                if ($stmt_new) {
                    mysqli_stmt_bind_param($stmt_new, "s", $_SESSION['user_id']);
                    mysqli_stmt_execute($stmt_new);
                    $_SESSION['cart_id'] = mysqli_insert_id($conn);
                    mysqli_stmt_close($stmt_new);
                }
                $_SESSION['cart'] = [];
            }
        }
    } catch (Exception $e) {
        $_SESSION['cart'] = [];
        error_log("Cart load error: " . $e->getMessage());
    }
} else {
    $_SESSION['cart'] = [];
    $_SESSION['cart_id'] = null;
}

$redirect_url = $_POST['redirect_url'] ?? $_SESSION['redirect_after_login'] ?? '';
unset($_SESSION['redirect_after_login']);

if (!empty($redirect_url)) {
    header("Location: ../" . $redirect_url);
} else {
    if ($db_role === 'staff') {
        header("Location: ../staff-dashboard.php");
    } else {
        header("Location: ../index.php");
    }
}
exit();
?>