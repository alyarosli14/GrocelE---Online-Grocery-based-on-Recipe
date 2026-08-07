<?php
session_start();
// ✅ ENABLE ERROR REPORTING BUT HIDE FROM USERS
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// ✅ DATABASE CONNECTION
$host = "localhost";
$username = "root";
$password = "";
$dbname = "grocele";
$conn = mysqli_connect($host, $username, $password, $dbname);
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");

// ✅ AUTHENTICATION CHECKS
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    header("Location: login.php");
    exit();
}
if (($_SESSION['role'] ?? '') !== 'staff') {
    header("Location: index.php");
    exit();
}

$name_staff = htmlspecialchars($_SESSION['name'] ?? 'Staff');
$email_staff = htmlspecialchars($_SESSION['email'] ?? '');

// ============================================================================
// ✅ CATEGORY TO PREFIX MAPPING
// ============================================================================
function getCategoryPrefix($category) {
    $category = strtoupper(trim($category));
    $prefixMap = [
        'VEGETABLES' => 'V',
        'FRUITS' => 'F',
        'FRESH PROTEINS' => 'P',
        'PROTEIN' => 'P',
        'CANNED FOOD & CONDIMENTS' => 'C',
        'DAIRY PRODUCTS' => 'I',
        'DRY GOODS' => 'G',
    ];
    return $prefixMap[$category] ?? 'X';
}

// ============================================================================
// ✅ HANDLE ADD PRODUCT FORM SUBMISSION
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_product') {
    $product_name = mysqli_real_escape_string($conn, strtoupper(trim($_POST['product_name'] ?? '')));
    $category = mysqli_real_escape_string($conn, $_POST['category'] ?? '');
    $measurement = mysqli_real_escape_string($conn, $_POST['measurement'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $stock = intval($_POST['stock'] ?? 0);

    // Handle image upload → store as file path, NOT binary
    $image_path = 'img/default-product.jpg';
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'img/';
        $file_extension = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array($file_extension, $allowed_extensions)) {
            $new_filename = 'product_' . time() . '_' . uniqid() . '.' . $file_extension;
            $upload_path = $upload_dir . $new_filename;
            if (move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_path)) {
                $image_path = $upload_path;
            }
        }
    }

    // ✅ Auto-generate product_id based on category
    $prefix = getCategoryPrefix($category);
    $result = mysqli_query($conn, "SELECT product_id FROM products WHERE product_id LIKE '{$prefix}___' ORDER BY product_id DESC LIMIT 1");
    if ($result && mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        $last_id = $row['product_id'];
        $number = intval(preg_replace('/[^0-9]/', '', $last_id));
        $new_number = $number + 1;
        $new_id = $prefix . str_pad($new_number, 3, '0', STR_PAD_LEFT);
    } else {
        $new_id = $prefix . '001';
    }

    if (!empty($product_name) && !empty($category) && !empty($measurement) && $price > 0) {
        $query = "INSERT INTO products (product_id, category, itemName, measurement, `price (RM)`, filterElement, stock, image)
                  VALUES ('$new_id', '$category', '$product_name', '$measurement', $price, 'NONE', $stock, '$image_path')";
        if (mysqli_query($conn, $query)) {
            $success_message = "Product '$product_name' added successfully with ID: $new_id!";
            header("Location: staff-products.php?success=" . urlencode($success_message));
            exit();
        } else {
            $error_message = "Database error: " . mysqli_error($conn);
        }
    } else {
        $error_message = "Please fill in all required fields!";
    }
}

// ============================================================================
// ✅ FUNCTION: Renumber IDs after deletion
// ============================================================================
function renumberCategoryIDs($conn, $deleted_id) {
    $query = "SELECT product_id FROM products";
    $result = mysqli_query($conn, $query);
    $prefixes = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $id = $row['product_id'];
            if (preg_match('/^(.*?)(\d+)$/', $id, $matches)) {
                $prefix = preg_replace('/\s+/', '', $matches[1]);
                $num = intval($matches[2]);
                $prefixes[$prefix][$num] = $id;
            }
        }
    }

    preg_match('/^(.*?)(\d+)$/', $deleted_id, $del_matches);
    $del_prefix = preg_replace('/\s+/', '', $del_matches[1]);

    if (isset($prefixes[$del_prefix])) {
        $nums = array_keys($prefixes[$del_prefix]);
        sort($nums);
        $new_num = 1;
        foreach ($nums as $old_num) {
            $old_id = $prefixes[$del_prefix][$old_num];
            $new_id = $del_prefix . str_pad($new_num, 3, '0', STR_PAD_LEFT);
            if ($old_id !== $new_id) {
                $update = "UPDATE products SET product_id = '$new_id' WHERE product_id = '$old_id'";
                mysqli_query($conn, $update);
            }
            $new_num++;
        }
    }
}

// ============================================================================
// ✅ FETCH PRODUCTS FROM DATABASE — FIXED COLUMN NAMES
// ============================================================================
function getProductsFromDB($conn) {
    $products = [];
    $query = "SELECT * FROM products ORDER BY category, itemName";
    $result = mysqli_query($conn, $query);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            // Handle image: your DB stores paths like 'img/kicap.jpg', not binary
            $imagePath = $row['image'] ?? 'img/default-product.jpg';
            // If it's binary data (longblob), fallback to default
            if (is_string($imagePath) && strlen($imagePath) > 100) {
                $imagePath = 'img/default-product.jpg';
            }

            $products[] = [
                'id' => $row['product_id'] ?? '',
                'category' => $row['category'] ?? '',
                'name' => strtoupper($row['itemName'] ?? ''),
                'measurement' => $row['measurement'] ?? '',
                'price' => floatval($row['price (RM)'] ?? 0),
                'image' => $imagePath,
                'filterElement' => $row['filterElement'] ?? 'NONE',
                'stock' => intval($row['stock'] ?? 0)
            ];
        }
    }
    return $products;
}

