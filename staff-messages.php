<?php
session_start();
$host = "localhost";
$username = "root";
$password = "";
$dbname = "grocele";
$conn = mysqli_connect($host, $username, $password, $dbname);
if (!$conn) { die("Connection failed: " . mysqli_connect_error()); }
mysqli_set_charset($conn, "utf8mb4");

if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true || ($_SESSION['role'] ?? '') !== 'staff') {
    header("Location: login.php");
    exit();
}

$name_staff = htmlspecialchars($_SESSION['name'] ?? 'Staff');
$email_staff = htmlspecialchars($_SESSION['email'] ?? '');
$staff_id = $_SESSION['id_staff'] ?? $_SESSION['user_id'] ?? 'S001';

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'reply') {
        $id_cust = mysqli_real_escape_string($conn, $_POST['id_cust']);
        $subject = mysqli_real_escape_string($conn, $_POST['subject']);
        $reply_message = mysqli_real_escape_string($conn, $_POST['reply_message']);
        $staff_id_safe = mysqli_real_escape_string($conn, $staff_id);
        
        // Insert reply message
        $insert = "INSERT INTO messages (id_cust, id_staff, subject, message, sender_type, is_read, created_at)
        VALUES ('$id_cust', '$staff_id_safe', '$subject', '$reply_message', 'staff', 0, NOW())";
        if (mysqli_query($conn, $insert)) {
            $success_message = "Your reply has been sent successfully!";
            
            // ✅ FIX: Mark customer messages as read when staff replies
            $mark_read = "UPDATE messages SET is_read = 1 WHERE id_cust = '$id_cust' AND subject = '$subject' AND sender_type = 'customer'";
            mysqli_query($conn, $mark_read);
        } else {
            $error_message = "Failed to send reply: " . mysqli_error($conn);
        }
    }
    
    if ($_POST['action'] === 'delete') {
        $id_cust = mysqli_real_escape_string($conn, $_POST['id_cust']);
        $subject = mysqli_real_escape_string($conn, $_POST['subject']);
        $delete = "DELETE FROM messages WHERE id_cust = '$id_cust' AND subject = '$subject'";
        if (mysqli_query($conn, $delete)) {
            $success_message = "Message thread deleted successfully.";
        } else {
            $error_message = "Failed to delete thread.";
        }
    }
    
    if ($_POST['action'] === 'mark_read') {
        $id_cust = mysqli_real_escape_string($conn, $_POST['id_cust']);
        $subject = mysqli_real_escape_string($conn, $_POST['subject']);
        mysqli_query($conn, "UPDATE messages SET is_read = 1 WHERE id_cust = '$id_cust' AND subject = '$subject' AND sender_type = 'customer'");
        $success_message = "Conversation marked as read.";
    }
}

// Statistics
$total_threads = 0;
$unread_count = 0;
$replied_count = 0;

$table_check = mysqli_query($conn, "SHOW TABLES LIKE 'messages'");
if ($table_check && mysqli_num_rows($table_check) > 0) {
    $total_q = mysqli_query($conn, "SELECT COUNT(DISTINCT CONCAT(id_cust, '-', subject)) as total FROM messages");
    if ($total_q) $total_threads = mysqli_fetch_assoc($total_q)['total'] ?? 0;
    
    $unread_q = mysqli_query($conn, "SELECT COUNT(*) as unread FROM messages WHERE is_read = 0 AND sender_type = 'customer'");
    if ($unread_q) $unread_count = mysqli_fetch_assoc($unread_q)['unread'] ?? 0;
    
    $replied_q = mysqli_query($conn, "SELECT COUNT(DISTINCT CONCAT(id_cust, '-', subject)) as replied FROM messages WHERE sender_type = 'staff'");
    if ($replied_q) $replied_count = mysqli_fetch_assoc($replied_q)['replied'] ?? 0;
}

// Fetch conversations
$query = "SELECT m.id_cust, cl.name_cust, cl.email_cust, m.subject,
MAX(m.created_at) as latest_time,
SUM(CASE WHEN m.is_read = 0 AND m.sender_type = 'customer' THEN 1 ELSE 0 END) as unread_messages,
SUM(CASE WHEN m.sender_type = 'staff' THEN 1 ELSE 0 END) as has_reply
FROM messages m
LEFT JOIN customer_login cl ON m.id_cust = cl.id_cust
GROUP BY m.id_cust, cl.name_cust, cl.email_cust, m.subject
ORDER BY latest_time DESC";
$result = mysqli_query($conn, $query);

