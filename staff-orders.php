<?php
session_start();
$host = "localhost";
$username = "root";
$password = "";
$dbname = "grocele";
$conn = mysqli_connect($host, $username, $password, $dbname);
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");

if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    header("Location: login.php");
    exit();
}

if (($_SESSION['role'] ?? '') !== 'staff') {
    header("Location: index.php");
    exit();
}

$name_staff = htmlspecialchars($_SESSION['name'] ?? 'Staff');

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

if (isset($_POST['update_status']) && isset($_POST['order_id'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = $_POST['new_status'];
    $update_query = "UPDATE checkout_item SET status = ? WHERE id_checkout = ?";
    if ($stmt = mysqli_prepare($conn, $update_query)) {
        mysqli_stmt_bind_param($stmt, "si", $new_status, $order_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    header("Location: staff-orders.php?updated=1");
    exit();
}

$statusFilter = $_GET['status'] ?? '';
$searchQuery = $_GET['q'] ?? '';
$timeFilter = $_GET['time'] ?? '';

$where = ["1=1"];
$params = [];
$types = "";

if (!empty($statusFilter)) {
    $where[] = "ci.status = ?";
    $params[] = $statusFilter;
    $types .= "s";
}

if (!empty($searchQuery)) {
    $where[] = "(ci.id_checkout LIKE ? OR cl.name_cust LIKE ?)";
    $searchParam = "%$searchQuery%";
    $params[] = $searchParam;
    $params[] = $searchParam;
    $types .= "ss";
}

if (!empty($timeFilter)) {
    switch($timeFilter) {
        case 'today':
            $where[] = "DATE(ci.created_at) = CURDATE()";
            break;
        case 'week':
            $where[] = "ci.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            break;
        case 'month':
            $where[] = "ci.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            break;
    }
}

$whereClause = implode(" AND ", $where);

$stats_query = "SELECT
    COUNT(*) as total_orders,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_orders,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders,
    COALESCE(SUM(tot_price), 0) as total_revenue
    FROM checkout_item";
$stats_result = mysqli_query($conn, $stats_query);
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : [
    'total_orders' => 0, 'pending_orders' => 0,
    'completed_orders' => 0, 'cancelled_orders' => 0, 'total_revenue' => 0
];

// ✅ FIXED: Buang JOIN dengan staff_login (takde column id_staff)
$orders_query = "SELECT ci.*,
    cl.name_cust as customer_name,
    cl.no_cust as customer_phone
    FROM checkout_item ci
    LEFT JOIN customer_login cl ON ci.id_cust = cl.id_cust
    WHERE $whereClause
    ORDER BY ci.created_at DESC
    LIMIT 50";

$orders = [];
if (!empty($params)) {
    if ($stmt = mysqli_prepare($conn, $orders_query)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $orders_result = mysqli_stmt_get_result($stmt);
        if ($orders_result) {
            while ($row = mysqli_fetch_assoc($orders_result)) {
                $orders[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
} else {
    $orders_result = mysqli_query($conn, $orders_query);
    if ($orders_result) {
        while ($row = mysqli_fetch_assoc($orders_result)) {
            $orders[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff Orders - GrocelE'</title>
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
.user-profile { display: flex; align-items: center; gap: 10px; cursor: pointer; transition: all 0.3s; }
.user-profile:hover { background: var(--primary-light); padding: 5px 10px; border-radius: 10px; }
.user-avatar { width: 40px; height: 40px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--white); font-weight: 700; }
.user-info .name { font-weight: 600; color: var(--dark); font-size: 0.9rem; }
.user-info .role { color: var(--primary); font-size: 0.75rem; font-weight: 600; }
.main-content { margin-left: var(--sidebar-width); padding: calc(var(--topbar-height) + 30px) 30px 30px; }
.stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 25px; margin-bottom: 30px; }
.stat-card { background: var(--white); border-radius: 16px; padding: 25px; box-shadow: var(--shadow); transition: transform 0.3s, box-shadow 0.3s; border: 1px solid var(--border-color); }
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary); }
.stat-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px; }
.stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
.stat-icon.blue { background: rgba(13, 110, 253, 0.1); color: var(--info); }
.stat-icon.orange { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
.stat-icon.green { background: rgba(40, 167, 69, 0.1); color: var(--success); }
.stat-icon.red { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.stat-icon.purple { background: rgba(111, 66, 193, 0.1); color: #6f42c1; }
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
.orders-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
.orders-table th, .orders-table td { padding: 15px; text-align: left; border-bottom: 1px solid var(--border-color); }
.orders-table th { background: var(--light); font-weight: 700; color: var(--dark); font-size: 0.85rem; text-transform: uppercase; }
.orders-table tr:hover { background: var(--light); }
.order-id { font-weight: 700; color: var(--primary); }
.status-badge { padding: 6px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; display: inline-block; }
.status-pending { background: rgba(253, 126, 20, 0.1); color: var(--warning); }
.status-completed { background: rgba(40, 167, 69, 0.1); color: var(--success); }
.status-cancelled { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
.status-processing { background: rgba(13, 110, 253, 0.1); color: var(--info); }
.btn-sm { padding: 6px 12px; font-size: 0.85rem; }
.empty-state { text-align: center; padding: 60px 20px; color: var(--gray-600); }
.empty-state i { font-size: 4rem; margin-bottom: 20px; color: var(--border-color); }
.sidebar-toggle { display: none; position: fixed; top: 15px; left: 15px; z-index: 1001; width: 45px; height: 45px; background: var(--primary); border-radius: 10px; align-items: center; justify-content: center; color: var(--white); font-size: 1.3rem; cursor: pointer; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
@media (max-width: 992px) {
    .sidebar { transform: translateX(-100%); }
    .sidebar.active { transform: translateX(0); }
    .topbar { left: 0; padding-left: 60px; }
    .main-content { margin-left: 0; }
    .sidebar-toggle { display: flex; }
}
@media (max-width: 768px) {
    .search-filter-bar { flex-direction: column; }
    .search-box { min-width: 100%; }
    .stat-cards { grid-template-columns: 1fr; }
    .orders-table { display: block; overflow-x: auto; }
}
</style>
</head>
<body>
<button class="sidebar-toggle" id="sidebarToggle" title="Toggle Menu">
<i class="fas fa-bars"></i>
</button>
<nav class="sidebar" id="sidebar">
<div class="sidebar-header">
<div class="sidebar-logo">G</div>
<span class="sidebar-brand">GrocelE'</span>
</div>
<div class="sidebar-menu">
<a href="staff-dashboard.php" class="menu-item"><i class='bx bxs-dashboard'></i><span>Dashboard</span></a>
<a href="staff-products.php" class="menu-item"><i class='bx bxs-box'></i><span>Products</span></a>
<a href="staff-orders.php" class="menu-item active"><i class='bx bxs-cart'></i><span>Orders</span></a>
<a href="staff-recipes.php" class="menu-item"><i class='bx bx-book'></i><span>Recipes</span></a>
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
<div class="topbar">
<div class="topbar-title">
<h4>Customer Orders</h4>
<p>Welcome back, <?php echo $name_staff; ?>!</p>
</div>
<div class="topbar-actions">
<a href="logout.php" class="topbar-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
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
<div class="stat-header"><div class="stat-icon blue"><i class="fas fa-shopping-cart"></i></div></div>
<div class="stat-value"><?php echo $stats['total_orders']; ?></div>
<div class="stat-label">Total Orders</div>
</div>
<div class="stat-card">
<div class="stat-header"><div class="stat-icon orange"><i class="fas fa-clock"></i></div></div>
<div class="stat-value"><?php echo $stats['pending_orders']; ?></div>
<div class="stat-label">Pending Orders</div>
</div>
<div class="stat-card">
<div class="stat-header"><div class="stat-icon green"><i class="fas fa-check-circle"></i></div></div>
<div class="stat-value"><?php echo $stats['completed_orders']; ?></div>
<div class="stat-label">Completed</div>
</div>
<div class="stat-card">
<div class="stat-header"><div class="stat-icon purple"><i class="fas fa-ring"></i></div></div>
<div class="stat-value">RM <?php echo number_format($stats['total_revenue'], 2); ?></div>
<div class="stat-label">Total Revenue</div>
</div>
</div>
<div class="content-card">
<div class="card-header-custom">
<h5>All Orders</h5>
</div>
<form method="GET" class="search-filter-bar">
<div class="search-box">
<input type="text" name="q" placeholder="Search orders..." value="<?php echo htmlspecialchars($searchQuery); ?>">
<i class="fas fa-search"></i>
</div>
<select name="status" class="filter-select" onchange="this.form.submit()">
<option value="">All Status</option>
<option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
<option value="processing" <?php echo $statusFilter === 'processing' ? 'selected' : ''; ?>>Processing</option>
<option value="completed" <?php echo $statusFilter === 'completed' ? 'selected' : ''; ?>>Completed</option>
<option value="cancelled" <?php echo $statusFilter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
</select>
<select name="time" class="filter-select" onchange="this.form.submit()">
<option value="">All Time</option>
<option value="today" <?php echo $timeFilter === 'today' ? 'selected' : ''; ?>>Today</option>
<option value="week" <?php echo $timeFilter === 'week' ? 'selected' : ''; ?>>This Week</option>
<option value="month" <?php echo $timeFilter === 'month' ? 'selected' : ''; ?>>This Month</option>
</select>
<?php if(!empty($searchQuery) || !empty($statusFilter) || !empty($timeFilter)): ?>
<a href="staff-orders.php" class="btn btn-outline"><i class="fas fa-times"></i> Clear</a>
<?php endif; ?>
</form>
<?php if(empty($orders)): ?>
<div class="empty-state">
<i class="fas fa-inbox"></i>
<h4>No Orders Found</h4>
<p>Try adjusting your search or filters</p>
</div>
<?php else: ?>
<table class="orders-table">
<thead>
<tr>
<th>Order ID</th>
<th>Customer</th>
<th>Total</th>
<th>Status</th>
<th>Date</th>
<th>Actions</th>
</tr>
</thead>
<tbody>
<?php foreach($orders as $order): ?>
<tr>
<td class="order-id">#<?php echo htmlspecialchars($order['id_checkout']); ?></td>
<td>
<div><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></div>
<small class="text-muted"><?php echo htmlspecialchars($order['customer_phone'] ?? ''); ?></small>
</td>
<td>RM <?php echo number_format($order['tot_price'], 2); ?></td>
<td>
<span class="status-badge status-<?php echo htmlspecialchars($order['status']); ?>">
<?php echo htmlspecialchars($order['status']); ?>
</span>
</td>
<td><?php echo date('d M Y, h:i A', strtotime($order['created_at'])); ?></td>
<td>
<form method="POST" style="display: inline;">
<input type="hidden" name="order_id" value="<?php echo $order['id_checkout']; ?>">
<select name="new_status" class="filter-select btn-sm" onchange="this.form.submit()" style="min-width: 120px; padding: 6px 10px; font-size: 0.85rem;">
<option value="pending" <?php echo $order['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
<option value="processing" <?php echo $order['status'] === 'processing' ? 'selected' : ''; ?>>Processing</option>
<option value="completed" <?php echo $order['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
<option value="cancelled" <?php echo $order['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
</select>
<input type="hidden" name="update_status" value="1">
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</div>
</div>
<script>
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
document.getElementById('userProfile')?.addEventListener('click', function() {
    window.location.href = 'my-account.php';
});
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