// ============================================================================
// ✅ HANDLE EDIT / DELETE ACTIONS
// ============================================================================
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $product_id = mysqli_real_escape_string($conn, $_POST['product_id'] ?? '');

    if ($_POST['action'] === 'edit_product') {
        $new_label = mysqli_real_escape_string($conn, $_POST['new_label'] ?? 'NONE');
        $new_price = floatval($_POST['new_price'] ?? 0);
        $add_qty = intval($_POST['add_qty'] ?? 0);

        $image_update = '';
        if (isset($_FILES['edit_product_image']) && $_FILES['edit_product_image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = 'img/';
            $file_extension = strtolower(pathinfo($_FILES['edit_product_image']['name'], PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
            if (in_array($file_extension, $allowed_extensions)) {
                $new_filename = 'product_' . time() . '_' . uniqid() . '.' . $file_extension;
                $upload_path = $upload_dir . $new_filename;
                if (move_uploaded_file($_FILES['edit_product_image']['tmp_name'], $upload_path)) {
                    // Delete old image if it exists and is not default
                    $old_image_result = mysqli_query($conn, "SELECT image FROM products WHERE product_id = '$product_id'");
                    if ($old_image_result && $old_image_row = mysqli_fetch_assoc($old_image_result)) {
                        $old_image = $old_image_row['image'];
                        if ($old_image !== 'img/default-product.jpg' && file_exists($old_image)) {
                            @unlink($old_image);
                        }
                    }
                    $image_update = ", image = '$upload_path'";
                }
            }
        }

        if (!empty($product_id) && $new_price > 0 && in_array($new_label, ['NONE', 'ON SALE', 'BEST SELLER'])) {
            $result = mysqli_query($conn, "SELECT itemName FROM products WHERE product_id = '$product_id'");
            $row = mysqli_fetch_assoc($result);
            $product_name = $row['itemName'] ?? 'Unknown Product';

            $query = "UPDATE products SET filterElement = '$new_label', `price (RM)` = $new_price $image_update WHERE product_id = '$product_id'";
            if ($add_qty > 0) {
                $query = "UPDATE products SET filterElement = '$new_label', `price (RM)` = $new_price, stock = stock + $add_qty $image_update WHERE product_id = '$product_id'";
            }

            if (mysqli_query($conn, $query)) {
                if (mysqli_affected_rows($conn) > 0) {
                    if ($add_qty > 0) {
                        $success_message = "$product_name updated successfully! Added $add_qty units to stock.";
                    } else {
                        $success_message = "$product_name updated successfully!";
                    }
                    header("Location: staff-products.php?success=" . urlencode($success_message));
                    exit();
                } else {
                    $error_message = "No changes detected!";
                }
            } else {
                $error_message = "Database error: " . mysqli_error($conn);
            }
        } else {
            $error_message = "Invalid input! Price must be greater than 0.";
        }
    }
    elseif ($_POST['action'] === 'delete') {
        if (!empty($product_id)) {
            $result = mysqli_query($conn, "SELECT itemName FROM products WHERE product_id = '$product_id'");
            $row = mysqli_fetch_assoc($result);
            $product_name = $row ? ($row['itemName'] ?? 'Unknown') : 'Unknown';

            $query = "DELETE FROM products WHERE product_id = '$product_id'";
            if (mysqli_query($conn, $query)) {
                if (mysqli_affected_rows($conn) > 0) {
                    renumberCategoryIDs($conn, $product_id);
                    $success_message = "$product_name deleted successfully! IDs have been renumbered.";
                    header("Location: staff-products.php?success=" . urlencode($success_message));
                    exit();
                } else {
                    $error_message = "Product not found!";
                }
            } else {
                $error_message = "Database error: " . mysqli_error($conn);
            }
        }
    }
}

if (isset($_GET['success'])) {
    $success_message = $_GET['success'];
}

// ✅ FETCH PRODUCTS
$allProducts = getProductsFromDB($conn);
$lowStockProducts = array_filter($allProducts, fn($p) => $p['stock'] <= 20);
$lowStockItems = array_slice(array_values($lowStockProducts), 0, 4);

// ✅ UNREAD MESSAGES COUNT
$unread_messages = 0;
$table_check = mysqli_query($conn, "SHOW TABLES LIKE 'messages'");
if ($table_check && mysqli_num_rows($table_check) > 0) {
    $messages_query = "SELECT COUNT(*) as count FROM messages WHERE is_read = 0 AND sender_type = 'customer'";
    $messages_result = mysqli_query($conn, $messages_query);
    if ($messages_result) {
        $messages_row = mysqli_fetch_assoc($messages_result);
        $unread_messages = $messages_row['count'] ?? 0;
    }
}

// ✅ FILTER LOGIC
$searchQuery = $_GET['q'] ?? '';
$categoryFilter = $_GET['category'] ?? '';
$stockFilter = $_GET['stock'] ?? '';
$tagFilter = $_GET['filter'] ?? '';
$displayedProducts = $allProducts;

if (!empty($searchQuery)) {
    $displayedProducts = array_filter($displayedProducts, function($p) use ($searchQuery) {
        return stripos($p['name'], $searchQuery) !== false || stripos($p['category'], $searchQuery) !== false;
    });
}
if (!empty($categoryFilter)) {
    $displayedProducts = array_filter($displayedProducts, function($p) use ($categoryFilter) {
        return $p['category'] === $categoryFilter;
    });
}
if ($stockFilter === 'low') {
    $displayedProducts = array_filter($displayedProducts, function($p) { return $p['stock'] <= 20; });
} elseif ($stockFilter === 'out') {
    $displayedProducts = array_filter($displayedProducts, function($p) { return $p['stock'] === 0; });
}
if ($tagFilter === 'onsale') {
    $displayedProducts = array_filter($displayedProducts, function($p) { return $p['filterElement'] === 'ON SALE'; });
} elseif ($tagFilter === 'bestseller') {
    $displayedProducts = array_filter($displayedProducts, function($p) { return $p['filterElement'] === 'BEST SELLER'; });
}
$displayedProducts = array_values($displayedProducts);

// ✅ STATS
$totalProducts = count($allProducts);
$lowStockCount = count(array_filter($allProducts, fn($p) => $p['stock'] <= 20));
$onSaleCount = count(array_filter($allProducts, fn($p) => $p['filterElement'] === 'ON SALE'));
$bestSellerCount = count(array_filter($allProducts, fn($p) => $p['filterElement'] === 'BEST SELLER'));
$categories = array_unique(array_column($allProducts, 'category'));
sort($categories);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Products Management - GrocelE'</title>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<style>
:root {
--primary: #4EA685;
--primary-dark: #3d8a6d;
--primary-light: #e8f5f0;
--secondary: #57B894;
--dark: #2d3748;
--light: #f8fafc;
--white: #ffffff;
--gray-600: #94a3b8;
--border-color: #e2e8f0;
--danger: #dc3545;
--warning: #fd7e14;
--success: #28a745;
--info: #0d6efd;
--shadow: 0 4px 15px rgba(0,0,0,0.05);
--shadow-hover: 0 8px 25px rgba(78,166,133,0.15);
--sidebar-width: 260px;
--topbar-height: 70px;
}
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Open Sans', sans-serif; background: var(--light); color: var(--dark); line-height: 1.6; min-height: 100vh; }
h1,h2,h3,h4,h5,h6 { font-family: 'Raleway', sans-serif; font-weight: 700; line-height: 1.3; }
a { text-decoration: none; color: inherit; transition: 0.3s; }
a:hover { color: var(--primary); }
img { max-width: 100%; height: auto; display: block; }
.sidebar { position: fixed; left: 0; top: 0; width: var(--sidebar-width); height: 100vh; background: var(--white); box-shadow: 2px 0 10px rgba(0,0,0,0.08); z-index: 1000; transition: transform 0.3s ease; display: flex; flex-direction: column; }
.sidebar-header { padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 12px; }
.sidebar-logo { width: 45px; height: 45px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: var(--white); font-weight: 800; font-size: 1.2rem; font-family: 'Raleway', sans-serif; }
.sidebar-brand { font-family: 'Raleway', sans-serif; font-weight: 800; font-size: 1.3rem; color: var(--primary); }
.sidebar-menu { padding: 20px 0; flex: 1; overflow-y: auto; }
.menu-item { display: flex; align-items: center; gap: 12px; padding: 14px 25px; color: var(--gray-600); transition: all 0.3s; border-left: 3px solid transparent; font-weight: 500; }
.menu-item:hover, .menu-item.active { background: var(--primary-light); color: var(--primary); border-left-color: var(--primary); }
.menu-item i { font-size: 1.2rem; width: 24px; text-align: center; }
.sidebar-divider { border-top: 1px solid var(--border-color); margin: 10px 25px; }
.topbar { position: fixed; top: 0; left: var(--sidebar-width); right: 0; height: var(--topbar-height); background: var(--white); box-shadow: 0 2px 10px rgba(0,0,0,0.06); display: flex; align-items: center; justify-content: space-between; padding: 0 30px; z-index: 999; }
.topbar-title h4 { color: var(--dark); font-weight: 700; margin: 0; }
.topbar-title p { color: var(--gray-600); font-size: 0.85rem; margin: 0; }
.topbar-actions { display: flex; align-items: center; gap: 20px; }
.topbar-icon { width: 42px; height: 42px; background: var(--light); border-radius: 10px; display: flex; align-items: center; justify-content: center; color: var(--gray-600); font-size: 1.2rem; position: relative; cursor: pointer; }
.topbar-icon:hover { background: var(--primary); color: var(--white); }
.badge-dot { position: absolute; width: 8px; height: 8px; background: var(--danger); border-radius: 50%; top: 10px; right: 10px; }
.user-profile { display: flex; align-items: center; gap: 10px; cursor: pointer; transition: all 0.3s; }
.user-profile:hover { background: var(--primary-light); padding: 5px 10px; border-radius: 10px; }
.user-avatar { width: 40px; height: 40px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--white); font-weight: 700; }
.user-info .name { font-weight: 600; color: var(--dark); font-size: 0.9rem; }
.user-info .role { color: var(--primary); font-size: 0.75rem; font-weight: 600; }
.main-content { margin-left: var(--sidebar-width); padding: calc(var(--topbar-height) + 30px) 30px 30px; }
.stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 25px; margin-bottom: 30px; }
.stat-card { background: var(--white); border-radius: 16px; padding: 25px; box-shadow: var(--shadow); transition: transform 0.3s, box-shadow 0.3s; border: 1px solid var(--border-color); }
.stat-card.clickable { cursor: pointer; }
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary); }
.stat-card.active-filter { border: 2px solid var(--primary); background: var(--primary-light); transform: translateY(-2px); }
.stat-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px; }
.stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
.stat-icon.green { background: var(--primary-light); color: var(--primary); }
.stat-icon.orange { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
.stat-icon.red { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.stat-icon.blue { background: rgba(13, 110, 253, 0.1); color: var(--info); }
.stat-value { font-size: 1.8rem; font-weight: 800; color: var(--dark); margin-bottom: 5px; }
.stat-label { color: var(--gray-600); font-size: 0.9rem; }
.content-card { background: var(--white); border-radius: 16px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 25px; }
.card-header-custom { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light); flex-wrap: wrap; gap: 15px; }
.card-header-custom h5 { font-weight: 700; color: var(--dark); margin: 0; }
.search-filter-bar { display: flex; gap: 15px; margin-bottom: 25px; flex-wrap: wrap; }
.search-box { flex: 1; min-width: 300px; position: relative; }
.search-box input { width: 100%; padding: 12px 45px 12px 15px; border: 2px solid var(--border-color); border-radius: 10px; font-size: 14px; transition: border-color 0.3s; }
.search-box input:focus { outline: none; border-color: var(--primary); }
.search-box i { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); color: var(--gray-600); }
.filter-select { padding: 12px 15px; border: 2px solid var(--border-color); border-radius: 10px; font-size: 14px; background: var(--white); cursor: pointer; min-width: 180px; }
.filter-select:focus { outline: none; border-color: var(--primary); }
.btn { padding: 12px 24px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; }
.btn-primary { background: var(--primary); color: var(--white); }
.btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); }
.btn-outline { background: var(--white); color: var(--dark); border: 2px solid var(--border-color); }
.btn-outline:hover { border-color: var(--primary); color: var(--primary); }
.btn-secondary { background: var(--light); color: var(--dark); border: 2px solid var(--border-color); }
.btn-secondary:hover { border-color: var(--primary); color: var(--primary); }
.btn-danger { background: var(--danger); color: var(--white); }
.btn-danger:hover { background: #c82333; transform: translateY(-2px); }
.products-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
.product-card { background: var(--white); border: 2px solid var(--border-color); border-radius: 12px; padding: 20px; transition: all 0.3s; position: relative; overflow: hidden; }
.product-card:hover { border-color: var(--primary); box-shadow: var(--shadow-hover); transform: translateY(-3px); }
.product-badge { position: absolute; top: 15px; right: 15px; padding: 4px 10px; border-radius: 20px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; }
.badge-sale { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.badge-bestseller { background: var(--primary-light); color: var(--primary); }
.product-image { width: 100%; height: 150px; object-fit: contain; padding: 10px; border-radius: 8px; margin-bottom: 15px; background: var(--light); }
.product-name { font-weight: 700; color: var(--dark); margin-bottom: 5px; font-size: 1.05rem; }
.product-category { color: var(--gray-600); font-size: 0.8rem; margin-bottom: 10px; }
.product-measurement { color: var(--dark); font-size: 0.85rem; margin-bottom: 10px; padding: 4px 10px; background: var(--light); border-radius: 4px; display: inline-block; }
.product-price { font-size: 1.4rem; font-weight: 800; color: var(--primary); margin-bottom: 15px; }
.product-stock { display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px; padding-top: 15px; border-top: 1px solid var(--light); }
.stock-label { color: var(--gray-600); font-size: 0.85rem; }
.stock-value { font-weight: 700; padding: 4px 10px; border-radius: 4px; font-size: 0.85rem; }
.stock-high { background: rgba(40, 167, 69, 0.1); color: var(--success); }
.stock-medium { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
.stock-low { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.product-actions { display: flex; gap: 10px; margin-top: 10px; }
.btn-card { flex: 1; padding: 10px; border: none; border-radius: 8px; cursor: pointer; font-size: 0.85rem; font-weight: 600; transition: all 0.3s; display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
.btn-card-edit { background: var(--primary-light); color: var(--primary); }
.btn-card-edit:hover { background: var(--primary); color: var(--white); transform: translateY(-2px); }
.btn-card-delete { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.btn-card-delete:hover { background: var(--danger); color: var(--white); transform: translateY(-2px); }
.empty-state { text-align: center; padding: 60px 20px; color: var(--gray-600); }
.empty-state i { font-size: 4rem; margin-bottom: 20px; color: var(--border-color); }
.sidebar-toggle { display: none; position: fixed; top: 15px; left: 15px; z-index: 1001; width: 45px; height: 45px; background: var(--primary); border-radius: 10px; align-items: center; justify-content: center; color: var(--white); font-size: 1.3rem; cursor: pointer; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
.modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center; }
.modal-overlay.active { display: flex; }
.modal-content { background: var(--white); border-radius: 16px; padding: 30px; max-width: 500px; width: 90%; max-height: 90vh; overflow-y: auto; }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light); }
.modal-header h5 { font-weight: 700; color: var(--dark); margin: 0; }
.close-modal { background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--gray-600); }
.close-modal:hover { color: var(--danger); }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; font-weight: 600; color: var(--dark); margin-bottom: 8px; font-size: 0.9rem; }
.form-control { width: 100%; padding: 12px 15px; border: 2px solid var(--border-color); border-radius: 10px; font-size: 14px; transition: border-color 0.3s; font-family: 'Open Sans', sans-serif; }
.form-control:focus { outline: none; border-color: var(--primary); }
.form-control[readonly] { background: var(--light); cursor: not-allowed; }
.file-input-wrapper { position: relative; overflow: hidden; display: inline-block; width: 100%; }
.file-input-wrapper input[type=file] { position: absolute; left: -9999px; }
.file-input-label { display: block; padding: 12px 15px; border: 2px dashed var(--border-color); border-radius: 10px; text-align: center; cursor: pointer; transition: all 0.3s; color: var(--gray-600); }
.file-input-label:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-light); }
.notification-container { position: fixed; top: 90px; left: 50%; transform: translateX(-50%) translateY(-100px); z-index: 3000; opacity: 0; transition: all 0.3s ease; }
.notification-container.show { transform: translateX(-50%) translateY(0); opacity: 1; }
.notification { background: rgba(40, 167, 69, 0.95); color: white; padding: 15px 30px; border-radius: 50px; box-shadow: 0 4px 15px rgba(0,0,0,0.2); display: flex; align-items: center; gap: 12px; font-weight: 600; font-size: 0.95rem; min-width: 300px; justify-content: center; backdrop-filter: blur(10px); }
.notification i { font-size: 1.2rem; }
.info-box { background: var(--primary-light); padding: 12px 15px; border-radius: 10px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; color: var(--primary); font-size: 0.9rem; }
.product-id-badge {
position: absolute;
top: 15px;
left: 15px;
background: var(--light);
color: var(--gray-600);
padding: 3px 8px;
border-radius: 6px;
font-size: 0.7rem;
font-weight: 600;
font-family: monospace;
}
.current-image-preview {
width: 100%;
height: 150px;
object-fit: contain;
border-radius: 8px;
margin-bottom: 15px;
background: var(--light);
border: 2px solid var(--border-color);
}
@media (max-width: 992px) {
.sidebar { transform: translateX(-100%); }
.sidebar.active { transform: translateX(0); }
.topbar { left: 0; padding-left: 60px; }
.main-content { margin-left: 0; }
.sidebar-toggle { display: flex; }
.products-grid { grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); }
.notification-container { top: 80px; }
}
@media (max-width: 768px) {
.search-filter-bar { flex-direction: column; }
.search-box { min-width: 100%; }
.stat-cards { grid-template-columns: 1fr; }
.products-grid { grid-template-columns: 1fr; }
.topbar { padding: 0 15px; }
.main-content { padding: calc(var(--topbar-height) + 20px) 15px 15px; }
.product-actions { flex-direction: column; }
.notification { min-width: 250px; padding: 12px 20px; font-size: 0.85rem; }
}
</style>
</head>
<body>

