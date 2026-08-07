<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = "localhost";
$username = "root";
$password = "";
$dbname = "grocele";
$link = mysqli_connect($host, $username, $password, $dbname);
if (!$link) {
    die("Database connection failed: " . mysqli_connect_error());
}
mysqli_set_charset($link, "utf8mb4");

if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    header("Location: login.php");
    exit();
}

if (($_SESSION['role'] ?? '') !== 'staff') {
    header("Location: index.php");
    exit();
}

$name_staff = htmlspecialchars($_SESSION['name'] ?? 'Staff');

// ✅ FETCH UNREAD MESSAGES COUNT
$unread_messages = 0;
$table_check = mysqli_query($link, "SHOW TABLES LIKE 'messages'");
if ($table_check && mysqli_num_rows($table_check) > 0) {
    $column_check = mysqli_query($link, "SHOW COLUMNS FROM messages LIKE 'sender_type'");
    if ($column_check && mysqli_num_rows($column_check) > 0) {
        $messages_query = "SELECT COUNT(*) as count FROM messages WHERE is_read = 0 AND sender_type = 'customer'";
        $messages_result = mysqli_query($link, $messages_query);
        if ($messages_result) {
            $messages_row = mysqli_fetch_assoc($messages_result);
            $unread_messages = $messages_row['count'] ?? 0;
        }
    }
}

