<?php 
include 'db_connect.php';
           //assign textbox to variable
	   $add_id_cust=$_POST['txtId']; 
	   $add_name_cust=$_POST['txtCust']; 
	   $add_pass_cust=$_POST['txtTel']; 
	   $add_email_cust=$_POST['txtEmail'];
                //insert data
	   $query= "INSERT INTO customer_login (id,name,pass,email) VALUES ('$add_id_cust','$add_name_cust','$add_pass_cust','$add_email_cust')" ;		
	   $result = mysqli_query( $link,$query) or die("Query failed");	// SQL statement for checking
         //checking either success or not
                 if ($result)
		 echo " Add Successfully ! <a href='menu.php'> back to menu </a>";		
		 
		else
		 echo "Problem occured !"; 	
	    mysqli_close($link);
?>
