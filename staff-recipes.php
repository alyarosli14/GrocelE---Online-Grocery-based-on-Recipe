<?php
session_start();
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

// ✅ CHECK LOGIN
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
header("Location: login.php");
exit();
}

// ✅ CHECK STAFF ROLE
if (($_SESSION['role'] ?? '') !== 'staff') {
header("Location: index.php");
exit();
}

// ✅ DATA STAFF
$name_staff = htmlspecialchars($_SESSION['name'] ?? 'Staff');
$email_staff = htmlspecialchars($_SESSION['email'] ?? '');
$staff_id = $_SESSION['id_staff'] ?? 'S001';

// ============================================================================
// ✅ HANDLE AJAX FOR AUTO-GENERATE RECIPE ID
// ============================================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_next_id') {
header('Content-Type: text/plain');
$cat = $_GET['cat'] ?? '';
$prefixMap = [
'MALAY CUISINE' => 'MC',
'WESTERN CUISINE' => 'WC',
'DESSERT'       => 'DS',
'BEVERAGES'     => 'BV'
];
$prefix = $prefixMap[$cat] ?? 'XX';
$res = mysqli_query($conn, "SELECT recipeID FROM recipe WHERE recipeID LIKE '{$prefix}%' ORDER BY recipeID DESC LIMIT 1");
$row = mysqli_fetch_assoc($res);
$nextNum = $row ? (int)substr($row['recipeID'], 2) + 1 : 1;
echo $prefix . str_pad($nextNum, 2, '0', STR_PAD_LEFT);
exit();
}

// ============================================================================
// HANDLE ACTIONS (ADD / EDIT / DELETE RECIPE)
// ============================================================================
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
// ✅ ADD NEW RECIPE
if ($_POST['action'] === 'add_recipe') {
$recipe_id = strtoupper(trim($_POST['recipe_id'] ?? ''));
$recipe_name = strtoupper(trim($_POST['recipe_name'] ?? ''));
$recipe_category = trim($_POST['recipe_category'] ?? '');
$recipe_steps = trim($_POST['recipe_steps'] ?? '');
$selected_ingredients = $_POST['selected_ingredients'] ?? [];

// Handle image upload
$image_name = '';
$upload_ok = true;

if (isset($_FILES['recipe_image']) && $_FILES['recipe_image']['error'] === UPLOAD_ERR_OK) {
$allowed_types = ['image/jpeg', 'image/jpg', 'image/png'];
$file_type = $_FILES['recipe_image']['type'];
$file_size = $_FILES['recipe_image']['size'];
$file_tmp = $_FILES['recipe_image']['tmp_name'];
$file_ext = strtolower(pathinfo($_FILES['recipe_image']['name'], PATHINFO_EXTENSION));

if (!in_array($file_type, $allowed_types)) {
$error_message = "Only JPEG, JPG, and PNG images are allowed!";
$upload_ok = false;
}

if ($file_size > 5242880) {
$error_message = "Image size must not exceed 5MB!";
$upload_ok = false;
}

if (!in_array($file_ext, ['jpg', 'jpeg', 'png'])) {
$error_message = "Only .jpg, .jpeg, and .png files are allowed!";
$upload_ok = false;
}

if ($upload_ok) {
$upload_dir = 'img/recipes/';
if (!file_exists($upload_dir)) {
mkdir($upload_dir, 0777, true);
}

$new_filename = $recipe_id . '_' . time() . '.' . $file_ext;
$upload_path = $upload_dir . $new_filename;

if (move_uploaded_file($file_tmp, $upload_path)) {
$image_name = $upload_path;
} else {
$error_message = "Failed to upload image!";
$upload_ok = false;
}
}
}

if ($upload_ok && !empty($recipe_id) && !empty($recipe_name) && !empty($recipe_category) && !empty($recipe_steps)) {
if (!preg_match('/^[A-Z]{2}\d{2}$/', $recipe_id)) {
$error_message = "Recipe ID must be 2 letters followed by 2 numbers!";
} else {
$check_query = "SELECT recipeID FROM recipe WHERE recipeID = ?";
if ($stmt_check = mysqli_prepare($conn, $check_query)) {
mysqli_stmt_bind_param($stmt_check, "s", $recipe_id);
mysqli_stmt_execute($stmt_check);
mysqli_stmt_store_result($stmt_check);

if (mysqli_stmt_num_rows($stmt_check) > 0) {
$error_message = "Recipe ID '{$recipe_id}' already exists!";
} else {
$query = "INSERT INTO recipe (recipeID, recipeName, recipeCategory, recipeSteps, recipeImage) VALUES (?, ?, ?, ?, ?)";
if ($stmt = mysqli_prepare($conn, $query)) {
mysqli_stmt_bind_param($stmt, "sssss", $recipe_id, $recipe_name, $recipe_category, $recipe_steps, $image_name);

if (mysqli_stmt_execute($stmt)) {
// ✅ Insert ingredients dengan product_id
if (!empty($selected_ingredients)) {
$insert_ingredient_query = "INSERT INTO recipe_products (recipeID, product_id) VALUES (?, ?)";
if ($stmt_ing = mysqli_prepare($conn, $insert_ingredient_query)) {
foreach ($selected_ingredients as $ingredient_id) {
mysqli_stmt_bind_param($stmt_ing, "ss", $recipe_id, $ingredient_id);
mysqli_stmt_execute($stmt_ing);
}
mysqli_stmt_close($stmt_ing);
}
}
$success_message = "Recipe '{$recipe_name}' added successfully!";
} else {
$error_message = "Failed to add recipe: " . mysqli_error($conn);
}
mysqli_stmt_close($stmt);
}
}
mysqli_stmt_close($stmt_check);
}
}
} else {
if ($upload_ok) {
$error_message = "Recipe ID, name, category, and steps are required!";
}
}
}

