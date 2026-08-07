<?php
session_start();
include("basic/db_connect.php");

$order_id = $_GET['order_id'] ?? $_SESSION['current_order_id'] ?? 'ORD-UNKNOWN';
$total = floatval($_GET['total'] ?? 0);
$bank = $_GET['bank'] ?? 'Unknown';

// ✅ Update payment status dalam database
if (isset($conn) && $conn && is_numeric($order_id)) {
    $stmt = mysqli_prepare($conn, "
        UPDATE payment 
        SET payment_status = 'paid'
        WHERE id_checkout = ? 
        AND payment_status = 'pending'
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $order_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

// ✅ FIXED: Baca delivery info dari table delivery
$delivery_info = ['type' => 'asap', 'date' => null, 'time' => null];
$customer_name = 'Customer';
$customer_email = '';

if (isset($conn) && $conn && is_numeric($order_id)) {
    // ✅ Ambil customer info dari checkout_item
    $stmt = mysqli_prepare($conn, "
        SELECT customer_name, customer_email
        FROM checkout_item 
        WHERE id_checkout = ?
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $order_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($row = mysqli_fetch_assoc($result)) {
            $customer_name = $row['customer_name'] ?? 'Customer';
            $customer_email = $row['customer_email'] ?? '';
        }
        mysqli_stmt_close($stmt);
    }
    
    // ✅ FIXED: Ambil delivery info dari table delivery
    $stmt = mysqli_prepare($conn, "
        SELECT delivery_type, delivery_date, delivery_time
        FROM delivery 
        WHERE id_checkout = ?
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $order_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($row = mysqli_fetch_assoc($result)) {
            $delivery_info['type'] = $row['delivery_type'] ?? 'asap';
            $delivery_info['date'] = $row['delivery_date'] ?? null;
            $delivery_info['time'] = $row['delivery_time'] ?? null;
        }
        mysqli_stmt_close($stmt);
    }
}

// Fallback ke session jika database query gagal
if ($customer_name === 'Customer') {
    $customer_name = $_SESSION['temp_checkout']['name'] ?? 'Customer';
    $customer_email = $_SESSION['temp_checkout']['email'] ?? '';
}

if ($delivery_info['type'] === 'asap' && $delivery_info['date'] === null) {
    $session_delivery = $_SESSION['delivery_info'] ?? ['type' => 'asap', 'date' => null, 'time' => null];
    $delivery_info['type'] = $session_delivery['type'];
    $delivery_info['date'] = $session_delivery['date'];
    $delivery_info['time'] = $session_delivery['time'];
}

$payment_method = strtoupper($bank);

// Format delivery display
if ($delivery_info['type'] === 'asap') {
    $delivery_display = 'ASAP (Within 1-2 hours)';
} else {
    $delivery_display = 'Scheduled: ' . date('d M Y', strtotime($delivery_info['date'])) . ' (' . $delivery_info['time'] . ')';
}

// ✅ FIXED: Get cart items dengan structure yang betul
$items = $_SESSION['order_items'] ?? [];

// ✅ FIXED: Group same items dalam receipt DAN convert ke Proper Case
function groupItemsForReceipt($items) {
    $grouped = [];
    foreach ($items as $item) {
        $product_id = $item['id'] ?? $item['product_id'] ?? $item['name'] ?? uniqid();
        // ✅ FIX: Convert UPPERCASE to Proper Case
        $name = $item['name'] ?? $item['itemName'] ?? 'Unknown Product';
        $name = ucwords(strtolower(trim($name)));
        
        if (!isset($grouped[$product_id])) {
            $grouped[$product_id] = [
                'id' => $product_id,
                'name' => $name,
                'price' => floatval($item['price'] ?? 0),
                'qty' => 0,
                'image' => $item['image'] ?? ''
            ];
        }
        $grouped[$product_id]['qty'] += intval($item['qty'] ?? $item['quantity'] ?? 1);
    }
    return array_values($grouped);
}

// ✅ Apply grouping
$items = groupItemsForReceipt($items);

// ✅ Kira semula totals dengan threshold betul
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += floatval($item['price']) * intval($item['qty']);
}

$shipping = ($subtotal >= 100) ? 0 : 10.00;
$total = $subtotal + $shipping;

// Clear session data
unset($_SESSION['cart']);
unset($_SESSION['temp_checkout']);
unset($_SESSION['delivery_info']);
unset($_SESSION['order_items']);
unset($_SESSION['order_totals']);
unset($_SESSION['current_order_id']);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment Success - GrocelE'</title>
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body { 
            font-family: Arial; 
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); 
            padding: 40px 20px; 
            min-height: 100vh;
        }
        
        .success-box { 
            max-width: 600px; 
            margin: 0 auto 30px;
            background: white; 
            padding: 40px; 
            border-radius: 20px; 
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .checkmark { 
            font-size: 80px; 
            color: #7cb342; 
            margin-bottom: 20px;
            animation: scaleIn 0.5s ease;
        }
        
        @keyframes scaleIn {
            from { transform: scale(0); }
            to { transform: scale(1); }
        }
        
        h1 { color: #7cb342; margin-bottom: 15px; }
        
        .info { 
            background: #f5f5f5; 
            padding: 20px; 
            border-radius: 10px; 
            margin: 20px 0; 
            text-align: left;
        }
        
        .info p { margin: 10px 0; }
        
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
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .btn-print { background: #7cb342; color: white; }
        .btn-print:hover { background: #689f38; transform: translateY(-2px); }
        
        .btn-home { background: #6c757d; color: white; }
        .btn-home:hover { background: #5a6268; transform: translateY(-2px); }
        
        .receipt {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .receipt-header {
            text-align: center;
            border-bottom: 3px solid #7cb342;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        
        .receipt-header h1 {
            color: #7cb342;
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .receipt-header p {
            color: #666;
            font-size: 1rem;
        }
        
        .receipt-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .receipt-info div {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 8px;
        }
        
        .receipt-info strong {
            display: block;
            color: #7cb342;
            margin-bottom: 5px;
            font-size: 0.9rem;
        }
        
        .receipt-table {
            width: 100%;
            border-collapse: collapse;
            margin: 30px 0;
        }
        
        .receipt-table th {
            background: #7cb342;
            color: white;
            padding: 12px;
            text-align: left;
        }
        
        .receipt-table td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .receipt-table tr:nth-child(even) {
            background: #f9f9f9;
        }
        
        .receipt-totals {
            margin-top: 30px;
            text-align: right;
        }
        
        .receipt-totals div {
            margin: 10px 0;
            font-size: 1.1rem;
        }
        
        .receipt-totals .total {
            font-size: 1.5rem;
            font-weight: bold;
            color: #7cb342;
            border-top: 2px solid #7cb342;
            padding-top: 15px;
            margin-top: 15px;
        }
        
        .receipt-footer {
            text-align: center;
            margin-top: 40px;
            padding-top: 20px;
            border-top: 2px solid #e0e0e0;
            color: #666;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            .success-box, .btn-group {
                display: none !important;
            }
            .receipt {
                box-shadow: none;
                margin: 0;
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="success-box">
        <div class="checkmark">✓</div>
        <h1>Payment Successful!</h1>
        <p>Thank you for your purchase!</p>
        
        <div class="info">
            <p><strong>Order ID:</strong> <?php echo htmlspecialchars($order_id); ?></p>
            <p><strong>Amount Paid:</strong> RM <?php echo number_format($total, 2); ?></p>
            <p><strong>Payment Method:</strong> <?php echo htmlspecialchars($payment_method); ?></p>
            <p><strong>Delivery:</strong> <?php echo htmlspecialchars($delivery_display); ?></p>
            <p><strong>Status:</strong> <span style="color: #7cb342; font-weight: bold;">PAID</span></p>
        </div>
        
        <div class="btn-group">
            <button onclick="window.print()" class="btn btn-print">
                <i class="fas fa-print"></i> Print / Save as PDF
            </button>
            <a href="index.php" class="btn btn-home">
                <i class="fas fa-home"></i> Back to Home
            </a>
        </div>
    </div>
    
    <div class="receipt">
        <div class="receipt-header">
            <h1>GrocelE'</h1>
            <p>Fresh Ingredients, Authentic Flavors</p>
        </div>
        
        <div class="receipt-info">
            <div>
                <strong>Order ID</strong>
                <?php echo htmlspecialchars($order_id); ?>
            </div>
            <div>
                <strong>Date</strong>
                <?php echo date('d M Y, h:i A'); ?>
            </div>
            <div>
                <strong>Customer</strong>
                <?php echo htmlspecialchars($customer_name); ?>
            </div>
            <div>
                <strong>Email</strong>
                <?php echo htmlspecialchars($customer_email); ?>
            </div>
            <div>
                <strong>Payment Method</strong>
                <?php echo htmlspecialchars($payment_method); ?>
            </div>
            <div>
                <strong>Delivery</strong>
                <?php echo htmlspecialchars($delivery_display); ?>
            </div>
        </div>
        
        <table class="receipt-table">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Qty</th>
                    <th>Price</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                <tr>
                    <td colspan="4" style="text-align: center; padding: 20px; color: #999;">
                        No items found
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['name']); ?></td>
                        <td><?php echo intval($item['qty']); ?></td>
                        <td>RM <?php echo number_format($item['price'], 2); ?></td>
                        <td>RM <?php echo number_format($item['price'] * $item['qty'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="receipt-totals">
            <div>Subtotal: <strong>RM <?php echo number_format($subtotal, 2); ?></strong></div>
            <div>Shipping: <strong><?php echo $shipping == 0 ? 'FREE' : 'RM ' . number_format($shipping, 2); ?></strong></div>
            <div class="total">TOTAL: RM <?php echo number_format($total, 2); ?></div>
        </div>
        
        <div class="receipt-footer">
            <p>Thank you for shopping with GrocelE'!</p>
            <p>For inquiries: support@grocele.com | +60 12-345 6789</p>
        </div>
    </div>
</body>
</html>