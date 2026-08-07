<?php
session_start();
include("basic/db_connect.php");
// redirect if already login
if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) {
header("Location: index.php");
exit();
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign Up - GrocelE'</title>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
:root {
--primary: #4EA685;
--primary-dark: #3d8a6d;
--primary-light: #e8f5f0;
--secondary: #57B894;
--dark: #2d3748;
--light: #f8fafc;
--white: #ffffff;
--lime: #84cc16;
--lime-dark: #65a30d;
--shadow: 0 10px 40px rgba(78, 166, 133, 0.25);
--shadow-hover: 0 20px 60px rgba(78, 166, 133, 0.35);
}
* { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
body {
display: flex;
justify-content: center;
align-items: center;
min-height: 100vh;
background: linear-gradient(135deg, #f0f9f4 0%, #e6f7ef 50%, #d4f1e4 100%);
overflow: hidden;
position: relative;
}
/*Animated Background Elements */
.bg-elements {
position: absolute;
width: 100%;
height: 100%;
pointer-events: none;
overflow: hidden;
z-index: 0;
}
.bg-element {
position: absolute;
font-size: 2rem;
opacity: 0.15;
animation: float 6s ease-in-out infinite;
}
.bg-element:nth-child(1) { top: 10%; left: 10%; animation-delay: 0s; font-size: 2.5rem; }
.bg-element:nth-child(2) { top: 20%; right: 15%; animation-delay: 1s; font-size: 2rem; }
.bg-element:nth-child(3) { bottom: 15%; left: 20%; animation-delay: 2s; font-size: 1.8rem; }
.bg-element:nth-child(4) { bottom: 25%; right: 10%; animation-delay: 0.5s; font-size: 2.2rem; }
.bg-element:nth-child(5) { top: 50%; left: 5%; animation-delay: 1.5s; font-size: 1.5rem; }
.bg-element:nth-child(6) { top: 40%; right: 25%; animation-delay: 2.5s; font-size: 2rem; }
@keyframes float {
0%, 100% { transform: translateY(0) rotate(0deg); }
50% { transform: translateY(-20px) rotate(5deg); }
}
/*  Pattern Overlay */
.pattern-overlay {
position: absolute;
width: 100%;
height: 100%;
background-image:
radial-gradient(circle at 20% 80%, rgba(78, 166, 133, 0.08) 0%, transparent 50%),
radial-gradient(circle at 80% 20%, rgba(87, 184, 148, 0.08) 0%, transparent 50%),
radial-gradient(circle at 50% 50%, rgba(78, 166, 133, 0.05) 0%, transparent 70%);
z-index: 0;
}
/* Main Container */
.container {
position: relative;
width: 100%;
max-width: 1000px;
height: 700px;
background: var(--white);
border-radius: 24px;
box-shadow: var(--shadow);
overflow: hidden;
display: flex;
z-index: 10;
animation: slideUp 0.6s ease-out;
}
@keyframes slideUp {
from { opacity: 0; transform: translateY(30px); }
to { opacity: 1; transform: translateY(0); }
}
/*  Left Side - Animated Image */
.image-section {
position: relative;
width: 50%;
height: 100%;
background: linear-gradient(135deg, var(--primary), var(--secondary)),
url('https://images.unsplash.com/photo-1588964895597-cfccd6e2dbf9?w=800&auto=format&fit=crop') center/cover;
display: flex;
flex-direction: column;
justify-content: center;
align-items: center;
text-align: center;
color: var(--white);
padding: 40px;
overflow: hidden;
}
.image-section::before {
content: '';
position: absolute;
top: -50%; left: -50%; width: 200%; height: 200%;
background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
animation: pulse 4s ease-in-out infinite;
}
@keyframes pulse {
0%, 100% { transform: scale(1); opacity: 0.5; }
50% { transform: scale(1.1); opacity: 0.8; }
}
.image-content {
position: relative;
z-index: 2;
animation: fadeInUp 0.8s ease-out 0.2s both;
}
@keyframes fadeInUp {
from { opacity: 0; transform: translateY(20px); }
to { opacity: 1; transform: translateY(0); }
}
.image-content .logo {
font-size: 3rem;
font-weight: 800;
margin-bottom: 15px;
display: flex;
align-items: center;
gap: 10px;
}
.image-content .logo i {
animation: bounce 2s ease infinite;
}
@keyframes bounce {
0%, 100% { transform: translateY(0); }
50% { transform: translateY(-8px); }
}
.image-content p {
font-size: 1rem;
opacity: 0.95;
line-height: 1.7;
max-width: 280px;
}
.fresh-badge {
position: absolute;
bottom: 30px;
right: 30px;
background: rgba(255,255,255,0.2);
backdrop-filter: blur(10px);
padding: 10px 20px;
border-radius: 50px;
font-size: 0.85rem;
font-weight: 600;
display: flex;
align-items: center;
gap: 8px;
animation: slideInRight 0.6s ease-out 0.4s both;
}
@keyframes slideInRight {
from { opacity: 0; transform: translateX(30px); }
to { opacity: 1; transform: translateX(0); }
}
/* Right Side - Form */
.form-section {
width: 50%;
padding: 25px 40px;
display: flex;
flex-direction: column;
justify-content: center;
animation: fadeInRight 0.6s ease-out 0.3s both;
overflow-y: auto;
}
@keyframes fadeInRight {
from { opacity: 0; transform: translateX(30px); }
to { opacity: 1; transform: translateX(0); }
}
.form-section::-webkit-scrollbar { width: 4px; }
.form-section::-webkit-scrollbar-track { background: transparent; }
.form-section::-webkit-scrollbar-thumb { background: var(--primary-light); border-radius: 4px; }
.form-header { text-align: center; margin-bottom: 20px; }
.form-header h2 {
font-size: 1.6rem;
color: var(--dark);
margin-bottom: 5px;
font-weight: 700;
}
.form-header p { color: #64748b; font-size: 0.9rem; }
/*  Floating Label Inputs */
.input-group {
position: relative;
margin-bottom: 14px;
}
.input-group i {
position: absolute;
left: 16px;
top: 50%;
transform: translateY(-50%);
color: #94a3b8;
font-size: 1.2rem;
transition: 0.3s;
z-index: 2;
}
.input-group input {
width: 100%;
padding: 12px 16px 12px 45px;
border: 2px solid #e2e8f0;
border-radius: 10px;
outline: none;
transition: all 0.3s ease;
font-size: 0.9rem;
background: var(--light);
padding-right: 45px;
}
.input-group input:focus {
border-color: var(--primary);
background: var(--white);
box-shadow: 0 0 0 3px var(--primary-light);
}
.input-group input:focus + i,
.input-group input:valid + i {
color: var(--primary);
}
.input-group label {
position: absolute;
left: 45px;
top: 50%;
transform: translateY(-50%);
color: #94a3b8;
font-size: 0.9rem;
pointer-events: none;
transition: 0.3s ease;
background: transparent;
padding: 0 4px;
}
/* FIX: Use :not(:placeholder-shown) to prevent label overlap */
.input-group input:focus ~ label,
.input-group input:not(:placeholder-shown) ~ label {
top: 0;
left: 40px;
font-size: 0.7rem;
color: var(--primary);
background: var(--white);
font-weight: 500;
}
/*  Show/Hide Password Icon */
.input-group .show-password {
position: absolute;
right: 16px;
left: auto !important;
top: 50%;
transform: translateY(-50%);
font-size: 1.3rem;
transition: all 0.3s ease;
z-index: 3;
color: #94a3b8;
cursor: pointer;
}
.input-group .show-password:hover {
color: var(--primary) !important;
transform: translateY(-50%) scale(1.1);
}
/*  Password Strength Indicator */
.password-strength {
margin-top: -8px;
margin-bottom: 8px;
padding-left: 45px;
}
.strength-bar {
height: 4px;
background: #e2e8f0;
border-radius: 2px;
overflow: hidden;
margin-bottom: 4px;
}
.strength-fill {
height: 100%;
width: 0%;
transition: all 0.3s ease;
border-radius: 2px;
}
.strength-fill.weak { width: 33%; background: #ef4444; }
.strength-fill.medium { width: 66%; background: #f59e0b; }
.strength-fill.strong { width: 100%; background: #22c55e; }
.strength-text {
font-size: 0.75rem;
color: #64748b;
font-weight: 500;
}
/*  Role Selector */
.role-selector {
display: flex;
gap: 10px;
margin-bottom: 15px;
}
.role-btn {
flex: 1;
cursor: pointer;
position: relative;
}
.role-btn input[type="radio"] { display: none; }
.role-content {
display: flex;
align-items: center;
justify-content: center;
gap: 6px;
padding: 10px 8px;
border: 2px solid #e2e8f0;
border-radius: 10px;
background: var(--light);
transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
font-weight: 500;
color: #64748b;
font-size: 0.85rem;
position: relative;
overflow: hidden;
}
.role-content::before {
content: '';
position: absolute;
top: 0; left: 0; width: 100%; height: 100%;
background: var(--primary-light);
transform: scaleX(0);
transform-origin: left;
transition: transform 0.3s ease;
z-index: -1;
}
.role-content i { font-size: 1.2rem; transition: transform 0.3s ease; }
.role-btn:hover .role-content {
transform: translateY(-2px);
border-color: var(--primary);
}
.role-btn:hover .role-content i { transform: scale(1.1); }
.role-btn input:checked + .role-content {
border-color: var(--primary);
background: var(--primary);
color: var(--white);
font-weight: 600;
box-shadow: 0 3px 12px rgba(78, 166, 133, 0.3);
}
.role-btn input:checked + .role-content::before { transform: scaleX(1); }
.role-btn input:checked + .role-content i { animation: pop 0.3s ease; }
@keyframes pop {
0% { transform: scale(1); }
50% { transform: scale(1.3); }
100% { transform: scale(1); }
}
/*  Sign Up Button */
.btn-signup {
width: 100%;
padding: 12px;
background: linear-gradient(135deg, var(--primary), var(--secondary));
color: var(--white);
border: none;
border-radius: 10px;
font-size: 1rem;
font-weight: 600;
cursor: pointer;
transition: all 0.3s ease;
margin-top: 5px;
position: relative;
overflow: hidden;
display: flex;
align-items: center;
justify-content: center;
gap: 8px;
}
.btn-signup::before {
content: '';
position: absolute;
top: 50%; left: 50%;
width: 0; height: 0;
background: rgba(255,255,255,0.3);
border-radius: 50%;
transform: translate(-50%, -50%);
transition: width 0.4s ease, height 0.4s ease;
}
.btn-signup:hover::before { width: 300px; height: 300px; }
.btn-signup:hover { transform: translateY(-2px); box-shadow: var(--shadow-hover); }
.btn-signup:active { transform: translateY(-1px); }
.btn-signup:disabled { opacity: 0.7; cursor: not-allowed; transform: none; }
.btn-signup .spinner {
display: none;
width: 18px; height: 18px;
border: 2px solid rgba(255,255,255,0.3);
border-top-color: white;
border-radius: 50%;
animation: spin 0.8s linear infinite;
}
.btn-signup.loading .spinner { display: block; }
.btn-signup.loading .btn-text { display: none; }
@keyframes spin { to { transform: rotate(360deg); } }

/*  Back Button - Fresh Lime Green */
.btn-back {
width: 100%;
padding: 12px;
background: linear-gradient(135deg, var(--lime), var(--lime-dark));
color: var(--white);
border: none;
border-radius: 10px;
font-size: 1rem;
font-weight: 600;
cursor: pointer;
transition: all 0.3s ease;
margin-top: 12px;
display: flex;
align-items: center;
justify-content: center;
gap: 8px;
position: relative;
overflow: hidden;
}
.btn-back::before {
content: '';
position: absolute;
top: 50%; left: 50%;
width: 0; height: 0;
background: rgba(255,255,255,0.3);
border-radius: 50%;
transform: translate(-50%, -50%);
transition: width 0.4s ease, height 0.4s ease;
}
.btn-back:hover::before { width: 300px; height: 300px; }
.btn-back:hover {
transform: translateY(-2px);
box-shadow: 0 8px 25px rgba(132, 204, 22, 0.4);
}
.btn-back:active {
transform: translateY(-1px);
}
.btn-back i {
font-size: 1.2rem;
transition: transform 0.3s ease;
}
.btn-back:hover i {
transform: translateX(-4px);
}

/*  Links */
.links {
display: flex;
justify-content: center;
margin-top: 12px;
font-size: 0.8rem;
}
.links span { color: #64748b; }
.links b {
color: var(--primary);
cursor: pointer;
font-weight: 600;
transition: 0.3s;
}
.links b:hover { color: var(--primary-dark); text-decoration: underline; }
/*  Alert Styles */
.alert {
position: fixed;
top: 20px;
left: 50%;
transform: translateX(-50%) translateY(-100px);
padding: 10px 20px;
border-radius: 10px;
font-size: 0.85rem;
font-weight: 500;
z-index: 1000;
box-shadow: 0 8px 30px rgba(0,0,0,0.12);
display: flex;
align-items: center;
gap: 8px;
animation: slideDown 0.5s ease forwards, fadeOut 0.5s ease 4s forwards;
max-width: 90%;
}
.alert-error {
background: linear-gradient(135deg, #ffebee, #ffcdd2);
color: #c62828;
border-left: 4px solid #c62828;
}
.alert-success {
background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
color: #2e7d32;
border-left: 4px solid #2e7d32;
}
@keyframes slideDown { to { transform: translateX(-50%) translateY(0); } }
@keyframes fadeOut { to { opacity: 0; transform: translateX(-50%) translateY(-20px); } }
/*  Responsive */
@media (max-width: 768px) {
.container {
flex-direction: column;
height: auto;
max-width: 420px;
margin: 15px;
}
.image-section { display: none; }
.form-section {
width: 100%;
padding: 25px 25px 35px;
}
.role-selector { flex-direction: column; }
.bg-element { font-size: 1.5rem; }
}
/*  Input Error Animation */
@keyframes shake {
0%, 100% { transform: translateX(0); }
25% { transform: translateX(-6px); }
75% { transform: translateX(6px); }
}
.input-error { animation: shake 0.3s ease; border-color: #ef4444 !important; }
</style>
</head>
<body>
<!-- animated background -->
<div class="bg-elements">
<span class="bg-element">🥬</span>
<span class="bg-element">🍅</span>
<span class="bg-element">🥕</span>
<span class="bg-element">🍋</span>
<span class="bg-element">🥦</span>
<span class="bg-element">🍎</span>
</div>
<div class="pattern-overlay"></div>
<!--  alerts -->
<?php if(isset($_GET['error'])): ?>
<div class="alert alert-error">
<i class='bx bxs-error-circle' style="font-size: 1.1rem;"></i>
<?php
$err = $_GET['error'];
if($err == 'empty') echo "Sila lengkapkan semua maklumat!";
elseif($err == 'exists') echo "Emel ini sudah didaftarkan!";
elseif($err == 'password_mismatch') echo "Kata laluan tidak sepadan!";
elseif($err == 'weak_password') echo "Kata laluan terlalu lemah. Gunakan sekurang-kurangnya 8 aksara.";
elseif($err == 'invalid_phone') echo "Nombor telefon tidak sah. Format: 01X-XXXXXXX";
else echo "Pendaftaran gagal.";
?>
</div>
<?php endif; ?>
<?php if(isset($_GET['success'])): ?>
<div class="alert alert-success">
<i class='bx bxs-check-circle' style="font-size: 1.1rem;"></i>
<?php echo htmlspecialchars($_GET['success']); ?>
</div>
<?php endif; ?>
<!-- main container -->
<div class="container">
<!-- ️ Left: Branding -->
<div class="image-section">
<div class="image-content">
<h1 class="logo">
<i class='bx bxs-basket'></i>
GrocelE'
</h1>
<p>Join thousands of happy customers enjoying fresh groceries delivered right to your door.</p>
</div>
<div class="fresh-badge">
<i class='bx bxs-leaf'></i> Fresh & Fast Delivery
</div>
</div>
<!--  sign up form  -->
<div class="form-section">
<div class="form-header">
<h2>Create Account 🎉</h2>
<p>Start your fresh shopping journey today</p>
</div>
<form method="POST" action="basic/register_check.php" id="signupForm">
<!--full name !-->
<div class="input-group">
<input type="text" name="name" id="name" placeholder=" " required autocomplete="name">
<label for="name">Full Name</label>
<i class='bx bxs-user'></i>
</div>
<!-- email !-->
<div class="input-group">
<input type="email" name="email" id="email" placeholder=" " required autocomplete="email">
<label for="email">Email Address</label>
<i class='bx bx-mail-send'></i>
</div>
<!-- phone !-->
<div class="input-group">
<input type="tel" name="phone" id="phone" placeholder=" " required 
       pattern="^01[0-9]-[0-9]{7}$" 
       title="Format: 01X-XXXXXXX (e.g., 012-3456789)"
       maxlength="11">
<label for="phone">Phone Number</label>
<i class='bx bxs-phone'></i>
</div>
<!-- password !-->
<div class="input-group">
<input type="password" name="password" id="password" placeholder=" " required autocomplete="new-password" minlength="8">
<label for="password">Password</label>
<i class='bx bxs-lock-alt'></i>
<i class='bx bx-show show-password' id="togglePassword" onclick="togglePasswordVisibility('password', 'togglePassword')"></i>
</div>
<div class="password-strength">
<div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
<span class="strength-text" id="strengthText">Use 8+ characters with mix of letters & numbers</span>
</div>
<!-- confirm password by using hid password !-->
<div class="input-group">
<input type="password" name="confirm_password" id="confirm_password" placeholder=" " required autocomplete="new-password">
<label for="confirm_password">Confirm Password</label>
<i class='bx bxs-lock'></i>
<i class='bx bx-show show-password' id="toggleConfirmPassword" onclick="togglePasswordVisibility('confirm_password', 'toggleConfirmPassword')"></i>
</div>
<!-- role selector !-->
<div class="role-selector">
<label class="role-btn">
<input type="radio" name="role" value="customer" checked>
<span class="role-content">
<i class='bx bx-user'></i> Customer
</span>
</label>
<label class="role-btn">
<input type="radio" name="role" value="staff">
<span class="role-content">
<i class='bx bx-briefcase'></i> Staff
</span>
</label>
</div>
<!-- submit button !-->
<button type="submit" class="btn-signup" id="submitBtn">
<span class="btn-text">Create Account</span>
<span class="spinner"></span>
</button>
<!-- back button !-->
<button type="button" class="btn-back" onclick="smartGoBack()">
<i class='bx bx-arrow-back'></i> Back
</button>
<!-- login link !-->
<div class="links">
<span>Already have an account? <b onclick="window.location.href='login.php'">Sign in here</b></span>
</div>
</form>
</div>
</div>
<!-- javascript !-->
<script>
// Smart back navigation - skips login page
function smartGoBack() {
    const referrer = document.referrer;
    const currentUrl = window.location.href;
    
    if (referrer.includes('login.php') || referrer === '' || referrer === currentUrl) {
        if (window.history.length > 2) {
            window.history.go(-2);
        } else {
            window.location.href = 'index.php';
        }
    } else {
        window.history.back();
    }
}

// password visibility
function togglePasswordVisibility(inputId, iconId) {
const passwordInput = document.getElementById(inputId);
const toggleIcon = document.getElementById(iconId);
if (passwordInput && toggleIcon) {
if (passwordInput.type === 'password') {
passwordInput.type = 'text';
toggleIcon.classList.remove('bx-show');
toggleIcon.classList.add('bx-hide');
toggleIcon.style.color = 'var(--primary)';
} else {
passwordInput.type = 'password';
toggleIcon.classList.remove('bx-hide');
toggleIcon.classList.add('bx-show');
toggleIcon.style.color = '#94a3b8';
}
}
}

// Dynamic Email validation based on selected role
const emailInput = document.getElementById('email');
const staffRadio = document.querySelector('input[name="role"][value="staff"]');
const customerRadio = document.querySelector('input[name="role"][value="customer"]');

function validateEmail() {
    const email = emailInput.value;
    const isStaff = staffRadio.checked;
    
    const staffPattern = /^[a-zA-Z0-9._%+-]+@grocele\.com$/;
    const customerPattern = /^[a-zA-Z0-9._%+-]+@gmail\.com$/;
    
    const pattern = isStaff ? staffPattern : customerPattern;
    const requiredDomain = isStaff ? '@grocele.com' : '@gmail.com';
    
    // Update HTML pattern and title for native validation tooltip
    emailInput.setAttribute('pattern', isStaff ? "[a-zA-Z0-9._%+-]+@grocele\\.com$" : "[a-zA-Z0-9._%+-]+@gmail\\.com$");
    emailInput.setAttribute('title', `Please enter a valid ${requiredDomain} email address`);
    
    if (email && !pattern.test(email)) {
        emailInput.setCustomValidity(`Please use a ${requiredDomain} email address`);
        emailInput.style.borderColor = '#ef4444';
    } else {
        emailInput.setCustomValidity('');
        emailInput.style.borderColor = '';
    }
}

emailInput?.addEventListener('input', validateEmail);
staffRadio?.addEventListener('change', validateEmail);
customerRadio?.addEventListener('change', validateEmail);

// Initial setup
validateEmail();

// Phone number validation and auto-formatting
const phoneInput = document.getElementById('phone');
phoneInput?.addEventListener('input', function(e) {
    let value = this.value.replace(/\D/g, ''); // Remove all non-digits
    
    // Limit to 10 digits
    if (value.length > 10) {
        value = value.slice(0, 10);
    }
    
    // Must start with 01
    if (value.length > 0 && value.charAt(0) !== '0') {
        value = '0' + value;
    }
    if (value.length > 1 && value.charAt(1) !== '1') {
        value = '01' + value.slice(2);
    }
    
    // Auto-format with dash after 3rd digit
    let formattedValue = value;
    if (value.length > 3) {
        formattedValue = value.slice(0, 3) + '-' + value.slice(3);
    }
    
    this.value = formattedValue;
    
    // Validate format
    const phonePattern = /^01[0-9]-[0-9]{7}$/;
    if (this.value && !phonePattern.test(this.value)) {
        this.setCustomValidity('Format: 01X-XXXXXXX (e.g., 012-3456789)');
        this.style.borderColor = '#ef4444';
    } else {
        this.setCustomValidity('');
        this.style.borderColor = '';
    }
});

// password strentgh checker
const passwordInput = document.getElementById('password');
const strengthFill = document.getElementById('strengthFill');
const strengthText = document.getElementById('strengthText');
passwordInput?.addEventListener('input', function() {
const pwd = this.value;
let strength = 0;
if (pwd.length >= 8) strength++;
if (pwd.match(/[a-z]+/)) strength++;
if (pwd.match(/[A-Z]+/)) strength++;
if (pwd.match(/[0-9]+/)) strength++;
if (pwd.match(/[^a-zA-Z0-9]+/)) strength++;
strengthFill.className = 'strength-fill';
if (pwd.length === 0) {
strengthText.textContent = 'Use 8+ characters with mix of letters & numbers';
strengthText.style.color = '#64748b';
} else if (strength <= 2) {
strengthFill.classList.add('weak');
strengthText.textContent = 'Weak password 🔴';
strengthText.style.color = '#ef4444';
} else if (strength <= 4) {
strengthFill.classList.add('medium');
strengthText.textContent = 'Medium strength 🟡';
strengthText.style.color = '#f59e0b';
} else {
strengthFill.classList.add('strong');
strengthText.textContent = 'Strong password 🟢';
strengthText.style.color = '#22c55e';
}
});
// confirm password match check
const confirmInput = document.getElementById('confirm_password');
confirmInput?.addEventListener('input', function() {
if (passwordInput && this.value && this.value !== passwordInput.value) {
this.style.borderColor = '#ef4444';
} else {
this.style.borderColor = '';
}
});
// form submission with loading
document.getElementById('signupForm')?.addEventListener('submit', function(e) {
const pwd = passwordInput?.value;
const confirm = confirmInput?.value;
const phone = phoneInput?.value;
const phonePattern = /^01[0-9]-[0-9]{7}$/;

if (pwd && confirm && pwd !== confirm) {
e.preventDefault();
confirmInput.classList.add('input-error');
strengthText.textContent = 'Passwords do not match! 🔴';
strengthText.style.color = '#ef4444';
return;
}

if (phone && !phonePattern.test(phone)) {
e.preventDefault();
phoneInput.classList.add('input-error');
alert('Sila masukkan nombor telefon yang sah dalam format 01X-XXXXXXX');
return;
}

const btn = document.getElementById('submitBtn');
btn.classList.add('loading');
btn.disabled = true;
});
// Auto-dismiss alerts after animation
document.querySelectorAll('.alert').forEach(alert => {
setTimeout(() => {
alert.style.opacity = '0';
alert.style.transform = 'translateX(-50%) translateY(-20px)';
setTimeout(() => alert.remove(), 500);
}, 4500);
});
// Add floating animation delay to background elements
document.querySelectorAll('.bg-element').forEach((el, i) => {
el.style.animationDelay = `${i * 0.8}s`;
});
</script>
</body>
</html>