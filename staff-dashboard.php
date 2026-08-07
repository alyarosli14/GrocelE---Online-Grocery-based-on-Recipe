<?php
session_start();
include("basic/db_connect.php");

// ✅ Check jika user belum login
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    header("Location: login.php");
    exit();
}

// ✅ Check jika user BUKAN staff
if (($_SESSION['role'] ?? '') !== 'staff') {
    header("Location: index.php");
    exit();
}

$name_staff = htmlspecialchars($_SESSION['name'] ?? 'Staff');
$email_staff = htmlspecialchars($_SESSION['email'] ?? '');

// ============================================================================
// ✅ PRODUCT DATA - USING DATABASE (FIXED: Use product_id)
// ============================================================================
function getProductsFromDB($conn) {
    $products = [];
    $query = "SELECT * FROM products ORDER BY category, itemName";
    $result = mysqli_query($conn, $query);
    
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $products[] = [
                'id' => $row['product_id'], // ✅ FIXED: Use product_id
                'category' => $row['category'],
                'name' => strtoupper($row['itemName']),
                'measurement' => $row['measurement'],
                'price' => floatval($row['price (RM)']), // ✅ FIXED: Use backticks
                'image' => $row['image'],
                'filterElement' => $row['filterElement'],
                'stock' => intval($row['stock'])
            ];
        }
    }
    return $products;
}

// Get products & calculate stats
$allProducts = getProductsFromDB($conn);
$totalProducts = count($allProducts);
$lowStockProducts = array_filter($allProducts, fn($p) => $p['stock'] <= 20);
$lowStockCount = count($lowStockProducts);
$onSaleCount = count(array_filter($allProducts, fn($p) => $p['filterElement'] === 'ON SALE'));
$bestSellerCount = count(array_filter($allProducts, fn($p) => $p['filterElement'] === 'BEST SELLER'));

// Get top 4 low stock items for alert display
$lowStockItems = array_slice(array_values($lowStockProducts), 0, 4);

// ✅ FETCH REAL ORDERS FROM DATABASE
$recent_orders = [];
$today_orders = 0;
$total_revenue = 0;