// ✅ EDIT RECIPE
elseif ($_POST['action'] === 'edit_recipe') {
$old_recipe_id = trim($_POST['old_recipe_id'] ?? '');
$recipe_id = strtoupper(trim($_POST['recipe_id'] ?? ''));
$recipe_name = strtoupper(trim($_POST['recipe_name'] ?? ''));
$recipe_category = trim($_POST['recipe_category'] ?? '');
$recipe_steps = trim($_POST['recipe_steps'] ?? '');
$selected_ingredients = $_POST['selected_ingredients'] ?? [];

$existing_image_query = "SELECT recipeImage FROM recipe WHERE recipeID = ?";
$existing_image = '';
if ($stmt = mysqli_prepare($conn, $existing_image_query)) {
mysqli_stmt_bind_param($stmt, "s", $old_recipe_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if ($row = mysqli_fetch_assoc($result)) {
// ✅ TRIM IMAGE PATH (like products.php)
$existing_image = !empty(trim($row['recipeImage'])) ? trim($row['recipeImage']) : '';
}
mysqli_stmt_close($stmt);
}

$image_name = $existing_image;
$upload_ok = true;

if (isset($_FILES['recipe_image']) && $_FILES['recipe_image']['error'] === UPLOAD_ERR_OK && $_FILES['recipe_image']['size'] > 0) {
$allowed_types = ['image/jpeg', 'image/jpg', 'image/png'];
$file_type = $_FILES['recipe_image']['type'];
$file_size = $_FILES['recipe_image']['size'];
$file_tmp = $_FILES['recipe_image']['tmp_name'];
$file_ext = strtolower(pathinfo($_FILES['recipe_image']['name'], PATHINFO_EXTENSION));

if (!in_array($file_type, $allowed_types)) {
$error_message = "Only JPEG, JPG, and PNG images are allowed!";
$upload_ok = false;
}

if ($file_size > 5242880) {
$error_message = "Image size must not exceed 5MB!";
$upload_ok = false;
}

if (!in_array($file_ext, ['jpg', 'jpeg', 'png'])) {
$error_message = "Only .jpg, .jpeg, and .png files are allowed!";
$upload_ok = false;
}

if ($upload_ok) {
$upload_dir = 'img/recipes/';
if (!file_exists($upload_dir)) {
mkdir($upload_dir, 0777, true);
}

if (!empty($existing_image) && file_exists($existing_image)) {
unlink($existing_image);
}

$new_filename = $recipe_id . '_' . time() . '.' . $file_ext;
$upload_path = $upload_dir . $new_filename;

if (move_uploaded_file($file_tmp, $upload_path)) {
$image_name = $upload_path;
} else {
$error_message = "Failed to upload image!";
$upload_ok = false;
}
}
}

if ($upload_ok && !empty($recipe_id) && !empty($recipe_name) && !empty($recipe_category) && !empty($recipe_steps) && !empty($old_recipe_id)) {
if (!preg_match('/^[A-Z]{2}\d{2}$/', $recipe_id)) {
$error_message = "Recipe ID must be 2 letters followed by 2 numbers!";
} else {
$can_update = true;

if ($recipe_id !== $old_recipe_id) {
$check_query = "SELECT recipeID FROM recipe WHERE recipeID = ?";
if ($stmt = mysqli_prepare($conn, $check_query)) {
mysqli_stmt_bind_param($stmt, "s", $recipe_id);
mysqli_stmt_execute($stmt);
mysqli_stmt_store_result($stmt);

if (mysqli_stmt_num_rows($stmt) > 0) {
$error_message = "Recipe ID '{$recipe_id}' already exists!";
$can_update = false;
}
mysqli_stmt_close($stmt);
}
}

if ($can_update) {
$query = "UPDATE recipe SET recipeID = ?, recipeName = ?, recipeCategory = ?, recipeSteps = ?, recipeImage = ? WHERE recipeID = ?";
if ($stmt = mysqli_prepare($conn, $query)) {
mysqli_stmt_bind_param($stmt, "ssssss", $recipe_id, $recipe_name, $recipe_category, $recipe_steps, $image_name, $old_recipe_id);

if (mysqli_stmt_execute($stmt)) {
// Update recipeID in recipe_products if changed
if ($recipe_id !== $old_recipe_id) {
$update_products = "UPDATE recipe_products SET recipeID = ? WHERE recipeID = ?";
if ($stmt_prod = mysqli_prepare($conn, $update_products)) {
mysqli_stmt_bind_param($stmt_prod, "ss", $recipe_id, $old_recipe_id);
mysqli_stmt_execute($stmt_prod);
mysqli_stmt_close($stmt_prod);
}
}

// Delete old ingredients
$delete_old = "DELETE FROM recipe_products WHERE recipeID = ?";
if ($stmt_del = mysqli_prepare($conn, $delete_old)) {
mysqli_stmt_bind_param($stmt_del, "s", $recipe_id);
mysqli_stmt_execute($stmt_del);
mysqli_stmt_close($stmt_del);
}

// Insert new ingredients dengan product_id
if (!empty($selected_ingredients)) {
$insert_ingredient_query = "INSERT INTO recipe_products (recipeID, product_id) VALUES (?, ?)";
if ($stmt_ing = mysqli_prepare($conn, $insert_ingredient_query)) {
foreach ($selected_ingredients as $ingredient_id) {
mysqli_stmt_bind_param($stmt_ing, "ss", $recipe_id, $ingredient_id);
mysqli_stmt_execute($stmt_ing);
}
mysqli_stmt_close($stmt_ing);
}
}

$success_message = "Recipe '{$recipe_name}' updated successfully!";
} else {
$error_message = "Failed to update recipe: " . mysqli_error($conn);
}
mysqli_stmt_close($stmt);
}
}
}
} else {
if ($upload_ok) {
$error_message = "All required fields must be filled!";
}
}
}

// ✅ DELETE RECIPE
elseif ($_POST['action'] === 'delete_recipe') {
$recipe_id = trim($_POST['recipe_id'] ?? '');

if (!empty($recipe_id)) {
$image_query = "SELECT recipeImage FROM recipe WHERE recipeID = ?";
$image_path = '';
if ($stmt = mysqli_prepare($conn, $image_query)) {
mysqli_stmt_bind_param($stmt, "s", $recipe_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if ($row = mysqli_fetch_assoc($result)) {
// ✅ TRIM IMAGE PATH (like products.php)
$image_path = !empty(trim($row['recipeImage'])) ? trim($row['recipeImage']) : '';
}
mysqli_stmt_close($stmt);
}

if (!empty($image_path) && file_exists($image_path)) {
unlink($image_path);
}

$delete_products = "DELETE FROM recipe_products WHERE recipeID = ?";
if ($stmt = mysqli_prepare($conn, $delete_products)) {
mysqli_stmt_bind_param($stmt, "s", $recipe_id);
mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);
}

$query = "DELETE FROM recipe WHERE recipeID = ?";
if ($stmt = mysqli_prepare($conn, $query)) {
mysqli_stmt_bind_param($stmt, "s", $recipe_id);
if (mysqli_stmt_execute($stmt)) {
$success_message = "Recipe deleted successfully!";
} else {
$error_message = "Failed to delete recipe: " . mysqli_error($conn);
}
mysqli_stmt_close($stmt);
}
} else {
$error_message = "Invalid recipe ID!";
}
}
}

