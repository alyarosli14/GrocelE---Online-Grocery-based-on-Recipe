<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include("basic/db_connect.php");

if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    die("<script>alert('Please login!'); window.location='login.php';</script>");
}

$order_id = intval($_GET['order_id'] ?? 0);
$total_from_url = floatval($_GET['total'] ?? 0);
$payment_method = $_GET['method'] ?? 'fpx';

if ($order_id <= 0) {
    die("<script>alert('Invalid order!'); window.location='cart.php';</script>");
}

// ✅ Fetch order
$stmt = mysqli_prepare($conn, "SELECT * FROM checkout_item WHERE id_checkout = ?");
mysqli_stmt_bind_param($stmt, "i", $order_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$order = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$order) {
    die("<script>alert('Order not found!'); window.location='cart.php';</script>");
}

if ($order['status'] === 'completed' || $order['status'] === 'processing') {
    die("<script>alert('This order has already been processed!'); window.location='payment-success.php?order_id=" . $order_id . "';</script>");
}

// ✅ Fetch delivery info dari table delivery
$delivery = null;
$stmt_delivery = mysqli_prepare($conn, "SELECT * FROM delivery WHERE id_checkout = ?");
mysqli_stmt_bind_param($stmt_delivery, "i", $order_id);
mysqli_stmt_execute($stmt_delivery);
$result_delivery = mysqli_stmt_get_result($stmt_delivery);
$delivery = mysqli_fetch_assoc($result_delivery);
mysqli_stmt_close($stmt_delivery);