<?php if($success_message): ?>
<div class="notification-container" id="notificationContainer">
<div class="notification">
<i class="fas fa-check-circle"></i>
<span><?php echo htmlspecialchars($success_message); ?></span>
</div>
</div>
<?php endif; ?>

<?php if(!empty($error_message)): ?>
<div class="notification-container" id="errorNotificationContainer">
<div class="notification" style="background: rgba(220, 53, 69, 0.95);">
<i class="fas fa-exclamation-circle"></i>
<span><?php echo htmlspecialchars($error_message); ?></span>
</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
const errorContainer = document.getElementById('errorNotificationContainer');
setTimeout(() => { errorContainer.classList.add('show'); }, 100);
setTimeout(() => { errorContainer.classList.remove('show'); }, 5000);
});
</script>
<?php endif; ?>

<button class="sidebar-toggle" id="sidebarToggle" title="Toggle Menu">
<i class="fas fa-bars"></i>
</button>

<nav class="sidebar" id="sidebar">
<div class="sidebar-header">
<div class="sidebar-logo">G</div>
<span class="sidebar-brand">GrocelE'</span>
</div>
<div class="sidebar-menu">
<a href="staff-dashboard.php" class="menu-item">
<i class='bx bxs-dashboard'></i>
<span>Dashboard</span>
</a>
<a href="staff-products.php" class="menu-item active">
<i class='bx bxs-box'></i>
<span>Products</span>
</a>
<a href="staff-orders.php" class="menu-item">
<i class='bx bxs-cart'></i>
<span>Orders</span>
</a>
<a href="staff-recipes.php" class="menu-item">
<i class='bx bx-book'></i>
<span>Recipes</span>
</a>
<a href="staff-analytics.php" class="menu-item">
<i class='bx bxs-data'></i>
<span>Sales Analytics</span>
</a>
<a href="staff-messages.php" class="menu-item">
<i class='bx bx-envelope'></i>
<span>Messages</span>
<?php if($unread_messages > 0): ?>
<span style="background: var(--danger); color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.7rem; margin-left: auto;"><?php echo $unread_messages; ?></span>
<?php endif; ?>
</a>
<div class="sidebar-divider"></div>
<a href="index.php" class="menu-item">
<i class='bx bx-home'></i>
<span>Go to Homepage</span>
</a>
</div>
</nav>

