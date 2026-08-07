<?php
session_start();
include("basic/db_connect.php");

// Ambil data sesi jika pengguna sudah log masuk (untuk auto-fill borang)
$user_id = $_SESSION['id_cust'] ?? $_SESSION['id'] ?? $_SESSION['user_id'] ?? 0;
$user_name = $_SESSION['name_cust'] ?? $_SESSION['name'] ?? '';
$user_email = $_SESSION['email_cust'] ?? $_SESSION['email'] ?? '';

// ============================================================================
// 🛠️ API ENDPOINT: MENGENDALIKAN PENGHANTARAN MESEJ VIA AJAX
// ============================================================================
if (isset($_GET['action']) && $_GET['action'] === 'submit_contact') {
    header('Content-Type: application/json');
    
    // 🔒 DOUBLE CHECK: Halang akses API jika user belum login (Security)
    if ($user_id == 0) {
        echo json_encode(['status' => 'login_required', 'message' => 'Sila log masuk terlebih dahulu untuk menghantar mesej.']);
        exit();
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c_id = mysqli_real_escape_string($conn, $user_id);
        $subject = mysqli_real_escape_string($conn, $_POST['subject']);
        $message = mysqli_real_escape_string($conn, $_POST['message']);
        
        if (!empty($subject) && !empty($message)) {
            // ✅ BETUL: Jangan masukkan name_cust & email_cust - table messages takde column ni
            $insert = "INSERT INTO messages (id_cust, subject, message, sender_type, is_read, created_at)
                      VALUES ('$c_id', '$subject', '$message', 'customer', 0, NOW())";
            
            if (mysqli_query($conn, $insert)) {
                echo json_encode(['status' => 'success', 'message' => 'Your message has been delivered to Grocele Support Group!']);
            } else {
                echo json_encode(['status' => 'error', 'message' => mysqli_error($conn)]);
            }
        } else {
            echo json_encode(['status' => 'empty', 'message' => 'Please fill in all the required fields.']);
        }
    }
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Contact Us - Grocele</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --grocele-green: #28a745;
            --grocele-hover-green: #218838;
            --grocele-deep-green: #143b1c;
            --grocele-light-green: #eafaf1;
            --border-color: #cbd5e1;
            --text-muted: #a3b899;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background: #f4f9f5;
            margin: 0;
            padding: 30px 20px;
            color: #334155;
        }

        .contact-container {
            max-width: 1000px;
            margin: 0 auto;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(20, 59, 28, 0.08);
            border: 1px solid #e2e8f0;
            overflow: hidden;
            display: flex;
            flex-wrap: wrap;
        }

        .contact-info-panel {
            flex: 1;
            min-width: 300px;
            background: var(--grocele-deep-green);
            color: #fff;
            padding: 40px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .info-header h2 { margin: 0 0 10px 0; font-size: 1.8rem; font-weight: 700; color: #fff; }
        .info-header p { margin: 0; color: #cbd5e1; font-size: 0.9rem; line-height: 1.5; }
        
        .info-details { margin: 40px 0; display: flex; flex-direction: column; gap: 25px; }
        .info-item { display: flex; align-items: center; gap: 15px; }
        .info-icon {
            width: 40px; height: 40px; background: rgba(255, 255, 255, 0.1);
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            color: #5cd67a; font-size: 1.1rem;
        }
        .info-text p { margin: 0; font-size: 0.85rem; }
        .info-text p.title { font-weight: 600; color: #f1f5f9; font-size: 0.95rem; }
        .info-text p.desc { color: #cbd5e1; }

        .contact-form-panel {
            flex: 1.5;
            min-width: 350px;
            padding: 40px;
            background: #fff;
        }

        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block; font-weight: 600; font-size: 0.85rem;
            color: #334155; margin-bottom: 8px;
        }
        .form-control {
            width: 100%; padding: 12px 15px; border: 1px solid var(--border-color);
            border-radius: 8px; box-sizing: border-box; font-family: inherit; font-size: 0.9rem;
            color: #334155; transition: all 0.2s;
            background-color: #fafdfb;
        }
        .form-control:focus {
            outline: none; border-color: var(--grocele-green);
            box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.15);
            background-color: #fff;
        }
        textarea.form-control { resize: none; }

        .top-navigation {
            max-width: 1000px; margin: 0 auto 20px auto; display: flex; justify-content: flex-start;
        }
        .btn-back {
            text-decoration: none; background: #fff; color: var(--grocele-green);
            padding: 10px 20px; border-radius: 8px; border: 1px solid rgba(40, 167, 69, 0.3);
            font-size: 0.9rem; font-weight: 600; display: inline-flex; align-items: center;
            gap: 8px; transition: all 0.2s; box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        .btn-back:hover { background: var(--grocele-green); color: white; border-color: var(--grocele-green); }

        .button-group {
            display: flex; gap: 15px; margin-top: 30px; align-items: center;
        }
        .btn-submit {
            flex: 1; background: var(--grocele-green); color: white; border: none;
            padding: 14px 20px; border-radius: 8px; font-weight: 600; font-size: 0.95rem;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
            gap: 8px; transition: background 0.2s, transform 0.1s;
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.15);
        }
        .btn-submit:hover { background: var(--grocele-hover-green); }
        .btn-submit:active { transform: scale(0.98); }

        .btn-view-msg {
            flex: 1; text-decoration: none; background: transparent; color: var(--grocele-green);
            border: 2px solid var(--grocele-green); padding: 12px 20px; border-radius: 8px;
            font-weight: 600; font-size: 0.95rem; display: inline-flex; align-items: center;
            justify-content: center; gap: 8px; transition: all 0.2s; box-sizing: border-box;
        }
        .btn-view-msg:hover { background: var(--grocele-light-green); }

        .swal2-styled.swal2-confirm { background-color: var(--grocele-green) !important; }
    </style>
</head>
<body>

<div class="top-navigation">
    <a href="index.php" class="btn-back">
        <i class="fas fa-arrow-left"></i> Back to Home
    </a>
</div>

<div class="contact-container">
    
    <div class="contact-info-panel">
        <div class="info-header">
            <h2>Contact Us</h2>
            <p>Have questions about your organic grocery orders or stock availability? Get in touch with us!</p>
        </div>

        <div class="info-details">
            <div class="info-item">
                <div class="info-icon"><i class="fas fa-map-marker-alt"></i></div>
                <div class="info-text">
                    <p class="title">Our HQ Location</p>
                    <p class="desc">Kuala Lumpur, Malaysia</p>
                </div>
            </div>
            <div class="info-item">
                <div class="info-icon"><i class="fas fa-envelope"></i></div>
                <div class="info-text">
                    <p class="title">Email Support</p>
                    <p class="desc">support@grocele.com</p>
                </div>
            </div>
            <div class="info-item">
                <div class="info-icon"><i class="fas fa-clock"></i></div>
                <div class="info-text">
                    <p class="title">Operating Hours</p>
                    <p class="desc">Mon - Sun : 8:00 AM - 10:00 PM</p>
                </div>
            </div>
        </div>

        <div style="font-size: 0.75rem; color: #8cb896; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 15px;">
            <i class="fas fa-leaf" style="color:#5cd67a"></i> © 2026 Grocele Organic Hub.
        </div>
    </div>

    <div class="contact-form-panel">
        <form id="contactUsForm">
            
            <div class="form-group">
                <label><i class="fas fa-user" style="color:var(--grocele-green)"></i> Full Name</label>
                <input type="text" name="name" class="form-control" placeholder="Enter your full name" value="<?php echo htmlspecialchars($user_name); ?>" required>
            </div>

            <div class="form-group">
                <label><i class="fas fa-envelope" style="color:var(--grocele-green)"></i> Email Address</label>
                <input type="email" name="email" class="form-control" placeholder="example@email.com" value="<?php echo htmlspecialchars($user_email); ?>" required>
            </div>

            <div class="form-group">
                <label><i class="fas fa-tags" style="color:var(--grocele-green)"></i> Subject Topic</label>
                <select name="subject" class="form-control" style="height: 48px;" required>
                    <option value="" disabled selected>-- Choose what you want to inquire --</option>
                    <option value="Delivery Issue">🚚 Delivery Issue / Delay</option>
                    <option value="Damaged Item on Delivery">🍎 Damaged Item / Rotten Produce</option>
                    <option value="Missing Refund">💳 Missing Refund / Payment Failure</option>
                    <option value="General Feedback">💬 General Feedback & Suggestions</option>
                </select>
            </div>

            <div class="form-group">
                <label><i class="fas fa-comment-alt" style="color:var(--grocele-green)"></i> Message</label>
                <textarea name="message" class="form-control" rows="5" placeholder="Type your inquiry or message here completely..." required></textarea>
            </div>

            <div class="button-group">
                <button type="submit" class="btn-submit">
                    <i class="fas fa-paper-plane"></i> Send Message
                </button>
                <a href="my-messages.php" class="btn-view-msg">
                    <i class="fas fa-inbox"></i> View My Messages
                </a>
            </div>

        </form>
    </div>

</div>

<script>
// 🔒 Check login status dari PHP session
const isLoggedIn = <?php echo $user_id > 0 ? 'true' : 'false'; ?>;

document.getElementById('contactUsForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    // 🔒 CHECK: Jika user belum login, keluar popup warning
    if (!isLoggedIn) {
        Swal.fire({
            icon: 'warning',
            title: 'Login Required!',
            text: 'You need to login first before you can send a message.',
            confirmButtonText: 'Go to Login',
            showCancelButton: true,
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#6c757d'
        }).then((result) => {
            if (result.isConfirmed) {
                // ⚠️ TUKAR 'login.php' KEPADA NAMA FILE LOGIN ANDA
                window.location.href = 'login.php?redirect=contact.php';
            }
        });
        return; // Hentikan proses submission
    }
    
    // ✅ Jika dah login, teruskan proses AJAX
    let formData = new FormData(this);

    fetch('contact.php?action=submit_contact', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if(data.status === 'success') {
            document.querySelector('textarea[name="message"]').value = "";
            document.querySelector('select[name="subject"]').selectedIndex = 0;

            Swal.fire({
                icon: 'success',
                title: 'Message Sent Successfully!',
                text: data.message,
                confirmButtonText: 'Awesome!',
                customClass: { confirmButton: 'swal2-confirm' }
            });
        } else if (data.status === 'login_required') {
            // Double check dari backend
            Swal.fire({
                icon: 'warning',
                title: 'Login Required!',
                text: 'Sila log masuk terlebih dahulu.',
                confirmButtonText: 'Go to Login',
                confirmButtonColor: '#28a745'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'login.php?redirect=contact.php';
                }
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Submission Failed',
                text: data.message
            });
        }
    })
    .catch(err => {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Something went wrong. Please check your system connection.'
        });
    });
});
</script>

</body>
</html>