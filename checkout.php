<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include("basic/db_connect.php");
include("postcode_mapping.php"); // ✅ Include postcode database

if (!$conn) {
    die("Database connection failed!");
}

if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    header("Location: login.php");
    exit();
}

if (empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit();
}

$user_id = $_SESSION['user_id'] ?? '';
if (empty($user_id)) {
    $user_email = $_SESSION['email'] ?? '';
    if (!empty($user_email)) {
        $stmt = mysqli_prepare($conn, "SELECT id_cust FROM customer_login WHERE email_cust = ?");
        mysqli_stmt_bind_param($stmt, "s", $user_email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($row = mysqli_fetch_assoc($result)) {
            $user_id = $row['id_cust'];
            $_SESSION['user_id'] = $user_id;
        }
        mysqli_stmt_close($stmt);
    }
}

if (empty($user_id)) {
    header("Location: login.php");
    exit();
}

// Calculate totals
$subtotal = 0;
foreach ($_SESSION['cart'] as $item) {
    $subtotal += floatval($item['price']) * intval($item['qty']);
}
$shipping = ($subtotal >= 100) ? 0 : 10.00;
$grand_total = $subtotal + $shipping;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $postcode = trim($_POST['postcode'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $payment_method = $_POST['payment_method'] ?? 'fpx';
    $delivery_type = $_POST['delivery_type'] ?? 'asap';
    $delivery_date = !empty($_POST['delivery_date']) ? $_POST['delivery_date'] : null;
    $delivery_time = !empty($_POST['delivery_time']) ? $_POST['delivery_time'] : null;
    
    // ✅ VALIDATION
    $errors = [];
    
    if (empty($full_name) || empty($email) || empty($phone) || empty($address) || empty($postcode) || empty($city) || empty($state)) {
        $errors[] = "Please fill in all required fields!";
    }
    
    // Phone validation (Malaysia format)
    if (!empty($phone)) {
        $phone_clean = preg_replace('/[^0-9]/', '', $phone);
        if (!preg_match('/^01[0-9]{8,9}$/', $phone_clean)) {
            $errors[] = "Invalid phone number format! Use format: 01X-XXXXXXX or 01XXXXXXXX";
        }
    }
    
    // Email validation
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format!";
    }
    
    // Postcode validation (5 digits)
    if (!empty($postcode) && !preg_match('/^\d{5}$/', $postcode)) {
        $errors[] = "Postcode must be 5 digits!";
    }
    
    // ✅ Payment method validation
    if (!in_array($payment_method, ['fpx', 'cod'])) {
        $errors[] = "Invalid payment method selected!";
    }
    
    // ✅ Scheduled delivery validation
    if ($delivery_type === 'scheduled') {
        if (empty($delivery_date)) {
            $errors[] = "Please select a delivery date for scheduled delivery!";
        }
        if (empty($delivery_time)) {
            $errors[] = "Please select a delivery time for scheduled delivery!";
        }
        // Check if date is not in the past
        if (!empty($delivery_date) && strtotime($delivery_date) < strtotime(date('Y-m-d'))) {
            $errors[] = "Delivery date cannot be in the past!";
        }
    }
    
    if (empty($errors)) {
        mysqli_begin_transaction($conn);
        
        try {
            // Insert into checkout_item
            $stmt_order = mysqli_prepare($conn, "INSERT INTO checkout_item (id_cust, customer_name, customer_email, customer_phone, tot_price, status) VALUES (?, ?, ?, ?, ?, 'pending')");
            if (!$stmt_order) throw new Exception("Order prepare failed: " . mysqli_error($conn));
            mysqli_stmt_bind_param($stmt_order, "ssssd", $user_id, $full_name, $email, $phone, $grand_total);
            if (!mysqli_stmt_execute($stmt_order)) throw new Exception("Order execute failed: " . mysqli_stmt_error($stmt_order));
            $checkout_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt_order);
            
            // Insert into delivery
            $stmt_delivery = mysqli_prepare($conn, "INSERT INTO delivery (id_checkout, delivery_address, delivery_postcode, delivery_city, delivery_state, delivery_type, delivery_date, delivery_time) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt_delivery) throw new Exception("Delivery prepare failed: " . mysqli_error($conn));
            mysqli_stmt_bind_param($stmt_delivery, "isssssss", $checkout_id, $address, $postcode, $city, $state, $delivery_type, $delivery_date, $delivery_time);
            if (!mysqli_stmt_execute($stmt_delivery)) throw new Exception("Delivery execute failed: " . mysqli_stmt_error($stmt_delivery));
            mysqli_stmt_close($stmt_delivery);
            
            // Insert into payment
            $stmt_payment = mysqli_prepare($conn, "INSERT INTO payment (id_checkout, payment_method, payment_status, amount) VALUES (?, ?, 'pending', ?)");
            if (!$stmt_payment) throw new Exception("Payment prepare failed: " . mysqli_error($conn));
            mysqli_stmt_bind_param($stmt_payment, "isd", $checkout_id, $payment_method, $grand_total);
            if (!mysqli_stmt_execute($stmt_payment)) throw new Exception("Payment execute failed: " . mysqli_stmt_error($stmt_payment));
            mysqli_stmt_close($stmt_payment);
            
            // Insert into checkout_item_details
            foreach ($_SESSION['cart'] as $item) {
                $product_id = $item['id'] ?? '';
                $price = floatval($item['price']);
                $qty = intval($item['qty']);
                $item_subtotal = $price * $qty;
                
                $stmt_detail = mysqli_prepare($conn, "INSERT INTO checkout_item_details (id_checkout, product_id, quantity, price, subtotal) VALUES (?, ?, ?, ?, ?)");
                if (!$stmt_detail) throw new Exception("Detail prepare failed: " . mysqli_error($conn));
                mysqli_stmt_bind_param($stmt_detail, "isidd", $checkout_id, $product_id, $qty, $price, $item_subtotal);
                if (!mysqli_stmt_execute($stmt_detail)) throw new Exception("Detail execute failed: " . mysqli_stmt_error($stmt_detail));
                mysqli_stmt_close($stmt_detail);
            }
            
            mysqli_commit($conn);
            
            // ✅ Clear cart AFTER order is successful
            unset($_SESSION['cart']);
            
            // ✅ Redirect to payment page with order_id AND payment_method
            header("Location: payment.php?order_id=" . $checkout_id . "&total=" . $grand_total . "&method=" . urlencode($payment_method));
            exit();
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $errors[] = "Order failed: " . $e->getMessage();
        }
    }
}

// Get customer info
$stmt = mysqli_prepare($conn, "SELECT * FROM customer_login WHERE id_cust = ?");
mysqli_stmt_bind_param($stmt, "s", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$customer = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

$name = $customer['name_cust'] ?? '';
$email = $customer['email_cust'] ?? '';
$phone = $customer['no_cust'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - GrocelE'</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css">
    <style>
        body { background: #f8f9fa; padding-top: 100px; }
        .checkout-container { max-width: 900px; margin: 0 auto; }
        .checkout-header { background: #7cb342; color: white; padding: 20px; border-radius: 10px 10px 0 0; text-align: center; }
        .checkout-body { background: white; padding: 30px; border-radius: 0 0 10px 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .section-title { color: #7cb342; font-weight: 700; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #e0e0e0; }
        .form-control:focus { border-color: #7cb342; box-shadow: 0 0 0 0.2rem rgba(124, 179, 66, 0.25); }
        .form-control.is-valid { border-color: #28a745; }
        .form-control.is-invalid { border-color: #dc3545; }
        .btn-checkout { background: #7cb342; color: white; padding: 15px 30px; border: none; border-radius: 10px; font-size: 18px; font-weight: 600; width: 100%; cursor: pointer; transition: all 0.3s; margin-top: 20px; }
        .btn-checkout:hover { background: #689f38; transform: translateY(-2px); }
        .alert { border-radius: 10px; }
        .validation-feedback { font-size: 0.75rem; margin-top: 5px; display: flex; align-items: center; gap: 5px; }
        .validation-feedback.valid { color: #28a745; }
        .validation-feedback.invalid { color: #dc3545; }
        .postcode-success { background: #d4edda; color: #155724; padding: 10px; border-radius: 8px; margin-top: 10px; display: none; }
        .postcode-success.show { display: block; }
        .payment-method-info { background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; border-radius: 8px; margin-top: 10px; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="checkout-container">
        <div class="checkout-header">
            <h2><i class="fas fa-shopping-cart me-2"></i>Checkout</h2>
            <p class="mb-0">Complete your order</p>
        </div>
        <div class="checkout-body">
            <?php if(!empty($errors)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php foreach($errors as $error): ?>
                    <div><?php echo $error; ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <form method="POST" action="checkout.php" id="checkoutForm">
                <h4 class="section-title"><i class="fas fa-user me-2"></i>Customer Information</h4>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($name); ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" id="emailInput" class="form-control" value="<?php echo htmlspecialchars($email); ?>" required>
                        <div id="emailFeedback" class="validation-feedback"></div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone *</label>
                        <input type="tel" name="phone" id="phoneInput" class="form-control" placeholder="01X-XXXXXXX or 01XXXXXXXX" value="<?php echo htmlspecialchars($phone); ?>" required>
                        <div id="phoneFeedback" class="validation-feedback"></div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Payment Method *</label>
                        <select name="payment_method" id="paymentMethod" class="form-control" required>
                            <option value="fpx">FPX Online Banking</option>
                            <option value="cod">Cash on Delivery (COD)</option>
                        </select>
                        <div id="paymentMethodInfo" class="payment-method-info" style="display:none;">
                            <i class="fas fa-info-circle me-2"></i>
                            <span id="paymentMethodText"></span>
                        </div>
                    </div>
                </div>
                
                <h4 class="section-title mt-4"><i class="fas fa-truck me-2"></i>Delivery Information</h4>
                <div class="mb-3">
                    <label class="form-label">Address *</label>
                    <textarea name="address" class="form-control" rows="3" placeholder="e.g. No. 12, Jalan Bunga Raya, Taman Melati" required></textarea>
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Postcode *</label>
                        <input type="text" name="postcode" id="postcodeInput" class="form-control" maxlength="5" placeholder="5 digits" required>
                        <div id="postcodeFeedback" class="validation-feedback"></div>
                        <div id="postcodeSuccess" class="postcode-success">
                            <i class="fas fa-check-circle me-2"></i>
                            <span id="postcodeSuccessText"></span>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">City *</label>
                        <input type="text" name="city" id="cityInput" class="form-control" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">State *</label>
                        <input type="text" name="state" id="stateInput" class="form-control" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Delivery Type</label>
                        <select name="delivery_type" class="form-control" id="deliveryType">
                            <option value="asap">ASAP (Within 1-2 hours)</option>
                            <option value="scheduled">Scheduled</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-3" id="deliveryDateGroup" style="display:none;">
                        <label class="form-label">Delivery Date *</label>
                        <input type="date" name="delivery_date" id="deliveryDateInput" class="form-control">
                    </div>
                    <div class="col-md-3 mb-3" id="deliveryTimeGroup" style="display:none;">
                        <label class="form-label">Delivery Time *</label>
                        <input type="time" name="delivery_time" class="form-control">
                    </div>
                </div>
                
                <h4 class="section-title mt-4"><i class="fas fa-receipt me-2"></i>Order Summary</h4>
                <div class="alert alert-info">
                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal:</span>
                        <strong>RM <?php echo number_format($subtotal, 2); ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Shipping:</span>
                        <strong><?php echo $shipping == 0 ? 'FREE' : 'RM ' . number_format($shipping, 2); ?></strong>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between">
                        <span style="font-size: 1.2rem; font-weight: 700;">Total:</span>
                        <strong style="font-size: 1.2rem; color: #7cb342;">RM <?php echo number_format($grand_total, 2); ?></strong>
                    </div>
                </div>
                
                <button type="submit" class="btn-checkout">
                    <i class="fas fa-credit-card me-2"></i>Proceed to Payment
                </button>
            </form>
        </div>
    </div>
    
    <script>
        // ✅ POSTCODE DATABASE
        const postcodeMapping = <?php echo json_encode($postcode_mapping); ?>;
        
        // ==========================================
        // PAYMENT METHOD INFO
        // ==========================================
        const paymentMethodSelect = document.getElementById('paymentMethod');
        const paymentMethodInfo = document.getElementById('paymentMethodInfo');
        const paymentMethodText = document.getElementById('paymentMethodText');
        
        paymentMethodSelect.addEventListener('change', function() {
            if (this.value === 'cod') {
                paymentMethodInfo.style.display = 'block';
                paymentMethodText.innerHTML = '<strong>Cash on Delivery (COD)</strong> - Pay cash when the delivery arrives. Please prepare <strong>RM <?php echo number_format($grand_total, 2); ?></strong> in exact amount.';
            } else {
                paymentMethodInfo.style.display = 'none';
            }
        });
        
        // ==========================================
        // DELIVERY TYPE TOGGLE
        // ==========================================
        document.getElementById('deliveryType').addEventListener('change', function() {
            const showScheduled = this.value === 'scheduled';
            document.getElementById('deliveryDateGroup').style.display = showScheduled ? 'block' : 'none';
            document.getElementById('deliveryTimeGroup').style.display = showScheduled ? 'block' : 'none';
        });
        
        // ==========================================
        // ✅ PREVENT PAST DATES - DELIVERY DATE
        // ==========================================
        const deliveryDateInput = document.getElementById('deliveryDateInput');
        if (deliveryDateInput) {
            const today = new Date().toISOString().split('T')[0]; // Format: YYYY-MM-DD
            deliveryDateInput.setAttribute('min', today);
            
            // Optional: Add validation on change
            deliveryDateInput.addEventListener('change', function() {
                const selectedDate = new Date(this.value);
                const todayDate = new Date(today);
                
                if (selectedDate < todayDate) {
                    alert('You cannot select a past date!');
                    this.value = ''; // Clear the invalid date
                }
            });
        }
        
        // ==========================================
        // PHONE VALIDATION
        // ==========================================
        const phoneInput = document.getElementById('phoneInput');
        const phoneFeedback = document.getElementById('phoneFeedback');
        
        phoneInput.addEventListener('input', function() {
            const phone = this.value.replace(/[^0-9-]/g, '');
            const phoneClean = phone.replace(/[^0-9]/g, '');
            
            if (phone === '') {
                this.classList.remove('is-valid', 'is-invalid');
                phoneFeedback.innerHTML = '';
                phoneFeedback.className = 'validation-feedback';
            } else if (/^01[0-9]-?[0-9]{7,8}$/.test(phone) || /^01[0-9]{8,9}$/.test(phoneClean)) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
                phoneFeedback.innerHTML = '<i class="fas fa-check-circle"></i> Valid phone number';
                phoneFeedback.className = 'validation-feedback valid';
            } else {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                phoneFeedback.innerHTML = '<i class="fas fa-exclamation-circle"></i> Format: 01X-XXXXXXX or 01XXXXXXXX';
                phoneFeedback.className = 'validation-feedback invalid';
            }
        });
        
        // ==========================================
        // EMAIL VALIDATION
        // ==========================================
        const emailInput = document.getElementById('emailInput');
        const emailFeedback = document.getElementById('emailFeedback');
        
        emailInput.addEventListener('input', function() {
            const email = this.value;
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            
            if (email === '') {
                this.classList.remove('is-valid', 'is-invalid');
                emailFeedback.innerHTML = '';
                emailFeedback.className = 'validation-feedback';
            } else if (emailPattern.test(email)) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
                emailFeedback.innerHTML = '<i class="fas fa-check-circle"></i> Valid email';
                emailFeedback.className = 'validation-feedback valid';
            } else {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                emailFeedback.innerHTML = '<i class="fas fa-exclamation-circle"></i> Invalid email format';
                emailFeedback.className = 'validation-feedback invalid';
            }
        });
        
        // ==========================================
        // POSTCODE VALIDATION + AUTO-FILL
        // ==========================================
        const postcodeInput = document.getElementById('postcodeInput');
        const postcodeFeedback = document.getElementById('postcodeFeedback');
        const postcodeSuccess = document.getElementById('postcodeSuccess');
        const postcodeSuccessText = document.getElementById('postcodeSuccessText');
        const cityInput = document.getElementById('cityInput');
        const stateInput = document.getElementById('stateInput');
        
        let postcodeTimeout = null;
        
        postcodeInput.addEventListener('input', function() {
            // Only allow numbers
            this.value = this.value.replace(/[^0-9]/g, '');
            
            // Limit to 5 digits
            if (this.value.length > 5) {
                this.value = this.value.substring(0, 5);
            }
            
            const postcode = this.value;
            
            // Clear previous timeout
            if (postcodeTimeout) {
                clearTimeout(postcodeTimeout);
            }
            
            // Reset fields
            postcodeSuccess.classList.remove('show');
            
            if (postcode === '') {
                this.classList.remove('is-valid', 'is-invalid');
                postcodeFeedback.innerHTML = '';
                postcodeFeedback.className = 'validation-feedback';
                cityInput.value = '';
                stateInput.value = '';
            } else if (postcode.length === 5) {
                // Check if postcode exists in database
                if (postcodeMapping[postcode]) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                    postcodeFeedback.innerHTML = '<i class="fas fa-check-circle"></i> Valid postcode';
                    postcodeFeedback.className = 'validation-feedback valid';
                    
                    // Auto-fill city and state
                    const location = postcodeMapping[postcode];
                    cityInput.value = location.city;
                    stateInput.value = location.state;
                    
                    // Show success message
                    postcodeSuccessText.textContent = `Auto-filled: ${location.city}, ${location.state}`;
                    postcodeSuccess.classList.add('show');
                    
                    // Hide after 3 seconds
                    setTimeout(() => {
                        postcodeSuccess.classList.remove('show');
                    }, 3000);
                } else {
                    this.classList.remove('is-valid');
                    this.classList.add('is-invalid');
                    postcodeFeedback.innerHTML = '<i class="fas fa-exclamation-circle"></i> Postcode not found';
                    postcodeFeedback.className = 'validation-feedback invalid';
                    cityInput.value = '';
                    stateInput.value = '';
                }
            } else {
                this.classList.remove('is-valid', 'is-invalid');
                postcodeFeedback.innerHTML = '<i class="fas fa-info-circle"></i> Enter 5 digits';
                postcodeFeedback.className = 'validation-feedback';
            }
        });
        
        // ==========================================
        // FORM SUBMISSION VALIDATION
        // ==========================================
        document.getElementById('checkoutForm').addEventListener('submit', function(e) {
            let isValid = true;
            let firstError = null;
            
            // Validate phone
            const phone = phoneInput.value.replace(/[^0-9-]/g, '');
            const phoneClean = phone.replace(/[^0-9]/g, '');
            if (!/^01[0-9]-?[0-9]{7,8}$/.test(phone) && !/^01[0-9]{8,9}$/.test(phoneClean)) {
                phoneInput.classList.add('is-invalid');
                isValid = false;
                if (!firstError) firstError = phoneInput;
            }
            
            // Validate email
            const email = emailInput.value;
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailPattern.test(email)) {
                emailInput.classList.add('is-invalid');
                isValid = false;
                if (!firstError) firstError = emailInput;
            }
            
            // Validate postcode
            const postcode = postcodeInput.value;
            if (!/^\d{5}$/.test(postcode)) {
                postcodeInput.classList.add('is-invalid');
                isValid = false;
                if (!firstError) firstError = postcodeInput;
            }
            
            // ✅ Validate scheduled delivery
            const deliveryType = document.getElementById('deliveryType').value;
            if (deliveryType === 'scheduled') {
                const deliveryDate = document.querySelector('input[name="delivery_date"]').value;
                const deliveryTime = document.querySelector('input[name="delivery_time"]').value;
                
                if (!deliveryDate) {
                    alert('Please select a delivery date for scheduled delivery!');
                    isValid = false;
                    if (!firstError) firstError = document.querySelector('input[name="delivery_date"]');
                }
                
                if (!deliveryTime) {
                    alert('Please select a delivery time for scheduled delivery!');
                    isValid = false;
                    if (!firstError) firstError = document.querySelector('input[name="delivery_time"]');
                }
            }
            
            // If validation fails, prevent form submission
            if (!isValid) {
                e.preventDefault();
                if (firstError) {
                    firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstError.focus();
                }
            }
        }); // ✅ CLOSED form submit event listener
    </script>
</body>
</html>