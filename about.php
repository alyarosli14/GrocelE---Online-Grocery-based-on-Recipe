<?php
session_start();
include("basic/db_connect.php");
// Database Connection
$host = '127.0.0.1';
$dbname = 'grocele';
$username = 'root';
$password = '';
$productsForSearch = [];
$recipesForSearch = [];
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // ✅ FIX 1: Guna column names yang betul (product_id, itemName, category)
    $stmtProd = $pdo->query("SELECT `product_id`, `itemName`, `category` FROM products ORDER BY `itemName`");
    while ($row = $stmtProd->fetch(PDO::FETCH_ASSOC)) {
        $productsForSearch[] = [
            'id' => $row['product_id'],
            'name' => ucwords(strtolower(trim($row['itemName']))),
            'category' => ucwords(strtolower(trim($row['category'] ?? 'General'))),
            'type' => 'product'
        ];
    }
    
    // Fetch recipes
    $stmtRec = $pdo->query("SELECT recipeID, recipeName, recipeCategory FROM recipe ORDER BY recipeName");
    while ($row = $stmtRec->fetch(PDO::FETCH_ASSOC)) {
        $recipesForSearch[] = [
            'id' => $row['recipeID'],
            'name' => ucwords(strtolower($row['recipeName'])),
            'category' => ucwords(strtolower(str_replace('_', ' ', $row['recipeCategory']))),
            'type' => 'recipe'
        ];
    }
} catch (PDOException $e) {
    // Silent fail
}

// Merge both
$allSearchData = array_merge($productsForSearch, $recipesForSearch);
$isLoggedIn = isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] === true;
$user_name = $isLoggedIn ? htmlspecialchars($_SESSION['name'] ?? 'User') : '';