<div class="topbar">
<div class="topbar-title">
<h4>Products</h4>
<p>Welcome back, <?php echo $name_staff; ?>!</p>
</div>
<div class="topbar-actions">
<a href="logout.php" class="topbar-icon" title="Logout">
<i class="fas fa-sign-out-alt"></i>
</a>
<div class="user-profile" id="userProfile">
<div class="user-avatar"><?php echo strtoupper(substr($name_staff, 0, 1)); ?></div>
<div class="user-info">
<div class="name"><?php echo $name_staff; ?></div>
<div class="role">Staff</div>
</div>
</div>
</div>
</div>

<div class="main-content">
<div class="stat-cards">
<div class="stat-card">
<div class="stat-header"><div class="stat-icon green"><i class="fas fa-box"></i></div></div>
<div class="stat-value"><?php echo $totalProducts; ?></div>
<div class="stat-label">Total Products</div>
</div>
<a href="?<?php echo http_build_query(array_merge($_GET, ['filter' => 'bestseller'])); ?>" class="stat-card clickable <?php echo $tagFilter === 'bestseller' ? 'active-filter' : ''; ?>" style="text-decoration: none; color: inherit; display: block;">
<div class="stat-header"><div class="stat-icon blue"><i class="fas fa-star"></i></div></div>
<div class="stat-value"><?php echo $bestSellerCount; ?></div>
<div class="stat-label">Best Sellers</div>
</a>
<a href="?<?php echo http_build_query(array_merge($_GET, ['filter' => 'onsale'])); ?>" class="stat-card clickable <?php echo $tagFilter === 'onsale' ? 'active-filter' : ''; ?>" style="text-decoration: none; color: inherit; display: block;">
<div class="stat-header"><div class="stat-icon orange"><i class="fas fa-tags"></i></div></div>
<div class="stat-value"><?php echo $onSaleCount; ?></div>
<div class="stat-label">On Sale</div>
</a>
<a href="?<?php echo http_build_query(array_merge($_GET, ['stock' => 'low'])); ?>" class="stat-card clickable <?php echo $stockFilter === 'low' ? 'active-filter' : ''; ?>" style="text-decoration: none; color: inherit; display: block;">
<div class="stat-header"><div class="stat-icon red"><i class="fas fa-exclamation-triangle"></i></div></div>
<div class="stat-value"><?php echo $lowStockCount; ?></div>
<div class="stat-label">Low Stock</div>
</a>
</div>

