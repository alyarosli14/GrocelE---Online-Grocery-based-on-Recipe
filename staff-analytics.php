<?php
session_start();
// Try to include db_connect.php
@include("basic/db_connect.php");
// ✅ Check if $conn exists, if not create it
if (!isset($conn) || $conn === null) {
    $host = 'localhost';
    $dbname = 'grocele';
    $username = 'root';
    $password = '';
    $conn = new mysqli($host, $username, $password, $dbname);
    if ($conn->connect_error) {
        die("<h1 style='color: red; text-align: center; margin-top: 50px;'>
        Database Connection Failed<br>
        <small style='font-size: 14px; color: #666;'>
        Error: " . $conn->connect_error . "</small></h1>");
    }
}
// ✅ Check if user not yet login
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    header("Location: login.php");
    exit();
}
// ✅ Check if user is not staff
if (($_SESSION['role'] ?? '') !== 'staff') {
    header("Location: index.php");
    exit();
}
$name_staff = htmlspecialchars($_SESSION['name'] ?? 'Staff');
$email_staff = htmlspecialchars($_SESSION['email'] ?? '');

// ============================================================================
// PRODUCT DATA FOR NOTIFICATIONS (SAME AS DASHBOARD)
// ============================================================================
function getProducts() {
    return [
        ['id'=>'V001','category'=>'VEGETABLES','name'=>'Tomatoes','measurement'=>'1 kg','price'=>6.00,'emoji'=>'🍅','filterElement'=>'NONE','stock'=>45],
        ['id'=>'V006','category'=>'VEGETABLES','name'=>'Lemongrass','measurement'=>'100 g','price'=>1.50,'emoji'=>'🌿','filterElement'=>'NONE','stock'=>20],
        ['id'=>'F002','category'=>'FRUITS','name'=>'Strawberries','measurement'=>'250 g','price'=>12.00,'emoji'=>'🍓','filterElement'=>'BEST SELLER','stock'=>15],
        ['id'=>'F003','category'=>'FRUITS','name'=>'Blueberries','measurement'=>'300 g','price'=>13.50,'emoji'=>'🫐','filterElement'=>'ON SALE','stock'=>12],
    ];
}

// Get low stock items for notification (SAME AS DASHBOARD)
$allProducts = getProducts();
$lowStockProducts = array_filter($allProducts, fn($p) => $p['stock'] <= 20);
$lowStockItems = array_slice(array_values($lowStockProducts), 0, 4);

// ✅ FETCH UNREAD MESSAGES COUNT - WITH ERROR HANDLING
$unread_messages = 0;
if (isset($conn) && $conn) {
    // Check if messages table exists
    $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'messages'");
    if ($table_check && mysqli_num_rows($table_check) > 0) {
        // Check if sender_type column exists
        $column_check = mysqli_query($conn, "SHOW COLUMNS FROM messages LIKE 'sender_type'");
        if ($column_check && mysqli_num_rows($column_check) > 0) {
            // Table and column exist, safe to query
            $messages_query = "SELECT COUNT(*) as count FROM messages WHERE is_read = 0 AND sender_type = 'customer'";
            $messages_result = mysqli_query($conn, $messages_query);
            if ($messages_result) {
                $messages_row = mysqli_fetch_assoc($messages_result);
                $unread_messages = $messages_row['count'] ?? 0;
            }
        }
    }
}

// Get date range from GET parameter
$period = $_GET['period'] ?? '7days';

// Calculate date range
switch($period) {
    case 'today':
        $date_from = date('Y-m-d 00:00:00');
        $date_to = date('Y-m-d 23:59:59');
        break;
    case '7days':
        $date_from = date('Y-m-d 00:00:00', strtotime('-7 days'));
        $date_to = date('Y-m-d 23:59:59');
        break;
    case '30days':
        $date_from = date('Y-m-d 00:00:00', strtotime('-30 days'));
        $date_to = date('Y-m-d 23:59:59');
        break;
    case 'this_month':
        $date_from = date('Y-m-01 00:00:00');
        $date_to = date('Y-m-t 23:59:59');
        break;
    case 'this_year':
        $date_from = date('Y-01-01 00:00:00');
        $date_to = date('Y-12-31 23:59:59');
        break;
    default:
        $date_from = date('Y-m-d 00:00:00', strtotime('-7 days'));
        $date_to = date('Y-m-d 23:59:59');
}