$upload_dir = "img/";
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$max_file_size = 10485760; // 10MB

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_name = strtoupper(trim($_POST['item_name'] ?? ''));
    $category = trim($_POST['category'] ?? '');
    $measurement = trim($_POST['measurement'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $stock = intval($_POST['stock'] ?? 0);
    $filter_element = $_POST['filter_element'] ?? 'NONE';
    
    $image_name = 'img/default-product.jpg';
    $upload_ok = true;
    
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['product_image']['tmp_name'];
        $file_name = $_FILES['product_image']['name'];
        $file_size = $_FILES['product_image']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed_extensions = array('jpg', 'jpeg', 'png');
        
        if (!in_array($file_ext, $allowed_extensions)) {
            $error_message = "Only JPG, JPEG & PNG files are allowed!";
            $upload_ok = false;
        }
        
        if ($file_size > $max_file_size) {
            $error_message = "File size cannot exceed 10MB!";
            $upload_ok = false;
        }
        
        if ($upload_ok) {
            $new_filename = 'product_' . time() . '_' . uniqid() . '.' . $file_ext;
            $upload_path = $upload_dir . $new_filename;
            if (move_uploaded_file($file_tmp, $upload_path)) {
                $image_name = $upload_path;
            } else {
                $error_message = "Error uploading image!";
                $upload_ok = false;
            }
        }
    }
    
    if (empty($item_name) || empty($category) || empty($measurement) || $price <= 0) {
        $error_message = "Please complete all required information!";
    } elseif ($upload_ok) {
        // ✅ AUTO-GENERATE PRODUCT ID BASED ON CATEGORY
        $prefix = '';
        if (strpos($category, 'CANNED') !== false) {
            $prefix = 'C';
        } elseif (strpos($category, 'FRUITS') !== false) {
            $prefix = 'F';
        } elseif (strpos($category, 'FRESH') !== false) {
            $prefix = 'P';
        } elseif (strpos($category, 'DAIRY') !== false) {
            $prefix = 'I';
        } elseif (strpos($category, 'DRY') !== false) {
            $prefix = 'G';
        } elseif (strpos($category, 'VEGETABLES') !== false) {
            $prefix = 'V';
        } else {
            $prefix = 'X';
        }
        
        // ✅ GET MAX product_id FROM DATABASE
        $max_id_query = "SELECT MAX(product_id) as max_id FROM products WHERE product_id LIKE ?";
        if ($stmt = mysqli_prepare($link, $max_id_query)) {
            $like_prefix = $prefix . '%';
            mysqli_stmt_bind_param($stmt, "s", $like_prefix);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($result);
            $max_id = $row['max_id'] ?? $prefix . '000';
            mysqli_stmt_close($stmt);
        }
        
        $num = intval(substr($max_id, 1)) + 1;
        $new_id = $prefix . str_pad($num, 3, '0', STR_PAD_LEFT);
        
        // ✅ INSERT INTO DATABASE dengan column yang betul
        $insert_query = "INSERT INTO products (product_id, category, itemName, measurement, `price (RM)`, filterElement, stock, image)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        if ($stmt = mysqli_prepare($link, $insert_query)) {
            mysqli_stmt_bind_param($stmt, "sssdssis", $new_id, $category, $item_name, $measurement, $price, $filter_element, $stock, $image_name);
            if (mysqli_stmt_execute($stmt)) {
                $success_message = "Product added successfully! ID: " . $new_id;
                $_POST = array();
            } else {
                $error_message = "Database Error: " . mysqli_error($link);
                if (!empty($image_name) && file_exists($image_name)) {
                    unlink($image_name);
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// ✅ FETCH CATEGORIES FROM DATABASE
$category_query = "SELECT DISTINCT category FROM products ORDER BY category";
$category_result = mysqli_query($link, $category_query);
$categories = [];
if ($category_result) {
    while ($row = mysqli_fetch_assoc($category_result)) {
        $categories[] = $row['category'];
    }
}

$filter_elements = ['NONE', 'BEST SELLER', 'ON SALE'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product - GrocelE'</title>
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
    
    <!-- Icons -->
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    
    <style>
        /* ===== CSS VARIABLES - SAME AS DASHBOARD ===== */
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
            --shadow: 0 4px 15px rgba(0,0,0,0.05);
            --shadow-hover: 0 8px 25px rgba(78,166,133,0.15);
            --sidebar-width: 260px;
            --topbar-height: 70px;
        }

        /* ===== BASE - SAME AS DASHBOARD ===== */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Open Sans', sans-serif;
            background: var(--light);
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
        }
        h1,h2,h3,h4,h5,h6 { font-family: 'Raleway', sans-serif; font-weight: 700; line-height: 1.3; }
        a { text-decoration: none; color: inherit; transition: 0.3s; }
        a:hover { color: var(--primary); }
        img { max-width: 100%; height: auto; display: block; }

        /* ===== SIDEBAR - SAME AS DASHBOARD ===== */
        .sidebar {
            position: fixed; left: 0; top: 0; width: var(--sidebar-width); height: 100vh;
            background: var(--white); box-shadow: 2px 0 10px rgba(0,0,0,0.08);
            z-index: 1000; transition: transform 0.3s ease; display: flex; flex-direction: column;
        }
        .sidebar-header { padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 12px; }
        .sidebar-logo {
            width: 45px; height: 45px; background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 12px; display: flex; align-items: center; justify-content: center;
            color: var(--white); font-weight: 800; font-size: 1.2rem; font-family: 'Raleway', sans-serif;
        }
        .sidebar-brand { font-family: 'Raleway', sans-serif; font-weight: 800; font-size: 1.3rem; color: var(--primary); }
        .sidebar-menu { padding: 20px 0; flex: 1; overflow-y: auto; }
        .menu-item {
            display: flex; align-items: center; gap: 12px; padding: 14px 25px;
            color: var(--gray-600); transition: all 0.3s; border-left: 3px solid transparent; font-weight: 500;
        }
        .menu-item:hover, .menu-item.active {
            background: var(--primary-light); color: var(--primary); border-left-color: var(--primary);
        }
        .menu-item i { font-size: 1.2rem; width: 24px; text-align: center; }
        .menu-item.text-danger:hover { background: rgba(220, 53, 69, 0.1); color: var(--danger); border-left-color: var(--danger); }
        .sidebar-divider { border-top: 1px solid var(--border-color); margin: 10px 25px; }

        /* ===== TOPBAR - SAME AS DASHBOARD ===== */
        .topbar {
            position: fixed; top: 0; left: var(--sidebar-width); right: 0; height: var(--topbar-height);
            background: var(--white); box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            display: flex; align-items: center; justify-content: space-between; padding: 0 30px; z-index: 999;
        }
        .topbar-title h4 { color: var(--dark); font-weight: 700; margin: 0; }
        .topbar-title p { color: var(--gray-600); font-size: 0.85rem; margin: 0; }
        .topbar-actions { display: flex; align-items: center; gap: 20px; }
        .topbar-icon {
            width: 42px; height: 42px; background: var(--light); border-radius: 10px;
            display: flex; align-items: center; justify-content: center; color: var(--gray-600);
            font-size: 1.2rem; position: relative; cursor: pointer;
        }
        .topbar-icon:hover { background: var(--primary); color: var(--white); }
        .badge-dot { position: absolute; width: 8px; height: 8px; background: var(--danger); border-radius: 50%; top: 10px; right: 10px; }
        .user-profile { display: flex; align-items: center; gap: 10px; cursor: pointer; transition: all 0.3s; }
        .user-profile:hover { background: var(--primary-light); padding: 5px 10px; border-radius: 10px; }
        .user-avatar {
            width: 40px; height: 40px; background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            color: var(--white); font-weight: 700;
        }
        .user-info .name { font-weight: 600; color: var(--dark); font-size: 0.9rem; }
        .user-info .role { color: var(--primary); font-size: 0.75rem; font-weight: 600; }

        /* ===== MAIN CONTENT ===== */
        .main-content { margin-left: var(--sidebar-width); padding: calc(var(--topbar-height) + 30px) 30px 30px; }

        /* ===== FORM STYLES ===== */
        .content-card {
            background: var(--white);
            border-radius: 16px;
            padding: 30px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-color);
            max-width: 800px;
            margin: 0 auto;
        }
        
        .card-header-custom {
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--light);
        }
        
        .card-header-custom h5 {
            font-weight: 700;
            color: var(--dark);
            margin: 0;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-group label {
            display: block;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .form-group label .required {
            color: var(--danger);
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 14px;
            transition: border-color 0.3s;
            font-family: 'Open Sans', sans-serif;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        select.form-control {
            cursor: pointer;
        }
        
        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 1rem;
        }
        
        .btn-primary {
            background: var(--primary);
            color: var(--white);
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: var(--light);
            color: var(--dark);
            border: 2px solid var(--border-color);
        }
        
        .btn-secondary:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid var(--light);
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert-success {
            background: rgba(40, 167, 69, 0.1);
            border-left: 4px solid var(--success);
            color: var(--success);
        }
        
        .alert-danger {
            background: rgba(220, 53, 69, 0.1);
            border-left: 4px solid var(--danger);
            color: var(--danger);
        }

        /* ===== IMAGE UPLOAD STYLES ===== */
        .image-upload-container {
            border: 2px dashed var(--border-color);
            border-radius: 12px;
            padding: 30px;
            text-align: center;
            background: var(--light);
            transition: all 0.3s;
            cursor: pointer;
            position: relative;
        }
        
        .image-upload-container:hover {
            border-color: var(--primary);
            background: var(--primary-light);
        }
        
        .image-upload-container.has-image {
            border-style: solid;
            border-color: var(--primary);
            background: var(--white);
        }
        
        .image-upload-icon {
            font-size: 3rem;
            color: var(--gray-600);
            margin-bottom: 15px;
        }
        
        .image-upload-container:hover .image-upload-icon {
            color: var(--primary);
        }
        
        .image-upload-text {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
        }
        
        .image-upload-hint {
            font-size: 0.85rem;
            color: var(--gray-600);
        }
        
        .image-preview {
            max-width: 100%;
            max-height: 250px;
            border-radius: 8px;
            margin-top: 15px;
            display: none;
            box-shadow: var(--shadow);
        }
        
        .image-preview.show {
            display: block;
        }
        
        .image-remove-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: var(--danger);
            color: white;
            border: none;
            border-radius: 50%;
            width: 35px;
            height: 35px;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            transition: all 0.3s;
        }
        
        .image-remove-btn:hover {
            background: #c82333;
            transform: scale(1.1);
        }
        
        .image-upload-container.has-image .image-remove-btn {
            display: flex;
        }
        
        #product_image {
            display: none;
        }

        /* ===== MOBILE TOGGLE - SAME AS DASHBOARD ===== */
        .sidebar-toggle {
            display: none; position: fixed; top: 15px; left: 15px; z-index: 1001;
            width: 45px; height: 45px; background: var(--primary); border-radius: 10px;
            align-items: center; justify-content: center; color: var(--white);
            font-size: 1.3rem; cursor: pointer; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        /* ===== RESPONSIVE - SAME AS DASHBOARD ===== */
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .topbar { left: 0; padding-left: 60px; }
            .main-content { margin-left: 0; }
            .sidebar-toggle { display: flex; }
        }
        @media (max-width: 768px) {
            .form-grid { grid-template-columns: 1fr; }
            .topbar { padding: 0 15px; }
            .main-content { padding: calc(var(--topbar-height) + 20px) 15px 15px; }
            .content-card { padding: 20px; }
        }
    </style>
</head>
<body>

    <!-- Mobile Sidebar Toggle - SAME AS DASHBOARD -->
    <button class="sidebar-toggle" id="sidebarToggle" title="Toggle Menu">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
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
            <a href="staff-products.php" class="menu-item">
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
            <a href="staff-demand.php" class="menu-item">
                <i class='bx bx-bar-chart-alt-2'></i>
                <span>Product Demand</span>
            </a>
            <a href="staff-add-product.php" class="menu-item active">
                <i class='bx bx-plus-circle'></i>
                <span>Add Product</span>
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

    <!-- Topbar -->
    <div class="topbar">
        <div class="topbar-title">
            <h4>Add New Product</h4>
            <p>Welcome back, <?php echo $name_staff; ?>!</p>
        </div>
        <div class="topbar-actions">
            <!-- NOTIFICATION BELL -->
            <!-- LOGOUT -->
            <a href="logout.php" class="topbar-icon" title="Logout">
                <i class="fas fa-sign-out-alt"></i>
            </a>
            <!-- USER PROFILE -->
            <div class="user-profile" id="userProfile">
                <div class="user-avatar"><?php echo strtoupper(substr($name_staff, 0, 1)); ?></div>
                <div class="user-info">
                    <div class="name"><?php echo $name_staff; ?></div>
                    <div class="role">Staff</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        
        <div class="content-card">
            <div class="card-header-custom">
                <h5><i class="fas fa-plus-circle" style="color: var(--primary);"></i> Add New Product</h5>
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
            
            <form method="POST" action="" enctype="multipart/form-data">
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label>Product Name <span class="required">*</span></label>
                        <input type="text" name="item_name" class="form-control" 
                               placeholder="e.g., SOY SAUCE" 
                               value="<?php echo htmlspecialchars($_POST['item_name'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group full-width">
                        <label>Category <span class="required">*</span></label>
                        <select name="category" class="form-control" required>
                            <option value="">Select Category</option>
                            <?php foreach($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($_POST['category'] ?? '') === $cat ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Measurement <span class="required">*</span></label>
                        <input type="text" name="measurement" class="form-control" 
                               placeholder="e.g., 500 ML, 1 KG" 
                               value="<?php echo htmlspecialchars($_POST['measurement'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Price (RM) <span class="required">*</span></label>
                        <input type="number" name="price" class="form-control" step="0.01" min="0.01"
                               placeholder="0.00" 
                               value="<?php echo htmlspecialchars($_POST['price'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Total Stock <span class="required">*</span></label>
                        <input type="number" name="stock" class="form-control" min="0" step="1"
                               placeholder="e.g., 100" 
                               value="<?php echo htmlspecialchars($_POST['stock'] ?? '0'); ?>" required>
                    </div>
                    
                    <!-- ✅ IMAGE UPLOAD - ONLY JPG, JPEG, PNG - MAX 10MB -->
                    <div class="form-group full-width">
                        <label>Product Image <span class="text-muted">(Optional)</span></label>
                        <div class="image-upload-container" id="uploadContainer">
                            <input type="file" name="product_image" id="product_image" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                            <div class="image-upload-icon">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </div>
                            <div class="image-upload-text">Click to upload image</div>
                            <div class="image-upload-hint">JPG, JPEG or PNG only (Max 10MB)</div>
                            <img id="imagePreview" class="image-preview" alt="Preview">
                            <button type="button" class="image-remove-btn" id="removeImage" title="Remove image">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                    
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Product
                    </button>
                    <a href="staff-products.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ===== ALL JS FUNCTIONS - SAME AS DASHBOARD =====
        
        // Sidebar Toggle
        document.getElementById('sidebarToggle')?.addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('active');
        });

        // Active Menu
        document.querySelectorAll('.menu-item').forEach(item => {
            item.addEventListener('click', function(e) {
                document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
                this.classList.add('active');
                if (window.innerWidth <= 992) {
                    document.getElementById('sidebar').classList.remove('active');
                }
            });
        });

        // Notifications 
        document.getElementById('notifBtn')?.addEventListener('click', function(e) {
            e.preventDefault();
            alert(`🔔 Notifications\n\n• Low stock: Product Name (0 units left)\n• New order: ORD005 (RM 125.00)`);
        });

        // User Profile - REDIRECT TO STAFF ACCOUNT 
        document.getElementById('userProfile')?.addEventListener('click', function() {
            window.location.href = 'staff-account.php';
        });

        // Close sidebar on mobile click outside 
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('sidebar');
            const toggle = document.getElementById('sidebarToggle');
            if (window.innerWidth <= 992 && sidebar.classList.contains('active')) {
                if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });

        // ===== IMAGE UPLOAD FUNCTIONALITY =====
        const uploadContainer = document.getElementById('uploadContainer');
        const fileInput = document.getElementById('product_image');
        const imagePreview = document.getElementById('imagePreview');
        const removeImageBtn = document.getElementById('removeImage');
        
        // ✅ MAX FILE SIZE: 10MB
        const MAX_FILE_SIZE = 10485760; // 10MB in bytes
        
        // ✅ ALLOWED FILE TYPES - ONLY JPG, JPEG, PNG
        const ALLOWED_TYPES = ['image/jpeg', 'image/jpg', 'image/png'];
        const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png'];

        // Click to upload
        uploadContainer.addEventListener('click', function(e) {
            if (e.target !== removeImageBtn && !removeImageBtn.contains(e.target)) {
                fileInput.click();
            }
        });

        // File selected
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                // ✅ Check file type (only JPG, JPEG, PNG)
                if (!ALLOWED_TYPES.includes(file.type)) {
                    alert('Invalid file type! Only JPG, JPEG and PNG files are allowed.');
                    fileInput.value = '';
                    return;
                }
                
                // ✅ Check file extension
                const fileExt = file.name.split('.').pop().toLowerCase();
                if (!ALLOWED_EXTENSIONS.includes(fileExt)) {
                    alert('Invalid file extension! Only .jpg, .jpeg and .png files are allowed.');
                    fileInput.value = '';
                    return;
                }
                
                // ✅ Check file size (10MB)
                if (file.size > MAX_FILE_SIZE) {
                    alert('File size cannot exceed 10MB!');
                    fileInput.value = '';
                    return;
                }
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                    imagePreview.classList.add('show');
                    uploadContainer.classList.add('has-image');
                };
                reader.readAsDataURL(file);
            }
        });

        // Remove image
        removeImageBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            fileInput.value = '';
            imagePreview.src = '';
            imagePreview.classList.remove('show');
            uploadContainer.classList.remove('has-image');
        });

        // Drag and drop
        uploadContainer.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.style.borderColor = 'var(--primary)';
            this.style.background = 'var(--primary-light)';
        });

        uploadContainer.addEventListener('dragleave', function(e) {
            e.preventDefault();
            this.style.borderColor = 'var(--border-color)';
            this.style.background = 'var(--light)';
        });

        uploadContainer.addEventListener('drop', function(e) {
            e.preventDefault();
            this.style.borderColor = 'var(--border-color)';
            this.style.background = 'var(--light)';
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                // ✅ Validate file type on drop
                const file = files[0];
                if (!ALLOWED_TYPES.includes(file.type)) {
                    alert('Invalid file type! Only JPG, JPEG and PNG files are allowed.');
                    return;
                }
                
                fileInput.files = files;
                const event = new Event('change');
                fileInput.dispatchEvent(event);
            }
        });
    </script>
</body>
</html>