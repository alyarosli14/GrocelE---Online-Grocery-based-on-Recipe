<?php
session_start();
$host = "localhost";
$username = "root";
$password = "";
$dbname = "grocele";
$conn = mysqli_connect($host, $username, $password, $dbname);
if (!$conn) { die("Connection failed: " . mysqli_connect_error()); }
mysqli_set_charset($conn, "utf8mb4");

define('SITE_NAME', "GrocelE'");
define('SITE_EMAIL', "grocele@email.com");
define('SITE_LOCATION', 'Kuala Lumpur, Malaysia');
define('SITE_PHONE', '+0123 4567 8910');
define('CURRENCY', 'RM');

if (!isset($_SESSION['cart'])) { $_SESSION['cart'] = []; }

function getProductsFromDB($conn) {
    $products = [];
    // ✅ FIXED: Use correct column names with backticks for "price (RM)"
    $query = "SELECT `product_id`, `category`, `itemName`, `measurement`, `price (RM)`, `image`, `filterElement`, `stock` FROM products ORDER BY category, itemName";
    $result = mysqli_query($conn, $query);
    
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $formattedName = ucwords(strtolower(trim($row['itemName'])));
            $formattedMeasurement = strtolower(trim($row['measurement']));
            $imagePath = !empty(trim($row['image'])) ? trim($row['image']) : 'img/default-product.jpg';
            if (!file_exists($imagePath)) { $imagePath = 'img/default-product.jpg'; }
            
            $products[] = [
                'id' => trim($row['product_id']),
                'category' => trim($row['category']),
                'name' => $formattedName,
                'measurement' => $formattedMeasurement,
                'price' => floatval($row['price (RM)']),
                'image' => $imagePath,
                'filterElement' => trim($row['filterElement']),
                'stock' => intval($row['stock'] ?? 0)
            ];
        }
    }
    return $products;
}

function shuffleArray($arr) { $s = $arr; shuffle($s); return $s; }

function filterProducts($products, $filters) {
    $result = $products;
    if (!empty($filters['onSale'])) {
        $result = array_filter($result, fn($p) => $p['filterElement'] === 'ON SALE');
    }
    if (!empty($filters['bestSeller'])) {
        $result = array_filter($result, fn($p) => $p['filterElement'] === 'BEST SELLER');
    }
    if (!empty($filters['priceSort'])) {
        usort($result, function($a,$b) use ($filters) {
            return $filters['priceSort'] === 'asc' ? $a['price'] <=> $b['price'] : $b['price'] <=> $a['price'];
        });
    }
    return array_values($result);
}

function searchProducts($products, $q) {
    $q = strtolower(trim($q));
    if (!$q) return $products;
    return array_values(array_filter($products, fn($p) => 
        stripos($p['name'], $q) !== false || stripos($p['category'], $q) !== false));
}

function array_first($arr, $cb) { 
    foreach($arr as $i) { if($cb($i)) return $i; }
    return null; 
}

function calculateCartTotal() {
    $total = 0;
    foreach ($_SESSION['cart'] ?? [] as $item) {
        $total += intval($item['qty'] ?? 0);
    }
    return $total;
}

$allProducts = getProductsFromDB($conn);
$displayedProducts = $allProducts;
$searchQuery = $_GET['q'] ?? '';
$filters = [
    'onSale' => $_GET['onSale'] ?? null,
    'bestSeller' => $_GET['bestSeller'] ?? null,
    'priceSort' => $_GET['priceSort'] ?? null,
];

if (!empty($searchQuery)) {
    $displayedProducts = searchProducts($allProducts, $searchQuery);
} elseif (isset($_GET['apply_filter'])) {
    $displayedProducts = filterProducts($allProducts, $filters);
}

if (count($displayedProducts) > 20 && empty($searchQuery) && !isset($_GET['apply_filter'])) {
    $displayedProducts = array_slice(shuffleArray($displayedProducts), 0, 20);
}

$filterNotifMessage = '';
if (isset($_GET['apply_filter'])) {
    $appliedFiltersText = [];
    if (!empty($filters['onSale'])) $appliedFiltersText[] = 'ON SALE';
    if (!empty($filters['bestSeller'])) $appliedFiltersText[] = 'BEST SELLER';
    $hasPriceSort = !empty($filters['priceSort']);
    if ($hasPriceSort) {
        $appliedFiltersText[] = ($filters['priceSort'] === 'asc' ? 'LOWEST TO HIGHEST' : 'HIGHEST TO LOWEST') . ' price range';
    }
    $count = count($appliedFiltersText);
    if ($count === 1) {
        $filterNotifMessage = $appliedFiltersText[0] . ($hasPriceSort ? ' is applied' : ' filter is applied');
    } elseif ($count === 2) {
        $filterNotifMessage = $appliedFiltersText[0] . ' and ' . $appliedFiltersText[1] . ($hasPriceSort ? ' is applied' : ' filter is applied');
    } elseif ($count === 3) {
        $filterNotifMessage = $appliedFiltersText[0] . ', ' . $appliedFiltersText[1] . ' and ' . $appliedFiltersText[2] . ' is applied';
    }
}

