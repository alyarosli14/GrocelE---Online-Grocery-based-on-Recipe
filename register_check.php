<?php
session_start();
include("db_connect.php");

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data
    $name  = $_POST['name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $password = $_POST['password']; // Raw password - NO HASHING
    $role = $_POST['role']; // Get the selected role
    
    // Check if email already exists in BOTH tables
    $check_customer = "SELECT * FROM customer_login WHERE email_cust = ?";
    $stmt_check_cust = mysqli_prepare($conn, $check_customer);
    mysqli_stmt_bind_param($stmt_check_cust, "s", $email);
    mysqli_stmt_execute($stmt_check_cust);
    $result_check_cust = mysqli_stmt_get_result($stmt_check_cust);
    
    $check_staff = "SELECT * FROM staff_login WHERE email_staff = ?";
    $stmt_check_staff = mysqli_prepare($conn, $check_staff);
    mysqli_stmt_bind_param($stmt_check_staff, "s", $email);
    mysqli_stmt_execute($stmt_check_staff);
    $result_check_staff = mysqli_stmt_get_result($stmt_check_staff);
    
    if (mysqli_num_rows($result_check_cust) > 0 || mysqli_num_rows($result_check_staff) > 0) {
        // Email already exists
        header("Location: ../signup.php?error=exists");
        exit();
    }
    
    // Determine which table to insert based on email domain or role
    if (strpos($email, '@grocele.com') !== false || $role === 'staff') {
        // STAFF REGISTRATION - Insert into staff_login
        
        // Generate new staff ID (S001, S002, S003, etc.)
        $sql = "SELECT MAX(CAST(SUBSTRING(id_staff, 2) AS UNSIGNED)) as max_id FROM staff_login";
        $result = mysqli_query($conn, $sql);
        $row = mysqli_fetch_assoc($result);
        $next_id = ($row['max_id'] ?? 0) + 1;
        $id_staff = "S" . str_pad($next_id, 3, "0", STR_PAD_LEFT);
        
        // Insert into staff_login table
        $sql = "INSERT INTO staff_login (id_staff, name_staff, email_staff, pass_staff, no_staff) 
                VALUES (?, ?, ?, ?, ?)";
        
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "sssss", $id_staff, $name, $email, $password, $phone);
        
        if (mysqli_stmt_execute($stmt)) {
            header("Location: ../signup.php?success=Staff account created successfully! You can now login.");
            exit();
        } else {
            header("Location: ../signup.php?error=database");
            exit();
        }
        
    } else {
        // CUSTOMER REGISTRATION - Insert into customer_login
        
        // Generate new customer ID (C001, C002, C003, etc.)
        $sql = "SELECT MAX(CAST(SUBSTRING(id_cust, 2) AS UNSIGNED)) as max_id FROM customer_login";
        $result = mysqli_query($conn, $sql);
        $row = mysqli_fetch_assoc($result);
        $next_id = ($row['max_id'] ?? 0) + 1;
        $id_cust = "C" . str_pad($next_id, 3, "0", STR_PAD_LEFT);
        
        // Insert into customer_login table
        $sql = "INSERT INTO customer_login (id_cust, name_cust, email_cust, pass_cust, no_cust) 
                VALUES (?, ?, ?, ?, ?)";
        
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "sssss", $id_cust, $name, $email, $password, $phone);
        
        if (mysqli_stmt_execute($stmt)) {
            header("Location: ../signup.php?success=Customer account created successfully! You can now login.");
            exit();
        } else {
            header("Location: ../signup.php?error=database");
            exit();
        }
    }
}
?>