// Initialize default values
$totalRevenue = 0;
$totalOrders = 0;
$avgOrderValue = 0;
$chart_labels = [];
$chart_revenue = [];
$chart_orders = [];
$status_labels = [];
$status_data = [];
$status_colors_array = [];
$recent_orders = [];
$best_sellers = [];

// ✅ Fetch overall statistics - NO DATE FILTER (show all orders)
$stats_query = "SELECT
    COUNT(*) as total_orders,
    COALESCE(SUM(tot_price), 0) as total_revenue,
    COALESCE(AVG(tot_price), 0) as avg_order_value
FROM checkout_item";

if ($stmt = $conn->prepare($stats_query)) {
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $totalOrders = $row['total_orders'] ?? 0;
        $totalRevenue = $row['total_revenue'] ?? 0;
        $avgOrderValue = $row['avg_order_value'] ?? 0;
    }
    $stmt->close();
}

// Fetch sales trend data
$sales_trend_query = "SELECT
    DATE(created_at) as date,
    COUNT(*) as orders,
    SUM(tot_price) as revenue
FROM checkout_item
WHERE created_at BETWEEN ? AND ?
GROUP BY DATE(created_at)
ORDER BY date ASC";

if ($stmt = $conn->prepare($sales_trend_query)) {
    $stmt->bind_param("ss", $date_from, $date_to);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $chart_labels[] = date('M d', strtotime($row['date']));
        $chart_revenue[] = floatval($row['revenue']);
        $chart_orders[] = intval($row['orders']);
    }
    $stmt->close();
}

// ✅ Fetch status breakdown - NO DATE FILTER (show all statuses)
$status_query = "SELECT
    status,
    COUNT(*) as count
FROM checkout_item
GROUP BY status";

if ($result = mysqli_query($conn, $status_query)) {
    while ($row = mysqli_fetch_assoc($result)) {
        $status_labels[] = ucfirst($row['status'] ?? 'unknown');
        $status_data[] = intval($row['count']);
        switch($row['status']) {
            case 'pending': $status_colors_array[] = '#fd7e14'; break;
            case 'processing': $status_colors_array[] = '#0d6efd'; break;
            case 'completed': $status_colors_array[] = '#4EA685'; break;
            case 'cancelled': $status_colors_array[] = '#dc3545'; break;
            default: $status_colors_array[] = '#94a3b8';
        }
    }
    mysqli_free_result($result);
}

// ✅ FIXED: Fetch recent orders - NO DATE FILTER (show all recent orders)
$recent_query = "SELECT ci.*, cl.name_cust as customer_name
FROM checkout_item ci
LEFT JOIN customer_login cl ON ci.id_cust = cl.id_cust
ORDER BY ci.created_at DESC
LIMIT 10";

if ($result = mysqli_query($conn, $recent_query)) {
    while ($row = mysqli_fetch_assoc($result)) {
        $recent_orders[] = $row;
    }
    mysqli_free_result($result);
}

// ✅ FETCH BEST SELLER ITEMS - NO DATE FILTER
$best_seller_query = "SELECT
    cid.product_id,
    p.itemName as product_name,
    SUM(cid.quantity) as total_sold
FROM checkout_item_details cid
INNER JOIN checkout_item ci ON cid.id_checkout = ci.id_checkout
INNER JOIN products p ON cid.product_id = p.product_id
GROUP BY cid.product_id, p.itemName
ORDER BY total_sold DESC
LIMIT 5";

if ($result = mysqli_query($conn, $best_seller_query)) {
    while ($row = mysqli_fetch_assoc($result)) {
        $best_sellers[] = $row;
    }
    mysqli_free_result($result);
}

