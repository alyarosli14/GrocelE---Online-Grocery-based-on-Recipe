<?php
session_start();
include("basic/db_connect.php");
if (!isset($conn) || !$conn) { die("Database connection failed!"); }
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'] ?? 0;
if (!isset($_SESSION['cart'])) { $_SESSION['cart'] = []; }

function ensureCartExists($conn, $user_id) {
    if (!isset($_SESSION['cart_id']) || empty($_SESSION['cart_id'])) {
        $stmt = mysqli_prepare($conn, "SELECT cart_id FROM cart WHERE id_cust = ?");
        mysqli_stmt_bind_param($stmt, "s", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $cartData = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        if ($cartData) {
            $_SESSION['cart_id'] = $cartData['cart_id'];
        } else {
            $stmt2 = mysqli_prepare($conn, "INSERT INTO cart (id_cust) VALUES (?)");
            mysqli_stmt_bind_param($stmt2, "s", $user_id);
            mysqli_stmt_execute($stmt2);
            $_SESSION['cart_id'] = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt2);
        }
    }
    return $_SESSION['cart_id'];
}

function calculateCartTotal() {
    $total = 0;
    foreach ($_SESSION['cart'] ?? [] as $item) { $total += intval($item['qty'] ?? 0); }
    return $total;
}

// ✅ FIX: Function untuk convert UPPERCASE ke Proper Case
function toProperCase($text) {
    return ucwords(strtolower(trim($text)));
}

$current_page = 'cart.php';