<div class="content-card">
<div class="card-header-custom">
<h5>All Products</h5>
<button type="button" class="btn btn-primary" onclick="openAddProductModal()">
<i class="fas fa-plus"></i> Add Product
</button>
</div>

<form method="GET" class="search-filter-bar">
<div class="search-box">
<input type="text" id="searchInput" name="q" placeholder="Search products..." value="<?php echo htmlspecialchars($searchQuery); ?>">
<i class="fas fa-search"></i>
</div>
<select name="category" class="filter-select" onchange="this.form.submit()">
<option value="">All Categories</option>
<?php foreach($categories as $cat): ?>
<option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $categoryFilter === $cat ? 'selected' : ''; ?>>
<?php echo htmlspecialchars($cat); ?>
</option>
<?php endforeach; ?>
</select>
<select name="stock" class="filter-select" onchange="this.form.submit()">
<option value="">All Stock</option>
<option value="low" <?php echo $stockFilter === 'low' ? 'selected' : ''; ?>>Low Stock (≤20)</option>
<option value="out" <?php echo $stockFilter === 'out' ? 'selected' : ''; ?>>Out of Stock</option>
</select>
<?php if(!empty($searchQuery) || !empty($categoryFilter) || !empty($stockFilter) || !empty($tagFilter)): ?>
<a href="staff-products.php" class="btn btn-outline">
<i class="fas fa-times"></i> Clear All Filters
</a>
<?php endif; ?>
</form>

