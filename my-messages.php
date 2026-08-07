<?php
session_start();

// ✅ FIXED: Direct connection (tak rely pada include file)
$host = "localhost";
$username = "root";
$password = "";
$dbname = "grocele";
$conn = mysqli_connect($host, $username, $password, $dbname);
if (!$conn) { die("Connection failed: " . mysqli_connect_error()); }
mysqli_set_charset($conn, "utf8mb4");

if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    header("Location: login.php?redirect=my-messages.php");
    exit();
}

$user_id = $_SESSION['id_cust'] ?? $_SESSION['id'] ?? $_SESSION['user_id'] ?? '';
$user_name = $_SESSION['name_cust'] ?? $_SESSION['name'] ?? 'Customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    $user_id_safe = mysqli_real_escape_string($conn, $user_id);

    mysqli_query($conn, "DELETE FROM messages WHERE id_cust = '$user_id_safe' AND subject = '$subject'");
    header("Location: my-messages.php?deleted=1");
    exit();
}

$user_id_safe = mysqli_real_escape_string($conn, $user_id);

// ✅ Check table wujud dulu
$table_check = mysqli_query($conn, "SHOW TABLES LIKE 'messages'");
$table_exists = ($table_check && mysqli_num_rows($table_check) > 0);

$total_threads = 0;
$unread_total = 0;
$result = false;
$view_messages = [];

