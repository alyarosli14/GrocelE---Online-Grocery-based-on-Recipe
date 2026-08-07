<?php
session_start();
$order_id = $_GET['order_id'] ?? 'ORD-UNKNOWN';
$total = $_GET['total'] ?? 0;
$bank = $_GET['bank'] ?? 'Unknown';
$error = $_GET['error'] ?? 'Payment was not completed';

// ✅ Detect failure type
$is_timeout = strpos($error, 'expired') !== false || strpos($error, 'seconds') !== false;
$is_demo = strpos($error, 'Demo Mode') !== false;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payment Failed - GrocelE'</title>
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }

body { 
    font-family: Arial, sans-serif; 
    background: linear-gradient(135deg, #ffebee 0%, #ffcdd2 100%); 
    padding: 40px 20px; 
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
}

.failed-box { 
    max-width: 600px; 
    width: 100%;
    background: white; 
    padding: 50px; 
    border-radius: 20px; 
    box-shadow: 0 10px 40px rgba(0,0,0,0.15);
    text-align: center;
    animation: slideUp 0.5s ease;
}

@keyframes slideUp {
    from { opacity: 0; transform: translateY(30px); }
    to { opacity: 1; transform: translateY(0); }
}

.error-icon { 
    font-size: 100px; 
    color: #dc3545; 
    margin-bottom: 20px;
    animation: shake 0.5s ease;
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-10px); }
    75% { transform: translateX(10px); }
}

h1 { 
    color: #dc3545; 
    font-size: 2rem;
    margin-bottom: 15px;
}

.subtitle {
    color: #666;
    font-size: 1.1rem;
    margin-bottom: 30px;
}

.info { 
    background: #fff3cd; 
    border-left: 4px solid #ffc107;
    padding: 20px; 
    border-radius: 10px; 
    margin: 25px 0; 
    text-align: left;
}

.info p {
    margin: 8px 0;
    color: #856404;
}

.info strong {
    color: #533f03;
}

.error-message {
    background: #f8d7da;
    border-left: 4px solid #dc3545;
    padding: 15px 20px;
    border-radius: 8px;
    margin: 20px 0;
    text-align: left;
    color: #721c24;
}

.error-message i {
    margin-right: 8px;
}

/* ✅ Special styling for timeout and demo mode */
.error-message.timeout {
    background: #fff3cd;
    border-left-color: #ff9800;
    color: #856404;
}

.error-message.demo {
    background: #e3f2fd;
    border-left-color: #2196f3;
    color: #0d47a1;
}

.error-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    margin-bottom: 10px;
}

.badge-timeout {
    background: #ff9800;
    color: white;
}

.badge-demo {
    background: #2196f3;
    color: white;
}

.badge-failed {
    background: #dc3545;
    color: white;
}

.btn-group {
    display: flex;
    gap: 15px;
    justify-content: center;
    margin-top: 30px;
    flex-wrap: wrap;
}

.btn { 
    padding: 15px 30px; 
    text-decoration: none; 
    border-radius: 10px; 
    display: inline-block; 
    font-weight: 600;
    font-size: 1rem;
    transition: all 0.3s;
    border: none;
    cursor: pointer;
}

.btn-retry { 
    background: #7cb342; 
    color: white; 
}

.btn-retry:hover { 
    background: #689f38; 
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(124, 179, 66, 0.3);
}

.btn-cart { 
    background: #6c757d; 
    color: white; 
}

.btn-cart:hover { 
    background: #5a6268; 
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(108, 117, 125, 0.3);
}

.support-info {
    margin-top: 40px;
    padding-top: 30px;
    border-top: 2px solid #f0f0f0;
    color: #666;
    font-size: 0.9rem;
}

.support-info i {
    color: #7cb342;
    margin-right: 8px;
}

.support-info a {
    color: #7cb342;
    text-decoration: none;
    font-weight: 600;
}

.support-info a:hover {
    text-decoration: underline;
}

.tip-box {
    background: #e8f5e9;
    border-left: 4px solid #7cb342;
    padding: 15px 20px;
    border-radius: 8px;
    margin: 20px 0;
    text-align: left;
    color: #2e7d32;
    font-size: 0.9rem;
}

.tip-box strong {
    display: block;
    margin-bottom: 5px;
}

.tip-box ul {
    margin: 8px 0 0 20px;
}

.tip-box li {
    margin: 4px 0;
}