// ✅ Calculate previous period DYNAMICALLY based on selected $period
switch($period) {
    case 'today':
        $prev_date_from = date('Y-m-d 00:00:00', strtotime('-1 day'));
        $prev_date_to = date('Y-m-d 23:59:59', strtotime('-1 day'));
        break;
    case '7days':
        $prev_date_from = date('Y-m-d 00:00:00', strtotime('-14 days'));
        $prev_date_to = date('Y-m-d 23:59:59', strtotime('-7 days'));
        break;
    case '30days':
        $prev_date_from = date('Y-m-d 00:00:00', strtotime('-60 days'));
        $prev_date_to = date('Y-m-d 23:59:59', strtotime('-30 days'));
        break;
    case 'this_month':
        $prev_date_from = date('Y-m-01 00:00:00', strtotime('-1 month'));
        $prev_date_to = date('Y-m-t 23:59:59', strtotime('-1 month'));
        break;
    case 'this_year':
        $prev_date_from = date('Y-01-01 00:00:00', strtotime('-1 year'));
        $prev_date_to = date('Y-12-31 23:59:59', strtotime('-1 year'));
        break;
    default:
        $prev_date_from = date('Y-m-d 00:00:00', strtotime('-14 days'));
        $prev_date_to = date('Y-m-d 23:59:59', strtotime('-7 days'));
}

$prev_revenue = 0;
$prev_query = "SELECT COALESCE(SUM(tot_price), 0) as total FROM checkout_item WHERE created_at BETWEEN ? AND ?";
if ($stmt = $conn->prepare($prev_query)) {
    $stmt->bind_param("ss", $prev_date_from, $prev_date_to);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $prev_revenue = $row['total'] ?? 0;
    }
    $stmt->close();
}

