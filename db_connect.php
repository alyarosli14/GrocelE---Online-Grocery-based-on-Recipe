<?php 
//connection to mySQL
$host="localhost";
$username="root";
$password="";
$dbname = "grocele";
$conn = mysqli_connect($host,$username,$password)or die("Could not connect: " . mysqli_connect_error());

//connection to database
$db = mysqli_select_db($conn,$dbname)or die("Could not select database '$dbname': " . mysqli_error($link));

// VERIFY
$current_db = mysqli_query($conn, "SELECT DATABASE()");
$row = mysqli_fetch_row($current_db);

if ($row[0] !== 'grocele') {
    die("ERROR: Connected to wrong database! Expected 'grocele' but got '{$row[0]}'");
}

mysqli_set_charset($conn, "utf8mb4");
?>