<?php
session_start();

// Clear all session variables
$_SESSION = array();

// Destroy session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Destroy session
session_destroy();

// ✅ Redirect to login page or home page (NOT back to previous page)
header("Location: index.php");
// OR if you want to go to home page instead:
// header("Location: index.php");
exit();
?>