// ✅ FETCH UNREAD MESSAGES COUNT
$unread_messages = 0;
if (isset($conn) && $conn) {
    // Check if messages table exists
    $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'messages'");
    if ($table_check && mysqli_num_rows($table_check) > 0) {
        $messages_query = "SELECT COUNT(*) as count FROM messages WHERE is_read = 0 AND sender_type = 'customer'";
        $messages_result = mysqli_query($conn, $messages_query);
        if ($messages_result) {
            $messages_row = mysqli_fetch_assoc($messages_result);
            $unread_messages = $messages_row['count'] ?? 0;
        }
    }
    
    $recent_orders_query = "SELECT ci.*, cl.name_cust
    FROM checkout_item ci
    LEFT JOIN customer_login cl ON ci.id_cust = cl.id_cust
    ORDER BY ci.created_at DESC
    LIMIT 4";
    $recent_orders_result = mysqli_query($conn, $recent_orders_query);
    if ($recent_orders_result) {
        while ($row = mysqli_fetch_assoc($recent_orders_result)) {
            $recent_orders[] = $row;
        }
    }
    
    // Get today's orders count
    $today_query = "SELECT COUNT(*) as count FROM checkout_item WHERE DATE(created_at) = CURDATE()";
    $today_result = mysqli_query($conn, $today_query);
    if ($today_result) {
        $today_row = mysqli_fetch_assoc($today_result);
        $today_orders = $today_row['count'] ?? 0;
    }
    
    // Get total revenue
    $revenue_query = "SELECT COALESCE(SUM(tot_price), 0) as total FROM checkout_item";
    $revenue_result = mysqli_query($conn, $revenue_query);
    if ($revenue_result) {
        $rev_row = mysqli_fetch_assoc($revenue_result);
        $total_revenue = $rev_row['total'] ?? 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff Dashboard - GrocelE'</title>
<!-- Fonts -->
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
<!-- Icons -->
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<style>
/* ===== CSS VARIABLES ===== */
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
/* ===== BASE ===== */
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
/* ===== SIDEBAR ===== */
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
.sidebar-divider { border-top: 1px solid var(--border-color); margin: 10px 25px; }
/* ===== TOPBAR ===== */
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
/* ===== STAT CARDS ===== */
.stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 25px; margin-bottom: 30px; }
.stat-card {
background: var(--white); border-radius: 16px; padding: 25px; box-shadow: var(--shadow);
transition: transform 0.3s, box-shadow 0.3s; border: 1px solid var(--border-color); cursor: pointer;
}
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary); }
.stat-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px; }
.stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
.stat-icon.green { background: var(--primary-light); color: var(--primary); }
.stat-icon.blue { background: rgba(13, 110, 253, 0.1); color: var(--primary); }
.stat-icon.orange { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
.stat-icon.red { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.stat-trend { font-size: 0.8rem; font-weight: 600; padding: 4px 8px; border-radius: 20px; }
.stat-trend.up { background: var(--primary-light); color: var(--primary); }
.stat-trend.down { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.stat-value { font-size: 1.8rem; font-weight: 800; color: var(--dark); margin-bottom: 5px; }
.stat-label { color: var(--gray-600); font-size: 0.9rem; }
/* ===== CONTENT CARDS ===== */
.content-grid { display: grid; grid-template-columns: 1.5fr 1fr; gap: 25px; }
.content-card, .stock-alert {
background: var(--white); border-radius: 16px; padding: 25px;
box-shadow: var(--shadow); border: 1px solid var(--border-color);
}
.card-header-custom {
display: flex; align-items: center; justify-content: space-between;
margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light);
}
.card-header-custom h5 { font-weight: 700; color: var(--dark); margin: 0; }
.btn-view-all { color: var(--primary); font-weight: 600; font-size: 0.85rem; }
.btn-view-all:hover { text-decoration: underline; color: var(--primary-dark); }
/* ===== ORDER ITEMS ===== */
.order-item {
display: flex; align-items: center; justify-content: space-between;
padding: 15px 0; border-bottom: 1px solid var(--light); cursor: pointer; transition: background 0.2s;
}
.order-item:hover { background: rgba(78, 166, 133, 0.03); border-radius: 8px; padding-left: 5px; padding-right: 5px; }
.order-item:last-child { border-bottom: none; }
.order-info { display: flex; align-items: center; gap: 12px; }
.order-avatar {
width: 45px; height: 45px; background: linear-gradient(135deg, var(--primary), var(--secondary));
border-radius: 10px; display: flex; align-items: center; justify-content: center;
color: var(--white); font-weight: 700; font-size: 1.1rem;
}
.order-details .order-id { font-weight: 700; color: var(--dark); font-size: 0.95rem; }
.order-details .order-customer { color: var(--gray-600); font-size: 0.85rem; }
.order-amount { text-align: right; }
.order-amount .amount { font-weight: 700; color: var(--dark); }
.order-amount .items { color: var(--gray-600); font-size: 0.8rem; }
.status-badge { display: inline-block; padding: 5px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; margin-top: 5px; }
.status-badge.processing { background: rgba(253, 126, 20, 0.15); color: #856404; }
.status-badge.pending { background: var(--light); color: var(--gray-600); }
.status-badge.completed { background: var(--primary-light); color: var(--primary); }
.status-badge.cancelled { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
/* ===== LOW STOCK ALERT ===== */
.stock-item {
display: flex; align-items: center; justify-content: space-between;
padding: 12px 0; border-bottom: 1px solid var(--light); cursor: pointer;
}
.stock-item:hover { background: rgba(220, 53, 69, 0.05); border-radius: 8px; padding-left: 5px; padding-right: 5px; }
.stock-item:last-child { border-bottom: none; }
.stock-info { display: flex; align-items: center; gap: 10px; }
/* ✅ NEW: Stock Image Style */
.stock-image {
width: 45px;
height: 45px;
border-radius: 8px;
object-fit: cover;
background: var(--light);
}
.stock-name { font-weight: 600; color: var(--dark); }
.stock-category { font-size: 0.75rem; color: var(--gray-600); }
.stock-qty {
font-weight: 700; padding: 4px 10px; border-radius: 4px; font-size: 0.8rem;
}
.stock-qty.low { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.stock-qty.medium { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
/* ===== MOBILE TOGGLE ===== */
.sidebar-toggle {
display: none; position: fixed; top: 15px; left: 15px; z-index: 1001;
width: 45px; height: 45px; background: var(--primary); border-radius: 10px;
align-items: center; justify-content: center; color: var(--white);
font-size: 1.3rem; cursor: pointer; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}
/* ===== RESPONSIVE ===== */
@media (max-width: 992px) {
.sidebar { transform: translateX(-100%); }
.sidebar.active { transform: translateX(0); }
.topbar { left: 0; padding-left: 60px; }
.main-content { margin-left: 0; }
.content-grid { grid-template-columns: 1fr; }
.sidebar-toggle { display: flex; }
}
@media (max-width: 768px) {
.stat-cards { grid-template-columns: 1fr; }
.topbar { padding: 0 15px; }
.main-content { padding: calc(var(--topbar-height) + 20px) 15px 15px; }
}
</style>
</head>
<body>
<!-- Mobile Sidebar Toggle -->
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
<a href="staff-dashboard.php" class="menu-item active">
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
<h4>Staff Dashboard</h4>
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
<!-- Main Content -->
<div class="main-content">
<!-- Stat Cards (REAL DATA) -->
<div class="stat-cards">
<a href="staff-products.php" class="stat-card">
<div class="stat-header">
<div class="stat-icon green"><i class="fas fa-box"></i></div>
<span class="stat-trend up">+12%</span>
</div>
<div class="stat-value"><?php echo $totalProducts; ?></div>
<div class="stat-label">Total Products</div>
</a>
<a href="staff-orders.php" class="stat-card">
<div class="stat-header">
<div class="stat-icon blue"><i class="fas fa-shopping-bag"></i></div>
<span class="stat-trend up">+8%</span>
</div>
<div class="stat-value"><?php echo $today_orders; ?></div>
<div class="stat-label">Today's Orders</div>
</a>
<a href="staff-analytics.php" class="stat-card">
<div class="stat-header">
<div class="stat-icon orange"><i class="fas fa-dollar-sign"></i></div>
<span class="stat-trend up">+15%</span>
</div>
<div class="stat-value">RM <?php echo number_format($total_revenue, 0); ?></div>
<div class="stat-label">Total Revenue</div>
</a>
<a href="staff-products.php?stock=low" class="stat-card">
<div class="stat-header">
<div class="stat-icon red"><i class="fas fa-exclamation-triangle"></i></div>
<span class="stat-trend down"><?php echo $lowStockCount; ?> items</span>
</div>
<div class="stat-value"><?php echo $lowStockCount; ?></div>
<div class="stat-label">Low Stock Alert</div>
</a>
</div>
<!-- Content Grid -->
<div class="content-grid">
<!-- Recent Orders -->
<div class="content-card">
<div class="card-header-custom">
<h5>Recent Orders</h5>
<a href="staff-orders.php" class="btn-view-all">View All →</a>
</div>
<?php if(empty($recent_orders)): ?>
<div class="text-center py-4 text-muted">
<p>No recent orders</p>
</div>
<?php else: ?>
<?php foreach($recent_orders as $order):
// Get initials from customer name
$customer_name = $order['name_cust'] ?? 'Guest';
$initials = '';
$name_parts = explode(' ', $customer_name);
if(count($name_parts) >= 2) {
$initials = strtoupper(substr($name_parts[0], 0, 1) . substr($name_parts[1], 0, 1));
} else {
$initials = strtoupper(substr($customer_name, 0, 2));
}
// Map status to badge class
$status_class = 'pending';
if(isset($order['status'])) {
if($order['status'] === 'completed') $status_class = 'completed';
elseif($order['status'] === 'processing') $status_class = 'processing';
elseif($order['status'] === 'cancelled') $status_class = 'cancelled';
}
?>
<div class="order-item" onclick="viewOrderDetails('<?php echo $order['id_checkout']; ?>')">
<div class="order-info">
<div class="order-avatar"><?php echo $initials; ?></div>
<div class="order-details">
<div class="order-id">#<?php echo $order['id_checkout']; ?></div>
<div class="order-customer"><?php echo htmlspecialchars($customer_name); ?></div>
<span class="status-badge <?php echo $status_class; ?>"><?php echo htmlspecialchars($order['status'] ?? 'pending'); ?></span>
</div>
</div>
<div class="order-amount">
<div class="amount">RM <?php echo number_format($order['tot_price'], 2); ?></div>
<div class="items">View details</div>
</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
<!-- Low Stock Alert -->
<div class="stock-alert">
<div class="card-header-custom">
<h5>⚠️ Low Stock Alert</h5>
<a href="staff-products.php?stock=low" class="btn-view-all">Manage →</a>
</div>
<?php if(empty($lowStockItems)): ?>
<div class="text-center py-4 text-muted">
<i class="fas fa-check-circle" style="font-size:2rem;color:var(--success)"></i>
<p class="mt-2">All products well stocked!</p>
</div>
<?php else: ?>
<?php foreach($lowStockItems as $item):
$stockClass = $item['stock'] <= 10 ? 'low' : 'medium';
?>
<div class="stock-item" onclick="editProduct('<?php echo htmlspecialchars($item['id']); ?>')">
<div class="stock-info">
<!-- ✅ CHANGED: Display image instead of emoji -->
<img src="<?php echo htmlspecialchars($item['image']); ?>"
alt="<?php echo htmlspecialchars($item['name']); ?>"
class="stock-image"
onerror="this.style.display='none'">
<div>
<div class="stock-name"><?php echo htmlspecialchars($item['name']); ?></div>
<small class="stock-category"><?php echo htmlspecialchars($item['category']); ?></small>
</div>
</div>
<span class="stock-qty <?php echo $stockClass; ?>"><?php echo $item['stock']; ?> left</span>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
</div>
</div>
<script>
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
// View Order Details
function viewOrderDetails(orderId) {
window.location.href = 'staff-orders.php';
}
// Edit Product
function editProduct(productId) {
alert(`✏️ Edit Product
Product ID: ${productId}
In production, this would open the product edit form.`);
}
// Notifications
document.getElementById('notifBtn')?.addEventListener('click', function(e) {
e.preventDefault();
alert(`🔔 Notifications
• Low stock: <?php echo !empty($lowStockItems) ? htmlspecialchars($lowStockItems[0]['name']) : 'None'; ?> (<?php echo !empty($lowStockItems) ? $lowStockItems[0]['stock'] : 0; ?> left)
• You have <?php echo $unread_messages; ?> new message(s).`);
});
// ✅ User Profile - REDIRECT TO MY-ACCOUNT
document.getElementById('userProfile')?.addEventListener('click', function() {
window.location.href = 'my-account.php';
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
</script>
</body>
</html>