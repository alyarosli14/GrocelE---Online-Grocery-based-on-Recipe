<?php
session_start();
include("basic/db_connect.php");

// Check if request is AJAX
$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// 1. SECURITY: Ensure the user is logged in
if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Not logged in']);
        exit();
    }
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$current_role = $_SESSION['role'];
$message = "";

// Helper function to get table and column names based on role
function getTableInfo($role) {
    if ($role === 'staff') {
        return ["staff_login", "id_staff", "name_staff", "email_staff", "pass_staff", "no_staff"];
    } else {
        return ["customer_login", "id_cust", "name_cust", "email_cust", "pass_cust", "no_cust"];
    }
}

list($current_table, $current_id_col, $current_name_col, $current_email_col, $current_pass_col, $current_phone_col) = getTableInfo($current_role);

// 2. FETCH DATA: Get current info from the database
$sql_select = "SELECT * FROM $current_table WHERE $current_id_col = ?";
$stmt_select = mysqli_prepare($conn, $sql_select);
mysqli_stmt_bind_param($stmt_select, "s", $user_id);
mysqli_stmt_execute($stmt_select);
$result = mysqli_stmt_get_result($stmt_select);
$user_data = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt_select);

if (!$user_data) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// 3. PROCESS FORM: Handle updates
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $new_name = trim($_POST['name']);
    $new_email = trim($_POST['email']);
    $new_phone = trim($_POST['phone']);
    $new_pass = trim($_POST['password']);
    
    $success = false;
    $response_msg = "";
    
    // VALIDATION
    if (empty($new_name) || empty($new_email)) {
        $response_msg = "Name and Email cannot be empty!";
    } elseif (strpos($new_email, '@') === false) {
        $response_msg = "Email must contain '@' symbol!";
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $response_msg = "Invalid email format!";
    } elseif (!empty($new_phone) && strpos($new_phone, '-') === false) {
        $response_msg = "Phone number must contain '-' (e.g., 019-1234567)!";
    } elseif (!empty($new_phone) && !preg_match('/^[0-9]{2,3}-[0-9]{6,8}$/', $new_phone)) {
        $response_msg = "Invalid phone format! Use format: 019-1234567";
    } else {
        // Hash password kalau user isi password baru
        if (!empty($new_pass)) {
            $final_pass = password_hash($new_pass, PASSWORD_DEFAULT);
            $update_sql = "UPDATE $current_table SET $current_name_col=?, $current_email_col=?, $current_phone_col=?, $current_pass_col=? WHERE $current_id_col=?";
            $stmt_update = mysqli_prepare($conn, $update_sql);
            mysqli_stmt_bind_param($stmt_update, "sssss", $new_name, $new_email, $new_phone, $final_pass, $user_id);
        } else {
            // Kalau tak isi password baru, update tanpa tukar password
            $update_sql = "UPDATE $current_table SET $current_name_col=?, $current_email_col=?, $current_phone_col=? WHERE $current_id_col=?";
            $stmt_update = mysqli_prepare($conn, $update_sql);
            mysqli_stmt_bind_param($stmt_update, "ssss", $new_name, $new_email, $new_phone, $user_id);
        }
        
        if (mysqli_stmt_execute($stmt_update)) {
            $success = true;
            $response_msg = "Account updated successfully!";
            $_SESSION['name'] = $new_name;
            $_SESSION['email'] = $new_email;
        } else {
            $response_msg = "Database Error: " . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt_update);
    }
    
    // If AJAX, return JSON and stop
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => $success ? 'success' : 'error', 'message' => $response_msg]);
        exit();
    }
    
    // If normal form submit, set $message for HTML display
    if ($success) {
        $message = "<div class='alert alert-success'>$response_msg</div>";
    } else {
        $message = "<div class='alert alert-danger'>$response_msg</div>";
    }
    
    // Refresh data for the form display
    $sql_select = "SELECT * FROM $current_table WHERE $current_id_col = ?";
    $stmt_select = mysqli_prepare($conn, $sql_select);
    mysqli_stmt_bind_param($stmt_select, "s", $user_id);
    mysqli_stmt_execute($stmt_select);
    $result = mysqli_stmt_get_result($stmt_select);
    $user_data = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt_select);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account - GrocelE'</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.4.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background-color: #f8fafc; font-family: 'Poppins', sans-serif; }
        .account-card {
            max-width: 600px;
            margin: 50px auto;
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(78, 166, 133, 0.15);
        }
        .card-header {
            background: linear-gradient(135deg, #4EA685, #57B894);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px;
            text-align: center;
        }
        .form-control:focus, .form-select:focus {
            border-color: #4EA685;
            box-shadow: 0 0 0 0.2rem rgba(78, 166, 133, 0.25);
        }
        .btn-save {
            background: linear-gradient(135deg, #4EA685, #57B894);
            border: none;
            color: white;
            padding: 10px;
            font-weight: 600;
        }
        .btn-save:hover { background: linear-gradient(135deg, #3d8a6d, #4a9e7e); color: white; }
        .input-error {
            border-color: #ef4444 !important;
            animation: shake 0.3s ease;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        
        /* NEW: Password Requirements Box */
        .password-requirements {
            background-color: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
            margin-bottom: 15px;
        }
        .password-requirements h6 {
            color: #495057;
            font-size: 14px;
            margin-bottom: 10px;
            font-weight: 600;
        }
        .requirement-item {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            font-size: 13px;
            color: #6c757d;
        }
        .requirement-item:last-child {
            margin-bottom: 0;
        }
        .requirement-icon {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            border: 2px solid #dee2e6;
            margin-right: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            transition: all 0.3s ease;
        }
        .requirement-item.valid .requirement-icon {
            background-color: #22c55e;
            border-color: #22c55e;
            color: white;
        }
        .requirement-item.valid {
            color: #22c55e;
        }
        
        /* NEW: Back to Dashboard Button */
        .btn-back-dashboard {
            background-color: #6c757d;
            color: white;
            border: none;
        }
        .btn-back-dashboard:hover {
            background-color: #5a6268;
            color: white;
        }
        
        /* NEW: Password match/mismatch styling */
        .password-match {
            border-color: #22c55e !important;
        }
        .password-mismatch {
            border-color: #ef4444 !important;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-light bg-white shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php" style="color: #4EA685; font-size: 1.8rem;">GrocelE'</a>
            <a href="index.php" class="btn btn-outline-secondary btn-sm">Back to Home</a>
        </div>
    </nav>
    <div class="container">
        <div class="card account-card">
            <div class="card-header">
                <h4 class="mb-0"><i class="bi bi-person-circle me-2"></i>My Account Settings</h4>
                <small>Current Role: <?php echo ucfirst($current_role); ?></small>
            </div>
            <div class="card-body p-4">
                <?php echo $message; ?>
                <form method="POST" action="my-account.php" id="accountForm">
					<input type="hidden" name="role" value="<?php echo $current_role; ?>">
                    <div class="mb-3">
                        <label for="name" class="form-label fw-semibold">
                            <i class="bi bi-person me-1"></i>Full Name
                        </label>
                        <input type="text" class="form-control" id="name" name="name"
                               value="<?php echo htmlspecialchars($user_data[$current_name_col] ?? ''); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">
                            <i class="bi bi-envelope me-1"></i>Email Address
                        </label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?php echo htmlspecialchars($user_data[$current_email_col] ?? ''); ?>"
                               required pattern="^[^@]+@[^@]+\.[^@]+$"
                               title="Email must contain '@' symbol">
                        <div class="form-text text-muted">
                            <i class="bi bi-info-circle me-1"></i>Must contain @ symbol (e.g., staff@gmail.com)
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label fw-semibold">
                            <i class="bi bi-telephone me-1"></i>Phone Number
                        </label>
                        <input type="tel" class="form-control" id="phone" name="phone"
                               value="<?php echo htmlspecialchars($user_data[$current_phone_col] ?? ''); ?>"
                               pattern="[0-9]{2,3}-[0-9]{6,8}"
                               placeholder="019-1234567"
                               title="Phone must contain '-' (e.g., 019-1234567)">
                        <div class="form-text text-muted">
                            <i class="bi bi-info-circle me-1"></i>Must contain - symbol (e.g., 019-1234567)
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">
                            <i class="bi bi-lock me-1"></i>New Password <span class="text-muted fw-normal">(Leave blank to keep current)</span>
                        </label>
                        <input type="password" class="form-control" id="password" name="password" minlength="8" placeholder="Minimum 8 characters">
                        
                        <!-- NEW: Password Requirements Box -->
                        <div class="password-requirements" id="passwordRequirements">
                            <h6><i class="bi bi-shield-check me-1"></i>Password Requirements:</h6>
                            <div class="requirement-item" id="req-length">
                                <div class="requirement-icon">○</div>
                                <span>At least 8 characters</span>
                            </div>
                            <div class="requirement-item" id="req-uppercase">
                                <div class="requirement-icon">○</div>
                                <span>At least 1 uppercase letter (A-Z)</span>
                            </div>
                            <div class="requirement-item" id="req-number">
                                <div class="requirement-icon">○</div>
                                <span>At least 1 number (0-9)</span>
                            </div>
                            <div class="requirement-item" id="req-special">
                                <div class="requirement-icon">○</div>
                                <span>At least 1 special character (!@#$%^&*)</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- NEW: Confirm Password Field -->
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label fw-semibold">
                            <i class="bi bi-lock-fill me-1"></i>Confirm New Password
                        </label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                               placeholder="Re-enter new password">
                        <div class="form-text" id="confirmPasswordHelp"></div>
                    </div>
                    
                    <div class="d-grid gap-2 mt-4">
                        <button type="submit" class="btn btn-save btn-lg">Save Changes</button>
                        <a href="index.php" class="btn btn-back-dashboard">
                            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
                        </a>
                        <a href="logout.php" class="btn btn-outline-danger">Logout</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Real-time validation untuk Email
        document.getElementById('email').addEventListener('input', function() {
            const email = this.value;
            if (email && !email.includes('@')) {
                this.classList.add('input-error');
            } else {
                this.classList.remove('input-error');
            }
        });
        
        // Real-time validation untuk Phone
        document.getElementById('phone').addEventListener('input', function() {
            const phone = this.value;
            if (phone && !phone.includes('-')) {
                this.classList.add('input-error');
            } else {
                this.classList.remove('input-error');
            }
        });
        
        // NEW: Real-time Password Validation
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            
            // Check length (at least 8 characters)
            const lengthReq = document.getElementById('req-length');
            if (password.length >= 8) {
                lengthReq.classList.add('valid');
                lengthReq.querySelector('.requirement-icon').innerHTML = '✓';
            } else {
                lengthReq.classList.remove('valid');
                lengthReq.querySelector('.requirement-icon').innerHTML = '○';
            }
            
            // Check uppercase (at least 1 uppercase letter)
            const uppercaseReq = document.getElementById('req-uppercase');
            if (/[A-Z]/.test(password)) {
                uppercaseReq.classList.add('valid');
                uppercaseReq.querySelector('.requirement-icon').innerHTML = '✓';
            } else {
                uppercaseReq.classList.remove('valid');
                uppercaseReq.querySelector('.requirement-icon').innerHTML = '○';
            }
            
            // Check number (at least 1 number)
            const numberReq = document.getElementById('req-number');
            if (/[0-9]/.test(password)) {
                numberReq.classList.add('valid');
                numberReq.querySelector('.requirement-icon').innerHTML = '✓';
            } else {
                numberReq.classList.remove('valid');
                numberReq.querySelector('.requirement-icon').innerHTML = '○';
            }
            
            // Check special character (at least 1 special character)
            const specialReq = document.getElementById('req-special');
            if (/[!@#$%^&*]/.test(password)) {
                specialReq.classList.add('valid');
                specialReq.querySelector('.requirement-icon').innerHTML = '✓';
            } else {
                specialReq.classList.remove('valid');
                specialReq.querySelector('.requirement-icon').innerHTML = '○';
            }
            
            // Validate confirm password if it has value
            const confirmPassword = document.getElementById('confirm_password').value;
            if (confirmPassword) {
                validateConfirmPassword(password, confirmPassword);
            }
        });
        
        // NEW: Confirm Password Validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            validateConfirmPassword(password, confirmPassword);
        });
        
        // NEW: Function to validate confirm password
        function validateConfirmPassword(password, confirmPassword) {
            const confirmField = document.getElementById('confirm_password');
            const confirmHelp = document.getElementById('confirmPasswordHelp');
            
            if (confirmPassword === '') {
                confirmField.classList.remove('password-match', 'password-mismatch');
                confirmHelp.textContent = '';
                confirmHelp.className = 'form-text';
            } else if (password === confirmPassword) {
                confirmField.classList.remove('password-mismatch');
                confirmField.classList.add('password-match');
                confirmHelp.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i>Passwords match!';
                confirmHelp.className = 'form-text text-success';
            } else {
                confirmField.classList.remove('password-match');
                confirmField.classList.add('password-mismatch');
                confirmHelp.innerHTML = '<i class="bi bi-x-circle-fill text-danger me-1"></i>Passwords do not match!';
                confirmHelp.className = 'form-text text-danger';
            }
        }
        
        // AUTO-SAVE VIA AJAX
        document.querySelectorAll('#name, #email, #phone').forEach(input => {
            input.addEventListener('change', function() {
                const roleSelect = document.getElementById('role');
                if (roleSelect && roleSelect.value !== '<?php echo $current_role; ?>') {
                    showNotice("Please click 'Save Changes' to switch roles.", false);
                    return;
                }
                
                // Validate before auto-save
                const email = document.getElementById('email').value;
                const phone = document.getElementById('phone').value;
                
                if (email && !email.includes('@')) {
                    showNotice("Email must contain '@' symbol!", false);
                    return;
                }
                if (phone && !phone.includes('-')) {
                    showNotice("Phone must contain '-' (e.g., 019-1234567)!", false);
                    return;
                }
                
                const formData = new FormData(document.getElementById('accountForm'));
                fetch('my-account.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(response => response.json())
                .then(data => {
                    showNotice(data.message, data.status === 'success');
                })
                .catch(error => {
                    showNotice("Auto-save failed!", false);
                });
            });
        });
        
        function showNotice(text, isSuccess) {
            let notice = document.getElementById('auto-save-notice');
            if (!notice) {
                notice = document.createElement('div');
                notice.id = 'auto-save-notice';
                notice.style.cssText = 'position:fixed;bottom:20px;right:20px;padding:12px 24px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,0.15);z-index:9999;transition:all 0.5s;font-weight:500;color:white;';
                document.body.appendChild(notice);
            }
            notice.textContent = text;
            notice.style.background = isSuccess ? '#22c55e' : '#ef4444';
            notice.style.opacity = '1';
            notice.style.transform = 'translateY(0)';
            
            clearTimeout(notice.timeout);
            notice.timeout = setTimeout(() => {
                notice.style.opacity = '0';
                notice.style.transform = 'translateY(20px)';
            }, 2500);
        }
    </script>
</body>
</html>