<div class="products-grid">
<?php if(empty($displayedProducts)): ?>
<div class="empty-state" style="grid-column: 1/-1;">
<i class="fas fa-search"></i>
<h4>No Products Found</h4>
<p>Try adjusting your search or filters</p>
</div>
<?php else: ?>
<?php foreach($displayedProducts as $product):
$stockClass = $product['stock'] <= 10 ? 'stock-low' : ($product['stock'] <= 30 ? 'stock-medium' : 'stock-high');
$displayImage = !empty($product['image']) && file_exists($product['image'])
? $product['image']
: 'img/default-product.jpg';
?>
<div class="product-card product-item"
data-name="<?php echo strtolower(htmlspecialchars($product['name'])); ?>"
data-category="<?php echo strtolower(htmlspecialchars($product['category'])); ?>"
data-id="<?php echo strtolower(htmlspecialchars($product['id'])); ?>">
<span class="product-id-badge" title="Product ID"><?php echo htmlspecialchars($product['id']); ?></span>
<?php if($product['filterElement'] === 'ON SALE'): ?>
<span class="product-badge badge-sale">On Sale</span>
<?php elseif($product['filterElement'] === 'BEST SELLER'): ?>
<span class="product-badge badge-bestseller">Best Seller</span>
<?php endif; ?>
<img src="<?php echo htmlspecialchars($displayImage); ?>"
alt="<?php echo htmlspecialchars($product['name']); ?>"
class="product-image"
onerror="this.onerror=null; this.src='img/default-product.jpg';">
<div class="product-name"><?php echo htmlspecialchars($product['name']); ?></div>
<div class="product-category"><?php echo htmlspecialchars($product['category']); ?></div>
<div class="product-measurement"><?php echo htmlspecialchars($product['measurement']); ?></div>
<div class="product-price">RM <?php echo number_format($product['price'], 2); ?></div>
<div class="product-stock">
<span class="stock-label">Stock:</span>
<span class="stock-value <?php echo $stockClass; ?>">
<?php echo $product['stock']; ?> units
</span>
</div>
<div class="product-actions">
<button class="btn-card btn-card-edit"
onclick="openEditModal('<?php echo htmlspecialchars($product['id']); ?>',
'<?php echo htmlspecialchars($product['name']); ?>',
<?php echo $product['price']; ?>,
<?php echo $product['stock']; ?>,
'<?php echo htmlspecialchars($product['filterElement']); ?>',
'<?php echo htmlspecialchars($displayImage); ?>')">
<i class="fas fa-edit"></i> Edit
</button>
<button class="btn-card btn-card-delete"
onclick="openDeleteModal('<?php echo htmlspecialchars($product['id']); ?>', '<?php echo htmlspecialchars($product['name']); ?>')">
<i class="fas fa-trash"></i> Delete
</button>
</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
</div>
</div>