if ($table_exists) {
    // Update is_read untuk staff messages
    mysqli_query($conn, "UPDATE messages SET is_read = 1 WHERE id_cust = '$user_id_safe' AND sender_type = 'staff'");

    $query = "SELECT subject,
              MAX(created_at) as latest_time,
              SUM(CASE WHEN is_read = 0 AND sender_type = 'staff' THEN 1 ELSE 0 END) as unread_count,
              SUM(CASE WHEN sender_type = 'staff' THEN 1 ELSE 0 END) as has_reply,
              MIN(created_at) as first_time
              FROM messages
              WHERE id_cust = '$user_id_safe'
              GROUP BY subject
              ORDER BY latest_time DESC";

    $result = mysqli_query($conn, $query);

    if (isset($_GET['view_sub'])) {
        $view_sub = mysqli_real_escape_string($conn, $_GET['view_sub']);

        $msg_q = mysqli_query($conn, "SELECT * FROM messages WHERE id_cust = '$user_id_safe' AND subject = '$view_sub' ORDER BY created_at ASC");

        if ($msg_q) {
            while ($m = mysqli_fetch_assoc($msg_q)) {
                $view_messages[] = $m;
            }
            mysqli_query($conn, "UPDATE messages SET is_read = 1 WHERE id_cust = '$user_id_safe' AND subject = '$view_sub' AND sender_type = 'staff'");
        }
    }

    if ($result) $total_threads = mysqli_num_rows($result);

    $unread_q = mysqli_query($conn, "SELECT COUNT(*) as c FROM messages WHERE id_cust = '$user_id_safe' AND is_read = 0 AND sender_type = 'staff'");
    if ($unread_q) $unread_total = mysqli_fetch_assoc($unread_q)['c'] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Messages - Grocele</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :root {
            --grocele-green: #7cb342; --grocele-hover-green: #689f38; --grocele-deep-green: #558b2f;
            --grocele-light-green: #f1f8e9; --border-color: #cbd5e1; --text-muted: #a3b899;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Poppins', sans-serif; background: #f4f9f5; color: #334155; min-height: 100vh; padding: 30px 20px; }
        .top-navigation { max-width: 1100px; margin: 0 auto 20px auto; display: flex; justify-content: flex-start; gap: 10px; }
        .btn-back { text-decoration: none; background: #fff; color: var(--grocele-green); padding: 10px 20px; border-radius: 8px; border: 1px solid rgba(40, 167, 69, 0.3); font-size: 0.9rem; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; }
        .btn-back:hover { background: var(--grocele-green); color: white; }
        .container { max-width: 1100px; margin: 0 auto; }
        .page-header { background: var(--grocele-deep-green); color: white; padding: 30px 40px; border-radius: 16px 16px 0 0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .page-header h1 { font-size: 1.8rem; font-weight: 700; }
        .page-header p { opacity: 0.85; font-size: 0.9rem; margin-top: 4px; }
        .header-stats { display: flex; gap: 15px; }
        .header-stat { background: rgba(124, 179, 66, 0.3); padding: 10px 20px; border-radius: 10px; text-align: center; border: 1px solid rgba(124, 179, 66, 0.5); }
        .header-stat .num { font-size: 1.5rem; font-weight: 700; display: block; }
        .header-stat .lbl { font-size: 0.75rem; opacity: 0.85; }
        .content-box { background: white; padding: 30px 40px; border-radius: 0 0 16px 16px; box-shadow: 0 10px 30px rgba(20, 59, 28, 0.08); border: 1px solid #e2e8f0; border-top: none; }
        .section-title { font-size: 1.1rem; font-weight: 700; color: #7cb342; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; padding-bottom: 10px; border-bottom: 2px solid #f1f8e9; }
        .message-list { display: flex; flex-direction: column; gap: 12px; }
        .message-card { background: white; border: 1px solid var(--border-color); border-radius: 12px; padding: 18px 20px; display: flex; justify-content: space-between; align-items: center; transition: all 0.2s; gap: 15px; flex-wrap: wrap; }
        .message-card:hover { border-color: var(--grocele-green); box-shadow: 0 4px 12px rgba(40,167,69,0.1); transform: translateY(-2px); }
        .message-card.has-unread { border-left: 4px solid var(--grocele-green); background: var(--grocele-light-green); }
        .msg-info { flex: 1; min-width: 250px; }
        .msg-subject-line { display: flex; align-items: center; gap: 10px; margin-bottom: 4px; flex-wrap: wrap; }
        .msg-subject { font-weight: 700; color: var(--grocele-deep-green); font-size: 1rem; }
        .badge-new { background: var(--grocele-green); color: white; font-size: 0.7rem; padding: 2px 8px; border-radius: 10px; font-weight: 700; }
        .badge-replied { background: #7cb342; color: white; font-size: 0.7rem; padding: 2px 8px; border-radius: 10px; font-weight: 700; }
        .msg-time { font-size: 0.8rem; color: var(--text-muted); margin-top: 4px; }
        .msg-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { padding: 8px 16px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; transition: all 0.2s; }
        .btn-view { background: var(--grocele-green); color: white; }
        .btn-view:hover { background: var(--grocele-hover-green); }
        .btn-delete { background: #fee2e2; color: #ef4444; }
        .btn-delete:hover { background: #fecaca; }
        .btn-new { background: #7cb342; color: white; padding: 10px 20px; }
        .btn-new:hover { background: #689f38; }
        .empty-state { text-align: center; padding: 60px 20px; color: var(--text-muted); }
        .empty-state i { font-size: 4rem; margin-bottom: 15px; color: var(--border-color); display: block; }
        .empty-state h3 { color: #7cb342; margin-bottom: 8px; }
        .conversation-box { background: #f1f8e9; border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; margin-bottom: 20px; max-height: 500px; overflow-y: auto; }
        .msg-bubble { padding: 12px 16px; border-radius: 12px; margin-bottom: 12px; max-width: 80%; font-size: 0.9rem; line-height: 1.6; }
        .msg-bubble.customer { background: white; border: 1px solid var(--border-color); margin-right: auto; border-bottom-left-radius: 4px; }
        .msg-bubble.staff { background: var(--grocele-deep-green); color: white; margin-left: auto; border-bottom-right-radius: 4px; }
        .msg-bubble .sender { font-weight: 700; font-size: 0.75rem; display: block; margin-bottom: 4px; }
        .msg-bubble .time { font-size: 0.7rem; opacity: 0.7; margin-top: 6px; display: block; }
        @media (max-width: 768px) {
            .page-header { padding: 20px; flex-direction: column; align-items: flex-start; }
            .content-box { padding: 20px; }
            .message-card { flex-direction: column; align-items: flex-start; }
            .msg-actions { width: 100%; }
        }
    </style>
</head>
<body>
    <div class="top-navigation">
        <a href="index.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Home</a>
        <a href="contact.php" class="btn-back" style="background: var(--grocele-green); color: white;"><i class="fas fa-plus"></i> New Message</a>
    </div>
    <div class="container">
        <div class="page-header">
            <div>
                <h1><i class="fas fa-inbox"></i> My Messages</h1>
                <p>Hello <?php echo htmlspecialchars($user_name); ?>, view your conversations with Grocele Support</p>
            </div>
            <div class="header-stats">
                <div class="header-stat">
                    <span class="num"><?php echo $total_threads; ?></span>
                    <span class="lbl">Total Threads</span>
                </div>
                <div class="header-stat">
                    <span class="num"><?php echo $unread_total; ?></span>
                    <span class="lbl">Unread Replies</span>
                </div>
            </div>
        </div>
        <div class="content-box">
            <?php if (isset($_GET['deleted'])): ?>
            <script>Swal.fire({icon:'success',title:'Deleted!',text:'Conversation deleted successfully.',confirmButtonColor:'#28a745'});</script>
            <?php endif; ?>
            <?php if (!empty($view_messages)): ?>
            <div class="section-title">
                <i class="fas fa-comments"></i>
                Conversation: <?php echo htmlspecialchars($view_messages[0]['subject']); ?>
            </div>
            <div class="conversation-box">
                <?php foreach ($view_messages as $m): ?>
                <div class="msg-bubble <?php echo $m['sender_type']; ?>">
                    <span class="sender"><?php echo $m['sender_type'] === 'staff' ? '👨‍💼 Grocele Support' : '👤 You'; ?></span>
                    <?php echo nl2br(htmlspecialchars($m['message'])); ?>
                    <span class="time"><?php echo date('d M Y, h:i A', strtotime($m['created_at'])); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <div style="display: flex; gap: 10px;">
                <a href="contact.php" class="btn btn-new"><i class="fas fa-reply"></i> Send Follow-up</a>
                <a href="my-messages.php" class="btn btn-view"><i class="fas fa-arrow-left"></i> Back to Inbox</a>
            </div>
            <hr style="margin: 30px 0; border: none; border-top: 2px solid var(--grocele-light-green);">
            <?php endif; ?>
            <div class="section-title">
                <i class="fas fa-list"></i>
                All Conversations
            </div>
            <div class="message-list">
                <?php if (!$table_exists || !$result || mysqli_num_rows($result) == 0): ?>
                <div class="empty-state">
                    <i class="fas fa-comment-slash"></i>
                    <h3>No messages yet</h3>
                    <p>You haven't contacted Grocele Support. Send us a message!</p>
                    <a href="contact.php" class="btn btn-new" style="margin-top: 20px;"><i class="fas fa-paper-plane"></i> Send First Message</a>
                </div>
                <?php else: ?>
                <?php while ($row = mysqli_fetch_assoc($result)): ?>
                <div class="message-card <?php echo $row['unread_count'] > 0 ? 'has-unread' : ''; ?>">
                    <div class="msg-info">
                        <div class="msg-subject-line">
                            <span class="msg-subject"><?php echo htmlspecialchars($row['subject']); ?></span>
                            <?php if ($row['unread_count'] > 0): ?>
                            <span class="badge-new"><i class="fas fa-bell"></i> <?php echo $row['unread_count']; ?> NEW</span>
                            <?php endif; ?>
                            <?php if ($row['has_reply'] > 0): ?>
                            <span class="badge-replied"><i class="fas fa-check"></i> REPLIED</span>
                            <?php endif; ?>
                        </div>
                        <div class="msg-time">
                            <i class="far fa-clock"></i>
                            Last activity: <?php echo date('d M Y, h:i A', strtotime($row['latest_time'])); ?>
                        </div>
                    </div>
                    <div class="msg-actions">
                        <a href="?view_sub=<?php echo urlencode($row['subject']); ?>" class="btn btn-view">
                            <i class="fas fa-eye"></i> View
                        </a>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this conversation?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="subject" value="<?php echo htmlspecialchars($row['subject']); ?>">
                            <button type="submit" class="btn btn-delete"><i class="fas fa-trash"></i> Delete</button>
                        </form>
                    </div>
                </div>
                <?php endwhile; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>