// View conversation
$view_messages = [];
if (isset($_GET['view_cid']) && isset($_GET['view_sub'])) {
    $view_cid = mysqli_real_escape_string($conn, $_GET['view_cid']);
    $view_sub = mysqli_real_escape_string($conn, $_GET['view_sub']);
    
    $msg_q = mysqli_query($conn, "SELECT m.*, cl.name_cust, cl.email_cust
    FROM messages m
    LEFT JOIN customer_login cl ON m.id_cust = cl.id_cust
    WHERE m.id_cust = '$view_cid' AND m.subject = '$view_sub'
    ORDER BY m.created_at ASC");
    
    if ($msg_q) {
        while ($m = mysqli_fetch_assoc($msg_q)) {
            $view_messages[] = $m;
        }
        // Mark as read when viewing
        mysqli_query($conn, "UPDATE messages SET is_read = 1 WHERE id_cust = '$view_cid' AND subject = '$view_sub' AND sender_type = 'customer'");
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Customer Messages - GrocelE' Staff</title>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<style>
:root {
    --primary: #4EA685; --secondary: #57B894; --primary-dark: #3d8a6d; --primary-light: #e8f5f0;
    --accent: #28a745; --dark: #2d3748; --light: #f8fafc; --white: #ffffff;
    --gray-600: #94a3b8; --border-color: #e2e8f0; --danger: #dc3545;
    --warning: #fd7e14; --success: #28a745; --info: #0d6efd;
    --shadow: 0 4px 15px rgba(0,0,0,0.05); --shadow-hover: 0 8px 25px rgba(45,106,79,0.15);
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
.sidebar-toggle { display: none; position: fixed; top: 15px; left: 15px; z-index: 1001; width: 45px; height: 45px; background: var(--primary); border-radius: 10px; align-items: center; justify-content: center; color: var(--white); font-size: 1.3rem; cursor: pointer; border: none; }
.content-card { background: var(--white); border-radius: 16px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 25px; }
.card-header-custom { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light); flex-wrap: wrap; gap: 15px; }
.card-header-custom h5 { font-weight: 700; color: var(--dark); margin: 0; }
.stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 30px; }
.stat-card { background: var(--white); border-radius: 12px; padding: 20px; box-shadow: var(--shadow); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; transition: all 0.3s; }
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary); }
.stat-value { font-size: 2rem; font-weight: 800; color: var(--primary); margin-bottom: 5px; }
.stat-label { color: var(--gray-600); font-size: 0.9rem; }
.stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
.icon-blue { background: rgba(13,110,253,0.1); color: var(--info); }
.icon-orange { background: rgba(253,126,20,0.1); color: var(--warning); }
.icon-green { background: rgba(40,167,69,0.1); color: var(--success); }
.alert { padding: 15px; border-radius: 10px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px; }
.alert-success { background: rgba(40, 167, 69, 0.1); border-left: 4px solid var(--success); color: var(--success); }
.alert-danger { background: rgba(220, 53, 69, 0.1); border-left: 4px solid var(--danger); color: var(--danger); }
.message-list { display: flex; flex-direction: column; gap: 12px; }
.message-card { background: var(--white); border-radius: 12px; padding: 20px; border: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; transition: all 0.3s; gap: 15px; flex-wrap: wrap; }
.message-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-hover); border-color: var(--primary); }
.message-card.has-unread { border-left: 4px solid var(--danger); }
.msg-meta { flex: 1; min-width: 250px; }
.msg-customer-line { display: flex; align-items: center; gap: 10px; margin-bottom: 4px; }
.msg-customer-name { font-weight: 700; color: var(--primary); font-size: 1rem; }
.msg-unread-badge { background: var(--danger); color: white; font-size: 0.7rem; padding: 2px 8px; border-radius: 10px; font-weight: 700; }
.msg-email { font-size: 0.8rem; color: var(--gray-600); margin-bottom: 4px; }
.msg-subject { font-size: 0.9rem; color: var(--dark); font-weight: 600; }
.msg-time { font-size: 0.75rem; color: var(--gray-600); margin-top: 4px; }
.msg-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.btn { padding: 8px 16px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; font-size: 0.85rem; }
.btn-primary { background: var(--primary); color: var(--white); }
.btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); }
.btn-info { background: var(--info); color: var(--white); }
.btn-info:hover { background: #0b5ed7; transform: translateY(-2px); }
.btn-danger { background: var(--danger); color: var(--white); }
.btn-danger:hover { background: #c82333; transform: translateY(-2px); }
.btn-secondary { background: var(--light); color: var(--dark); border: 2px solid var(--border-color); }
.btn-secondary:hover { border-color: var(--primary); color: var(--primary); }
.btn-sm { padding: 6px 12px; font-size: 0.8rem; }
.modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center; padding: 20px; }
.modal-overlay.active { display: flex; }
.modal-content { background: var(--white); border-radius: 16px; padding: 30px; max-width: 650px; width: 100%; max-height: 90vh; overflow-y: auto; }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--light); }
.modal-header h5 { font-weight: 700; color: var(--primary); margin: 0; }
.close-modal { background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--gray-600); }
.close-modal:hover { color: var(--danger); }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; font-weight: 600; color: var(--dark); margin-bottom: 8px; font-size: 0.9rem; }
.form-control { width: 100%; padding: 12px 15px; border: 2px solid var(--border-color); border-radius: 10px; font-size: 14px; font-family: 'Open Sans', sans-serif; }
.form-control:focus { outline: none; border-color: var(--primary); }
.form-control[readonly] { background: var(--light); color: var(--gray-600); }
textarea.form-control { min-height: 120px; resize: vertical; }
.conversation-view { max-height: 400px; overflow-y: auto; padding: 15px; background: var(--light); border-radius: 10px; margin-bottom: 20px; }
.msg-bubble { padding: 12px 16px; border-radius: 12px; margin-bottom: 10px; max-width: 80%; font-size: 0.9rem; line-height: 1.5; }
.msg-bubble.customer { background: white; border: 1px solid var(--border-color); margin-right: auto; border-bottom-left-radius: 4px; }
.msg-bubble.staff { background: var(--primary); color: white; margin-left: auto; border-bottom-right-radius: 4px; }
.msg-bubble .msg-sender { font-weight: 700; font-size: 0.75rem; margin-bottom: 4px; display: block; }
.msg-bubble .msg-time-small { font-size: 0.7rem; opacity: 0.7; margin-top: 4px; display: block; }
.empty-state { text-align: center; padding: 60px 20px; color: var(--gray-600); }
.empty-state i { font-size: 4rem; margin-bottom: 15px; color: var(--border-color); }
.empty-state h5 { color: var(--dark); margin-bottom: 8px; }
@media (max-width: 992px) {
    .sidebar { transform: translateX(-100%); }
    .sidebar.active { transform: translateX(0); }
    .topbar { left: 0; padding-left: 60px; }
    .main-content { margin-left: 0; }
    .sidebar-toggle { display: flex; }
}
@media (max-width: 768px) {
    .stat-cards { grid-template-columns: 1fr; }
    .topbar { padding: 0 15px; }
    .main-content { padding: calc(var(--topbar-height) + 20px) 15px 15px; }
    .modal-content { padding: 20px; }
    .message-card { flex-direction: column; align-items: flex-start; }
    .msg-actions { width: 100%; }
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
        <a href="staff-recipes.php" class="menu-item"><i class='bx bx-book'></i><span>Recipes</span></a>
        <a href="staff-analytics.php" class="menu-item"><i class='bx bxs-data'></i><span>Sales Analytics</span></a>
        <a href="staff-messages.php" class="menu-item active">
            <i class='bx bx-envelope'></i><span>Messages</span>
            <?php if($unread_count > 0): ?>
            <span style="background: var(--danger); color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.7rem; margin-left: auto;"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>
        <div class="sidebar-divider"></div>
        <a href="index.php" class="menu-item"><i class='bx bx-home'></i><span>Go to Homepage</span></a>
    </div>
</nav>
<div class="topbar">
    <div class="topbar-title">
        <h4>Customer Messages</h4>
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
            <div>
                <div class="stat-value"><?php echo $total_threads; ?></div>
                <div class="stat-label">Total Threads</div>
            </div>
            <div class="stat-icon icon-blue"><i class="fas fa-folder-open"></i></div>
        </div>
        <div class="stat-card">
            <div>
                <div class="stat-value"><?php echo $unread_count; ?></div>
                <div class="stat-label">Unread Messages</div>
            </div>
            <div class="stat-icon icon-orange"><i class="fas fa-envelope-open-text"></i></div>
        </div>
        <div class="stat-card">
            <div>
                <div class="stat-value"><?php echo $replied_count; ?></div>
                <div class="stat-label">Replied Threads</div>
            </div>
            <div class="stat-icon icon-green"><i class="fas fa-reply-all"></i></div>
        </div>
    </div>
    <div class="content-card">
        <div class="card-header-custom">
            <h5><i class="fas fa-inbox" style="color: var(--primary);"></i> Customer Conversations Inbox</h5>
        </div>
        <?php if($success_message): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i><span><?php echo $success_message; ?></span></div>
        <?php endif; ?>
        <?php if($error_message): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i><span><?php echo $error_message; ?></span></div>
        <?php endif; ?>
        <div class="message-list">
            <?php if(!$result || mysqli_num_rows($result) == 0): ?>
            <div class="empty-state">
                <i class="fas fa-comment-slash"></i>
                <h5>Inbox is clean</h5>
                <p>No customer inquiries found.</p>
            </div>
            <?php else: ?>
            <?php while ($row = mysqli_fetch_assoc($result)): ?>
            <div class="message-card <?php echo $row['unread_messages'] > 0 ? 'has-unread' : ''; ?>">
                <div class="msg-meta">
                    <div class="msg-customer-line">
                        <span class="msg-customer-name"><?php echo htmlspecialchars($row['name_cust'] ?? 'Unknown Customer'); ?></span>
                        <?php if ($row['unread_messages'] > 0): ?>
                        <span class="msg-unread-badge"><?php echo $row['unread_messages']; ?> NEW</span>
                        <?php endif; ?>
                        <?php if ($row['has_reply'] > 0): ?>
                        <span style="background: var(--success); color: white; font-size: 0.7rem; padding: 2px 8px; border-radius: 10px; font-weight: 700;"><i class="fas fa-check"></i> REPLIED</span>
                        <?php endif; ?>
                    </div>
                    <div class="msg-email"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($row['email_cust'] ?? ''); ?></div>
                    <div class="msg-subject">Topic: "<?php echo htmlspecialchars($row['subject']); ?>"</div>
                    <div class="msg-time"><i class="far fa-clock"></i> <?php echo date('d M Y, h:i A', strtotime($row['latest_time'])); ?></div>
                </div>
                <div class="msg-actions">
                    <a href="?view_cid=<?php echo urlencode($row['id_cust']); ?>&view_sub=<?php echo urlencode($row['subject']); ?>" class="btn btn-info btn-sm">
                        <i class="fas fa-eye"></i> View
                    </a>
                    <button class="btn btn-primary btn-sm" onclick="openReplyModal('<?php echo htmlspecialchars($row['id_cust'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($row['name_cust'] ?? '', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($row['email_cust'] ?? '', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($row['subject'], ENT_QUOTES); ?>')">
                        <i class="fas fa-reply"></i> Reply
                    </button>
                    <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this conversation?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id_cust" value="<?php echo htmlspecialchars($row['id_cust']); ?>">
                        <input type="hidden" name="subject" value="<?php echo htmlspecialchars($row['subject']); ?>">
                        <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Delete</button>
                    </form>
                </div>
            </div>
            <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="modal-overlay" id="replyModal">
    <div class="modal-content">
        <div class="modal-header">
            <h5><i class="fas fa-paper-plane"></i> Compose Reply</h5>
            <button class="close-modal" onclick="closeReplyModal()">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="id_cust" id="modalCustId">
            <input type="hidden" name="subject" id="modalSubjectHidden">
            <div class="form-group">
                <label>To Customer:</label>
                <input type="text" id="modalCustName" class="form-control" readonly>
            </div>
            <div class="form-group">
                <label>Customer Email:</label>
                <input type="email" id="modalCustEmail" class="form-control" readonly>
            </div>
            <div class="form-group">
                <label>Inquiry Topic:</label>
                <input type="text" id="modalSubject" class="form-control" readonly>
            </div>
            <div class="form-group">
                <label>Your Response:</label>
                <textarea name="reply_message" class="form-control" placeholder="Type clear, professional response here..." required></textarea>
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary" style="flex: 1;"><i class="fas fa-share"></i> Send Reply</button>
                <button type="button" class="btn btn-secondary" onclick="closeReplyModal()"><i class="fas fa-times"></i> Cancel</button>
            </div>
        </form>
    </div>
</div>
<?php if (!empty($view_messages)): ?>
<div class="modal-overlay active" id="viewModal">
    <div class="modal-content">
        <div class="modal-header">
            <h5><i class="fas fa-comments"></i> Conversation Thread</h5>
            <a href="staff-messages.php" class="close-modal">&times;</a>
        </div>
        <div style="margin-bottom: 15px;">
            <p><strong>Customer:</strong> <?php echo htmlspecialchars($view_messages[0]['name_cust'] ?? 'Unknown'); ?></p>
            <p><strong>Email:</strong> <?php echo htmlspecialchars($view_messages[0]['email_cust'] ?? ''); ?></p>
            <p><strong>Topic:</strong> <?php echo htmlspecialchars($view_messages[0]['subject']); ?></p>
        </div>
        <div class="conversation-view">
            <?php foreach ($view_messages as $m): ?>
            <div class="msg-bubble <?php echo $m['sender_type']; ?>">
                <span class="msg-sender"><?php echo $m['sender_type'] === 'staff' ? '‍💼 Staff' : ' ' . htmlspecialchars($m['name_cust'] ?? 'Customer'); ?></span>
                <?php echo nl2br(htmlspecialchars($m['message'])); ?>
                <span class="msg-time-small"><?php echo date('d M Y, h:i A', strtotime($m['created_at'])); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="display: flex; gap: 10px;">
            <button class="btn btn-primary" style="flex: 1;" onclick="closeViewAndOpenReply('<?php echo htmlspecialchars($view_messages[0]['id_cust'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($view_messages[0]['name_cust'] ?? '', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($view_messages[0]['email_cust'] ?? '', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($view_messages[0]['subject'], ENT_QUOTES); ?>')">
                <i class="fas fa-reply"></i> Reply Now
            </button>
            <a href="staff-messages.php" class="btn btn-secondary"><i class="fas fa-times"></i> Close</a>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
document.getElementById('sidebarToggle')?.addEventListener('click', function() {
    document.getElementById('sidebar').classList.toggle('active');
});
document.querySelectorAll('.menu-item').forEach(item => {
    item.addEventListener('click', function(e) {
        document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
        this.classList.add('active');
        if (window.innerWidth <= 992) document.getElementById('sidebar').classList.remove('active');
    });
});
document.getElementById('userProfile')?.addEventListener('click', function() {
    window.location.href = 'my-account.php';
});
document.addEventListener('click', function(e) {
    const sidebar = document.getElementById('sidebar');
    const toggle = document.getElementById('sidebarToggle');
    if (window.innerWidth <= 992 && sidebar.classList.contains('active')) {
        if (!sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('active');
    }
});
function openReplyModal(id, name, email, subject) {
    document.getElementById('modalCustId').value = id;
    document.getElementById('modalCustName').value = name;
    document.getElementById('modalCustEmail').value = email;
    document.getElementById('modalSubject').value = subject;
    document.getElementById('modalSubjectHidden').value = subject;
    document.getElementById('replyModal').classList.add('active');
}
function closeReplyModal() { document.getElementById('replyModal').classList.remove('active'); }
function closeViewAndOpenReply(id, name, email, subject) {
    const viewModal = document.getElementById('viewModal');
    if (viewModal) viewModal.classList.remove('active');
    openReplyModal(id, name, email, subject);
}
document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this && this.id !== 'viewModal') this.classList.remove('active');
    });
});
</script>
</body>
</html>