<!-- Add Product Modal -->
<div class="modal-overlay" id="addProductModal">
<div class="modal-content">
<div class="modal-header">
<h5><i class="fas fa-plus-circle" style="color: var(--primary);"></i> Add New Product</h5>
<button class="close-modal" onclick="closeAddProductModal()">&times;</button>
</div>
<form method="POST" action="" enctype="multipart/form-data">
<input type="hidden" name="action" value="add_product">
<div class="form-group">
<label>Product Name <span style="color: var(--danger);">*</span></label>
<input type="text" name="product_name" class="form-control" required placeholder="Enter product name">
<small style="color: var(--gray-600); font-size: 0.8rem; margin-top: 5px; display: block;">
<i class="fas fa-info-circle"></i> Product name will be saved in UPPERCASE
</small>
</div>
<div class="form-group">
<label>Category <span style="color: var(--danger);">*</span></label>
<select name="category" class="form-control" required>
<option value="">Select Category</option>
<?php foreach($categories as $cat): ?>
<option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="form-group">
<label>Measurement <span style="color: var(--danger);">*</span></label>
<input type="text" name="measurement" class="form-control" required placeholder="e.g., 400g, 1kg, 500ml">
</div>
<div class="form-group">
<label>Price (RM) <span style="color: var(--danger);">*</span></label>
<input type="number" name="price" class="form-control" step="0.01" min="0.01" required placeholder="0.00">
</div>
<div class="form-group">
<label>Number of Stock <span style="color: var(--danger);">*</span></label>
<input type="number" name="stock" class="form-control" min="0" required placeholder="0">
</div>
<div class="form-group">
<label>Product Image</label>
<div class="file-input-wrapper">
<input type="file" name="product_image" id="productImage" accept="image/*" onchange="updateFileName(this)">
<label for="productImage" class="file-input-label" id="fileLabel">
<i class="fas fa-upload"></i> Click to upload image
</label>
</div>
<small style="color: var(--gray-600); font-size: 0.8rem; margin-top: 5px; display: block;">
<i class="fas fa-info-circle"></i> Accepted formats: JPG, JPEG, PNG, GIF
</small>
</div>
<div style="display: flex; gap: 10px; margin-top: 25px;">
<button type="submit" class="btn btn-primary" style="flex: 1;">
<i class="fas fa-save"></i> Add Product
</button>
<button type="button" class="btn btn-secondary" onclick="closeAddProductModal()">
<i class="fas fa-times"></i> Cancel
</button>
</div>
</form>
</div>
</div>

<!-- Edit Product Modal -->
<div class="modal-overlay" id="editProductModal">
<div class="modal-content">
<div class="modal-header">
<h5><i class="fas fa-edit" style="color: var(--primary);"></i> Edit Product</h5>
<button class="close-modal" onclick="closeEditModal()">&times;</button>
</div>
<div class="info-box">
<i class="fas fa-info-circle"></i>
Update the product details below. Leave "Add Quantity" as 0 if you don't want to change stock.
</div>
<form method="POST" action="" enctype="multipart/form-data">
<input type="hidden" name="action" value="edit_product">
<input type="hidden" name="product_id" id="editProductId">
<div class="form-group">
<label>Product Name</label>
<input type="text" class="form-control" id="editProductName" readonly>
</div>
<div class="form-group">
<label>Current Stock</label>
<input type="text" class="form-control" id="editCurrentStock" readonly>
</div>
<div class="form-group">
<label>Label / Status <span style="color: var(--danger);">*</span></label>
<select name="new_label" id="editLabel" class="form-control" required>
<option value="NONE">NONE</option>
<option value="ON SALE">ON SALE</option>
<option value="BEST SELLER">BEST SELLER</option>
</select>
</div>
<div class="form-group">
<label>New Price (RM) <span style="color: var(--danger);">*</span></label>
<input type="number" name="new_price" id="editPrice" class="form-control" step="0.01" min="0.01" required placeholder="Enter new price">
</div>
<div class="form-group">
<label>Add Quantity (optional)</label>
<input type="number" name="add_qty" id="editQty" class="form-control" min="0" value="0" placeholder="0 = no change">
<small style="color: var(--gray-600); font-size: 0.8rem;">
<i class="fas fa-info-circle"></i> Enter amount to add to current stock
</small>
</div>
<div class="form-group" style="margin-top: 25px; padding-top: 20px; border-top: 2px solid var(--light);">
<label style="color: var(--primary); font-weight: 700;"><i class="fas fa-image"></i> Product Image</label>
</div>
<div class="form-group">
<label>Current Image</label>
<img id="editCurrentImage" src="" alt="Current Product Image" class="current-image-preview">
</div>
<div class="form-group">
<label>Replace Image (optional)</label>
<div class="file-input-wrapper">
<input type="file" name="edit_product_image" id="editProductImage" accept="image/*" onchange="updateEditFileName(this)">
<label for="editProductImage" class="file-input-label" id="editFileLabel">
<i class="fas fa-upload"></i> Click to upload new image
</label>
</div>
</div>
<div style="display: flex; gap: 10px; margin-top: 25px;">
<button type="submit" class="btn btn-primary" style="flex: 1;">
<i class="fas fa-save"></i> Save Changes
</button>
<button type="button" class="btn btn-secondary" onclick="closeEditModal()">
<i class="fas fa-times"></i> Cancel
</button>
</div>
</form>
</div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal-overlay" id="deleteModal">
<div class="modal-content">
<div class="modal-header">
<h5><i class="fas fa-exclamation-triangle" style="color: var(--danger);"></i> Confirm Delete</h5>
<button class="close-modal" onclick="closeDeleteModal()">&times;</button>
</div>
<form method="POST" action="">
<input type="hidden" name="action" value="delete">
<input type="hidden" name="product_id" id="deleteProductId">
<p style="margin-bottom: 20px; color: var(--dark);">
Are you sure you want to delete <strong id="deleteProductName"></strong>?<br><br>
<span style="color: var(--warning); font-weight: 600;">
<i class="fas fa-sync-alt"></i> Note: All subsequent IDs in this category will be renumbered automatically.
</span>
</p>
<div style="display: flex; gap: 10px;">
<button type="submit" class="btn btn-danger" style="flex: 1;">
<i class="fas fa-trash"></i> Yes, Delete
</button>
<button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">
<i class="fas fa-times"></i> Cancel
</button>
</div>
</form>
</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
if (window.history.replaceState) {
const url = new URL(window.location.href);
if (url.searchParams.has('success')) {
url.searchParams.delete('success');
window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
}
}
<?php if($success_message): ?>
const notificationContainer = document.getElementById('notificationContainer');
setTimeout(() => { notificationContainer.classList.add('show'); }, 100);
setTimeout(() => { notificationContainer.classList.remove('show'); }, 3000);
<?php endif; ?>
});