// ✅ Fetch order items - JOIN dengan products untuk dapat itemName
$items = [];
$subtotal = 0;
$stmt = mysqli_prepare($conn, "
    SELECT cid.product_id, cid.quantity, cid.price, cid.subtotal, p.itemName
    FROM checkout_item_details cid
    LEFT JOIN products p ON cid.product_id = p.product_id
    WHERE cid.id_checkout = ?
");
mysqli_stmt_bind_param($stmt, "i", $order_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    // ✅ Convert UPPERCASE to Proper Case
    $row['itemName'] = ucwords(strtolower(trim($row['itemName'] ?? 'Unknown Product')));
    $items[] = $row;
    $subtotal += floatval($row['subtotal']);
}
mysqli_stmt_close($stmt);

$shipping = ($subtotal >= 100) ? 0 : 10.00;
$total = $subtotal + $shipping;

// ✅ Get customer info
$user_id = $order['id_cust'];
$stmt = mysqli_prepare($conn, "SELECT * FROM customer_login WHERE id_cust = ?");
mysqli_stmt_bind_param($stmt, "s", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$customer = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

$name = $customer['name_cust'] ?? 'Guest';
$email = $customer['email_cust'] ?? '';
$phone = $customer['no_cust'] ?? '';
$address = $delivery['delivery_address'] ?? '';
$postcode = $delivery['delivery_postcode'] ?? '';
$city = $delivery['delivery_city'] ?? '';
$state = $delivery['delivery_state'] ?? '';
$delivery_type = $delivery['delivery_type'] ?? 'asap';
$delivery_date = $delivery['delivery_date'] ?? '';
$delivery_time = $delivery['delivery_time'] ?? '';

$banks = [
    'maybank' => ['name' => 'Maybank2u', 'logo' => 'img/maybank.png'],
    'cimb' => ['name' => 'CIMB Clicks', 'logo' => 'img/cimb.png'],
    'rhb' => ['name' => 'RHB Now', 'logo' => 'img/rhb.png'],
    'publicbank' => ['name' => 'Public Bank', 'logo' => 'img/publicbank.png'],
    'hongleong' => ['name' => 'Hong Leong', 'logo' => 'img/hongleong.png'],
    'bankislam' => ['name' => 'Bank Islam', 'logo' => 'img/bankislam.png']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payment - GrocelE'</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css">
<style>
body { background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); min-height: 100vh; padding-top: 100px; padding-bottom: 40px; }
.payment-container { max-width: 900px; margin: 0 auto; }
.payment-header { background: #7cb342; color: white; padding: 20px; border-radius: 10px 10px 0 0; text-align: center; }
.payment-body { background: white; padding: 30px; border-radius: 0 0 10px 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
.section-title { color: #7cb342; font-weight: 700; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #e0e0e0; }
.info-box { background: #f9f9f9; padding: 20px; border-radius: 10px; margin-bottom: 25px; }
.info-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #eee; }
.info-row:last-child { border-bottom: none; }
.info-row strong { color: #555; }
.info-row span { font-weight: 600; color: #333; }
.total-row { background: #e8f5e9; padding: 12px; border-radius: 8px; margin-top: 10px; }
.total-row span { color: #7cb342 !important; font-size: 1.3rem; }
.bank-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin: 20px 0; }
.bank-card { border: 2px solid #ddd; border-radius: 10px; padding: 20px; text-align: center; cursor: pointer; transition: all 0.3s; background: white; }
.bank-card:hover { border-color: #7cb342; transform: translateY(-3px); box-shadow: 0 4px 12px rgba(124, 179, 66, 0.2); }
.bank-card.selected { border-color: #7cb342; background: #e8f5e9; box-shadow: 0 4px 12px rgba(124, 179, 66, 0.3); }
.bank-card input[type="radio"] { display: none; }
.bank-logo { width: 100px; height: 60px; object-fit: contain; margin-bottom: 10px; display: block; margin-left: auto; margin-right: auto; }
.bank-logo-fallback { width: 100px; height: 60px; background: #f0f0f0; border-radius: 8px; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px; color: #7cb342; font-size: 2rem; }
.bank-name { font-weight: 600; color: #333; margin: 0; font-size: 14px; }
.items-table { width: 100%; border-collapse: collapse; margin: 15px 0; }
.items-table th { background: #7cb342; color: white; padding: 10px; text-align: left; }
.items-table td { padding: 10px; border-bottom: 1px solid #eee; }
.btn-pay { background: #7cb342; color: white; padding: 15px 30px; border: none; border-radius: 10px; font-size: 18px; font-weight: 600; width: 100%; cursor: pointer; transition: all 0.3s; margin-top: 20px; }
.btn-pay:hover:not(:disabled) { background: #689f38; transform: translateY(-2px); }
.btn-pay:disabled { background: #ccc; cursor: not-allowed; }
.btn-back { display: block; text-align: center; margin-top: 15px; color: #7cb342; text-decoration: none; font-weight: 600; }
.btn-back:hover { color: #689f38; }
.text-success { color: #7cb342 !important; font-weight: 700; }
.payment-method-badge { display: inline-block; padding: 8px 16px; border-radius: 20px; font-weight: 600; margin-bottom: 20px; }
.payment-method-badge.fpx { background: #e3f2fd; color: #1976d2; }
.payment-method-badge.cod { background: #fff3e0; color: #f57c00; }
@media (max-width: 768px) { .bank-grid { grid-template-columns: repeat(2, 1fr); } }
</style>
</head>
<body>
<div class="payment-container">
    <div class="payment-header">
        <h2><i class="fas fa-credit-card me-2"></i>
            <?php echo $payment_method === 'cod' ? 'Cash on Delivery' : 'Online Payment'; ?>
        </h2>
        <p class="mb-0">
            <?php echo $payment_method === 'cod' ? 'Pay when you receive your order' : 'Secure payment via FPX'; ?>
        </p>
    </div>
    <div class="payment-body">
        <form action="process-payment.php" method="POST" id="paymentForm">
            <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
            <input type="hidden" name="payment_method" value="<?php echo htmlspecialchars($payment_method); ?>">
            
            <div class="payment-method-badge <?php echo $payment_method; ?>">
                <i class="fas fa-<?php echo $payment_method === 'cod' ? 'money-bill-wave' : 'university'; ?> me-2"></i>
                <?php echo $payment_method === 'cod' ? 'Cash on Delivery (COD)' : 'FPX Online Banking'; ?>
            </div>
            
            <h4 class="section-title"><i class="fas fa-receipt me-2"></i>Order Details</h4>
            <div class="info-box">
                <div class="info-row"><strong>Order ID:</strong><span>#<?php echo $order_id; ?></span></div>
                <div class="info-row"><strong>Customer:</strong><span><?php echo htmlspecialchars($name); ?></span></div>
                <div class="info-row"><strong>Email:</strong><span><?php echo htmlspecialchars($email); ?></span></div>
                <div class="info-row"><strong>Phone:</strong><span><?php echo htmlspecialchars($phone); ?></span></div>
                <div class="info-row"><strong>Address:</strong><span><?php echo htmlspecialchars($address); ?></span></div>
                <?php if(!empty($postcode)): ?>
                <div class="info-row"><strong>Postcode:</strong><span><?php echo htmlspecialchars($postcode); ?></span></div>
                <?php endif; ?>
                <?php if(!empty($city)): ?>
                <div class="info-row"><strong>City:</strong><span><?php echo htmlspecialchars($city); ?></span></div>
                <?php endif; ?>
                <?php if(!empty($state)): ?>
                <div class="info-row"><strong>State:</strong><span><?php echo htmlspecialchars($state); ?></span></div>
                <?php endif; ?>
                <div class="info-row"><strong>Delivery Type:</strong><span><?php echo strtoupper($delivery_type); ?></span></div>
                <?php if ($delivery_type === 'scheduled' && $delivery_date): ?>
                <div class="info-row"><strong>Delivery Date:</strong><span><?php echo date('d/m/Y', strtotime($delivery_date)); ?> (<?php echo $delivery_time; ?>)</span></div>
                <?php endif; ?>
            </div>
            
            <h4 class="section-title"><i class="fas fa-shopping-basket me-2"></i>Order Items</h4>
            <table class="items-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th style="text-align:center">Qty</th>
                        <th style="text-align:right">Price</th>
                        <th style="text-align:right">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['itemName'] ?? 'Unknown Product'); ?></td>
                        <td style="text-align:center"><?php echo $item['quantity']; ?></td>
                        <td style="text-align:right">RM <?php echo number_format($item['price'], 2); ?></td>
                        <td style="text-align:right">RM <?php echo number_format($item['subtotal'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div class="info-box mt-3">
                <div class="info-row"><strong>Subtotal (<?php echo count($items); ?> items):</strong><span>RM <?php echo number_format($subtotal, 2); ?></span></div>
                <div class="info-row"><strong>Shipping:</strong><span class="<?php echo $shipping == 0 ? 'text-success' : ''; ?>"><?php echo $shipping == 0 ? 'FREE' : 'RM ' . number_format($shipping, 2); ?></span></div>
                <?php if ($subtotal < 100): ?>
                <div class="alert alert-info py-2 mb-3" style="font-size: 0.85rem;"><i class="fa fa-truck me-1"></i>Add RM <?php echo number_format(100 - $subtotal, 2); ?> more for FREE shipping!</div>
                <?php endif; ?>
                <div class="total-row">
                    <div class="info-row" style="border:none">
                        <strong>Total Amount:</strong>
                        <span>RM <?php echo number_format($total, 2); ?></span>
                    </div>
                </div>
            </div>
            
            <?php if ($payment_method === 'fpx'): ?>
            <h4 class="section-title mt-4"><i class="fas fa-university me-2"></i>Select Your Bank</h4>
            <div class="bank-grid">
                <?php foreach ($banks as $key => $bank): ?>
                <label class="bank-card" onclick="selectBank(this, '<?php echo $key; ?>')">
                    <input type="radio" name="selected_bank" value="<?php echo $key; ?>" required>
                    <img src="<?php echo $bank['logo']; ?>" alt="<?php echo $bank['name']; ?>" class="bank-logo" onerror="this.outerHTML='<div class=\'bank-logo-fallback\'><i class=\'fas fa-university\'></i></div>'">
                    <p class="bank-name"><?php echo $bank['name']; ?></p>
                </label>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="alert alert-warning mt-4" style="border-left: 4px solid #f57c00;">
                <h5><i class="fas fa-info-circle me-2"></i>Cash on Delivery (COD)</h5>
                <p class="mb-2">Please prepare <strong>RM <?php echo number_format($total, 2); ?></strong> in cash when the delivery arrives.</p>
                <p class="mb-0 small">Our delivery personnel will collect the payment upon delivery.</p>
            </div>
            <?php endif; ?>
            
            <button type="submit" class="btn-pay" id="payBtn" <?php echo $payment_method === 'fpx' ? 'disabled' : ''; ?>>
                <i class="fas fa-<?php echo $payment_method === 'cod' ? 'check-circle' : 'lock'; ?> me-2"></i>
                <?php echo $payment_method === 'cod' ? 'CONFIRM ORDER - RM ' . number_format($total, 2) : 'PAY RM ' . number_format($total, 2); ?>
            </button>
        </form>
        
        <a href="checkout.php" class="btn-back">
            <i class="fas fa-arrow-left me-1"></i>Back to Checkout
        </a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function selectBank(element, bankKey) {
    document.querySelectorAll('.bank-card').forEach(card => card.classList.remove('selected'));
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
    document.getElementById('payBtn').disabled = false;
}

document.getElementById('paymentForm').addEventListener('submit', function(e) {
    const paymentMethod = '<?php echo $payment_method; ?>';
    if (paymentMethod === 'fpx') {
        const selectedBank = document.querySelector('input[name="selected_bank"]:checked');
        if (!selectedBank) {
            e.preventDefault();
            alert('Please select a bank!');
            return false;
        }
    }
    const payBtn = document.getElementById('payBtn');
    payBtn.disabled = true;
    payBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
});
</script>
</body>
</html>