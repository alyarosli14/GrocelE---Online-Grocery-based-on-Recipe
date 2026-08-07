<?php
session_start();
include("basic/db_connect.php");
// redirect if already login
if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) {
header("Location: index.php");
exit();
}
// Get redirect URL from GET parameter
$redirect_url = $_GET['redirect'] ?? '';
$search_term = $_GET['search'] ?? '';
// Save to session for later use
if (!empty($redirect_url)) {
$_SESSION['redirect_after_login'] = $redirect_url;
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - GrocelE'</title>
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
input::-ms-reveal,
input::-ms-clear {
display: none;
}
/*  Animated Background Elements */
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
/*  Main Container */
.container {
position: relative;
width: 100%;
max-width: 1000px;
height: 600px;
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
url('https://images.unsplash.com/photo-1542838132-92c53300491e?w=800&auto=format&fit=crop') center/cover;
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
/*  Right Side - Form */
.form-section {
width: 50%;
padding: 40px 50px;
display: flex;
flex-direction: column;
justify-content: center;
animation: fadeInRight 0.6s ease-out 0.3s both;
}
@keyframes fadeInRight {
from { opacity: 0; transform: translateX(30px); }
to { opacity: 1; transform: translateX(0); }
}
.form-header { text-align: center; margin-bottom: 35px; }
.form-header h2 {
font-size: 1.8rem;
color: var(--dark);
margin-bottom: 8px;
font-weight: 700;
}
.form-header p { color: #64748b; font-size: 0.95rem; }
/*  Floating Label Inputs */
.input-group {
position: relative;
margin-bottom: 22px;
}
.input-group i {
position: absolute;
left: 18px;
top: 50%;
transform: translateY(-50%);
color: #94a3b8;
font-size: 1.3rem;
transition: 0.3s;
z-index: 2;
}
.input-group input {
width: 100%;
padding: 16px 18px 16px 50px;
border: 2px solid #e2e8f0;
border-radius: 12px;
outline: none;
transition: all 0.3s ease;
font-size: 0.95rem;
background: var(--light);
padding-right: 45px;
}
.input-group input:focus {
border-color: var(--primary);
background: var(--white);
box-shadow: 0 0 0 4px var(--primary-light);
}
.input-group input:focus + i,
.input-group input:valid + i {
color: var(--primary);
}
.input-group label {
position: absolute;
left: 50px;
top: 50%;
transform: translateY(-50%);
color: #94a3b8;
font-size: 0.95rem;
pointer-events: none;
transition: 0.3s ease;
background: transparent;
padding: 0 5px;
}
.input-group input:focus ~ label,
.input-group input:not(:placeholder-shown) ~ label {
top: 0;
left: 45px;
font-size: 0.75rem;
color: var(--primary);
background: var(--white);
font-weight: 500;
}
/*Show/Hide Password Icon */
.input-group .show-password {
position: absolute;
right: 15px;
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
/*Role Selector with Animation */
.role-selector {
display: flex;
gap: 12px;
margin-bottom: 25px;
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
gap: 8px;
padding: 14px 10px;
border: 2px solid #e2e8f0;
border-radius: 12px;
background: var(--light);
transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
font-weight: 500;
color: #64748b;
font-size: 0.9rem;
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
.role-content i {
font-size: 1.4rem;
transition: transform 0.3s ease;
}
.role-btn:hover .role-content {
transform: translateY(-3px);
border-color: var(--primary);
}
.role-btn:hover .role-content i {
transform: scale(1.1);
}
.role-btn input:checked + .role-content {
border-color: var(--primary);
background: var(--primary);
color: var(--white);
font-weight: 600;
box-shadow: 0 4px 15px rgba(78, 166, 133, 0.3);
}
.role-btn input:checked + .role-content::before {
transform: scaleX(1);
}
.role-btn input:checked + .role-content i {
animation: pop 0.3s ease;
}
@keyframes pop {
0% { transform: scale(1); }
50% { transform: scale(1.3); }
100% { transform: scale(1); }
}
/*Login Button with Ripple */
.btn-login {
width: 100%;
padding: 14px;
background: linear-gradient(135deg, var(--primary), var(--secondary));
color: var(--white);
border: none;
border-radius: 12px;
font-size: 1.05rem;
font-weight: 600;
cursor: pointer;
transition: all 0.3s ease;
margin-top: 5px;
position: relative;
overflow: hidden;
display: flex;
align-items: center;
justify-content: center;
gap: 10px;
}
.btn-login::before {
content: '';
position: absolute;
top: 50%; left: 50%;
width: 0; height: 0;
background: rgba(255,255,255,0.3);
border-radius: 50%;
transform: translate(-50%, -50%);
transition: width 0.4s ease, height 0.4s ease;
}
.btn-login:hover::before {
width: 300px; height: 300px;
}
.btn-login:hover {
transform: translateY(-3px);
box-shadow: var(--shadow-hover);
}
.btn-login:active {
transform: translateY(-1px);
}
.btn-login:disabled {
opacity: 0.7;
cursor: not-allowed;
transform: none;
}
.btn-login .spinner {
display: none;
width: 20px; height: 20px;
border: 2px solid rgba(255,255,255,0.3);
border-top-color: white;
border-radius: 50%;
animation: spin 0.8s linear infinite;
}
.btn-login.loading .spinner { display: block; }
.btn-login.loading .btn-text { display: none; }
@keyframes spin { to { transform: rotate(360deg); } }

/*  Back Button - Fresh Lime Green */
.btn-back {
width: 100%;
padding: 14px;
background: linear-gradient(135deg, var(--lime), var(--lime-dark));
color: var(--white);
border: none;
border-radius: 12px;
font-size: 1.05rem;
font-weight: 600;
cursor: pointer;
transition: all 0.3s ease;
margin-top: 12px;
display: flex;
align-items: center;
justify-content: center;
gap: 10px;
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

/*Links */
.links {
display: flex;
justify-content: space-between;
margin-top: 18px;
font-size: 0.85rem;
}
.links a {
text-decoration: none;
color: #64748b;
transition: 0.3s;
position: relative;
}
.links a::after {
content: '';
position: absolute;
bottom: -2px; left: 0;
width: 0; height: 2px;
background: var(--primary);
transition: width 0.3s ease;
}
.links a:hover { color: var(--primary); }
.links a:hover::after { width: 100%; }
.links b {
color: var(--primary);
cursor: pointer;
font-weight: 600;
transition: 0.3s;
}
.links b:hover {
color: var(--primary-dark);
text-decoration: underline;
}
/*Alert Styles with Animation */
.alert {
position: fixed;
top: 20px;
left: 50%;
transform: translateX(-50%) translateY(-100px);
padding: 12px 24px;
border-radius: 12px;
font-size: 0.9rem;
font-weight: 500;
z-index: 1000;
box-shadow: 0 10px 40px rgba(0,0,0,0.15);
display: flex;
align-items: center;
gap: 10px;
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
@keyframes slideDown {
to { transform: translateX(-50%) translateY(0); }
}
@keyframes fadeOut {
to { opacity: 0; transform: translateX(-50%) translateY(-20px); }
}
/*Responsive */
@media (max-width: 768px) {
.container {
flex-direction: column;
height: auto;
max-width: 420px;
margin: 20px;
}
.image-section {
display: none;
}
.form-section {
width: 100%;
padding: 35px 30px;
}
.role-selector {
flex-direction: column;
}
.bg-element {
font-size: 1.5rem;
}
}
/*Extra: Input Shake on Error */
@keyframes shake {
0%, 100% { transform: translateX(0); }
25% { transform: translateX(-8px); }
75% { transform: translateX(8px); }
}
.input-error {
animation: shake 0.3s ease;
border-color: #ef4444 !important;
}
</style>
</head>
<body>
<!--  Animated Background Elements -->
<div class="bg-elements">
<span class="bg-element">🥬</span>
<span class="bg-element">🍅</span>
<span class="bg-element">🥕</span>
<span class="bg-element">🍋</span>
<span class="bg-element">🥦</span>
<span class="bg-element">🍎</span>
</div>
<div class="pattern-overlay"></div>
<!--  Alerts -->
<?php if(isset($_GET['error']) && $_GET['error'] == 'invalid'): ?>
<div class="alert alert-error">
<i class='bx bxs-error-circle' style="font-size: 1.2rem;"></i>
"The email address, password or role is invalid!"
</div>
<?php endif; ?>
<?php if(isset($_GET['success'])): ?>
<div class="alert alert-success">
<i class='bx bxs-check-circle' style="font-size: 1.2rem;"></i>
<?php echo htmlspecialchars($_GET['success']); ?>
</div>
<?php endif; ?>
<!--  Main Container -->
<div class="container">
<!--  Left: Branding -->
<div class="image-section">
<div class="image-content">
<h1 class="logo">
<i class='bx bxs-basket'></i>
GrocelE'
</h1>
<p>Fresh groceries delivered to your doorstep. Quality you can trust, prices you'll love. 🛒✨</p>
</div>
<div class="fresh-badge">
<i class='bx bxs-leaf'></i> 100% Fresh Guarantee
</div>
</div>
<!--  Right: Login Form -->
<div class="form-section">
<div class="form-header">
<h2>Welcome Back! 👋</h2>
<p>Sign in to continue your fresh shopping journey</p>
</div>
<form method="POST" action="basic/login_check.php" id="loginForm">
<!-- Hidden field untuk redirect -->
<?php if (!empty($redirect_url)): ?>
<input type="hidden" name="redirect_url" value="<?php echo htmlspecialchars($redirect_url); ?>">
<?php endif; ?>
<!-- Email/Username -->
<div class="input-group">
<input type="text" name="user" id="user" placeholder=" " required autocomplete="username">
<label for="user">Email</label>
<i class='bx bxs-user'></i>
</div>
<!-- Password dengan Show/Hide -->
<div class="input-group">
<input type="password" name="pass" id="pass" placeholder=" " required autocomplete="current-password">
<label for="pass">Password</label>
<i class='bx bx-show show-password' id="togglePassword" onclick="togglePasswordVisibility('pass', 'togglePassword')"></i>
</div>
<!-- Role Selector -->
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
<!-- Submit Button -->
<button type="submit" class="btn-login" id="submitBtn">
<span class="btn-text">Sign In</span>
<span class="spinner"></span>
</button>
<!-- Back Button -->
<button type="button" class="btn-back" onclick="window.history.back()">
<i class='bx bx-arrow-back'></i> Back
</button>
<!-- Sign Up Link -->
<div class="links" style="justify-content: center; margin-top: 25px;">
<span>New to GrocelE'? <b onclick="window.location.href='signup.php'">Create Account</b></span>
</div>
</form>
</div>
</div>
<!--JavaScript for Interactions -->
<script>
// Toggle Password Visibility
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
const emailInput = document.getElementById('user');
const staffRadio = document.querySelector('input[name="role"][value="staff"]');
const customerRadio = document.querySelector('input[name="role"][value="customer"]');

function validateEmail() {
    const email = emailInput.value;
    const isStaff = staffRadio.checked;
    
    const staffPattern = /^[a-zA-Z0-9._%+-]+@grocele\.com$/;
    const customerPattern = /^[a-zA-Z0-9._%+-]+@gmail\.com$/;
    
    const pattern = isStaff ? staffPattern : customerPattern;
    const requiredDomain = isStaff ? '@grocele.com' : '@gmail.com';
    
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

// Form submission with loading animation
document.getElementById('loginForm')?.addEventListener('submit', function(e) {
const btn = document.getElementById('submitBtn');

// Final validation check before submit
const email = emailInput.value;
const isStaff = staffRadio.checked;
const staffPattern = /^[a-zA-Z0-9._%+-]+@grocele\.com$/;
const customerPattern = /^[a-zA-Z0-9._%+-]+@gmail\.com$/;
const pattern = isStaff ? staffPattern : customerPattern;

if (!pattern.test(email)) {
    e.preventDefault();
    emailInput.classList.add('input-error');
    const requiredDomain = isStaff ? '@grocele.com' : '@gmail.com';
    alert(`Please use a ${requiredDomain} email address`);
    return;
}

btn.classList.add('loading');
btn.disabled = true;
});

// Input shake animation on error (if needed)
function showError(input) {
input.classList.add('input-error');
setTimeout(() => input.classList.remove('input-error'), 500);
}
// Auto-dismiss alerts after animation
document.querySelectorAll('.alert').forEach(alert => {
setTimeout(() => {
alert.style.opacity = '0';
alert.style.transform = 'translateX(-50%) translateY(-20px)';
setTimeout(() => alert.remove(), 500);
}, 4500);
});
// Forgot password modal placeholder
function showForgotModal() {
alert('Password recovery feature coming soon!\nFor now, please contact support at grocele@email.com');
}
// Add floating animation delay to background elements
document.querySelectorAll('.bg-element').forEach((el, i) => {
el.style.animationDelay = `${i * 0.8}s`;
});
</script>
</body>
</html>