// ✅ LOAD CART ITEMS DARI DATABASE KE SESSION
$cart_id = ensureCartExists($conn, $user_id);
if (empty($_SESSION['cart']) && !empty($cart_id)) {
    $stmt = mysqli_prepare($conn, "
        SELECT ci.product_id, ci.quantity, ci.price, p.itemName, p.image
        FROM cart_items ci
        LEFT JOIN products p ON ci.product_id = p.product_id
        WHERE ci.cart_id = ?
    ");
    mysqli_stmt_bind_param($stmt, "i", $cart_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    while ($item = mysqli_fetch_assoc($result)) {
        $cart_key = "product_" . $item['product_id'];
        $_SESSION['cart'][$cart_key] = [
            'id' => $item['product_id'],
            'name' => toProperCase($item['itemName'] ?? 'Product'),
            'price' => floatval($item['price']),
            'image' => $item['image'] ?? 'img/placeholder.jpg',
            'qty' => intval($item['quantity']),
            'is_recipe' => false
        ];
    }
    mysqli_stmt_close($stmt);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $cart_id = ensureCartExists($conn, $user_id);
    
    $calculateSubtotal = function() {
        $subtotal = 0;
        foreach ($_SESSION['cart'] as $item) { $subtotal += floatval($item['price']) * intval($item['qty']); }
        return $subtotal;
    };
    
    $getCartSummary = function() use ($calculateSubtotal) {
        $subtotal = $calculateSubtotal();
        $shipping = ($subtotal >= 100) ? 0 : 10.00;
        return ['cart_count' => calculateCartTotal(), 'subtotal' => $subtotal, 'shipping' => $shipping, 'grand_total' => $subtotal + $shipping];
    };
    
    if ($action === 'clear_all') {
        if (!empty($_SESSION['cart'])) {
            $_SESSION['cart_backup'] = $_SESSION['cart'];
            $_SESSION['cart_backup_time'] = time();
            $stmt = mysqli_prepare($conn, "DELETE FROM cart_items WHERE cart_id = ?");
            mysqli_stmt_bind_param($stmt, "i", $cart_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $_SESSION['cart'] = [];
        echo json_encode(['success' => true, 'message' => 'Cart cleared', 'cart_empty' => true, 'has_backup' => true, 'backup_expiry' => 10] + $getCartSummary());
        exit();
    }
    
    if ($action === 'restore_cart') {
        if (isset($_SESSION['cart_backup']) && isset($_SESSION['cart_backup_time'])) {
            $elapsed = time() - $_SESSION['cart_backup_time'];
            if ($elapsed <= 10) {
                $_SESSION['cart'] = $_SESSION['cart_backup'];
                foreach ($_SESSION['cart'] as $cart_key => $item) {
                    $product_id = $item['id'];
                    $qty = intval($item['qty']);
                    $price = floatval($item['price']);
                    $stmt = mysqli_prepare($conn, "INSERT INTO cart_items (cart_id, product_id, quantity, price, added_at) VALUES (?, ?, ?, ?, NOW())");
                    mysqli_stmt_bind_param($stmt, "isid", $cart_id, $product_id, $qty, $price);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
                unset($_SESSION['cart_backup']);
                unset($_SESSION['cart_backup_time']);
                echo json_encode(['success' => true, 'message' => 'Cart restored!', 'restored' => true] + $getCartSummary());
            } else {
                unset($_SESSION['cart_backup']);
                unset($_SESSION['cart_backup_time']);
                echo json_encode(['success' => false, 'message' => 'Undo expired. Cart is permanently cleared.', 'expired' => true]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'No cart to restore', 'no_backup' => true]);
        }
        exit();
    }
    
    if ($action === 'add_recipe') {
        $recipe_name = trim($_POST['recipe_name'] ?? 'Unknown Recipe');
        $recipe_image = $_POST['recipe_image'] ?? 'img/placeholder.jpg';
        $items_json = $_POST['items'] ?? '[]';
        $items = json_decode($items_json, true);
        if (!is_array($items) || empty($items)) { echo json_encode(['success' => false, 'message' => 'No items provided']); exit(); }
        $added_count = 0;
        foreach ($items as $item) {
            $product_id = $item['product_id'] ?? $item['ingredient_id'] ?? '';
            $ingredient_name = trim($item['ingredient_name'] ?? '');
            $price = floatval($item['price'] ?? 0);
            $qty = intval($item['qty'] ?? 1);
            $image = $item['image'] ?? $recipe_image;
            if (empty($product_id) || empty($ingredient_name) || $qty < 1) continue;
            $cart_key = "product_{$product_id}";
            if (isset($_SESSION['cart'][$cart_key])) {
                $new_qty = $_SESSION['cart'][$cart_key]['qty'] + $qty;
                $_SESSION['cart'][$cart_key]['qty'] = $new_qty;
                $stmt = mysqli_prepare($conn, "UPDATE cart_items SET quantity = ? WHERE cart_id = ? AND product_id = ?");
                mysqli_stmt_bind_param($stmt, "iis", $new_qty, $cart_id, $product_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } else {
                $_SESSION['cart'][$cart_key] = [
                    'id' => (string)$product_id,
                    'name' => toProperCase($ingredient_name),
                    'price' => $price,
                    'image' => $image,
                    'qty' => $qty,
                    'is_recipe' => true,
                    'recipe_name' => toProperCase($recipe_name)
                ];
                $stmt = mysqli_prepare($conn, "INSERT INTO cart_items (cart_id, product_id, quantity, price, added_at) VALUES (?, ?, ?, ?, NOW())");
                mysqli_stmt_bind_param($stmt, "isid", $cart_id, $product_id, $qty, $price);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $added_count++;
        }
        echo json_encode(['success' => true, 'items_added' => $added_count, 'message' => "{$added_count} item(s) added from recipe"] + $getCartSummary());
        exit();
    }
    
    if ($action === 'add') {
        $product_id = trim($_POST['product_id'] ?? '');
        $qty = intval($_POST['qty'] ?? 1);
        if ($qty < 1 || $qty > 99) $qty = 1;
        if (empty($product_id)) { echo json_encode(['success' => false, 'message' => 'Invalid product ID']); exit(); }
        $cart_key = "product_{$product_id}";
        $stmt = mysqli_prepare($conn, "SELECT `product_id`, `itemName`, `price (RM)`, `image` FROM products WHERE `product_id` = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $product_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            if ($result && mysqli_num_rows($result) === 1) {
                $product = mysqli_fetch_assoc($result);
                if (isset($_SESSION['cart'][$cart_key])) {
                    $new_qty = $_SESSION['cart'][$cart_key]['qty'] + $qty;
                    $_SESSION['cart'][$cart_key]['qty'] = $new_qty;
                    $message = "Quantity updated: {$new_qty} items";
                    $stmt2 = mysqli_prepare($conn, "UPDATE cart_items SET quantity = ? WHERE cart_id = ? AND product_id = ?");
                    mysqli_stmt_bind_param($stmt2, "iis", $new_qty, $cart_id, $product_id);
                    mysqli_stmt_execute($stmt2);
                    mysqli_stmt_close($stmt2);
                } else {
                    $_SESSION['cart'][$cart_key] = [
                        'id' => $product['product_id'],
                        'name' => toProperCase($product['itemName']),
                        'price' => floatval($product['price (RM)']),
                        'image' => $product['image'] ?? 'img/placeholder.jpg',
                        'qty' => $qty,
                        'is_recipe' => false
                    ];
                    $message = 'Product added to cart';
                    $stmt2 = mysqli_prepare($conn, "INSERT INTO cart_items (cart_id, product_id, quantity, price, added_at) VALUES (?, ?, ?, ?, NOW())");
                    mysqli_stmt_bind_param($stmt2, "isid", $cart_id, $product_id, $qty, floatval($product['price (RM)']));
                    mysqli_stmt_execute($stmt2);
                    mysqli_stmt_close($stmt2);
                }
                mysqli_stmt_close($stmt);
                echo json_encode(['success' => true, 'message' => $message, 'qty_added' => $qty] + $getCartSummary());
            } else {
                mysqli_stmt_close($stmt);
                echo json_encode(['success' => false, 'message' => 'Product not found']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . mysqli_error($conn)]);
        }
        exit();
    }
    
    if ($action === 'update') {
        $cart_key = $_POST['cart_key'] ?? '';
        $qty = intval($_POST['qty'] ?? 1);
        if (empty($cart_key) || !isset($_SESSION['cart'][$cart_key])) { echo json_encode(['success' => false, 'message' => 'Item not found in cart']); exit(); }
        $item = $_SESSION['cart'][$cart_key];
        $product_id = $item['id'];
        if ($qty < 1) {
            unset($_SESSION['cart'][$cart_key]);
            $message = 'Item removed from cart';
            $stmt = mysqli_prepare($conn, "DELETE FROM cart_items WHERE cart_id = ? AND product_id = ?");
            mysqli_stmt_bind_param($stmt, "is", $cart_id, $product_id);
        } else {
            $_SESSION['cart'][$cart_key]['qty'] = $qty;
            $message = 'Quantity updated';
            $stmt = mysqli_prepare($conn, "UPDATE cart_items SET quantity = ? WHERE cart_id = ? AND product_id = ?");
            mysqli_stmt_bind_param($stmt, "iis", $qty, $cart_id, $product_id);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        echo json_encode(['success' => true, 'message' => $message] + $getCartSummary());
        exit();
    }
    
    if ($action === 'remove') {
        $cart_key = $_POST['cart_key'] ?? '';
        if (empty($cart_key) || !isset($_SESSION['cart'][$cart_key])) { echo json_encode(['success' => false, 'message' => 'Item not found in cart']); exit(); }
        $item = $_SESSION['cart'][$cart_key];
        $product_id = $item['id'];
        unset($_SESSION['cart'][$cart_key]);
        $stmt = mysqli_prepare($conn, "DELETE FROM cart_items WHERE cart_id = ? AND product_id = ?");
        mysqli_stmt_bind_param($stmt, "is", $cart_id, $product_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        echo json_encode(['success' => true, 'message' => 'Item removed from cart'] + $getCartSummary());
        exit();
    }
    
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit();
}

// ✅ GROUP ITEMS - WITH recipe_name support
$grouped_items = [];
foreach ($_SESSION['cart'] as $cart_key => $item) {
    if (!empty($item['is_recipe']) && !empty($item['recipe_name'])) {
        $group_key = 'recipe_' . $item['recipe_name'];
        if (!isset($grouped_items[$group_key])) {
            $grouped_items[$group_key] = [
                'is_recipe' => true,
                'recipe_name' => $item['recipe_name'],
                'items' => []
            ];
        }
    } else {
        $group_key = 'individual';
        if (!isset($grouped_items[$group_key])) {
            $grouped_items[$group_key] = [
                'is_recipe' => false,
                'recipe_name' => 'Individual Products',
                'items' => []
            ];
        }
    }
    $grouped_items[$group_key]['items'][] = ['cart_key' => $cart_key, 'item' => $item];
}

$subtotal = 0;
$total_qty = calculateCartTotal();
foreach ($_SESSION['cart'] as $item) { $subtotal += floatval($item['price']) * intval($item['qty']); }
$shipping = ($subtotal >= 100) ? 0 : 10.00;
$grand_total = $subtotal + $shipping;

$recipesForSearch = [];
$productsForSearch = [];
$sqlRecipe = "SELECT recipeID, recipeName, recipeCategory FROM recipe ORDER BY recipeName";
$resultRecipe = mysqli_query($conn, $sqlRecipe);
if ($resultRecipe) {
    while ($row = mysqli_fetch_assoc($resultRecipe)) {
        $recipesForSearch[] = ['id' => $row['recipeID'], 'name' => toProperCase($row['recipeName']), 'category' => toProperCase(str_replace('_', ' ', $row['recipeCategory'])), 'type' => 'recipe'];
    }
    mysqli_free_result($resultRecipe);
}
$sqlProduct = "SELECT `product_id`, `itemName`, `category` FROM products ORDER BY `itemName`";
$resultProduct = mysqli_query($conn, $sqlProduct);
if ($resultProduct) {
    while ($row = mysqli_fetch_assoc($resultProduct)) {
        $productsForSearch[] = ['id' => $row['product_id'], 'name' => toProperCase($row['itemName']), 'category' => toProperCase($row['category'] ?? 'General'), 'type' => 'product'];
    }
    mysqli_free_result($resultProduct);
}
$allSearchData = array_merge($productsForSearch, $recipesForSearch);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>GrocelE' - Cart</title>
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css" />
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.4.1/font/bootstrap-icons.css" rel="stylesheet">
<link href="lib/lightbox/css/lightbox.min.css" rel="stylesheet">
<link href="lib/owlcarousel/assets/owl.carousel.min.css" rel="stylesheet">
<link href="css/bootstrap.min.css" rel="stylesheet">
<link href="css/style.css" rel="stylesheet">
<style>
.cart-banner { position: relative; width: 100%; height: 400px; background-image: url('img/cart.png'); background-size: cover; background-position: center; display: flex; align-items: center; justify-content: center; margin-top: 150px; border-radius: 0; overflow: hidden; }
.cart-banner::before { content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.5); z-index: 1; }
.cart-banner-content { position: relative; z-index: 2; text-align: center; color: white; }
.cart-banner-title { font-size: 72px; font-weight: 700; color: #fff; text-shadow: 2px 2px 4px rgba(0,0,0,0.5); font-family: 'Raleway', sans-serif; margin: 0; }
.cart-banner-subtitle { font-size: 1.2rem; color: rgba(255,255,255,0.9); margin-top: 10px; }
@media (max-width: 768px) { .cart-banner { height: 250px; margin-top: 120px; } .cart-banner-title { font-size: 48px; } }
.quantity input[type="number"]::-webkit-inner-spin-button, .quantity input[type="number"]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
.quantity input[type="number"] { -moz-appearance: textfield; }
.cart-loading { display: none; text-align: center; padding: 3rem; }
.cart-loading.show { display: block; }
.quantity input { transition: all 0.2s ease; }
.quantity input:focus { border-color: #4EA685 !important; box-shadow: 0 0 0 0.2rem rgba(78, 166, 133, 0.25); }
.toast-cart { position: fixed; bottom: 20px; right: 20px; z-index: 9999; min-width: 300px; }
.recipe-group-header { background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); padding: 12px 20px; border-left: 4px solid #4EA685; border-radius: 8px; margin: 20px 0 10px; }
.recipe-group-header td { padding: 0; }
.recipe-group-content { display: flex; align-items: center; gap: 10px; }
.recipe-group-content i { color: #4EA685; font-size: 1.2rem; }
.recipe-group-content h6 { margin: 0; color: #2d3748; font-weight: 700; }
.recipe-badge { background: #4EA685; color: white; padding: 3px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; margin-left: auto; }
.cart-item-row { transition: all 0.3s; }
.cart-item-row:hover { background: #f8f9fa; }
.cart-item-row.recipe-item { background: rgba(78, 166, 133, 0.03); }
.cart-item-row.updating { opacity: 0.5; pointer-events: none; }
.recipe-source { font-size: 0.75rem; color: #4EA685; margin-top: 2px; }
.search-modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: linear-gradient(135deg, rgba(124, 179, 66, 0.15) 0%, rgba(85, 139, 47, 0.1) 100%); backdrop-filter: blur(8px); z-index: 1000; justify-content: center; align-items: flex-start; padding-top: 180px; }
.search-modal-overlay.active { display: flex; animation: fadeIn 0.3s ease; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
.search-modal { background: white; width: 90%; max-width: 600px; max-height: 80vh; border-radius: 24px; box-shadow: 0 20px 60px rgba(0,0,0,0.15); overflow: hidden; display: flex; flex-direction: column; }
.search-modal-header { background: linear-gradient(135deg, #7cb342 0%, #8bc34a 100%); padding: 30px 25px; position: relative; flex-shrink: 0; }
.search-modal-title { color: white; font-size: 26px; font-weight: 700; margin-bottom: 20px; }
.search-input-wrapper { position: relative; display: flex; align-items: center; }
.search-input-wrapper i { position: absolute; left: 22px; color: #7cb342; font-size: 18px; }
.search-input { width: 100%; padding: 16px 20px 16px 52px; border: none; border-radius: 16px; font-size: 16px; outline: none; background: white; }
.close-search { position: absolute; top: 25px; right: 25px; background: rgba(255,255,255,0.2); border: none; color: white; font-size: 22px; cursor: pointer; width: 38px; height: 38px; border-radius: 50%; }
.search-results { padding: 25px; max-height: 500px; overflow-y: auto; flex-grow: 1; }
.search-results-title { font-size: 13px; color: #999; margin-bottom: 20px; padding-bottom: 12px; border-bottom: 2px solid #f0f0f0; }
.search-section-title { font-size: 14px; font-weight: 700; color: #7cb342; margin: 20px 0 12px 0; padding-bottom: 8px; border-bottom: 2px solid #e8f5e9; display: flex; align-items: center; gap: 8px; }
.product-result-item, .recipe-result-item { padding: 16px 20px; border-radius: 14px; margin-bottom: 10px; cursor: pointer; transition: all 0.3s; background: #fafafa; display: flex; align-items: center; gap: 12px; }
.product-result-item:hover, .recipe-result-item:hover { background: #e8f5e9; transform: translateX(8px); }
.result-icon { width: 40px; height: 40px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
.product-result-item .result-icon { background: #e3f2fd; color: #1976d2; }
.recipe-result-item .result-icon { background: #fff3e0; color: #f57c00; }
.result-name { font-size: 17px; font-weight: 600; color: #333; margin-bottom: 4px; }
.result-category { font-size: 13px; color: #7cb342; font-weight: 500; }
.no-results { text-align: center; padding: 50px 20px; color: #e65100; background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%); border-radius: 16px; margin: 10px 0; }
.no-results i { font-size: 48px; color: #ff9800; margin-bottom: 15px; display: block; }
.no-results .main-message { font-size: 20px; font-weight: 700; color: #d84315; }
.no-results .sub-message { font-size: 14px; color: #e65100; font-weight: 500; }
#undo-section { animation: slideDown 0.4s ease; }
@keyframes slideDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }
#undo-countdown { color: #d32f2f; font-weight: 700; animation: pulse 1s infinite; }
@keyframes pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.1); } }
.alert-warning { box-shadow: 0 4px 12px rgba(255, 152, 0, 0.3); }
</style>
</head>
<body>
<div id="cart-toast" class="toast toast-cart hide" role="alert">
    <div class="toast-header bg-primary text-white"><strong class="me-auto">Cart Updated</strong><button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button></div>
    <div class="toast-body" id="toast-message">Item updated successfully!</div>
</div>
<div id="spinner" class="show w-100 vh-100 bg-white position-fixed translate-middle top-50 start-50 d-flex align-items-center justify-content-center"><div class="spinner-grow text-primary" role="status"></div></div>
<div class="container-fluid fixed-top">
    <div class="container topbar bg-primary d-none d-lg-block">
        <div class="d-flex justify-content-between">
            <div class="top-info ps-2"><small class="me-3"><i class="fas fa-map-marker-alt me-2 text-secondary"></i> <a href="#" class="text-white">Kuala Lumpur, Malaysia</a></small><small class="me-3"><i class="fas fa-envelope me-2 text-secondary"></i><a href="#" class="text-white">grocele@email.com</a></small></div>
            <div class="top-link pe-2"><a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a><small class="text-white mx-2">|</small>
            <?php if(($_SESSION['role'] ?? '') === 'staff'): ?><a href="staff-dashboard.php" class="text-white"><small class="text-white mx-2">Back to Admin Dashboard</small></a><?php else: ?><a href="my-account.php" class="text-white text-decoration-none fw-semibold"><i class="fas fa-user-circle me-1"></i> Hi, <?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?></a><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="container px-0">
        <nav class="navbar navbar-light bg-white navbar-expand-xl">
            <a href="index.php" class="navbar-brand"><h1 class="text-primary display-6">GrocelE'</h1></a>
            <button class="navbar-toggler py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse"><span class="fa fa-bars text-primary"></span></button>
            <div class="collapse navbar-collapse bg-white" id="navbarCollapse">
                <div class="navbar-nav mx-auto">
                    <a href="index.php" class="nav-item nav-link <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>">Home</a>
                    <a href="products.php" class="nav-item nav-link <?php echo ($current_page == 'products.php') ? 'active' : ''; ?>">Product</a>
                    <a href="recipe.php" class="nav-item nav-link <?php echo ($current_page == 'recipe.php') ? 'active' : ''; ?>"><i class="fas fa-utensils me-1"></i>Recipe</a>
                    <a href="about.php" class="nav-item nav-link <?php echo ($current_page == 'about.php') ? 'active' : ''; ?>">About Us</a>
                </div>
                <div class="d-flex m-3 me-0 align-items-center">
                    <button class="btn-search btn border border-secondary btn-md-square rounded-circle bg-white me-4" onclick="openSearchModal()"><i class="fas fa-search text-primary"></i></button>
                    <a href="cart.php" class="position-relative me-4 my-auto" title="View Cart"><i class="fa fa-shopping-bag fa-2x text-primary"></i><span class="position-absolute bg-primary rounded-circle d-flex align-items-center justify-content-center text-white px-1" id="cart-count-nav" style="top:-5px; left:15px; height:20px; min-width:20px; font-size:11px;"><?php echo $total_qty; ?></span></a>
                    <a href="logout.php" class="my-auto" title="Logout"><i class="fas fa-sign-out-alt fa-2x text-primary"></i></a>
                </div>
            </div>
        </nav>
    </div>
</div>
<div class="search-modal-overlay" id="searchModal" onclick="closeSearchModalOutside(event)">
    <div class="search-modal" onclick="event.stopPropagation()">
        <div class="search-modal-header"><h3 class="search-modal-title">Search Products & Recipes</h3><div class="search-input-wrapper"><i class="fas fa-search"></i><input type="text" class="search-input" id="searchInput" placeholder="Search..." oninput="searchAll()"></div><button class="close-search" onclick="closeSearchModal()"><i class="fas fa-times"></i></button></div>
        <div class="search-results" id="searchResults"><div class="search-results-title">Start typing to search</div></div>
    </div>
</div>
<section class="cart-banner"><div class="cart-banner-content"><h1 class="cart-banner-title">Shopping Cart</h1><p class="cart-banner-subtitle">Review your selected items before checkout</p></div></section>
<div class="container-fluid py-5"><div class="container py-5">
    <div class="cart-loading" id="cart-loading"><div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"></div><p class="mt-3 text-muted">Updating your cart...</p></div>
    <div class="table-responsive" id="cart-table-wrapper">
        <table class="table align-middle" id="cart-table">
            <thead class="bg-light"><tr><th scope="col">Name</th><th scope="col">Price</th><th scope="col">Quantity</th><th scope="col">Total</th><th scope="col" class="pe-4">Handle</th></tr></thead>
            <tbody id="cart-items-container">
            <?php if (empty($_SESSION['cart'])): ?>
                <tr id="empty-cart-row"><td colspan="5" class="text-center py-5"><div style="padding: 40px 20px;"><i class="fas fa-shopping-basket" style="font-size: 64px; color: #f5a623; margin-bottom: 20px;"></i><h4 style="color: #6c757d; font-size: 1.5rem; margin-bottom: 10px;">Your cart is empty</h4><p style="color: #6c757d; margin-bottom: 30px;">Looks like you haven't added any products yet.</p><div style="display: flex; gap: 15px; justify-content: center; flex-wrap: wrap;"><a href="recipe.php" style="background: #7cb342; color: white; padding: 12px 25px; border-radius: 50px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 8px;"><i class="fas fa-utensils"></i> Browse Recipes</a><a href="products.php" style="background: white; color: #7cb342; padding: 12px 25px; border-radius: 50px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; border: 2px solid #7cb342;"><i class="fas fa-box"></i> Browse Products</a></div></div></td></tr>
            <?php else: ?>
                <?php foreach ($grouped_items as $group_key => $group): ?>
                    <?php if ($group['is_recipe']): ?>
                        <tr class="recipe-group-header" data-group-key="<?php echo htmlspecialchars($group_key); ?>"><td colspan="5"><div class="recipe-group-content"><i class="fas fa-utensils"></i><h6><?php echo htmlspecialchars($group['recipe_name']); ?></h6><span class="recipe-badge"><?php echo count($group['items']); ?> items</span></div></td></tr>
                    <?php else: ?>
                        <tr class="recipe-group-header" data-group-key="individual" style="border-left-color: #2196F3;"><td colspan="5"><div class="recipe-group-content"><i class="fas fa-shopping-basket" style="color: #2196F3;"></i><h6>Individual Products</h6><span class="recipe-badge" style="background: #2196F3;"><?php echo count($group['items']); ?> items</span></div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($group['items'] as $entry): $item = $entry['item']; $cart_key = $entry['cart_key']; $row_total = floatval($item['price']) * intval($item['qty']); ?>
                        <tr class="cart-item-row <?php echo !empty($item['is_recipe']) ? 'recipe-item' : ''; ?>" data-cart-key="<?php echo htmlspecialchars($cart_key); ?>" data-price="<?php echo floatval($item['price']); ?>">
                            <td><p class="mb-0 fw-medium"><?php echo htmlspecialchars($item['name']); ?></p><?php if (!empty($item['is_recipe'])): ?><div class="recipe-source"><i class="fas fa-utensils me-1"></i>From: <?php echo htmlspecialchars($item['recipe_name']); ?></div><?php endif; ?></td>
                            <td><p class="mb-0 text-primary fw-bold">RM <?php echo number_format(floatval($item['price']), 2); ?></p></td>
                            <td><div class="input-group quantity" style="width: 110px;"><button type="button" class="btn btn-sm btn-outline-secondary btn-minus" data-cart-key="<?php echo htmlspecialchars($cart_key); ?>"><i class="fa fa-minus"></i></button><input type="number" class="form-control form-control-sm text-center border-0 qty-input" value="<?php echo intval($item['qty']); ?>" min="1" data-cart-key="<?php echo htmlspecialchars($cart_key); ?>" style="max-width: 50px;"><button type="button" class="btn btn-sm btn-outline-secondary btn-plus" data-cart-key="<?php echo htmlspecialchars($cart_key); ?>"><i class="fa fa-plus"></i></button></div></td>
                            <td><p class="mb-0 text-primary fw-bold row-total">RM <?php echo number_format($row_total, 2); ?></p></td>
                            <td class="pe-4"><button type="button" class="btn btn-sm btn-outline-danger btn-remove rounded-circle" data-cart-key="<?php echo htmlspecialchars($cart_key); ?>" title="Remove item"><i class="fa fa-times"></i></button></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="row g-4 justify-content-end mt-5" id="cart-summary-section" style="<?php echo empty($_SESSION['cart']) ? 'opacity: 0.5; pointer-events: none;' : ''; ?>">
        <div class="col-sm-8 col-md-7 col-lg-6 col-xl-4">
            <div class="bg-light rounded p-4 shadow-sm">
                <h4 class="display-6 mb-4">Order Summary</h4>
                <div class="d-flex justify-content-between mb-3"><span class="text-muted">Subtotal (<span id="summary-total-qty"><?php echo $total_qty; ?></span> items)</span><span class="fw-bold">RM <span id="summary-subtotal"><?php echo number_format($subtotal, 2); ?></span></span></div>
                <div class="d-flex justify-content-between mb-3"><span class="text-muted">Shipping</span><span class="fw-bold" id="summary-shipping"><?php echo $shipping == 0 ? '<span class="text-success">FREE</span>' : 'RM ' . number_format($shipping, 2); ?></span></div>
                <div id="shipping-message">
                    <?php if ($subtotal > 0 && $subtotal < 100): ?><div class="alert alert-info py-2 mb-3" style="font-size: 0.85rem;"><i class="fa fa-truck me-1"></i>Add RM <?php echo number_format(100 - $subtotal, 2); ?> more for FREE shipping!</div><?php endif; ?>
                    <?php if ($subtotal >= 100): ?><div class="alert alert-success py-2 mb-3" style="font-size: 0.85rem;"><i class="fa fa-gift me-1"></i>🎉 You've qualified for FREE shipping!</div><?php endif; ?>
                </div>
                <hr class="my-4">
                <div class="d-flex justify-content-between mb-4"><h5 class="mb-0">Total</h5><h5 class="mb-0 text-primary">RM <span id="summary-grand-total"><?php echo number_format($grand_total, 2); ?></span></h5></div>
                <a href="checkout.php" id="checkout-btn" class="btn btn-primary rounded-pill px-4 py-3 text-uppercase w-100 fw-medium <?php echo empty($_SESSION['cart']) ? 'disabled' : ''; ?>">Proceed to Checkout</a>
                <div class="text-center mt-3"><a href="recipe.php" class="text-decoration-none text-muted small me-3"><i class="fas fa-utensils me-1"></i>Browse Recipes</a><a href="products.php" class="text-decoration-none text-muted small"><i class="fa fa-arrow-left me-1"></i>Continue Shopping</a></div>
            </div>
        </div>
    </div>
    <?php if (!empty($_SESSION['cart'])): ?>
        <div class="text-center mt-4" id="clear-cart-wrapper"><button type="button" class="btn btn-outline-danger btn-sm" id="clear-cart-btn"><i class="fa fa-trash me-1"></i> Clear Entire Cart</button></div>
    <?php endif; ?>
    <div class="text-center mt-4" id="undo-section" style="display: none;"><div class="alert alert-warning d-inline-flex align-items-center" role="alert" style="border-radius: 50px;"><i class="fas fa-undo-alt me-2"></i><span class="me-3">Cart cleared! Undo in <strong id="undo-countdown">10</strong>s</span><button type="button" class="btn btn-sm btn-success rounded-pill px-3" id="undo-cart-btn"><i class="fas fa-undo me-1"></i>Undo</button></div></div>
</div></div>
<?php if (file_exists("includes/footer.php")) { include("includes/footer.php"); } ?>
<a href="#" class="btn btn-primary border-3 border-primary rounded-circle back-to-top"><i class="fa fa-arrow-up"></i></a>
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="lib/easing/easing.min.js"></script>
<script src="lib/waypoints/waypoints.min.js"></script>
<script src="lib/lightbox/js/lightbox.min.js"></script>
<script src="lib/owlcarousel/owl.carousel.min.js"></script>
<script src="js/main.js"></script>
<script>
let undoCountdownInterval = null;
const searchData = <?php echo !empty($allSearchData) ? json_encode($allSearchData, JSON_UNESCAPED_UNICODE) : '[]'; ?>;
document.addEventListener('DOMContentLoaded', function () {
    if (typeof $ !== 'undefined') { $('.btn-plus, .btn-minus, .btn-remove').off('click'); }
    const toastEl = document.getElementById('cart-toast');
    const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
    const showToast = (message, type = 'success') => { document.getElementById('toast-message').textContent = message; toastEl.className = `toast toast-cart show ${type === 'error' ? 'bg-danger text-white' : ''}`; toast.show(); };
    const updateCart = async (cartKey, action, qty = null) => {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('cart_key', cartKey);
        if (qty !== null) formData.append('qty', qty);
        const row = document.querySelector(`tr[data-cart-key="${cartKey}"]`);
        try {
            if (row) row.classList.add('updating');
            const response = await fetch('cart.php', { method: 'POST', body: formData, credentials: 'same-origin' });
            const result = await response.json();
            if (result.success) {
                if (result.cart_count !== undefined) document.getElementById('cart-count-nav').textContent = result.cart_count;
                updateSummary(result);
                if (action === 'remove' || (qty !== null && qty < 1)) {
                    if (row) { row.style.transition = 'all 0.3s'; row.style.opacity = '0'; row.style.transform = 'translateX(-20px)'; setTimeout(() => { row.remove(); checkEmptyCart(); }, 300); }
                } else {
                    if (row && qty !== null) { const price = parseFloat(row.dataset.price); const rowTotal = price * qty; row.querySelector('.row-total').textContent = `RM ${rowTotal.toFixed(2)}`; row.querySelector('.qty-input').value = qty; }
                }
                showToast(result.message || 'Cart updated', 'success');
            } else { showToast(result.message || 'Error updating cart', 'error'); }
        } catch (error) { console.error('Cart update error:', error); showToast('Connection error. Please try again.', 'error'); } finally { if (row) row.classList.remove('updating'); }
    };
    const updateSummary = (result) => {
        if (result.cart_count !== undefined) document.getElementById('summary-total-qty').textContent = result.cart_count;
        if (result.subtotal !== undefined) document.getElementById('summary-subtotal').textContent = parseFloat(result.subtotal).toFixed(2);
        if (result.shipping !== undefined) { const shippingEl = document.getElementById('summary-shipping'); if (result.shipping == 0) shippingEl.innerHTML = '<span class="text-success">FREE</span>'; else shippingEl.textContent = `RM ${parseFloat(result.shipping).toFixed(2)}`; }
        if (result.grand_total !== undefined) document.getElementById('summary-grand-total').textContent = parseFloat(result.grand_total).toFixed(2);
        updateShippingMessage(result.subtotal || 0);
    };
    const updateShippingMessage = (subtotal) => {
        const container = document.getElementById('shipping-message');
        if (subtotal >= 100) container.innerHTML = `<div class="alert alert-success py-2 mb-3" style="font-size: 0.85rem;"><i class="fa fa-gift me-1"></i> 🎉 You've qualified for FREE shipping!</div>`;
        else if (subtotal > 0) { const remaining = (100 - subtotal).toFixed(2); container.innerHTML = `<div class="alert alert-info py-2 mb-3" style="font-size: 0.85rem;"><i class="fa fa-truck me-1"></i> Add RM ${remaining} more for FREE shipping!</div>`; }
        else container.innerHTML = '';
    };
    const checkEmptyCart = () => {
        const rows = document.querySelectorAll('.cart-item-row');
        if (rows.length === 0) {
            const tableHead = document.querySelector('#cart-table thead');
            if (tableHead) tableHead.style.display = 'none';
            const tbody = document.getElementById('cart-items-container');
            tbody.innerHTML = `<tr id="empty-cart-row"><td colspan="5" class="text-center py-5"><div style="padding: 40px 20px;"><i class="fas fa-shopping-basket" style="font-size: 64px; color: #f5a623; margin-bottom: 20px;"></i><h4 style="color: #6c757d; font-size: 1.5rem; margin-bottom: 10px;">Your cart is empty</h4><p style="color: #6c757d; margin-bottom: 30px;">Looks like you haven't added any products yet.</p><div style="display: flex; gap: 15px; justify-content: center; flex-wrap: wrap;"><a href="recipe.php" style="background: #7cb342; color: white; padding: 12px 25px; border-radius: 50px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 8px;"><i class="fas fa-utensils"></i> Browse Recipes</a><a href="products.php" style="background: white; color: #7cb342; padding: 12px 25px; border-radius: 50px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; border: 2px solid #7cb342;"><i class="fas fa-box"></i> Browse Products</a></div></div></td></tr>`;
            const checkoutBtn = document.getElementById('checkout-btn');
            if (checkoutBtn) { checkoutBtn.classList.add('disabled'); checkoutBtn.setAttribute('aria-disabled', 'true'); }
            const clearBtn = document.getElementById('clear-cart-wrapper');
            if (clearBtn) clearBtn.style.display = 'none';
            document.querySelectorAll('.recipe-group-header').forEach(el => el.remove());
        }
    };
    document.getElementById('cart-items-container')?.addEventListener('click', (e) => {
        const btn = e.target.closest('button');
        if (!btn) return;
        e.stopPropagation();
        const cartKey = btn.dataset.cartKey;
        if (!cartKey) return;
        if (btn.classList.contains('btn-plus')) { const input = btn.closest('.quantity').querySelector('.qty-input'); const newQty = parseInt(input.value) + 1; updateCart(cartKey, 'update', newQty); }
        else if (btn.classList.contains('btn-minus')) { const input = btn.closest('.quantity').querySelector('.qty-input'); const currentQty = parseInt(input.value); const newQty = Math.max(1, currentQty - 1); if (newQty !== currentQty) updateCart(cartKey, 'update', newQty); }
        else if (btn.classList.contains('btn-remove')) { if (confirm('Remove this item from your cart?')) updateCart(cartKey, 'remove'); }
    });
    document.getElementById('cart-items-container')?.addEventListener('focusout', (e) => {
        if (e.target.classList.contains('qty-input')) {
            const cartKey = e.target.dataset.cartKey;
            let qty = parseInt(e.target.value);
            if (isNaN(qty) || qty < 1) qty = 1;
            const originalVal = parseInt(e.target.defaultValue);
            if (qty !== originalVal) { e.target.value = qty; e.target.defaultValue = qty; updateCart(cartKey, 'update', qty); }
        }
    });
    document.getElementById('clear-cart-btn')?.addEventListener('click', async () => {
        if (confirm('Are you sure you want to clear your entire cart?')) {
            try {
                const formData = new FormData();
                formData.append('action', 'clear_all');
                const response = await fetch('cart.php', { method: 'POST', body: formData, credentials: 'same-origin' });
                const result = await response.json();
                if (result.success) {
                    document.querySelectorAll('#cart-items-container .cart-item-row, #cart-items-container .recipe-group-header').forEach(row => row.remove());
                    const tableHead = document.querySelector('#cart-table thead');
                    if (tableHead) tableHead.style.display = 'none';
                    const clearWrapper = document.getElementById('clear-cart-wrapper');
                    if (clearWrapper) clearWrapper.style.display = 'none';
                    updateSummary({ cart_count: 0, subtotal: 0, shipping: 0, grand_total: 0 });
                    const undoSection = document.getElementById('undo-section');
                    if (undoSection) {
                        undoSection.style.display = 'block';
                        let countdown = 10;
                        const countdownEl = document.getElementById('undo-countdown');
                        undoCountdownInterval = setInterval(() => {
                            countdown--;
                            if (countdownEl) countdownEl.textContent = countdown;
                            if (countdown <= 0) { clearInterval(undoCountdownInterval); undoCountdownInterval = null; if (undoSection) undoSection.style.display = 'none'; showToast('Cart permanently cleared', 'info'); setTimeout(() => { checkEmptyCart(); }, 500); }
                        }, 1000);
                        showToast('Cart cleared! Click Undo to restore', 'success');
                    }
                    if (result.cart_count !== undefined) document.getElementById('cart-count-nav').textContent = result.cart_count;
                } else { showToast(result.message || 'Error clearing cart', 'error'); }
            } catch (error) { console.error('Clear cart error:', error); showToast('Error clearing cart', 'error'); }
        }
    });
    document.getElementById('undo-cart-btn')?.addEventListener('click', async () => {
        try {
            const formData = new FormData();
            formData.append('action', 'restore_cart');
            const response = await fetch('cart.php', { method: 'POST', body: formData, credentials: 'same-origin' });
            const result = await response.json();
            if (result.success && result.restored) {
                const undoSection = document.getElementById('undo-section');
                if (undoSection) undoSection.style.display = 'none';
                const cartTableWrapper = document.getElementById('cart-table-wrapper');
                if (cartTableWrapper) cartTableWrapper.style.display = 'block';
                const summarySection = document.getElementById('cart-summary-section');
                if (summarySection) summarySection.style.display = 'flex';
                const clearWrapper = document.getElementById('clear-cart-wrapper');
                if (clearWrapper) clearWrapper.style.display = 'block';
                if (undoCountdownInterval) { clearInterval(undoCountdownInterval); undoCountdownInterval = null; }
                showToast('Cart restored!', 'success');
                setTimeout(() => window.location.reload(), 500);
            } else if (result.expired) {
                showToast('Undo expired! Cart is permanently cleared', 'error');
                const undoSection = document.getElementById('undo-section');
                if (undoSection) undoSection.style.display = 'none';
                const tableHead = document.querySelector('#cart-table thead');
                if (tableHead) tableHead.style.display = 'none';
                setTimeout(() => { checkEmptyCart(); }, 500);
            } else { showToast(result.message || 'Error restoring cart', 'error'); }
        } catch (error) { console.error('Undo cart error:', error); showToast('Error restoring cart', 'error'); }
    });
    window.addEventListener('beforeunload', () => { if (undoCountdownInterval) { clearInterval(undoCountdownInterval); undoCountdownInterval = null; } });
    const checkoutBtn = document.getElementById('checkout-btn');
    if (checkoutBtn && document.querySelectorAll('.cart-item-row').length === 0) { checkoutBtn.classList.add('disabled'); checkoutBtn.setAttribute('aria-disabled', 'true'); }
    setTimeout(() => { document.getElementById('spinner')?.classList.remove('show'); }, 500);
});
function openSearchModal() { document.getElementById('searchModal').classList.add('active'); setTimeout(() => { document.getElementById('searchInput').focus(); }, 100); }
function closeSearchModal() { document.getElementById('searchModal').classList.remove('active'); document.getElementById('searchInput').value = ''; document.getElementById('searchResults').innerHTML = '<div class="search-results-title">Start typing to search</div>'; }
function closeSearchModalOutside(e) { if (e.target.id === 'searchModal') closeSearchModal(); }
function searchAll() {
    const term = document.getElementById('searchInput').value.toLowerCase().trim();
    const container = document.getElementById('searchResults');
    if (term === '') { container.innerHTML = '<div class="search-results-title">Start typing to search</div>'; return; }
    const filteredProducts = searchData.filter(item => item.type === 'product' && (item.name.toLowerCase().startsWith(term) || item.name.toLowerCase().includes(term)));
    const filteredRecipes = searchData.filter(item => item.type === 'recipe' && (item.name.toLowerCase().startsWith(term) || item.name.toLowerCase().includes(term)));
    if (filteredProducts.length === 0 && filteredRecipes.length === 0) { container.innerHTML = `<div class="no-results"><i class="fas fa-search"></i><p class="main-message">No results found</p><p class="sub-message">Try searching for something else!</p></div>`; return; }
    let html = '';
    if (filteredProducts.length > 0) { html += `<div class="search-section-title"><i class="fas fa-shopping-basket"></i> Products (${filteredProducts.length})</div>`; html += filteredProducts.map(p => `<div class="product-result-item" onclick="selectProduct('${p.name.replace(/'/g, "\\'")}')"><div class="result-icon"><i class="fas fa-shopping-basket"></i></div><div><div class="result-name">${p.name}</div><div class="result-category">${p.category}</div></div></div>`).join(''); }
    if (filteredRecipes.length > 0) { html += `<div class="search-section-title"><i class="fas fa-utensils"></i> Recipes (${filteredRecipes.length})</div>`; html += filteredRecipes.map(r => `<div class="recipe-result-item" onclick="selectRecipe('${r.name.replace(/'/g, "\\'")}')"><div class="result-icon"><i class="fas fa-utensils"></i></div><div><div class="result-name">${r.name}</div><div class="result-category">${r.category}</div></div></div>`).join(''); }
    container.innerHTML = html;
}
function selectProduct(name) { closeSearchModal(); window.location.href = `products.php?q=${encodeURIComponent(name)}`; }
function selectRecipe(name) { closeSearchModal(); window.location.href = `recipe.php?recipe=${encodeURIComponent(name)}`; }
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeSearchModal(); });
</script>
</body>
</html>