// Handle cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_action'])) {
    $action = $_POST['cart_action'] ?? '';
    $pid = $_POST['product_id'] ?? '';
    $qty = max(1, (int)($_POST['quantity'] ?? 1));
    
    if ($action === 'add' && $pid) {
        $product = array_first($allProducts, fn($p) => $p['id'] === $pid);
        if ($product) {
            $cart_key = "product_{$pid}";
            if (!isset($_SESSION['cart'][$cart_key])) {
                $_SESSION['cart'][$cart_key] = [
                    'id' => $product['id'],
                    'name' => $product['name'],
                    'price' => floatval($product['price']),
                    'image' => $product['image'] ?? 'img/placeholder.jpg',
                    'qty' => $qty,
                    'is_recipe' => false,
                    'recipe_name' => ''
                ];
            } else {
                $_SESSION['cart'][$cart_key]['qty'] += $qty;
            }
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'name' => $product['name'], 'cart_count' => calculateCartTotal()]);
                exit;
            }
            
            header("Location: " . $_SERVER['PHP_SELF'] . "?added=1&name=" . urlencode($product['name']));
            exit;
        }
    }
}

$cartCount = calculateCartTotal();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo SITE_NAME; ?> - Products</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.4.1/font/bootstrap-icons.css" rel="stylesheet">
<link href="lib/lightbox/css/lightbox.min.css" rel="stylesheet">
<link href="lib/owlcarousel/assets/owl.carousel.min.css" rel="stylesheet">
<link href="css/bootstrap.min.css" rel="stylesheet">
<link href="css/style.css" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Open Sans', sans-serif}
.topbar { background-color: #7cb342 !important; }
.topbar a { color: #fff !important; text-decoration: none; }
.navbar-brand h1 { color: #7cb342 !important; font-family: 'Raleway', sans-serif; }
.navbar-nav .nav-link { color: #666 !important; font-weight: 500; padding: 10px 15px !important; transition: color 0.3s; }
.navbar-nav .nav-link:hover, .navbar-nav .nav-link.active { color: #7cb342 !important; }
.btn-search { width: 45px; height: 45px; }
.shop-hero{ position:relative; height:400px; background-image:url('img/productsheader.jpg'); background-size:cover; background-position:center; display:flex; align-items:center; justify-content:center; margin-top: 150px; }
.shop-hero::before{ content:''; position:absolute; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,.5); }
.shop-hero-content{ position:relative; z-index:1; text-align:center; }
.shop-hero-title{ font-size:72px; font-weight:700; color:#fff; text-shadow:2px 2px 4px rgba(0,0,0,.5); font-family: 'Raleway', sans-serif; }
.filter-promo-container{ display:flex; padding:30px 5%; background:#f5f5f5; gap:20px; }
.filter-section{ width:25%; background:#d4edc4; padding:20px; border-radius:15px; height:fit-content; }
.filter-header{ display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; padding-bottom:10px; border-bottom:2px solid #7cb342; }
.filter-title{ font-size:18px; font-weight:600; color:#333; }
.filter-icon{ font-size:20px; color:#333; cursor:pointer; }
.filter-option{ margin-bottom:15px; }
.filter-label{ display:flex; align-items:center; gap:10px; cursor:pointer; font-size:15px; color:#333; }
.filter-label input[type=checkbox]{ width:18px; height:18px; cursor:pointer; accent-color:#7cb342; }
.price-range-options{ margin-left:28px; margin-top:10px; display:none; }
.price-range-options.show{ display:block; }
.radio-option{ display:flex; align-items:center; gap:8px; margin-bottom:8px; cursor:pointer; }
.radio-option input[type=radio]{ width:16px; height:16px; cursor:pointer; accent-color:#7cb342; }
.radio-option label{ cursor:pointer; font-size:14px; color:#555; }
.filter-btn{ width:100%; padding:12px; background:#7cb342; color:#fff; border:none; border-radius:8px; font-size:16px; font-weight:600; cursor:pointer; margin-top:20px; transition:background .3s; }
.filter-btn:hover{ background:#689f38; }
.promo-slider-wrapper{ width:75%; }
.promo-slider{ position:relative; width:100%; height:400px; overflow:hidden; border-radius:20px; box-shadow:0 8px 30px rgba(0,0,0,0.15); }
.promo-slides{ display:flex; transition:transform .5s ease-in-out; height:100%; }
.promo-slide{ min-width:100%; height:100%; position:relative; }
.promo-slide img{ width:100%; height:100%; object-fit:cover; border-radius:20px; }
.promo-slider-btn{ position:absolute; top:50%; transform:translateY(-50%); background:#fff; border:none; width:50px; height:50px; border-radius:50%; cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:20px; color:#333; box-shadow:0 2px 10px rgba(0,0,0,.2); transition:all .3s; z-index:10; }
.promo-slider-btn:hover{ background:#7cb342; color:#fff; }
.promo-slider-btn.prev{ left:20px; }
.promo-slider-btn.next{ right:20px; }
.promo-slider-dots{ position:absolute; bottom:20px; left:50%; transform:translateX(-50%); display:flex; gap:10px; z-index:10; }
.promo-dot{ width:12px; height:12px; border-radius:50%; background:rgba(255,255,255,.5); cursor:pointer; transition:all .3s; }
.promo-dot.active{ background:#fff; width:30px; border-radius:6px; }
.search-categories-container{ padding:40px 5%; background:#fff; }
.categories-title{ text-align:center; font-size:28px; font-weight:600; color:#333; margin-bottom:30px; }
.categories-grid{ display:grid; grid-template-columns:repeat(6,1fr); gap:25px; max-width:1400px; margin:0 auto; }
.category-box{ background:#fff; border-radius:15px; padding:20px; text-align:center; cursor:pointer; transition:all .3s; border:2px solid #f0f0f0; box-shadow:0 2px 10px rgba(0,0,0,.05); }
.category-box:hover{ transform:translateY(-5px); box-shadow:0 5px 20px rgba(0,0,0,.1); border-color:#7cb342; }
.category-image{ width:100%; height:120px; object-fit:contain; margin-bottom:15px; }
.category-name{ font-size:15px; font-weight:600; color:#333; line-height:1.3; }
.products-section{ padding:40px 5%; background:#f9f9f9; }
.products-title{ text-align:center; font-size:28px; font-weight:600; color:#333; margin-bottom:40px; }
.products-grid{ display:grid; grid-template-columns:repeat(5,1fr); gap:25px; max-width:1600px; margin:0 auto; }
.product-card{ background:#fff; border-radius:15px; padding:20px; padding-top: 35px !important; text-align:center; box-shadow:0 2px 10px rgba(0,0,0,.08); transition:all .3s; display:flex; flex-direction:column; min-height:420px; position: relative; }
.product-card:hover{ transform:translateY(-5px); box-shadow:0 5px 20px rgba(0,0,0,.15); }
.product-badge { position: absolute; top: 12px; left: 50%; transform: translateX(-50%); width: calc(100% - 20px); padding: 8px 15px; text-align: center; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; color: #fff; z-index: 5; box-shadow: 0 2px 6px rgba(0,0,0,0.15); }
.product-badge.bestseller { background: #D4A017; }
.product-badge.sale { background: #1E88E5; }
.product-image-container{ width:100%; height:200px; display:flex; align-items:center; justify-content:center; margin-bottom:15px; flex-shrink:0; background:#f8f8f8; border-radius:10px; }
.product-image{ width:100%; height:100%; object-fit:contain; border-radius:10px; }
.product-name{ font-size:16px; font-weight:600; color:#333; margin-bottom:5px; flex-grow:1; }
.product-measurement{ font-size:14px; color:#666; margin-bottom:10px; }
.product-price{ font-size:20px; font-weight:700; color:#7cb342; margin-bottom:15px; }
.quantity-control{ display:flex; align-items:center; justify-content:center; gap:10px; margin-bottom:15px; }
.qty-btn{ width:30px; height:30px; border:1px solid #ddd; background:#fff; border-radius:5px; cursor:pointer; font-size:16px; transition:all .2s; }
.qty-btn:hover{ background:#7cb342; color:#fff; border-color:#7cb342; }
.qty-value{ font-size:16px; font-weight:600; min-width:30px; }
.add-to-cart-btn{ width:100%; padding:10px; background:#7cb342; color:#fff; border:none; border-radius:8px; font-size:14px; font-weight:600; cursor:pointer; transition:background .3s; }
.add-to-cart-btn:hover{ background:#689f38; }
.search-modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: linear-gradient(135deg, rgba(124, 179, 66, 0.15) 0%, rgba(85, 139, 47, 0.1) 100%); backdrop-filter: blur(8px); z-index: 1000; justify-content: center; align-items: flex-start; padding-top: 180px; }
.search-modal-overlay.active { display: flex; }
.search-modal { background: white; width: 90%; max-width: 600px; max-height: 80vh; border-radius: 24px; box-shadow: 0 20px 60px rgba(0,0,0,0.15); overflow: hidden; }
.search-modal-header { background: linear-gradient(135deg, #7cb342 0%, #8bc34a 100%); padding: 30px 25px; position: relative; }
.search-modal-title { color: white; font-size: 26px; font-weight: 700; margin-bottom: 20px; }
.search-input-wrapper { position: relative; display: flex; align-items: center; }
.search-input-wrapper i { position: absolute; left: 22px; color: #7cb342; font-size: 18px; }
.search-input { width: 100%; padding: 16px 20px 16px 52px; border: none; border-radius: 16px; font-size: 16px; outline: none; background: white; }
.close-search { position: absolute; top: 25px; right: 25px; background: rgba(255,255,255,0.2); border: none; color: white; font-size: 22px; cursor: pointer; width: 38px; height: 38px; border-radius: 50%; }
.search-results { padding: 25px; max-height: 500px; overflow-y: auto; }
.search-results-title { font-size: 13px; color: #999; margin-bottom: 20px; padding-bottom: 12px; border-bottom: 2px solid #f0f0f0; }
.product-result-item { padding: 16px 20px; border-radius: 14px; margin-bottom: 10px; cursor: pointer; background: #fafafa; }
.product-result-item:hover { background: #e8f5e9; }
.product-result-name { font-size: 17px; font-weight: 600; color: #333; }
.product-result-category { font-size: 13px; color: #7cb342; }
.notification-popup { position: fixed; top: 20px; left: 50%; transform: translateX(-50%) translateY(-100px); background: #d4edda; border: 1px solid #c3e6cb; border-radius: 12px; padding: 15px 25px; display: flex; align-items: center; gap: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); z-index: 9999; opacity: 0; transition: all 0.4s; min-width: 300px; }
.notification-popup.show { transform: translateX(-50%) translateY(0); opacity: 1; }
@media (max-width:1200px) and (min-width:769px){ .products-grid{grid-template-columns:repeat(4,1fr)} }
@media (max-width:1024px) and (min-width:769px){ .products-grid{grid-template-columns:repeat(3,1fr)} .categories-grid{grid-template-columns:repeat(3,1fr)} }
@media (max-width:768px){ .shop-hero{height:300px; margin-top: 120px;} .shop-hero-title{font-size:48px} .filter-promo-container{flex-direction:column;padding:20px 5%} .filter-section,.promo-slider-wrapper{width:100%} .promo-slider{height:250px} .categories-grid{grid-template-columns:repeat(2,1fr);gap:15px} .products-grid{grid-template-columns:repeat(2,1fr);gap:15px} }
</style>
</head>
<body>
<div class="notification-popup" id="notificationPopup">
<div class="notification-icon"><i class="fas fa-check"></i></div>
<div class="notification-message" id="notificationMessage">Item added to cart!</div>
</div>
<div id="spinner" class="show w-100 vh-100 bg-white position-fixed translate-middle top-50 start-50 d-flex align-items-center justify-content-center">
<div class="spinner-grow text-primary" role="status"></div>
</div>
<div class="container-fluid fixed-top">
<div class="container topbar bg-primary d-none d-lg-block">
<div class="d-flex justify-content-between">
<div class="top-info ps-2">
<small class="me-3"><i class="fas fa-map-marker-alt me-2 text-secondary"></i> <a href="#" class="text-white"><?php echo SITE_LOCATION; ?></a></small>
<small class="me-3"><i class="fas fa-envelope me-2 text-secondary"></i><a href="#" class="text-white"><?php echo SITE_EMAIL; ?></a></small>
</div>
<div class="top-link pe-2">
<?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
<a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a>
<small class="text-white mx-2">|</small>
<?php if(($_SESSION['role'] ?? '') === 'staff'): ?>
<a href="staff-dashboard.php" class="text-white"><small class="text-white mx-2">Back to Admin Dashboard</small></a>
<?php else: ?>
<a href="my-account.php" class="text-white text-decoration-none fw-semibold"><i class="fas fa-user-circle me-1"></i> Hi, <?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?></a>
<?php endif; ?>
<?php else: ?>
<a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a>
<?php endif; ?>
</div>
</div>
</div>
<div class="container px-0">
<nav class="navbar navbar-light bg-white navbar-expand-xl">
<a href="index.php" class="navbar-brand"><h1 class="text-primary display-6"><?php echo SITE_NAME; ?></h1></a>
<button class="navbar-toggler py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse"><span class="fa fa-bars text-primary"></span></button>
<div class="collapse navbar-collapse bg-white" id="navbarCollapse">
<div class="navbar-nav mx-auto">
<a href="index.php" class="nav-item nav-link">Home</a>
<?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
<a href="products.php" class="nav-item nav-link active">Product</a>
<a href="recipe.php" class="nav-item nav-link"><i class="fas fa-utensils me-1"></i>Recipe</a>
<?php else: ?>
<a href="products.php" class="nav-item nav-link active">Product</a>
<?php endif; ?>
<a href="about.php" class="nav-item nav-link">About Us</a>
</div>
<div class="d-flex m-3 me-0 align-items-center">
<button class="btn-search btn border border-secondary btn-md-square rounded-circle bg-white me-4" onclick="openSearchModal()"><i class="fas fa-search text-primary"></i></button>
<?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
<a href="cart.php" class="position-relative me-4 my-auto" title="View Cart">
<i class="fa fa-shopping-bag fa-2x text-primary"></i>
<span class="position-absolute rounded-circle d-flex align-items-center justify-content-center text-white px-1" id="cart-badge" style="top:-5px; left:15px; height:20px; min-width:20px; font-size:11px; background-color: #7cb342;"><?php echo $cartCount; ?></span>
</a>
<a href="logout.php" class="my-auto" title="Logout"><i class="fas fa-sign-out-alt fa-2x text-primary"></i></a>
<?php else: ?>
<a href="login.php" class="my-auto" title="Login"><i class="fas fa-user fa-2x text-primary"></i></a>
<?php endif; ?>
</div>
</div>
</nav>
</div>
</div>
<div class="search-modal-overlay" id="searchModal" onclick="closeSearchModalOutside(event)">
<div class="search-modal" onclick="event.stopPropagation()">
<div class="search-modal-header">
<h3 class="search-modal-title">Search Products</h3>
<div class="search-input-wrapper">
<i class="fas fa-search"></i>
<input type="text" class="search-input" id="searchInput" placeholder="Search for products..." oninput="searchProducts()">
</div>
<button class="close-search" onclick="closeSearchModal()"><i class="fas fa-times"></i></button>
</div>
<div class="search-results" id="searchResults"><div class="search-results-title">Start typing to search products</div></div>
</div>
</div>
<section class="shop-hero"><div class="shop-hero-content"><h1 class="shop-hero-title">Products</h1></div></section>
<section class="filter-promo-container">
<div class="filter-section">
<div class="filter-header"><span class="filter-title">Filter</span><i class="fas fa-sliders-h filter-icon"></i></div>
<form id="filterForm" method="GET" action="" onsubmit="return applyFilter()">
<input type="hidden" name="q" value="<?php echo htmlspecialchars($searchQuery); ?>">
<div class="filter-option"><label class="filter-label"><input type="checkbox" id="onSale" name="onSale" value="1" <?php echo !empty($filters['onSale'])?'checked':''; ?>> ON SALE</label></div>
<div class="filter-option"><label class="filter-label"><input type="checkbox" id="bestSeller" name="bestSeller" value="1" <?php echo !empty($filters['bestSeller'])?'checked':''; ?>> BEST SELLER</label></div>
<div class="filter-option">
<label class="filter-label"><input type="checkbox" id="priceRange" name="priceRange" value="1" <?php echo !empty($filters['priceSort'])?'checked':''; ?>> PRICE RANGE</label>
<div class="price-range-options <?php echo !empty($filters['priceSort'])?'show':''; ?>" id="priceRangeOptions">
<div class="radio-option"><input type="radio" id="lowToHigh" name="priceSort" value="asc" <?php echo ($filters['priceSort']??'')==='asc'?'checked':''; ?>><label for="lowToHigh">Lowest to Highest</label></div>
<div class="radio-option"><input type="radio" id="highToLow" name="priceSort" value="desc" <?php echo ($filters['priceSort']??'')==='desc'?'checked':''; ?>><label for="highToLow">Highest to Lowest</label></div>
</div>
</div>
<button type="submit" class="filter-btn" name="apply_filter">Filter</button>
<button type="button" class="filter-btn" onclick="resetFilters()" style="background:#666;margin-top:10px">Clear Filters</button>
</form>
</div>
<div class="promo-slider-wrapper">
<div class="promo-slider">
<div class="promo-slides">
<div class="promo-slide"><img src="img/promo1.png" alt="Promo 1"></div>
<div class="promo-slide"><img src="img/promo22.png" alt="Promo 2"></div>
<div class="promo-slide"><img src="img/promo33.png" alt="Promo 3"></div>
<div class="promo-slide"><img src="img/promo4.jpeg" alt="Promo 4"></div>
</div>
<button class="promo-slider-btn prev" onclick="moveSlide(-1)"><i class="fas fa-chevron-left"></i></button>
<button class="promo-slider-btn next" onclick="moveSlide(1)"><i class="fas fa-chevron-right"></i></button>
<div class="promo-slider-dots">
<span class="promo-dot active" onclick="goToSlide(0)"></span>
<span class="promo-dot" onclick="goToSlide(1)"></span>
<span class="promo-dot" onclick="goToSlide(2)"></span>
<span class="promo-dot" onclick="goToSlide(3)"></span>
</div>
</div>
</div>
</section>
<section class="search-categories-container">
<h2 class="categories-title">Shop by Category</h2>
<div class="categories-grid">
<?php
$cats=[['VEGETABLES','Vegetables','img/vegetables.jpg'],['FRUITS','Fruits','img/fufu.jpg'],['FRESH PROTEINS','Fresh Proteins','img/freshproteins.jpg'],['CANNED FOOD & CONDIMENTS','Canned Food & Condiments','img/cc.jpg'],['DAIRY PRODUCTS','Dairy Products','img/dairyproducts.jpg'],['DRY GOODS','Dry Goods','img/drygoods.jpg']];
foreach($cats as $c):
?>
<div class="category-box" onclick="selectCategory('<?php echo addslashes($c[0]); ?>')">
<div class="category-image"><img src="<?php echo $c[2]; ?>" alt="<?php echo $c[1]; ?>" style="width:100%;height:100%;object-fit:contain;border-radius:10px;"></div>
<div class="category-name"><?php echo htmlspecialchars($c[1]); ?></div>
</div>
<?php endforeach; ?>
</div>
</section>
<section class="products-section">
<h2 class="products-title">Our Products</h2>
<div class="products-grid" id="productsGrid">
<?php if(empty($displayedProducts)): ?>
<div style="grid-column:1/-1;text-align:center;padding:40px;color:#666"><i class="fas fa-search" style="font-size:48px;margin-bottom:20px;color:#ccc"></i><p style="font-size:18px">No products found.</p><button onclick="resetFilters()" class="filter-btn" style="width:auto;padding:10px 30px;margin-top:15px">View All Products</button></div>
<?php else:
foreach($displayedProducts as $p):
$pid=$p['id'];
$cart_key = "product_{$pid}";
$qty=$_SESSION['cart'][$cart_key]['qty'] ?? 1;
?>
<div class="product-card" data-id="<?php echo htmlspecialchars($pid); ?>" data-category="<?php echo htmlspecialchars($p['category']); ?>">
<?php if($p['filterElement'] === 'ON SALE'): ?><span class="product-badge sale">On Sale</span><?php elseif($p['filterElement'] === 'BEST SELLER'): ?><span class="product-badge bestseller">Best Seller</span><?php endif; ?>
<div class="product-image-container"><img src="<?php echo htmlspecialchars($p['image'] ?? 'img/placeholder.jpg'); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" class="product-image"></div>
<div class="product-name"><?php echo htmlspecialchars($p['name']); ?></div>
<div class="product-measurement"><?php echo htmlspecialchars($p['measurement']); ?></div>
<div class="product-price"><?php echo CURRENCY; ?><?php echo number_format($p['price'],2); ?></div>
<div class="quantity-control">
<button class="qty-btn" onclick="updateQuantity('<?php echo addslashes($pid); ?>',false)">-</button>
<span class="qty-value" id="qty-<?php echo addslashes($pid); ?>"><?php echo (int)$qty; ?></span>
<button class="qty-btn" onclick="updateQuantity('<?php echo addslashes($pid); ?>',true)">+</button>
</div>
<form method="POST" style="display:inline" onsubmit="event.preventDefault(); addToCartForm('<?php echo addslashes($pid); ?>',this); return false;">
<input type="hidden" name="cart_action" value="add">
<input type="hidden" name="product_id" value="<?php echo htmlspecialchars($pid); ?>">
<input type="hidden" name="quantity" class="cart-qty" value="<?php echo (int)$qty; ?>">
<button type="submit" class="add-to-cart-btn">Add to Cart</button>
</form>
</div>
<?php endforeach; endif; ?>
</div>
</section>
<div class="container-fluid bg-dark text-white-50 footer pt-5 mt-5">
<div class="container py-5">
<div class="pb-4 mb-4" style="border-bottom: 1px solid rgba(226, 175, 24, 0.5);">
<div class="row g-4">
<div class="col-lg-3"><a href="#"><h1 class="text-primary mb-0"><?php echo SITE_NAME; ?></h1><p class="text-secondary mb-0">Famous with Recipe.</p></a></div>
<div class="col-lg-8"><div class="d-flex justify-content-end pt-3">
<a class="btn btn-outline-secondary me-2 btn-md-square rounded-circle" href="#"><i class="fab fa-twitter"></i></a>
<a class="btn btn-outline-secondary me-2 btn-md-square rounded-circle" href="#"><i class="fab fa-facebook-f"></i></a>
<a class="btn btn-outline-secondary me-2 btn-md-square rounded-circle" href="#"><i class="fab fa-youtube"></i></a>
<a class="btn btn-outline-secondary btn-md-square rounded-circle" href="#"><i class="fab fa-instagram"></i></a>
</div></div></div></div>
<div class="row g-5">
<div class="col-lg-3 col-md-6"><div class="footer-item"><h4 class="text-light mb-3">Why People Like us!</h4><p class="mb-4">We deliver unmatched freshness and authentic flavours that you simply cant find anywhere else. Our customers trust us because we never compromise on quality.</p></div></div>
<div class="col-lg-3 col-md-6"><div class="d-flex flex-column text-start footer-item"><h4 class="text-light mb-3">Shop Info</h4><a class="btn-link" href="about.php">About Us</a><a class="btn-link" href="contact.php">Contact Us</a></div></div>
<div class="col-lg-3 col-md-6"><div class="d-flex flex-column text-start footer-item"><h4 class="text-light mb-3">Account</h4><a class="btn-link" href="my-account.php">My Account</a><a class="btn-link" href="cart.php">Shopping Cart</a></div></div>
<div class="col-lg-3 col-md-6"><div class="footer-item"><h4 class="text-light mb-3">Contact</h4><p>Address: <?php echo SITE_LOCATION; ?></p><p>Email: <?php echo SITE_EMAIL; ?></p><p>Phone: <?php echo SITE_PHONE; ?></p></div></div>
</div></div></div>
<div class="container-fluid copyright bg-dark py-4"><div class="container"><div class="row"><div class="col-md-6 text-center text-md-start mb-3 mb-md-0"><span class="text-light"><a href="#"><i class="fas fa-copyright text-light me-2"></i><?php echo SITE_NAME; ?></a>, All rights reserved.</span></div><div class="col-md-6 my-auto text-center text-md-end text-white"></div></div></div></div>
<a href="#" class="btn btn-primary border-3 border-primary rounded-circle back-to-top"><i class="fa fa-arrow-up"></i></a>
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="lib/easing/easing.min.js"></script>
<script src="lib/waypoints/waypoints.min.js"></script>
<script src="lib/lightbox/js/lightbox.min.js"></script>
<script src="lib/owlcarousel/owl.carousel.min.js"></script>
<script src="js/main.js"></script>
<script>
const productsData = <?php echo json_encode($allProducts, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
let cartCount = <?php echo (int)$cartCount; ?>;
let quantities = {};
<?php foreach($allProducts as $p): ?>
quantities['<?php echo addslashes($p['id']); ?>'] = <?php echo (int)($_SESSION['cart']['product_' . $p['id']]['qty'] ?? 1); ?>;
<?php endforeach; ?>
function showNotification(message, type = 'success') {
const popup = document.getElementById('notificationPopup');
const msgEl = document.getElementById('notificationMessage');
popup.classList.remove('success', 'purple', 'yellow', 'blue');
msgEl.textContent = message;
if (type === 'success') popup.classList.add('success');
popup.classList.add('show');
setTimeout(() => { popup.classList.remove('show'); }, 3000);
}
function updateQuantity(pid, inc=false) {
quantities[pid] = inc ? quantities[pid]+1 : Math.max(1, quantities[pid]-1);
const el = document.getElementById(`qty-${pid}`);
if(el) el.textContent = quantities[pid];
const form = document.querySelector(`.product-card[data-id="${pid}"] form`);
if(form) form.querySelector('.cart-qty').value = quantities[pid];
}
function addToCartForm(pid, form) {
const qty = quantities[pid] || 1;
const p = productsData.find(x => x.id === pid);
if (p) {
const formData = new FormData(form);
fetch(window.location.href, { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
.then(response => response.json())
.then(data => {
if (data.success) {
showNotification(`${p.name} added to cart successfully`, 'success');
if (data.cart_count !== undefined) {
const cartBadge = document.getElementById('cart-badge');
if (cartBadge) cartBadge.textContent = data.cart_count;
cartCount = data.cart_count;
}
quantities[pid] = 1;
document.getElementById(`qty-${pid}`).textContent = '1';
form.querySelector('.cart-qty').value = '1';
}
}).catch(error => { console.error('Error:', error); showNotification('Failed to add item to cart.', 'error'); });
}
return false;
}
function applyFilter() { return true; }
function resetFilters() { window.location.href = 'products.php?cleared=1'; }
function selectCategory(cat) {
const filtered = productsData.filter(p=>p.category===cat);
renderProducts(filtered);
showNotification(`Showing ${cat} category`, 'blue');
document.querySelector('.products-section').scrollIntoView({behavior:'smooth'});
}
function renderProducts(prods) {
const grid = document.getElementById('productsGrid');
if(!prods.length) { grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:40px;color:#666"><i class="fas fa-search" style="font-size:48px;margin-bottom:20px;color:#ccc"></i><p style="font-size:18px">No products found.</p></div>`; return; }
grid.innerHTML = prods.map(p=>{
const qty = quantities[p.id]||1;
return `<div class="product-card" data-id="${p.id}" data-category="${p.category}">
${p.filterElement === 'ON SALE' ? '<span class="product-badge sale">On Sale</span>' : ''}
${p.filterElement === 'BEST SELLER' ? '<span class="product-badge bestseller">Best Seller</span>' : ''}
<div class="product-image-container"><img src="${p.image || 'img/placeholder.jpg'}" alt="${p.name}" class="product-image"></div>
<div class="product-name">${p.name}</div>
<div class="product-measurement">${p.measurement}</div>
<div class="product-price"><?php echo CURRENCY; ?>${p.price.toFixed(2)}</div>
<div class="quantity-control">
<button class="qty-btn" onclick="updateQuantity('${p.id}',false)">-</button>
<span class="qty-value" id="qty-${p.id}">${qty}</span>
<button class="qty-btn" onclick="updateQuantity('${p.id}',true)">+</button>
</div>
<form method="POST" style="display:inline" onsubmit="event.preventDefault(); addToCartForm('${p.id}',this); return false;">
<input type="hidden" name="cart_action" value="add"><input type="hidden" name="product_id" value="${p.id}"><input type="hidden" name="quantity" class="cart-qty" value="${qty}">
<button type="submit" class="add-to-cart-btn">Add to Cart</button>
</form>
</div>`;
}).join('');
}
function openSearchModal() { document.getElementById('searchModal').classList.add('active'); document.getElementById('searchInput').focus(); }
function closeSearchModal() { document.getElementById('searchModal').classList.remove('active'); document.getElementById('searchInput').value = ''; document.getElementById('searchResults').innerHTML = '<div class="search-results-title">Start typing to search products</div>'; }
function closeSearchModalOutside(e) { if (e.target.id === 'searchModal') closeSearchModal(); }
function searchProducts() {
const term = document.getElementById('searchInput').value.toLowerCase().trim();
const container = document.getElementById('searchResults');
if (term === '') { container.innerHTML = '<div class="search-results-title">Start typing to search products</div>'; return; }
const filtered = productsData.filter(p => p.name.toLowerCase().startsWith(term) || p.name.toLowerCase().includes(term));
if (filtered.length === 0) { container.innerHTML = `<div class="no-results"><i class="fas fa-search"></i><p class="main-message">We do not have that product</p><p class="sub-message">Try other product!</p></div>`; }
else { container.innerHTML = `<div class="search-results-title">Found ${filtered.length} product(s) for "<span>${term}</span>"</div>` + filtered.map(p => `<div class="product-result-item" onclick="selectProduct('${p.name.replace(/'/g, "\\'")}')"><div class="product-result-name">${p.name}</div><div class="product-result-category">${p.category}</div></div>`).join(''); }
}
function selectProduct(name) { const p = productsData.find(x => x.name.toLowerCase() === name.toLowerCase()); if(p) { renderProducts([p]); closeSearchModal(); showNotification(`Showing ${p.name}`, 'yellow'); document.querySelector('.products-section').scrollIntoView({behavior:'smooth'}); } }
document.getElementById('priceRange').addEventListener('change', function() {
const opts = document.getElementById('priceRangeOptions');
if(this.checked) { opts.classList.add('show'); } else { opts.classList.remove('show'); document.getElementById('lowToHigh').checked=false; document.getElementById('highToLow').checked=false; }
});
let currentSlide=0, totalSlides=4;
function updateSlider() { document.querySelector('.promo-slides').style.transform = `translateX(-${currentSlide*100}%)`; document.querySelectorAll('.promo-dot').forEach((d,i)=>d.classList.toggle('active',i===currentSlide)); }
function moveSlide(dir) { currentSlide=(currentSlide+dir+totalSlides)%totalSlides; updateSlider(); }
function goToSlide(i) { currentSlide=i; updateSlider(); }
setInterval(()=>moveSlide(1),3000); updateSlider();
<?php if(isset($_GET['added']) && $_GET['added'] == 1): ?>
window.addEventListener('load', function() { setTimeout(() => { const itemName = "<?php echo isset($_GET['name']) ? htmlspecialchars($_GET['name'], ENT_QUOTES) : 'Item'; ?>"; showNotification(`${itemName} added to cart successfully`, 'success'); }, 500); });
<?php endif; ?>
<?php if(!empty($filterNotifMessage)): ?>
window.addEventListener('load', function() { setTimeout(() => { showNotification('<?php echo htmlspecialchars($filterNotifMessage, ENT_QUOTES); ?>', 'purple'); }, 500); });
<?php endif; ?>
<?php if(isset($_GET['cleared']) && $_GET['cleared'] == 1): ?>
window.addEventListener('load', function() { setTimeout(() => { showNotification('Filter is cleared', 'purple'); }, 500); });
<?php endif; ?>
<?php if (!empty($searchQuery)): ?>
window.addEventListener('load', function() { setTimeout(() => { const productsSection = document.querySelector('.products-section'); if (productsSection) { const yOffset = -120; const y = productsSection.getBoundingClientRect().top + window.pageYOffset + yOffset; window.scrollTo({top: y, behavior: 'smooth'}); } showNotification('Showing results for "<?php echo htmlspecialchars($searchQuery); ?>"', 'yellow'); }, 300); });
<?php endif; ?>
</script>
</body>
</html>