// ============================================================================
// FETCH DATA
// ============================================================================
$recipes_query = "SELECT * FROM recipe ORDER BY FIELD(recipeCategory, 'MALAY CUISINE', 'WESTERN CUISINE', 'DESSERT', 'BEVERAGES'), recipeName";
$recipes_result = mysqli_query($conn, $recipes_query);
$recipes = [];
if ($recipes_result) {
while ($row = mysqli_fetch_assoc($recipes_result)) {
$recipe_id = $row['recipeID'];
// ✅ TRIM IMAGE PATH (like products.php)
$row['recipeImage'] = !empty(trim($row['recipeImage'])) ? trim($row['recipeImage']) : '';

// ✅ Fetch ingredients dengan product_id
$ingredients_query = "SELECT rp.product_id, p.ItemName
FROM recipe_products rp
LEFT JOIN products p ON rp.product_id = p.product_id
WHERE rp.recipeID = ?";
if ($stmt = mysqli_prepare($conn, $ingredients_query)) {
mysqli_stmt_bind_param($stmt, "s", $recipe_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$ingredients = [];
while ($ing = mysqli_fetch_assoc($result)) {
$ingredients[] = $ing;
}
$row['ingredients'] = $ingredients;
mysqli_stmt_close($stmt);
}

$recipes[] = $row;
}
}

// ✅ Fetch products untuk dropdown - guna product_id
$products_query = "SELECT product_id, ItemName FROM products ORDER BY ItemName";
$products_result = mysqli_query($conn, $products_query);
$all_products = [];
if ($products_result) {
while ($row = mysqli_fetch_assoc($products_result)) {
$all_products[] = $row;
}
}

$stats_query = "SELECT
COUNT(*) as total,
SUM(CASE WHEN recipeCategory = 'MALAY CUISINE' THEN 1 ELSE 0 END) as malay_count,
SUM(CASE WHEN recipeCategory = 'WESTERN CUISINE' THEN 1 ELSE 0 END) as western_count,
SUM(CASE WHEN recipeCategory = 'DESSERT' THEN 1 ELSE 0 END) as dessert_count,
SUM(CASE WHEN recipeCategory = 'BEVERAGES' THEN 1 ELSE 0 END) as beverages_count
FROM recipe";
$stats_result = mysqli_query($conn, $stats_query);
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : [
'total' => 0, 'malay_count' => 0, 'western_count' => 0,
'dessert_count' => 0, 'beverages_count' => 0
];

// ✅ FETCH UNREAD MESSAGES COUNT (SAME AS DASHBOARD)
$unread_messages = 0;
if (isset($conn) && $conn) {
$table_check = mysqli_query($conn, "SHOW TABLES LIKE 'messages'");
if ($table_check && mysqli_num_rows($table_check) > 0) {
$messages_query = "SELECT COUNT(*) as count FROM messages WHERE is_read = 0 AND sender_type = 'customer'";
$messages_result = mysqli_query($conn, $messages_query);
if ($messages_result) {
$messages_row = mysqli_fetch_assoc($messages_result);
$unread_messages = $messages_row['count'] ?? 0;
}
}
}

// Get low stock items for notification (SAME AS DASHBOARD)
function getProducts() {
return [
['id'=>'V001','category'=>'VEGETABLES','name'=>'Tomatoes','measurement'=>'1 kg','price'=>6.00,'emoji'=>'🍅','filterElement'=>'NONE','stock'=>45],
['id'=>'V006','category'=>'VEGETABLES','name'=>'Lemongrass','measurement'=>'100 g','price'=>1.50,'emoji'=>'🌿','filterElement'=>'NONE','stock'=>20],
['id'=>'F002','category'=>'FRUITS','name'=>'Strawberries','measurement'=>'250 g','price'=>12.00,'emoji'=>'🍓','filterElement'=>'BEST SELLER','stock'=>15],
['id'=>'F003','category'=>'FRUITS','name'=>'Blueberries','measurement'=>'300 g','price'=>13.50,'emoji'=>'🫐','filterElement'=>'ON SALE','stock'=>12],
];
}
$allProducts = getProducts();
$lowStockProducts = array_filter($allProducts, fn($p) => $p['stock'] <= 20);
$lowStockItems = array_slice(array_values($lowStockProducts), 0, 4);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Recipe Management - GrocelE'</title>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<style>
:root {
--primary: #4EA685; --primary-dark: #3d8a6d; --primary-light: #e8f5f0;
--secondary: #57B894; --dark: #2d3748; --light: #f8fafc; --white: #ffffff;
--gray-600: #94a3b8; --border-color: #e2e8f0; --danger: #dc3545;
--warning: #fd7e14; --success: #28a745; --info: #0d6efd;
--shadow: 0 4px 15px rgba(0,0,0,0.05); --shadow-hover: 0 8px 25px rgba(78,166,133,0.15);
--sidebar-width: 260px; --topbar-height: 70px;
}
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Open Sans', sans-serif; background: var(--light); color: var(--dark); line-height: 1.6; min-height: 100vh; }
h1,h2,h3,h4,h5,h6 { font-family: 'Raleway', sans-serif; font-weight: 700; line-height: 1.3; }
a { text-decoration: none; color: inherit; transition: 0.3s; }
.sidebar { position: fixed; left: 0; top: 0; width: var(--sidebar-width); height: 100vh; background: var(--white); box-shadow: 2px 0 10px rgba(0,0,0,0.08); z-index: 1000; display: flex; flex-direction: column; }
.sidebar-header { padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 12px; }
.sidebar-logo { width: 45px; height: 45px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: var(--white); font-weight: 800; font-size: 1.2rem; font-family: 'Raleway', sans-serif; }
.sidebar-brand { font-family: 'Raleway', sans-serif; font-weight: 800; font-size: 1.3rem; color: var(--primary); }
.sidebar-menu { padding: 20px 0; flex: 1; overflow-y: auto; }
.menu-item { display: flex; align-items: center; gap: 12px; padding: 14px 25px; color: var(--gray-600); transition: all 0.3s; border-left: 3px solid transparent; font-weight: 500; }
.menu-item:hover, .menu-item.active { background: var(--primary-light); color: var(--primary); border-left-color: var(--primary); }
.menu-item i { font-size: 1.2rem; width: 24px; text-align: center; }
.sidebar-divider { border-top: 1px solid var(--border-color); margin: 10px 25px; }
/* TOPBAR - EXACTLY LIKE DASHBOARD */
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
.sidebar-toggle { display: none; position: fixed; top: 15px; left: 15px; z-index: 1001; width: 45px; height: 45px; background: var(--primary); border-radius: 10px; align-items: center; justify-content: center; color: var(--white); font-size: 1.3rem; cursor: pointer; border: none; }
.content-card { background: var(--white); border-radius: 16px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 25px; }
.card-header-custom { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light); flex-wrap: wrap; gap: 15px; }
.card-header-custom h5 { font-weight: 700; color: var(--dark); margin: 0; }
.stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
.stat-card { background: var(--white); border-radius: 12px; padding: 20px; box-shadow: var(--shadow); border: 1px solid var(--border-color); text-align: center; transition: all 0.3s; cursor: pointer; position: relative; }
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary); }
.stat-card.active-filter { border-color: var(--primary); background: var(--primary-light); box-shadow: var(--shadow-hover); }
.stat-card.active-filter::after { content: '✕ Clear Filter'; position: absolute; top: 8px; right: 8px; font-size: 0.65rem; color: var(--primary); font-weight: 700; background: white; padding: 2px 6px; border-radius: 4px; }
.stat-value { font-size: 2rem; font-weight: 800; color: var(--primary); margin-bottom: 5px; }
.stat-label { color: var(--gray-600); font-size: 0.9rem; }
.recipes-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
.recipes-table th, .recipes-table td { padding: 15px; text-align: left; border-bottom: 1px solid var(--border-color); }
.recipes-table th { background: var(--light); font-weight: 700; color: var(--dark); font-size: 0.85rem; text-transform: uppercase; }
.recipes-table tr:hover { background: var(--light); }
.recipe-id { font-family: monospace; font-weight: 600; color: var(--info); background: rgba(13, 110, 253, 0.1); padding: 4px 10px; border-radius: 6px; display: inline-block; }
.recipe-name { font-weight: 600; color: var(--dark); }
.recipe-category { padding: 6px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; display: inline-block; text-transform: uppercase; }
.category-malay { background: rgba(255,152,0,0.15); color: #e65100; }
.category-western { background: rgba(33,150,243,0.15); color: #1565c0; }
.category-dessert { background: rgba(233,30,99,0.15); color: #ad1457; }
.category-beverages { background: rgba(76,175,80,0.15); color: #2e7d32; }
.recipe-image-thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; }
.recipe-ingredients-cell { max-width: 250px; font-size: 0.8rem; color: var(--gray-600); line-height: 1.4; }
.recipe-ingredients-cell ul { margin: 0; padding-left: 16px; }
.recipe-ingredients-cell li { margin-bottom: 2px; }
.btn { padding: 8px 16px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; font-size: 0.85rem; }
.btn-primary { background: var(--primary); color: var(--white); }
.btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); }
.btn-warning { background: var(--warning); color: var(--white); }
.btn-warning:hover { background: #e56b00; transform: translateY(-2px); }
.btn-danger { background: var(--danger); color: var(--white); }
.btn-danger:hover { background: #c82333; transform: translateY(-2px); }
.btn-secondary { background: var(--light); color: var(--dark); border: 2px solid var(--border-color); }
.btn-secondary:hover { border-color: var(--primary); color: var(--primary); }
.btn-sm { padding: 6px 12px; font-size: 0.8rem; }
.modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center; }
.modal-overlay.active { display: flex; }
.modal-content { background: var(--white); border-radius: 16px; padding: 30px; max-width: 650px; width: 90%; max-height: 90vh; overflow-y: auto; }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light); }
.modal-header h5 { font-weight: 700; color: var(--dark); margin: 0; }
.close-modal { background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--gray-600); }
.close-modal:hover { color: var(--danger); }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; font-weight: 600; color: var(--dark); margin-bottom: 8px; font-size: 0.9rem; }
.form-control { width: 100%; padding: 12px 15px; border: 2px solid var(--border-color); border-radius: 10px; font-size: 14px; font-family: 'Open Sans', sans-serif; }
.form-control:focus { outline: none; border-color: var(--primary); }
textarea.form-control { min-height: 100px; resize: vertical; }
.file-input-wrapper { position: relative; overflow: hidden; display: inline-block; }
.file-input-wrapper input[type=file] { position: absolute; left: -9999px; }
.file-input-label { display: inline-flex; align-items: center; gap: 8px; padding: 12px 15px; background: var(--light); border: 2px dashed var(--border-color); border-radius: 10px; cursor: pointer; transition: all 0.3s; }
.file-input-label:hover { border-color: var(--primary); background: var(--primary-light); }
.image-preview { margin-top: 10px; max-width: 200px; }
.image-preview img { max-width: 100%; border-radius: 8px; }
.alert { padding: 15px; border-radius: 10px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px; }
.alert-success { background: rgba(40, 167, 69, 0.1); border-left: 4px solid var(--success); color: var(--success); }
.alert-danger { background: rgba(220, 53, 69, 0.1); border-left: 4px solid var(--danger); color: var(--danger); }
.search-box { position: relative; max-width: 400px; margin-bottom: 20px; }
.search-box input { width: 100%; padding: 12px 45px 12px 15px; border: 2px solid var(--border-color); border-radius: 10px; font-size: 14px; }
.search-box input:focus { outline: none; border-color: var(--primary); }
.search-box i { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); color: var(--gray-600); }
.filter-info { display: none; align-items: center; gap: 10px; padding: 10px 15px; background: var(--primary-light); border-radius: 8px; margin-bottom: 15px; font-size: 0.85rem; color: var(--primary); font-weight: 600; }
.filter-info.active { display: flex; }
.filter-info .clear-filter-btn { margin-left: auto; background: var(--primary); color: white; border: none; padding: 4px 10px; border-radius: 6px; cursor: pointer; font-size: 0.75rem; }
.multi-select-container { border: 2px solid var(--border-color); border-radius: 10px; max-height: 200px; overflow-y: auto; padding: 10px; background: var(--white); }
.multi-select-item { display: flex; align-items: center; padding: 8px; margin-bottom: 5px; border-radius: 6px; transition: all 0.2s; }
.multi-select-item:hover { background: var(--primary-light); }
.multi-select-item input[type="checkbox"] { margin-right: 10px; width: 18px; height: 18px; cursor: pointer; }
.multi-select-item label { cursor: pointer; flex: 1; font-size: 0.9rem; }
.selected-count { display: inline-block; background: var(--primary); color: white; padding: 2px 8px; border-radius: 12px; font-size: 0.75rem; margin-left: 10px; }
@media (max-width: 992px) {
.sidebar { transform: translateX(-100%); }
.sidebar.active { transform: translateX(0); }
.topbar { left: 0; padding-left: 60px; }
.main-content { margin-left: 0; }
.sidebar-toggle { display: flex; }
}
@media (max-width: 768px) {
.stat-cards { grid-template-columns: 1fr 1fr; }
.recipes-table { display: block; overflow-x: auto; }
.topbar { padding: 0 15px; }
.main-content { padding: calc(var(--topbar-height) + 20px) 15px 15px; }
.modal-content { padding: 20px; }
}
</style>
</head>
<body>
<button class="sidebar-toggle" id="sidebarToggle"><i class="fas fa-bars"></i></button>
<nav class="sidebar" id="sidebar">
<div class="sidebar-header">
<div class="sidebar-logo">G</div>
<span class="sidebar-brand">GrocelE'</span>
</div>
<div class="sidebar-menu">
<a href="staff-dashboard.php" class="menu-item"><i class='bx bxs-dashboard'></i><span>Dashboard</span></a>
<a href="staff-products.php" class="menu-item"><i class='bx bxs-box'></i><span>Products</span></a>
<a href="staff-orders.php" class="menu-item"><i class='bx bxs-cart'></i><span>Orders</span></a>
<a href="staff-recipes.php" class="menu-item active"><i class='bx bx-book'></i><span>Recipes</span></a>
<a href="staff-analytics.php" class="menu-item"><i class='bx bxs-data'></i><span>Sales Analytics</span></a>
<a href="staff-messages.php" class="menu-item">
<i class='bx bx-envelope'></i><span>Messages</span>
<?php if($unread_messages > 0): ?>
<span style="background: var(--danger); color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.7rem; margin-left: auto;"><?php echo $unread_messages; ?></span>
<?php endif; ?>
</a>
<div class="sidebar-divider"></div>
<a href="index.php" class="menu-item"><i class='bx bx-home'></i><span>Go to Homepage</span></a>
</div>
</nav>
<!-- TOPBAR - EXACTLY LIKE DASHBOARD -->
<div class="topbar">
<div class="topbar-title">
<h4>Recipe Management</h4>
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
<div class="stat-card" onclick="filterByCategory('ALL')" id="filter-all">
<div class="stat-value"><?php echo $stats['total']; ?></div>
<div class="stat-label">Total Recipes</div>
</div>
<div class="stat-card" onclick="filterByCategory('MALAY CUISINE')" id="filter-malay" data-category="MALAY CUISINE">
<div class="stat-value"><?php echo $stats['malay_count']; ?></div>
<div class="stat-label">Malay Cuisine</div>
</div>
<div class="stat-card" onclick="filterByCategory('WESTERN CUISINE')" id="filter-western" data-category="WESTERN CUISINE">
<div class="stat-value"><?php echo $stats['western_count']; ?></div>
<div class="stat-label">Western Cuisine</div>
</div>
<div class="stat-card" onclick="filterByCategory('DESSERT')" id="filter-dessert" data-category="DESSERT">
<div class="stat-value"><?php echo $stats['dessert_count']; ?></div>
<div class="stat-label">Desserts</div>
</div>
<div class="stat-card" onclick="filterByCategory('BEVERAGES')" id="filter-beverages" data-category="BEVERAGES">
<div class="stat-value"><?php echo $stats['beverages_count']; ?></div>
<div class="stat-label">Beverages</div>
</div>
</div>
<div class="content-card">
<div class="card-header-custom">
<h5><i class="fas fa-book" style="color: var(--primary);"></i> All Recipes</h5>
<button class="btn btn-primary" onclick="openAddModal()">
<i class="fas fa-plus"></i> Add New Recipe
</button>
</div>
<?php if($success_message): ?>
<div class="alert alert-success">
<i class="fas fa-check-circle"></i>
<span><?php echo $success_message; ?></span>
</div>
<?php endif; ?>
<?php if($error_message): ?>
<div class="alert alert-danger">
<i class="fas fa-exclamation-circle"></i>
<span><?php echo $error_message; ?></span>
</div>
<?php endif; ?>
<div class="filter-info" id="filterInfo">
<i class="fas fa-filter"></i>
<span>Showing: <strong id="filterLabel">All Recipes</strong></span>
<button class="clear-filter-btn" onclick="filterByCategory('ALL')">
<i class="fas fa-times"></i> Clear Filter
</button>
</div>
<div class="search-box">
<input type="text" id="searchInput" placeholder="Search recipes..." onkeyup="applyFilters()">
<i class="fas fa-search"></i>
</div>
<table class="recipes-table" id="recipesTable">
<thead>
<tr>
<th>Image</th>
<th>Recipe ID</th>
<th>Recipe Name</th>
<th>Category</th>
<th>Ingredients/Products</th>
<th>Actions</th>
</tr>
</thead>
<tbody id="recipesBody">
<?php if(empty($recipes)): ?>
<tr data-category="">
<td colspan="6" style="text-align: center; padding: 40px; color: var(--gray-600);">
<i class="fas fa-book" style="font-size: 3rem; margin-bottom: 10px; display: block;"></i>
No recipes found.
</td>
</tr>
<?php else: ?>
<?php foreach($recipes as $recipe):
$cat_class = '';
switch($recipe['recipeCategory']) {
case 'MALAY CUISINE': $cat_class = 'category-malay'; break;
case 'WESTERN CUISINE': $cat_class = 'category-western'; break;
case 'DESSERT': $cat_class = 'category-dessert'; break;
case 'BEVERAGES': $cat_class = 'category-beverages'; break;
}
$ingredients = $recipe['ingredients'] ?? [];
$ingredient_ids = array_column($ingredients, 'product_id');
$ingredient_names = array_column($ingredients, 'ItemName');
?>
<tr data-category="<?php echo htmlspecialchars($recipe['recipeCategory']); ?>"
data-search="<?php echo strtolower(htmlspecialchars($recipe['recipeID'] . ' ' . $recipe['recipeName'] . ' ' . $recipe['recipeCategory'] . ' ' . implode(' ', $ingredient_names) . ' ' . ($recipe['recipeSteps'] ?? ''))); ?>">
<td>
<?php if(!empty($recipe['recipeImage']) && file_exists($recipe['recipeImage'])): ?>
<img src="<?php echo htmlspecialchars($recipe['recipeImage']); ?>" alt="Recipe" class="recipe-image-thumb">
<?php else: ?>
<div style="width: 60px; height: 60px; background: var(--light); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: var(--gray-600);">
<i class="fas fa-image"></i>
</div>
<?php endif; ?>
</td>
<td><span class="recipe-id"><?php echo htmlspecialchars($recipe['recipeID']); ?></span></td>
<td class="recipe-name"><?php echo htmlspecialchars($recipe['recipeName']); ?></td>
<td>
<span class="recipe-category <?php echo $cat_class; ?>">
<?php echo htmlspecialchars($recipe['recipeCategory']); ?>
</span>
</td>
<td class="recipe-ingredients-cell">
<?php if(!empty($ingredient_names)): ?>
<ul>
<?php foreach(array_slice($ingredient_names, 0, 4) as $ing_name): ?>
<li><?php echo htmlspecialchars($ing_name); ?></li>
<?php endforeach; ?>
<?php if(count($ingredient_names) > 4): ?>
<li style="color: var(--primary); font-weight:600;">+<?php echo count($ingredient_names) - 4; ?> more</li>
<?php endif; ?>
</ul>
<?php else: ?>
<span style="color: var(--gray-600);">No ingredients</span>
<?php endif; ?>
</td>
<td>
<button class="btn btn-warning btn-sm" onclick='openEditModal(<?php echo json_encode($recipe); ?>, <?php echo json_encode($ingredient_ids); ?>)'>
<i class="fas fa-edit"></i> Edit
</button>
<button class="btn btn-danger btn-sm" onclick="confirmDelete('<?php echo htmlspecialchars($recipe['recipeID'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($recipe['recipeName'], ENT_QUOTES); ?>')">
<i class="fas fa-trash"></i> Delete
</button>
</td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
<!-- Add Recipe Modal -->
<div class="modal-overlay" id="addModal">
<div class="modal-content">
<div class="modal-header">
<h5><i class="fas fa-plus" style="color: var(--primary);"></i> Add New Recipe</h5>
<button class="close-modal" onclick="closeAddModal()">&times;</button>
</div>
<form method="POST" action="" enctype="multipart/form-data">
<input type="hidden" name="action" value="add_recipe">
<div class="form-group">
<label>Recipe ID (Auto-generated)</label>
<input type="text" name="recipe_id" id="recipe_id_input" class="form-control" readonly placeholder="Pilih Category dahulu untuk auto-generate ID">
</div>
<div class="form-group">
<label>Recipe Name *</label>
<input type="text" name="recipe_name" class="form-control" required placeholder="e.g., NASI LEMAK">
</div>
<div class="form-group">
<label>Category *</label>
<select name="recipe_category" class="form-control" required onchange="generateRecipeID()">
<option value="">Select Category</option>
<option value="MALAY CUISINE">Malay Cuisine</option>
<option value="WESTERN CUISINE">Western Cuisine</option>
<option value="DESSERT">Dessert</option>
<option value="BEVERAGES">Beverages</option>
</select>
</div>
<div class="form-group">
<label>Ingredients/Products * <span class="selected-count" id="addSelectedCount">0 selected</span></label>
<div class="multi-select-container" id="addIngredientsContainer">
<?php foreach($all_products as $product): ?>
<div class="multi-select-item">
<input type="checkbox" name="selected_ingredients[]" value="<?php echo htmlspecialchars($product['product_id']); ?>"
id="add_prod_<?php echo htmlspecialchars($product['product_id']); ?>" class="ingredient-checkbox" data-container="add">
<label for="add_prod_<?php echo htmlspecialchars($product['product_id']); ?>">
<?php echo htmlspecialchars($product['ItemName']); ?> (<?php echo htmlspecialchars($product['product_id']); ?>)
</label>
</div>
<?php endforeach; ?>
</div>
<small style="color: var(--gray-600);">Select all products/ingredients used in this recipe</small>
</div>
<div class="form-group">
<label>Step-by-Step Instructions *</label>
<textarea name="recipe_steps" class="form-control" required placeholder="Enter step-by-step cooking instructions..."></textarea>
</div>
<div class="form-group">
<label>Recipe Image * <small style="color: var(--gray-600); font-weight: normal;">(JPG, JPEG, PNG only)</small></label>
<div class="file-input-wrapper">
<input type="file" name="recipe_image" id="addRecipeImage" accept=".jpg,.jpeg,.png,image/jpeg,image/jpg,image/png" required onchange="previewImage(this, 'addImagePreview')">
<label for="addRecipeImage" class="file-input-label">
<i class="fas fa-upload"></i> Choose Image
</label>
</div>
<div id="addImagePreview" class="image-preview"></div>
</div>
<div style="display: flex; gap: 10px; margin-top: 20px;">
<button type="submit" class="btn btn-primary" style="flex: 1;">
<i class="fas fa-save"></i> Save Recipe
</button>
<button type="button" class="btn btn-secondary" onclick="closeAddModal()">
<i class="fas fa-times"></i> Cancel
</button>
</div>
</form>
</div>
</div>
<!-- Edit Recipe Modal -->
<div class="modal-overlay" id="editModal">
<div class="modal-content">
<div class="modal-header">
<h5><i class="fas fa-edit" style="color: var(--warning);"></i> Edit Recipe</h5>
<button class="close-modal" onclick="closeEditModal()">&times;</button>
</div>
<form method="POST" action="" enctype="multipart/form-data">
<input type="hidden" name="action" value="edit_recipe">
<input type="hidden" name="old_recipe_id" id="editOldRecipeId">
<div class="form-group">
<label>Recipe ID (Auto-generated)</label>
<input type="text" name="recipe_id" id="editRecipeId" class="form-control" readonly>
</div>
<div class="form-group">
<label>Recipe Name *</label>
<input type="text" name="recipe_name" id="editRecipeName" class="form-control" required>
</div>
<div class="form-group">
<label>Category *</label>
<select name="recipe_category" id="editRecipeCategory" class="form-control" required>
<option value="MALAY CUISINE">Malay Cuisine</option>
<option value="WESTERN CUISINE">Western Cuisine</option>
<option value="DESSERT">Dessert</option>
<option value="BEVERAGES">Beverages</option>
</select>
</div>
<div class="form-group">
<label>Ingredients/Products * <span class="selected-count" id="editSelectedCount">0 selected</span></label>
<div class="multi-select-container" id="editIngredientsContainer">
<?php foreach($all_products as $product): ?>
<div class="multi-select-item">
<input type="checkbox" name="selected_ingredients[]" value="<?php echo htmlspecialchars($product['product_id']); ?>"
id="edit_prod_<?php echo htmlspecialchars($product['product_id']); ?>" class="ingredient-checkbox" data-container="edit">
<label for="edit_prod_<?php echo htmlspecialchars($product['product_id']); ?>">
<?php echo htmlspecialchars($product['ItemName']); ?> (<?php echo htmlspecialchars($product['product_id']); ?>)
</label>
</div>
<?php endforeach; ?>
</div>
</div>
<div class="form-group">
<label>Step-by-Step Instructions *</label>
<textarea name="recipe_steps" id="editRecipeSteps" class="form-control" required></textarea>
</div>
<div class="form-group">
<label>Recipe Image <small style="color: var(--gray-600); font-weight: normal;">(JPG, JPEG, PNG only)</small></label>
<div id="editCurrentImage"></div>
<div class="file-input-wrapper" style="margin-top: 10px;">
<input type="file" name="recipe_image" id="editRecipeImage" accept=".jpg,.jpeg,.png,image/jpeg,image/jpg,image/png" onchange="previewImage(this, 'editImagePreview')">
<label for="editRecipeImage" class="file-input-label">
<i class="fas fa-upload"></i> Choose New Image
</label>
</div>
<div id="editImagePreview" class="image-preview"></div>
</div>
<div style="display: flex; gap: 10px; margin-top: 20px;">
<button type="submit" class="btn btn-warning" style="flex: 1;">
<i class="fas fa-save"></i> Update Recipe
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
<input type="hidden" name="action" value="delete_recipe">
<input type="hidden" name="recipe_id" id="deleteRecipeId">
<p style="margin-bottom: 20px; color: var(--dark);">
Are you sure you want to delete <strong id="deleteRecipeName"></strong>?<br><br>
<span style="color: var(--danger); font-weight: 600;">⚠️ This action cannot be undone!</span>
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
let currentCategoryFilter = 'ALL';
// ✅ Sidebar Toggle - SAME AS DASHBOARD
document.getElementById('sidebarToggle')?.addEventListener('click', function() {
document.getElementById('sidebar').classList.toggle('active');
});
// ✅ Active Menu - SAME AS DASHBOARD
document.querySelectorAll('.menu-item').forEach(item => {
item.addEventListener('click', function(e) {
document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
this.classList.add('active');
if (window.innerWidth <= 992) {
document.getElementById('sidebar').classList.remove('active');
}
});
});
// ✅ Notifications - SAME AS DASHBOARD
document.getElementById('notifBtn')?.addEventListener('click', function(e) {
e.preventDefault();
alert(`🔔 Notifications
• Low stock: <?php echo !empty($lowStockItems) ? htmlspecialchars($lowStockItems[0]['name']) : 'None'; ?> (<?php echo !empty($lowStockItems) ? $lowStockItems[0]['stock'] : 0; ?> left)
• You have <?php echo $unread_messages; ?> new message(s).`);
});
// ✅ UPDATED: User Profile - REDIRECT TO MY-ACCOUNT (SAME AS DASHBOARD)
document.getElementById('userProfile')?.addEventListener('click', function() {
window.location.href = 'my-account.php';
});
// ✅ Close sidebar on mobile click outside - SAME AS DASHBOARD
document.addEventListener('click', function(e) {
const sidebar = document.getElementById('sidebar');
const toggle = document.getElementById('sidebarToggle');
if (window.innerWidth <= 992 && sidebar.classList.contains('active')) {
if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
sidebar.classList.remove('active');
}
}
});
document.addEventListener('change', function(e) {
if (e.target.classList.contains('ingredient-checkbox')) {
const container = e.target.getAttribute('data-container');
updateSelectedCount(container);
}
});
function updateSelectedCount(container) {
const checkboxes = document.querySelectorAll(`.ingredient-checkbox[data-container="${container}"]:checked`);
const countSpan = document.getElementById(`${container}SelectedCount`);
if (countSpan) {
countSpan.textContent = `${checkboxes.length} selected`;
}
}
function applyFilters() {
const searchInput = document.getElementById('searchInput').value.toLowerCase().trim();
const searchWords = searchInput.split(/\s+/).filter(word => word.length > 0);
const rows = document.querySelectorAll('#recipesBody tr[data-category]');
let visibleCount = 0;
rows.forEach(row => {
const rowCategory = row.getAttribute('data-category');
const rowSearchText = (row.getAttribute('data-search') || row.textContent).toLowerCase();
let categoryMatch = true;
if (currentCategoryFilter !== 'ALL') {
categoryMatch = (rowCategory === currentCategoryFilter);
}
let searchMatch = true;
if (searchWords.length > 0) {
searchMatch = searchWords.every(word => rowSearchText.includes(word));
}
if (categoryMatch && searchMatch) {
row.style.display = '';
visibleCount++;
} else {
row.style.display = 'none';
}
});
const noResultsRow = document.getElementById('noResultsRow');
if (visibleCount === 0 && rows.length > 0) {
if (noResultsRow) noResultsRow.remove();
const tbody = document.getElementById('recipesBody');
const tr = document.createElement('tr');
tr.id = 'noResultsRow';
tr.innerHTML = '<td colspan="6" style="text-align:center;padding:40px;color:var(--gray-600);"><i class="fas fa-search" style="font-size:2rem;margin-bottom:10px;display:block;"></i>No recipes match your search/filter.</td>';
tbody.appendChild(tr);
} else {
if (noResultsRow) noResultsRow.remove();
}
}
function filterByCategory(category) {
currentCategoryFilter = category;
document.querySelectorAll('.stat-card').forEach(card => card.classList.remove('active-filter'));
if (category === 'ALL') {
document.getElementById('filter-all').classList.add('active-filter');
document.getElementById('filterInfo').classList.remove('active');
} else {
const cards = document.querySelectorAll('.stat-card[data-category]');
cards.forEach(card => {
if (card.getAttribute('data-category') === category) {
card.classList.add('active-filter');
}
});
document.getElementById('filterLabel').textContent = category;
document.getElementById('filterInfo').classList.add('active');
}
applyFilters();
}
function previewImage(input, previewId) {
const preview = document.getElementById(previewId);
preview.innerHTML = '';
if (input.files && input.files[0]) {
const file = input.files[0];
const validTypes = ['image/jpeg', 'image/jpg', 'image/png'];
if (!validTypes.includes(file.type)) {
preview.innerHTML = '<p style="color: var(--danger); font-size: 0.85rem;"><i class="fas fa-exclamation-circle"></i> Invalid file type!</p>';
input.value = '';
return;
}
const reader = new FileReader();
reader.onload = function(e) {
const img = document.createElement('img');
img.src = e.target.result;
img.style.maxWidth = '100%';
img.style.borderRadius = '8px';
img.style.marginTop = '10px';
preview.appendChild(img);
};
reader.readAsDataURL(file);
}
}
function generateRecipeID() {
const catSelect = document.querySelector('select[name="recipe_category"]');
const idInput = document.getElementById('recipe_id_input');
if (catSelect && idInput) {
const cat = catSelect.value;
if (!cat) {
idInput.value = '';
return;
}
fetch(`?action=get_next_id&cat=${encodeURIComponent(cat)}`)
.then(res => res.text())
.then(id => {
idInput.value = id;
})
.catch(() => {
idInput.value = '';
});
}
}
function openAddModal() {
document.getElementById('addModal').classList.add('active');
updateSelectedCount('add');
}
function closeAddModal() {
document.getElementById('addModal').classList.remove('active');
document.getElementById('addImagePreview').innerHTML = '';
const form = document.querySelector('#addModal form');
if (form) form.reset();
updateSelectedCount('add');
}
function openEditModal(recipe, currentIngredientIds) {
document.getElementById('editOldRecipeId').value = recipe.recipeID;
document.getElementById('editRecipeId').value = recipe.recipeID;
document.getElementById('editRecipeName').value = recipe.recipeName;
document.getElementById('editRecipeCategory').value = recipe.recipeCategory;
document.getElementById('editRecipeSteps').value = recipe.recipeSteps || '';
const btn = event.target.closest('button');
const row = btn.closest('tr');
const img = row.querySelector('.recipe-image-thumb');
const currentImageDiv = document.getElementById('editCurrentImage');
if (img && img.src && !img.src.includes('data:')) {
currentImageDiv.innerHTML = '<p style="margin-bottom: 10px;"><strong>Current Image:</strong></p><img src="' + img.src + '" style="max-width: 150px; border-radius: 8px;">';
} else {
currentImageDiv.innerHTML = '<p style="color: var(--gray-600); margin-bottom: 10px;">No current image</p>';
}
document.querySelectorAll('.ingredient-checkbox[data-container="edit"]').forEach(cb => {
cb.checked = false;
});
if (currentIngredientIds && currentIngredientIds.length > 0) {
currentIngredientIds.forEach(prodId => {
const checkbox = document.getElementById(`edit_prod_${prodId}`);
if (checkbox) {
checkbox.checked = true;
}
});
}
updateSelectedCount('edit');
document.getElementById('editImagePreview').innerHTML = '';
document.getElementById('editModal').classList.add('active');
}
function closeEditModal() {
document.getElementById('editModal').classList.remove('active');
document.getElementById('editImagePreview').innerHTML = '';
}
function confirmDelete(id, name) {
document.getElementById('deleteRecipeId').value = id;
document.getElementById('deleteRecipeName').textContent = name;
document.getElementById('deleteModal').classList.add('active');
}
function closeDeleteModal() {
document.getElementById('deleteModal').classList.remove('active');
}
document.querySelectorAll('.modal-overlay').forEach(modal => {
modal.addEventListener('click', function(e) {
if (e.target === this) {
this.classList.remove('active');
}
});
});
document.getElementById('filter-all').classList.add('active-filter');
</script>
</body>
</html>