const searchInput = document.getElementById('searchInput');
if (searchInput) {
searchInput.addEventListener('input', function() {
const searchTerm = this.value.toLowerCase().trim();
const productCards = document.querySelectorAll('.product-item');
let visibleCount = 0;
productCards.forEach(card => {
const name = card.getAttribute('data-name') || '';
const category = card.getAttribute('data-category') || '';
const id = card.getAttribute('data-id') || '';
if (name.includes(searchTerm) || category.includes(searchTerm) || id.includes(searchTerm)) {
card.style.display = '';
visibleCount++;
} else {
card.style.display = 'none';
}
});
let jsEmptyState = document.getElementById('js-empty-state');
if (visibleCount === 0 && searchTerm !== '') {
if (!jsEmptyState) {
const grid = document.querySelector('.products-grid');
jsEmptyState = document.createElement('div');
jsEmptyState.id = 'js-empty-state';
jsEmptyState.className = 'empty-state';
jsEmptyState.style.gridColumn = '1 / -1';
jsEmptyState.innerHTML = '<i class="fas fa-search"></i><h4>No Products Found</h4><p>Try adjusting your search</p>';
grid.appendChild(jsEmptyState);
}
jsEmptyState.style.display = 'block';
} else {
if (jsEmptyState) jsEmptyState.style.display = 'none';
}
});
}

document.getElementById('sidebarToggle')?.addEventListener('click', function() {
document.getElementById('sidebar').classList.toggle('active');
});

document.querySelectorAll('.menu-item').forEach(item => {
item.addEventListener('click', function(e) {
document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
this.classList.add('active');
if (window.innerWidth <= 992) {
document.getElementById('sidebar').classList.remove('active');
}
});
});

function openAddProductModal() {
document.getElementById('addProductModal').classList.add('active');
}
function closeAddProductModal() {
document.getElementById('addProductModal').classList.remove('active');
document.querySelector('#addProductModal form').reset();
document.getElementById('fileLabel').innerHTML = '<i class="fas fa-upload"></i> Click to upload image';
}

function openEditModal(productId, productName, currentPrice, currentStock, currentLabel, currentImage) {
document.getElementById('editProductId').value = productId;
document.getElementById('editProductName').value = productName;
document.getElementById('editCurrentStock').value = currentStock + ' units';
document.getElementById('editPrice').value = currentPrice.toFixed(2);
document.getElementById('editQty').value = 0;
document.getElementById('editCurrentImage').src = currentImage;
const labelSelect = document.getElementById('editLabel');
for (let i = 0; i < labelSelect.options.length; i++) {
if (labelSelect.options[i].value === currentLabel) {
labelSelect.selectedIndex = i;
break;
}
}
document.getElementById('editProductModal').classList.add('active');
}
function closeEditModal() {
document.getElementById('editProductModal').classList.remove('active');
}

function openDeleteModal(productId, productName) {
document.getElementById('deleteProductId').value = productId;
document.getElementById('deleteProductName').textContent = productName;
document.getElementById('deleteModal').classList.add('active');
}
function closeDeleteModal() {
document.getElementById('deleteModal').classList.remove('active');
}

function updateFileName(input) {
const label = document.getElementById('fileLabel');
if (input.files && input.files[0]) {
label.innerHTML = '<i class="fas fa-file-image"></i> ' + input.files[0].name;
label.style.borderColor = 'var(--primary)';
label.style.color = 'var(--primary)';
label.style.background = 'var(--primary-light)';
} else {
label.innerHTML = '<i class="fas fa-upload"></i> Click to upload image';
}
}

function updateEditFileName(input) {
const label = document.getElementById('editFileLabel');
if (input.files && input.files[0]) {
label.innerHTML = '<i class="fas fa-file-image"></i> ' + input.files[0].name;
label.style.borderColor = 'var(--primary)';
label.style.color = 'var(--primary)';
label.style.background = 'var(--primary-light)';
} else {
label.innerHTML = '<i class="fas fa-upload"></i> Click to upload new image';
}
}

document.getElementById('addProductModal')?.addEventListener('click', function(e) {
if (e.target === this) closeAddProductModal();
});
document.getElementById('editProductModal')?.addEventListener('click', function(e) {
if (e.target === this) closeEditModal();
});
document.getElementById('deleteModal')?.addEventListener('click', function(e) {
if (e.target === this) closeDeleteModal();
});
</script>

</body>
</html>