<?php
session_start();

// Simulate order
$_SESSION['test_order'] = [
    'id' => 1,
    'order_number' => 'TEST-123',
    'total_amount' => 23.20,
    'email' => 'test@email.com',
    'first_name' => 'Test',
    'last_name' => 'User',
    'phone' => '+60123456789'
];

echo '<!DOCTYPE html>
<html>
<head>
    <title>Test Payment Page</title>
    <style>
        body { font-family: Arial; background: #e8f5e9; padding: 40px; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 15px; }
        h1 { color: #7cb342; }
        .bank { border: 2px solid #ddd; padding: 15px; margin: 10px 0; border-radius: 10px; cursor: pointer; }
        .bank:hover { border-color: #7cb342; background: #e8f5e9; }
        .btn { background: #7cb342; color: white; padding: 15px 30px; border: none; border-radius: 10px; cursor: pointer; font-size: 16px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🏦 Test Payment Page</h1>
        <p>Order: TEST-123 | Total: RM 23.20</p>
        
        <h3>Select Bank:</h3>
        <div class="bank" onclick="selectBank(this)">🏛️ Maybank2u</div>
        <div class="bank" onclick="selectBank(this)">🏦 CIMB Clicks</div>
        <div class="bank" onclick="selectBank(this)">🏛️ RHB Now</div>
        
        <button class="btn" onclick="pay()">Pay Now</button>
        <a href="payment-success.php" class="btn" style="text-decoration:none; display:inline-block;">Go to Success Page</a>
    </div>
    
    <script>
        function selectBank(el) {
            document.querySelectorAll(".bank").forEach(b => b.style.borderColor = "#ddd");
            el.style.borderColor = "#7cb342";
            el.style.background = "#e8f5e9";
        }
        function pay() {
            alert("Redirecting to payment-success.php...");
            window.location.href = "payment-success.php?order_id=1";
        }
    </script>
</body>
</html>';
?>