$revenue_growth = 0;
if ($prev_revenue > 0) {
    $revenue_growth = round((($totalRevenue - $prev_revenue) / $prev_revenue) * 100, 1);
} elseif ($totalRevenue > 0 && $prev_revenue == 0) {
    $revenue_growth = 100;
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
<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
    --info: #0d6efd;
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

/* ===== STAT CARDS - SAME AS DASHBOARD ===== */
.stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 25px; margin-bottom: 30px; }
.stat-card {
    background: var(--white); border-radius: 16px; padding: 25px; box-shadow: var(--shadow);
    transition: transform 0.3s, box-shadow 0.3s; border: 1px solid var(--border-color);
}
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary); }
.stat-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px; }
.stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
.stat-icon.green { background: var(--primary-light); color: var(--primary); }
.stat-icon.blue { background: rgba(13, 110, 253, 0.1); color: var(--info); }
.stat-icon.orange { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
.stat-icon.purple { background: rgba(111, 66, 193, 0.1); color: #6f42c1; }
.stat-trend { font-size: 0.8rem; font-weight: 600; padding: 4px 8px; border-radius: 20px; }
.stat-trend.up { background: var(--primary-light); color: var(--primary); }
.stat-trend.down { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.stat-value { font-size: 1.8rem; font-weight: 800; color: var(--dark); margin-bottom: 5px; }
.stat-label { color: var(--gray-600); font-size: 0.9rem; }
.stat-growth { font-size: 0.85rem; margin-top: 8px; }
.growth-positive { color: var(--success); }
.growth-negative { color: var(--danger); }

/* ===== CONTENT CARDS ===== */
.content-card {
    background: var(--white); border-radius: 16px; padding: 25px;
    box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 25px;
}
.card-header-custom {
    display: flex; align-items: center; justify-content: space-between;
    margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light);
    flex-wrap: wrap; gap: 15px;
}
.card-header-custom h5 { font-weight: 700; color: var(--dark); margin: 0; }

/* ===== FILTER SELECT ===== */
.filter-select {
    padding: 10px 15px; border: 2px solid var(--border-color); border-radius: 8px;
    font-size: 14px; background: var(--white); cursor: pointer;
}
.filter-select:focus { outline: none; border-color: var(--primary); }

/* ===== CHART CONTAINER ===== */
.chart-container { position: relative; height: 300px; margin-top: 20px; }

/* ===== ORDERS TABLE ===== */
.orders-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
.orders-table th, .orders-table td {
    padding: 12px; text-align: left; border-bottom: 1px solid var(--border-color);
}
.orders-table th {
    background: var(--light); font-weight: 700; color: var(--dark);
    font-size: 0.85rem; text-transform: uppercase;
}
.status-badge {
    padding: 4px 10px; border-radius: 12px; font-size: 0.75rem;
    font-weight: 600; text-transform: uppercase;
}
.status-pending { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
.status-completed { background: rgba(78, 166, 133, 0.1); color: var(--primary); }
.status-cancelled { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.status-processing { background: rgba(13, 110, 253, 0.1); color: var(--info); }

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
    .stat-cards { grid-template-columns: 1fr; }
    .chart-grid { grid-template-columns: 1fr !important; }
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
        <a href="staff-analytics.php" class="menu-item active">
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
        <h4>Sales Analytics</h4>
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
    <!-- Stats Cards -->
    <div class="stat-cards">
        <div class="stat-card">
            <div class="stat-header">
                <div class="stat-icon blue">
                    <i class="fas fa-dollar-sign"></i>
                </div>
            </div>
            <div class="stat-value">RM <?php echo number_format($totalRevenue, 2); ?></div>
            <div class="stat-label">Total Revenue</div>
            <div class="stat-growth <?php echo $revenue_growth >= 0 ? 'growth-positive' : 'growth-negative'; ?>">
                <i class="fas fa-<?php echo $revenue_growth >= 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                <?php echo abs($revenue_growth); ?>% vs last period
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-header">
                <div class="stat-icon green">
                    <i class="fas fa-shopping-bag"></i>
                </div>
            </div>
            <div class="stat-value"><?php echo $totalOrders; ?></div>
            <div class="stat-label">Total Orders</div>
        </div>
        <!-- ✅ REMOVED: Total Delivery Fees Card -->
        <div class="stat-card">
            <div class="stat-header">
                <div class="stat-icon purple">
                    <i class="fas fa-chart-line"></i>
                </div>
            </div>
            <div class="stat-value">RM <?php echo number_format($avgOrderValue, 2); ?></div>
            <div class="stat-label">Avg Order Value</div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="chart-grid" style="display: grid; grid-template-columns: 2fr 1fr; gap: 25px; margin-bottom: 25px;">
        <!-- Sales Trend Chart -->
        <div class="content-card">
            <div class="card-header-custom">
                <h5>Sales Trend</h5>
                <form method="GET">
                    <select name="period" class="filter-select" onchange="this.form.submit()">
                        <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="7days" <?php echo $period === '7days' ? 'selected' : ''; ?>>Last 7 Days</option>
                        <option value="30days" <?php echo $period === '30days' ? 'selected' : ''; ?>>Last 30 Days</option>
                        <option value="this_month" <?php echo $period === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                        <option value="this_year" <?php echo $period === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                    </select>
                </form>
            </div>
            <div class="chart-container">
                <canvas id="salesChart"></canvas>
            </div>
        </div>

        <!-- Order Status Chart -->
        <div class="content-card">
            <div class="card-header-custom">
                <h5>Order Status</h5>
            </div>
            <div class="chart-container" style="height: 250px;">
                <canvas id="statusChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Recent Orders -->
    <div class="content-card">
        <div class="card-header-custom">
            <h5>Recent Orders</h5>
        </div>
        <?php if(empty($recent_orders)): ?>
        <p style="text-align: center; color: var(--gray-600); padding: 40px;">No orders found</p>
        <?php else: ?>
        <table class="orders-table">
            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($recent_orders as $order): ?>
                <tr>
                    <td><strong>#<?php echo htmlspecialchars($order['id_checkout']); ?></strong></td>
                    <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></td>
                    <td>RM <?php echo number_format($order['tot_price'], 2); ?></td>
                    <td>
                        <span class="status-badge status-<?php echo htmlspecialchars($order['status']); ?>">
                            <?php echo htmlspecialchars($order['status']); ?>
                        </span>
                    </td>
                    <td><?php echo date('d M Y, h:i A', strtotime($order['created_at'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- Chart.js Scripts -->
<script>
// Sales Trend Chart
const salesCtx = document.getElementById('salesChart').getContext('2d');
new Chart(salesCtx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($chart_labels); ?>,
        datasets: [{
            label: 'Revenue (RM)',
            data: <?php echo json_encode($chart_revenue); ?>,
            borderColor: '#4EA685',
            backgroundColor: 'rgba(78, 166, 133, 0.1)',
            tension: 0.4,
            fill: true
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false }
        },
        scales: {
            y: { beginAtZero: true }
        }
    }
});

// Status Chart
const statusCtx = document.getElementById('statusChart').getContext('2d');
new Chart(statusCtx, {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($status_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($status_data); ?>,
            backgroundColor: <?php echo json_encode($status_colors_array); ?>
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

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
</script>
</body>
</html>