// ✅ FIX 2: Calculate cart total quantity (bukan count items)
$cart_total_qty = 0;
foreach ($_SESSION['cart'] ?? [] as $item) {
    $cart_total_qty += intval($item['qty'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>About Us - GrocelE'</title>
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<!-- Google Web Fonts -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600&family=Raleway:wght@600;800&display=swap" rel="stylesheet">
<!-- Icon Font Stylesheet -->
<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css"/>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.4.1/font/bootstrap-icons.css" rel="stylesheet">
<!-- Libraries Stylesheet -->
<link href="lib/lightbox/css/lightbox.min.css" rel="stylesheet">
<link href="lib/owlcarousel/assets/owl.carousel.min.css" rel="stylesheet">
<!-- Customized Bootstrap Stylesheet -->
<link href="css/bootstrap.min.css" rel="stylesheet">
<!-- Template Stylesheet -->
<link href="css/style.css" rel="stylesheet">
</head>
<style>
.search-modal-overlay {
    display: none;
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: linear-gradient(135deg, rgba(124, 179, 66, 0.15) 0%, rgba(85, 139, 47, 0.1) 100%);
    backdrop-filter: blur(8px);
    z-index: 1000;
    justify-content: center;
    align-items: flex-start;
    padding-top: 180px;
}
.search-modal-overlay.active {
    display: flex;
    animation: fadeIn 0.3s ease;
}
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}
.search-modal {
    background: white;
    width: 90%;
    max-width: 600px;
    border-radius: 24px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.15);
    overflow: hidden;
    animation: slideUp 0.4s cubic-bezier(0.16, 1, 0.3, 1);
}
@keyframes slideUp {
    from { opacity: 0; transform: translateY(30px) scale(0.95); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
.search-modal-header {
    background: linear-gradient(135deg, #7cb342 0%, #8bc34a 100%);
    padding: 30px 25px;
    position: relative;
}
.search-modal-title {
    color: white;
    font-size: 26px;
    font-weight: 700;
    margin-bottom: 20px;
}
.search-input-wrapper {
    position: relative;
    display: flex;
    align-items: center;
}
.search-input-wrapper i {
    position: absolute;
    left: 22px;
    color: #7cb342;
    font-size: 18px;
}
.search-input {
    width: 100%;
    padding: 16px 20px 16px 52px;
    border: none;
    border-radius: 16px;
    font-size: 16px;
    outline: none;
    background: white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}
.search-input:focus {
    box-shadow: 0 6px 20px rgba(124, 179, 66, 0.2);
}
.close-search {
    position: absolute;
    top: 25px;
    right: 25px;
    background: rgba(255,255,255,0.2);
    border: none;
    color: white;
    font-size: 22px;
    cursor: pointer;
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s;
}
.close-search:hover {
    background: rgba(255,255,255,0.3);
    transform: rotate(90deg);
}
.search-results {
    padding: 25px;
    max-height: 450px;
    overflow-y: auto;
}
.search-results-title {
    font-size: 13px;
    color: #999;
    margin-bottom: 20px;
    padding-bottom: 12px;
    border-bottom: 2px solid #f0f0f0;
}
.search-results-title span {
    color: #7cb342;
    font-weight: 700;
}
.search-section-title {
    font-size: 14px;
    font-weight: 700;
    color: #7cb342;
    margin: 20px 0 12px 0;
    padding-bottom: 8px;
    border-bottom: 2px solid #e8f5e9;
    display: flex;
    align-items: center;
    gap: 8px;
}
.search-section-title:first-child {
    margin-top: 0;
}
.product-result-item, .recipe-result-item {
    padding: 16px 20px;
    border-radius: 14px;
    margin-bottom: 10px;
    cursor: pointer;
    transition: all 0.3s;
    background: #fafafa;
    display: flex;
    align-items: center;
    gap: 12px;
}
.product-result-item:hover, .recipe-result-item:hover {
    background: linear-gradient(135deg, #f1f8e9 0%, #e8f5e9 100%);
    transform: translateX(8px);
}
.result-icon {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}
.product-result-item .result-icon {
    background: #e3f2fd;
    color: #1976d2;
}
.recipe-result-item .result-icon {
    background: #fff3e0;
    color: #f57c00;
}
.result-content {
    flex-grow: 1;
}
.result-name {
    font-size: 17px;
    font-weight: 600;
    color: #333;
    margin-bottom: 4px;
}
.result-category {
    font-size: 13px;
    color: #7cb342;
    font-weight: 500;
}
.no-results {
    text-align: center;
    padding: 50px 20px;
    color: #e65100;
    background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%);
    border-radius: 16px;
    margin: 10px 0;
}
.no-results i {
    font-size: 48px;
    color: #ff9800;
    margin-bottom: 15px;
    display: block;
}
.no-results p {
    margin: 8px 0;
    font-size: 16px;
}
.no-results .main-message {
    font-size: 20px;
    font-weight: 700;
    color: #d84315;
}
.no-results .sub-message {
    font-size: 14px;
    color: #e65100;
    font-weight: 500;
}
</style>
<body>
<!-- Spinner Start -->
<div id="spinner" class="show w-100 vh-100 bg-white position-fixed translate-middle top-50 start-50 d-flex align-items-center justify-content-center">
    <div class="spinner-grow text-primary" role="status"></div>
</div>
<!-- Spinner End -->
<!-- Navbar start -->
<div class="container-fluid fixed-top">
    <!-- Topbar -->
    <div class="container topbar bg-primary d-none d-lg-block">
        <div class="d-flex justify-content-between">
            <div class="top-info ps-2">
                <small class="me-3"><i class="fas fa-map-marker-alt me-2 text-secondary"></i> <a href="#" class="text-white">Kuala Lumpur, Malaysia</a></small>
                <small class="me-3"><i class="fas fa-envelope me-2 text-secondary"></i><a href="#" class="text-white">grocele@email.com</a></small>
            </div>
            <div class="top-link pe-2">
                <?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
                <a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a>
                <small class="text-white mx-2">|</small>
                <?php if(($_SESSION['role'] ?? '') === 'staff'): ?>
                <a href="staff-dashboard.php" class="text-white">
                    <small class="text-white mx-2">Back to Admin Dashboard</small>
                </a>
                <?php else: ?>
                <a href="my-account.php" class="text-white text-decoration-none fw-semibold">
                    <i class="fas fa-user-circle me-1"></i> Hi, <?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?>
                </a>
                <?php endif; ?>
                <?php else: ?>
                <a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- Main Navbar -->
    <div class="container px-0">
        <nav class="navbar navbar-light bg-white navbar-expand-xl">
            <a href="index.php" class="navbar-brand">
                <h1 class="text-primary display-6 mb-0">GrocelE'</h1>
            </a>
            <button class="navbar-toggler py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse" aria-controls="navbarCollapse" aria-expanded="false" aria-label="Toggle navigation">
                <span class="fa fa-bars text-primary"></span>
            </button>
            <div class="collapse navbar-collapse bg-white" id="navbarCollapse">
                <div class="navbar-nav mx-auto">
                    <?php
                    $current_page = basename($_SERVER['PHP_SELF']);
                    ?>
                    <a href="index.php" class="nav-item nav-link <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>">Home</a>
                    <?php if ($isLoggedIn): ?>
                    <a href="products.php" class="nav-item nav-link <?php echo ($current_page == 'products.php') ? 'active' : ''; ?>">Product</a>
                    <a href="recipe.php" class="nav-item nav-link <?php echo ($current_page == 'recipe.php') ? 'active' : ''; ?>">
                        <i class="fas fa-utensils me-1"></i>Recipe
                    </a>
                    <?php endif; ?>
                    <a href="about.php" class="nav-item nav-link <?php echo ($current_page == 'about.php') ? 'active' : ''; ?>">About Us</a>
                </div>
                <div class="d-flex m-3 me-0 align-items-center">
                    <button class="btn-search btn border border-secondary btn-md-square rounded-circle bg-white me-4"
                            onclick="openSearchModal()">
                        <i class="fas fa-search text-primary"></i>
                    </button>
                    <?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
                    <a href="cart.php" class="position-relative me-4 my-auto" title="View Cart">
                        <i class="fa fa-shopping-bag fa-2x text-primary"></i>
                        <span class="position-absolute bg-primary rounded-circle d-flex align-items-center justify-content-center text-white px-1"
                              style="top:-5px; left:15px; height:20px; min-width:20px; font-size:11px;">
                            <?php echo $cart_total_qty; ?>
                        </span>
                    </a>
                    <a href="logout.php" class="my-auto" title="Logout">
                        <i class="fas fa-sign-out-alt fa-2x text-primary"></i>
                    </a>
                    <?php else: ?>
                    <a href="login.php" class="my-auto" title="Login">
                        <i class="fas fa-user fa-2x text-primary"></i>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </nav>
    </div>
</div>
<!-- Navbar End -->
<!-- Single Page Header start -->
<div class="container-fluid page-header py-5" style="min-height: 350px; display: flex; flex-direction: column; justify-content: center; background: linear-gradient(rgba(0, 0, 0, 0.6), rgba(0, 0, 0, 0.6)), url('img/about us.jpg') center center no-repeat; background-size: cover;">
    <h1 class="text-center text-white display-6">About Us</h1>
</div>
<!-- Single Page Header End -->
<!-- About Start -->
<div class="container-fluid py-5 mt-5">
    <div class="container py-5">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <img src="img/about us 1.jpg" class="img-fluid rounded" alt="About Us">
            </div>
            <div class="col-lg-6">
                <h1 class="display-5 mb-4">Welcome to GrocelE'</h1>
                <p class="mb-4">We are your trusted online grocery store, providing fresh and quality products delivered right to your doorstep.
                GrocelE' was founded in April 2026, more precisely on April 1, 2026, with the aim of collaborating with Econsave to provide a website
                that makes it easier for Econsave's cherished customers to shop from home. Furthermore, it aims to make it easier for users to access
                information about products, discounts, and all the latest Econsave updates in real time, directly to your notifications.</p>
                <p class="mb-4">Our vision is to become a leading supermarket by selling trusted local goods in  Malaysia where consumers can get great deals,
                quality and savings from grocery shopping even by just sitting in one place. As for the mission, GroselE' strives to offer our customers lower
                prices compared to other supermarkets every day. In addition, prioritizing local products as the main choice to promote Malaysian-made goods.
                Furthermore, providing honest information about price and quality to consumers without hiding hidden costs from buyers. Lastly, building long-lasting
                trust with customers through friendly, honest service and always prioritizing food or essential items for every family.</p>
                <div class="row g-4">
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-check text-white"></i>
                            </div>
                            <div class="ms-3">
                                <h6 class="mb-0">Fresh Products</h6>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-truck text-white"></i>
                            </div>
                            <div class="ms-3">
                                <h6 class="mb-0">Fast Delivery</h6>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-headset text-white"></i>
                            </div>
                            <div class="ms-3">
                                <h6 class="mb-0">24/7 Support</h6>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-award text-white"></i>
                            </div>
                            <div class="ms-3">
                                <h6 class="mb-0">Best Quality</h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- About End -->
<!-- Footer Start -->
<div class="container-fluid bg-dark text-white-50 footer pt-5 mt-5">
    <div class="container py-5">
        <div class="pb-4 mb-4" style="border-bottom: 1px solid rgba(226, 175, 24, 0.5) ;">
            <div class="row g-4">
                <div class="col-lg-3">
                    <a href="#">
                        <h1 class="text-primary mb-0">GrocelE'</h1>
                        <p class="text-secondary mb-0">Famous with Recipe.</p>
                    </a>
                </div>
                <div class="col-lg-8">
                    <div class="d-flex justify-content-end pt-3">
                        <a class="btn  btn-outline-secondary me-2 btn-md-square rounded-circle" href="https://x.com/econsavemy?s=11" target="_blank">
                            <i class="fab fa-twitter"></i></a>
                        <a class="btn btn-outline-secondary me-2 btn-md-square rounded-circle" href="https://www.facebook.com/share/1GjTwW5Pmf/?mibextid=wwXIfr" target="_blank">
                            <i class="fab fa-facebook-f"></i></a>
                        <a class="btn btn-outline-secondary me-2 btn-md-square rounded-circle" href="http://www.youtube.com/@econsavemalaysia2842" target="_blank">
                            <i class="fab fa-youtube"></i></a>
                        <a class="btn btn-outline-secondary btn-md-square rounded-circle" href="https://www.instagram.com/econsavemy?igsh=MTh1amI4NThxYm5xYw==">
                            <i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
        </div>
        <div class="row g-5">
            <div class="col-lg-3 col-md-6">
                <div class="footer-item">
                    <h4 class="text-light mb-3">Why People Like us!</h4>
                    <p class="mb-4">We deliver unmatched freshness and authentic flavours that you simply cant find anywhere else. Our customers trust us because we never compromise on quality.</p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="d-flex flex-column text-start footer-item">
                    <h4 class="text-light mb-3">Shop Info</h4>
                    <a class="btn-link" href="about.php">About Us</a>
                    <a class="btn-link" href="contact.php">Contact Us</a>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="d-flex flex-column text-start footer-item">
                    <h4 class="text-light mb-3">Account</h4>
                    <a class="btn-link" href="my-account.php">My Account</a>
                    <a class="btn-link" href="cart.php">Shopping Cart</a>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="footer-item">
                    <h4 class="text-light mb-3">Contact</h4>
                    <p>Address: Kuala Lumpur, Malaysia</p>
                    <p>Email: GrocelE'@gmail.com</p>
                    <p>Phone: +0123 4567 8910</p>
                    <p>Payment Accepted</p>
                    <p class="mb-2">Payment Accepted</p>
                    <div class="d-flex gap-2 flex-wrap">
                        <div class="bg-white p-2 rounded shadow-sm">
                            <img src="img/cash.jpg" class="img-fluid" style="width: 60px; height: 40px; object-fit: contain;" alt="Cash Payment">
                        </div>
                        <div class="bg-white p-2 rounded shadow-sm">
                            <img src="img/fpx.jpg" class="img-fluid" style="width: 60px; height: 40px; object-fit: contain;" alt="FPX payment">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Footer End -->
<!-- Copyright Start -->
<div class="container-fluid copyright bg-dark py-4">
    <div class="container">
        <div class="row">
            <div class="col-md-6 text-center text-md-start mb-3 mb-md-0">
                <span class="text-light"><a href="#"><i class="fas fa-copyright text-light me-2"></i>GrocelE'</a>, All rights reserved.</span>
            </div>
            <div class="col-md-6 my-auto text-center text-md-end text-white">
            </div>
        </div>
    </div>
</div>
<!-- Copyright End -->
<!-- Back to Top -->
<a href="#" class="btn btn-primary border-3 border-primary rounded-circle back-to-top"><i class="fa fa-arrow-up"></i></a>
<!-- JavaScript Libraries -->
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="lib/easing/easing.min.js"></script>
<script src="lib/waypoints/waypoints.min.js"></script>
<script src="lib/lightbox/js/lightbox.min.js"></script>
<script src="lib/owlcarousel/owl.carousel.min.js"></script>
<script src="js/main.js"></script>
<!-- Custom Search Modal -->
<div class="search-modal-overlay" id="searchModal" onclick="closeSearchModalOutside(event)">
    <div class="search-modal" onclick="event.stopPropagation()">
        <div class="search-modal-header">
            <h3 class="search-modal-title">Search Products & Recipes</h3>
            <div class="search-input-wrapper">
                <i class="fas fa-search"></i>
                <input type="text" class="search-input" id="searchInput" placeholder="Search for products or recipes..." oninput="searchAll()">
            </div>
            <button class="close-search" onclick="closeSearchModal()"><i class="fas fa-times"></i></button>
        </div>
        <div class="search-results" id="searchResults">
            <div class="search-results-title">Start typing to search products or recipes</div>
        </div>
    </div>
</div>
<script>
// Data dari database
const searchData = <?php echo json_encode($allSearchData, JSON_UNESCAPED_UNICODE); ?>;

// Fungsi buka/tutup modal
function openSearchModal() {
    document.getElementById('searchModal').classList.add('active');
    document.getElementById('searchInput').focus();
}
function closeSearchModal() {
    document.getElementById('searchModal').classList.remove('active');
    document.getElementById('searchInput').value = '';
    document.getElementById('searchResults').innerHTML = '<div class="search-results-title">Start typing to search products or recipes</div>';
}
function closeSearchModalOutside(e) {
    if (e.target.id === 'searchModal') closeSearchModal();
}

// Fungsi search untuk BOTH products & recipes
function searchAll() {
    const term = document.getElementById('searchInput').value.toLowerCase().trim();
    const container = document.getElementById('searchResults');
    
    if (term === '') {
        container.innerHTML = '<div class="search-results-title">Start typing to search products or recipes</div>';
        return;
    }
    
    // Filter products
    const filteredProducts = searchData.filter(item =>
        item.type === 'product' &&
        (item.name.toLowerCase().startsWith(term) || item.name.toLowerCase().includes(term))
    );
    
    // Filter recipes
    const filteredRecipes = searchData.filter(item =>
        item.type === 'recipe' &&
        (item.name.toLowerCase().startsWith(term) || item.name.toLowerCase().includes(term))
    );
    
    if (filteredProducts.length === 0 && filteredRecipes.length === 0) {
        container.innerHTML = `
            <div class="no-results">
                <i class="fas fa-search"></i>
                <p class="main-message">No results found</p>
                <p class="sub-message">Try searching for something else!</p>
            </div>
        `;
        return;
    }
    
    let html = '';
    
    // Display products
    if (filteredProducts.length > 0) {
        html += `<div class="search-section-title"><i class="fas fa-shopping-basket"></i> Products (${filteredProducts.length})</div>`;
        html += filteredProducts.map(p => `
            <div class="product-result-item" onclick="selectProduct('${p.name.replace(/'/g, "\\'")}')">
                <div class="result-icon"><i class="fas fa-shopping-basket"></i></div>
                <div class="result-content">
                    <div class="result-name">${p.name}</div>
                    <div class="result-category">${p.category}</div>
                </div>
            </div>
        `).join('');
    }
    
    // Display recipes
    if (filteredRecipes.length > 0) {
        html += `<div class="search-section-title"><i class="fas fa-utensils"></i> Recipes (${filteredRecipes.length})</div>`;
        html += filteredRecipes.map(r => `
            <div class="recipe-result-item" onclick="selectRecipe('${r.name.replace(/'/g, "\\'")}')">
                <div class="result-icon"><i class="fas fa-utensils"></i></div>
                <div class="result-content">
                    <div class="result-name">${r.name}</div>
                    <div class="result-category">${r.category}</div>
                </div>
            </div>
        `).join('');
    }
    
    container.innerHTML = html;
}

// Pilih product
function selectProduct(name) {
    closeSearchModal();
    window.location.href = `products.php?q=${encodeURIComponent(name)}`;
}

// Pilih recipe
function selectRecipe(name) {
    closeSearchModal();
    window.location.href = `recipe.php?recipe=${encodeURIComponent(name)}`;
}

// Tutup dengan ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeSearchModal();
});
</script>
</body>
</html>