@media (max-width: 600px) {
    .failed-box { padding: 30px 20px; }
    h1 { font-size: 1.5rem; }
    .btn-group { flex-direction: column; }
    .btn { width: 100%; }
}
</style>
</head>
<body>
<div class="failed-box">
    <div class="error-icon">
        <i class="fas fa-times-circle"></i>
    </div>
    
    <!-- ✅ Show badge based on failure type -->
    <?php if ($is_timeout): ?>
        <span class="error-badge badge-timeout">
            <i class="fas fa-clock me-1"></i> SESSION TIMEOUT
        </span>
    <?php elseif ($is_demo): ?>
        <span class="error-badge badge-demo">
            <i class="fas fa-flask me-1"></i> DEMO MODE
        </span>
    <?php else: ?>
        <span class="error-badge badge-failed">
            <i class="fas fa-exclamation-circle me-1"></i> PAYMENT FAILED
        </span>
    <?php endif; ?>
    
    <h1>Payment Failed</h1>
    <p class="subtitle">Your payment was not completed successfully</p>
    
    <!-- ✅ Error message with different style based on type -->
    <div class="error-message <?php echo $is_timeout ? 'timeout' : ($is_demo ? 'demo' : ''); ?>">
        <i class="fas fa-<?php echo $is_timeout ? 'clock' : ($is_demo ? 'flask' : 'exclamation-triangle'); ?>"></i>
        <strong><?php echo $is_timeout ? 'Timeout:' : ($is_demo ? 'Demo Error:' : 'Error:'); ?></strong> 
        <?php echo htmlspecialchars($error); ?>
    </div>
    
    <div class="info">
        <p><strong>Order ID:</strong> <?php echo htmlspecialchars($order_id); ?></p>
        <p><strong>Amount:</strong> RM <?php echo number_format($total, 2); ?></p>
        <p><strong>Payment Method:</strong> <?php echo strtoupper(str_replace('fpx_', 'FPX - ', $bank)); ?></p>
        <p><strong>Status:</strong> <span style="color: #dc3545; font-weight: bold;">FAILED</span></p>
    </div>
    
    <!-- ✅ Tips based on failure type -->
    <?php if ($is_timeout): ?>
    <div class="tip-box">
        <strong><i class="fas fa-lightbulb"></i> Tips to avoid timeout:</strong>
        <ul>
            <li>Select your bank quickly after the payment page loads</li>
            <li>Make sure you have your banking credentials ready</li>
            <li>Complete the payment within 20 seconds</li>
            <li>If you need more time, click "Retry Payment" to start fresh</li>
        </ul>
    </div>
    <?php elseif ($is_demo): ?>
    <div class="tip-box">
        <strong><i class="fas fa-info-circle"></i> About Demo Mode:</strong>
        <ul>
            <li>This is a simulated payment failure for demonstration purposes</li>
            <li>In real scenarios, failures can occur due to: insufficient funds, network issues, bank server problems, or invalid credentials</li>
            <li>Click "Retry Payment" and select a different bank to simulate a successful payment</li>
        </ul>
    </div>
    <?php else: ?>
    <div class="tip-box">
        <strong><i class="fas fa-lightbulb"></i> Common reasons for payment failure:</strong>
        <ul>
            <li>Insufficient funds in your account</li>
            <li>Incorrect banking credentials</li>
            <li>Bank server maintenance or downtime</li>
            <li>Network connection issues</li>
            <li>Daily transaction limit exceeded</li>
        </ul>
    </div>
    <?php endif; ?>
    
    <p style="color: #666; margin: 20px 0;">
        <?php if ($is_timeout): ?>
            Don't worry! Your order is still pending. You can retry the payment with a fresh 20-second timer.
        <?php else: ?>
            Don't worry! Your order is still pending. You can try again or choose a different payment method.
        <?php endif; ?>
    </p>
    
    <div class="btn-group">
        <a href="payment.php?order_id=<?php echo urlencode($order_id); ?>&total=<?php echo urlencode($total); ?>" class="btn btn-retry">
            <i class="fas fa-redo"></i> Retry Payment
        </a>
        <a href="cart.php" class="btn btn-cart">
            <i class="fas fa-shopping-cart"></i> Back to Cart
        </a>
    </div>
    
    <div class="support-info">
        <p><i class="fas fa-headset"></i> Need help? Contact our support team</p>
        <p>Email: <a href="mailto:support@grocele.com">support@grocele.com</a></p>
        <p>Phone: <a href="tel:+60123456789">+60 12-345 6789</a></p>
    </div>
</div>
</body>
</html>