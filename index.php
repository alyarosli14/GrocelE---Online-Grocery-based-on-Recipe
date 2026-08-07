<?php
session_start();
$host = '127.0.0.1';
$dbname = 'grocele';
$username = 'root';
$password = '';

// ✅ FIX 1: Initialize arrays
$recipesForSearch = [];
$productsForSearch = [];

// ✅ FIX 2: Set current page
$current_page = 'index.php';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Fetch recipes
    $stmt = $pdo->query("SELECT recipeID, recipeName, recipeCategory FROM recipe ORDER BY recipeName");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $recipesForSearch[] = [
            'id' => $row['recipeID'],
            'name' => ucwords(strtolower($row['recipeName'])),
            'category' => ucwords(strtolower(str_replace('_', ' ', $row['recipeCategory'])))
        ];
    }
    
    // ✅ FIX 3: Use correct column names (product_id, itemName, category)
    $stmt = $pdo->query("SELECT `product_id`, `itemName`, `category` FROM products ORDER BY `itemName`");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $productsForSearch[] = [
            'id' => $row['product_id'],
            'name' => ucwords(strtolower(trim($row['itemName']))),
            'category' => ucwords(strtolower(trim($row['category'] ?? 'General')))
        ];
    }
} catch (PDOException $e) {
    // Error handling - silent fail
}

// ✅ FIX 4: Calculate cart total quantity (NOT count of items)
$cart_total_qty = 0;
foreach ($_SESSION['cart'] ?? [] as $item) {
    $cart_total_qty += intval($item['qty'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<style>
/* Custom Search Modal Styles */
.search-modal-overlay {
    display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
    background: linear-gradient(135deg, rgba(124, 179, 66, 0.15) 0%, rgba(85, 139, 47, 0.1) 100%);
    backdrop-filter: blur(8px); z-index: 1000; justify-content: center; align-items: flex-start; padding-top: 180px;
}
.search-modal-overlay.active { display: flex; animation: fadeIn 0.3s ease; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
.search-modal { background: white; width: 90%; max-width: 600px; border-radius: 24px; box-shadow: 0 20px 60px rgba(0,0,0,0.15); overflow: hidden; animation: slideUp 0.4s cubic-bezier(0.16, 1, 0.3, 1); }
@keyframes slideUp { from { opacity: 0; transform: translateY(30px) scale(0.95); } to { opacity: 1; transform: translateY(0) scale(1); } }
.search-modal-header { background: linear-gradient(135deg, #7cb342 0%, #8bc34a 100%); padding: 30px 25px; position: relative; }
.search-modal-title { color: white; font-size: 26px; font-weight: 700; margin-bottom: 20px; }
.search-input-wrapper { position: relative; display: flex; align-items: center; }
.search-input-wrapper i { position: absolute; left: 22px; color: #7cb342; font-size: 18px; }
.search-input { width: 100%; padding: 16px 20px 16px 52px; border: none; border-radius: 16px; font-size: 16px; outline: none; background: white; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
.search-input:focus { box-shadow: 0 6px 20px rgba(124, 179, 66, 0.2); }
.close-search { position: absolute; top: 25px; right: 25px; background: rgba(255,255,255,0.2); border: none; color: white; font-size: 22px; cursor: pointer; width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; transition: all 0.3s; }
.close-search:hover { background: rgba(255,255,255,0.3); transform: rotate(90deg); }
.search-results { padding: 25px; max-height: 450px; overflow-y: auto; }
.search-results-title { font-size: 13px; color: #999; margin-bottom: 20px; padding-bottom: 12px; border-bottom: 2px solid #f0f0f0; }
.search-results-title span { color: #7cb342; font-weight: 700; }
.recipe-result-item { padding: 16px 20px; border-radius: 14px; margin-bottom: 10px; cursor: pointer; transition: all 0.3s; background: #fafafa; }
.recipe-result-item:hover { background: linear-gradient(135deg, #f1f8e9 0%, #e8f5e9 100%); transform: translateX(8px); }
.recipe-result-name { font-size: 17px; font-weight: 600; color: #333; margin-bottom: 4px; }
.recipe-result-category { font-size: 13px; color: #7cb342; font-weight: 500; }
.no-results { text-align: center; padding: 50px 20px; color: #e65100; background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%); border-radius: 16px; margin: 10px 0; }
.no-results i { font-size: 48px; color: #ff9800; margin-bottom: 15px; display: block; }
.no-results p { margin: 8px 0; font-size: 16px; }
.no-results .main-message { font-size: 20px; font-weight: 700; color: #d84315; }
.no-results .sub-message { font-size: 14px; color: #e65100; font-weight: 500; }
.carousel-item img {
    height: 300px !important;
    width: 100%;
    object-fit: cover;
    object-position: center;
    border-radius: 15px;
}
@media (max-width: 768px) {
    .carousel-item img {
        height: 200px !important;
    }
}
.recipe-card, .vesitable-item, .fruite-item {
    border-radius: 12px !important;
    overflow: hidden;
}
.recipe-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15) !important;
}
</style>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<meta content="" name="keywords">
<meta content="" name="description">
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
<body>
<!-- Spinner start -->
<div id="spinner" class="show w-100 vh-100 bg-white position-fixed translate-middle top-50 start-50  d-flex align-items-center justify-content-center">
    <div class="spinner-grow text-primary" role="status"></div>
</div>
<!-- Spinner End -->
<!-- Navbar start -->
<div class="container-fluid fixed-top">
    <div class="container topbar bg-primary d-none d-lg-block">
        <div class="d-flex justify-content-between">
            <div class="top-info ps-2">
                <small class="me-3"><i class="fas fa-map-marker-alt me-2 text-secondary"></i> <a href="#" class="text-white"> Kuala Lumpur, Malaysia </a></small>
                <small class="me-3"><i class="fas fa-envelope me-2 text-secondary"></i><a href="#" class="text-white">grocele@email.com</a></small>
            </div>
            <div class="top-link pe-2">
                <?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
                <a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a>
                <small class="text-white mx-2">|</small>
                <!-- CHECK ROLE: Staff atau Customer -->
                <?php if(($_SESSION['role'] ?? '') === 'staff'): ?>
                <!-- STAFF: Show Back to Dashboard -->
                <a href="staff-dashboard.php" class="text-white">
                    <small class="text-white mx-2">Back to Admin Dashboard</small>
                </a>
                <?php else: ?>
                <!-- CUSTOMER: Show Hi Name -->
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
    <div class="container px-0">
        <nav class="navbar navbar-light bg-white navbar-expand-xl">
            <a href="index.php" class="navbar-brand"><h1 class="text-primary display-6">GrocelE'</h1></a>
            <button class="navbar-toggler py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse">
                <span class="fa fa-bars text-primary"></span>
            </button>
            <div class="collapse navbar-collapse bg-white" id="navbarCollapse">
                <!-- MENU -->
                <div class="navbar-nav mx-auto">
                    <a href="index.php" class="nav-item nav-link <?php echo (isset($current_page) && $current_page == 'index.php') ? 'active' : ''; ?>">Home</a>
                    <?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
                    <a href="products.php" class="nav-item nav-link <?php echo (isset($current_page) && $current_page == 'products.php') ? 'active' : ''; ?>">Product</a>
                    <a href="recipe.php" class="nav-item nav-link <?php echo (isset($current_page) && $current_page == 'recipe.php') ? 'active' : ''; ?>">
                        <i class="fas fa-utensils me-1"></i>Recipe</a>
                    <?php endif; ?>
                    <a href="about.php" class="nav-item nav-link <?php echo (isset($current_page) && $current_page == 'about.php') ? 'active' : ''; ?>">About Us</a>
                </div>
                <!-- ICONS: Search, Cart, Login/Logout -->
                <div class="d-flex m-3 me-0 align-items-center">
                    <!-- Search Button (always visible) -->
                    <button class="btn-search btn border border-secondary btn-md-square rounded-circle bg-white me-4"
                            onclick="openSearchModal();">
                        <i class="fas fa-search text-primary"></i>
                    </button>
                    <?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
                    <!-- Cart Icon -->
                    <a href="cart.php" class="position-relative me-4 my-auto" title="View Cart">
                        <i class="fa fa-shopping-bag fa-2x text-primary"></i>
                        <span class="position-absolute bg-primary rounded-circle d-flex align-items-center justify-content-center text-white px-1"
                              style="top:-5px; left:15px; height:20px; min-width:20px; font-size:11px;">
                            <?php echo $cart_total_qty; ?>
                        </span>
                    </a>
                    <!-- Logout Icon -->
                    <a href="logout.php" class="my-auto" title="Logout">
                        <i class="fas fa-sign-out-alt fa-2x text-primary"></i>
                    </a>
                    <?php else: ?>
                    <!-- Login Icon -->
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
<!-- Custom Search Modal Start -->
<div class="search-modal-overlay" id="searchModal" onclick="closeSearchModalOutside(event)">
    <div class="search-modal" onclick="event.stopPropagation()">
        <div class="search-modal-header">
            <h3 class="search-modal-title">Search Recipes</h3>
            <div class="search-input-wrapper">
                <i class="fas fa-search"></i>
                <input type="text" class="search-input" id="searchInput" placeholder="Search for recipes..." oninput="searchRecipes()">
            </div>
            <button class="close-search" onclick="closeSearchModal()"><i class="fas fa-times"></i></button>
        </div>
        <div class="search-results" id="searchResults">
            <div class="search-results-title">Start typing to search recipes</div>
        </div>
    </div>
</div>
<!-- Custom Search Modal End -->
<!-- Hero Start -->
<div class="container-fluid py-5 mb-5 hero-header">
    <div class="container py-5">
        <div class="row g-5 align-items-center">
            <div class="col-md-12 col-lg-7">
                <h4 class="mb-3 text-secondary">beliForYou</h4>
                <h1 class="mb-5 display-3 text-primary">Recipe Shopping Based on Cart</h1>
                <!-- Hero Search Form -->
                <div class="position-relative" style="max-width:480px; margin-left: 0; margin-right: auto;">
                    <input class="form-control border-2 border-secondary w-100 py-3 px-4 rounded-pill"
                           type="text"
                           id="heroSearchInput"
                           placeholder="Search products..."
                           autocomplete="off"
                           onfocus="openHeroSearchModal()"
                           readonly
                           style="cursor: pointer; background-color: white !important; box-shadow: 0 4px 15px rgba(0,0,0,0.1);"
                           onfocus="openHeroSearchModal()">
                    <button type="button" class="btn btn-primary border-2 border-secondary py-3 px-4 position-absolute rounded-pill text-white h-100"
                            style="top: 0; right: 0; background-color: #7cb342 !important; border: none !important;">
                        <i class="fas fa-search me-2"></i>Search
                    </button>
                </div>
            </div>
            <div class="col-md-12 col-lg-5">
                <div id="carouselId" class="carousel slide position-relative" data-bs-ride="carousel">
                    <div class="carousel-inner" role="listbox">
                        <div class="carousel-item active rounded">
                            <img src="img/vege.jpg" class="img-fluid w-100 h-100 bg-secondary rounded" alt="Vegetable banner">
                            <a href="#" class="btn px-4 py-2 text-white rounded">Vegetable</a>
                        </div>
                        <div class="carousel-item rounded">
                            <img src="img/fruits.jpg" class="img-fluid w-100 h-100 rounded" alt="Fruits banner">
                            <a href="#" class="btn px-4 py-2 text-white rounded">Fruits</a>
                        </div>
                        <div class="carousel-item rounded">
                            <img src="img/protein.jpg" class="img-fluid w-100 h-100 rounded" alt="Fresh Protein banner">
                            <a href="#" class="btn px-4 py-2 text-white rounded">Fresh Protein</a>
                        </div>
                        <div class="carousel-item rounded">
                            <img src="img/can-food.jpg" class="img-fluid w-100 h-100 rounded" alt="Baked Goods banner">
                            <a href="#" class="btn px-4 py-2 text-white rounded">Can Food and Condiments</a>
                        </div>
                        <div class="carousel-item rounded">
                            <img src="img/dairy-goods.jpg" class="img-fluid w-100 h-100 rounded" alt="Dairy Products banner">
                            <a href="#" class="btn px-4 py-2 text-white rounded">Dairy Products</a>
                        </div>
                        <div class="carousel-item rounded">
                            <img src="img/dry-goods.jpg" class="img-fluid w-100 h-100 rounded" alt="Dry Goods banner">
                            <a href="#" class="btn px-4 py-2 text-white rounded">Dry Goods</a>
                        </div>
                    </div>
                    <button class="carousel-control-prev" type="button" data-bs-target="#carouselId" data-bs-slide="prev">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Previous</span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#carouselId" data-bs-slide="next">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Next</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Hero End -->
<!-- Product Search Modal Start -->
<div class="search-modal-overlay" id="heroSearchModal" onclick="closeHeroSearchModalOutside(event)">
    <div class="search-modal" onclick="event.stopPropagation()">
        <div class="search-modal-header">
            <h3 class="search-modal-title">Search Products</h3>
            <div class="search-input-wrapper">
                <i class="fas fa-search"></i>
                <input type="text" class="search-input" id="heroModalSearchInput" placeholder="Search for products..." oninput="searchProductsInModal()">
            </div>
            <button class="close-search" onclick="closeHeroSearchModal()"><i class="fas fa-times"></i></button>
        </div>
        <div class="search-results" id="heroModalSearchResults">
            <div class="search-results-title">Start typing to search products</div>
        </div>
    </div>
</div>
<!-- Product Search Modal End -->
<!-- Feature Section Start -->
<div class="container-fluid featurs py-5">
    <div class="container py-5">
        <div class="row g-4">
            <div class="col-md-6 col-lg-3">
                <div class="featurs-item text-center rounded bg-light p-4">
                    <div class="featurs-icon btn-square rounded-circle bg-secondary mb-5 mx-auto">
                        <i class="fas fa-car-side fa-3x text-white"></i>
                    </div>
                    <div class="featurs-content text-center">
                        <h5>Free Shipping</h5>
                        <p class="mb-0">on orders RM100 and above</p>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="featurs-item text-center rounded bg-light p-4">
                    <div class="featurs-icon btn-square rounded-circle bg-secondary mb-5 mx-auto">
                        <i class="fas fa-user-shield fa-3x text-white"></i>
                    </div>
                    <div class="featurs-content text-center">
                        <h5>Secure Payment</h5>
                        <p class="mb-0">100% security payment</p>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="featurs-item text-center rounded bg-light p-4">
                    <div class="featurs-icon btn-square rounded-circle bg-secondary mb-5 mx-auto">
                        <i class="fas fa-exchange-alt fa-3x text-white"></i>
                    </div>
                    <div class="featurs-content text-center">
                        <h5>30 Day Return</h5>
                        <p class="mb-0">30 day money guarantee</p>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="featurs-item text-center rounded bg-light p-4">
                    <div class="featurs-icon btn-square rounded-circle bg-secondary mb-5 mx-auto">
                        <i class="fa fa-phone-alt fa-3x text-white"></i>
                    </div>
                    <div class="featurs-content text-center">
                        <h5>24/7 Support</h5>
                        <p class="mb-0">Support every time fast</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Feature Section End -->
<!-- Fresh Recipe Shop Start-->
<div class="container-fluid vesitable py-5">
    <div class="container py-5">
        <h1 class="mb-5 text-center">Fresh Recipe</h1>
        <div class="owl-carousel vegetable-carousel justify-content-center">
            <!-- Recipe 1 -->
            <?php
            $recipe_url = 'recipe.php?recipe=Chicken%20Chop';
            $target_url = (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) ? $recipe_url : 'login.php?redirect=' . urlencode($recipe_url);
            ?>
            <div class="border border-primary rounded position-relative vesitable-item"
                 style="max-width: 280px; background: #fff; cursor: pointer;"
                 onclick="window.location.href='<?php echo $target_url; ?>'">
                <div class="vesitable-img" style="height: 280px; overflow: hidden; border-radius: 15px 15px 0 0;">
                    <img src="img/chicken-chop.jpg" style="width: 100%; height: 100%; object-fit: cover;" alt="Chicken Chop">
                </div>
                <div class="text-white bg-primary px-3 py-1 rounded position-absolute" style="top: 10px; right: 10px; z-index: 10; font-size: 0.85rem;">Western</div>
                <div class="p-4 rounded-bottom">
                    <h4 class="mb-1">Chicken Chop</h4>
                    <p class="text-muted mb-3" style="font-size: 0.9rem;">The ultimate bite</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <p class="text-dark fs-6 fw-bold mb-0">beliForYou</p>
                        <a href="<?php echo $target_url; ?>" class="btn border border-secondary rounded-pill px-3 text-primary" style="font-size: 0.85rem;">
                            <i class="fa fa-utensils me-1"></i> Recipe
                        </a>
                    </div>
                </div>
            </div>
            <!-- Recipe 2 -->
            <?php
            $recipe_url = 'recipe.php?recipe=Nasi%20Lemak';
            $target_url = (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) ? $recipe_url : 'login.php?redirect=' . urlencode($recipe_url);
            ?>
            <div class="border border-primary rounded position-relative vesitable-item"
                 style="max-width: 280px; background: #fff; cursor: pointer;"
                 onclick="window.location.href='<?php echo $target_url; ?>'">
                <div class="vesitable-img" style="height: 280px; overflow: hidden; border-radius: 15px 15px 0 0;">
                    <img src="img/nasi-lemak.jpg" style="width: 100%; height: 100%; object-fit: cover;" alt="Nasi Lemak">
                </div>
                <div class="text-white bg-primary px-3 py-1 rounded position-absolute" style="top: 10px; right: 10px; z-index: 10; font-size: 0.85rem;">Malay Cuisine</div>
                <div class="p-4 rounded-bottom">
                    <h4 class="mb-1">Nasi Lemak</h4>
                    <p class="text-muted mb-3" style="font-size: 0.9rem;">Real ingredients. Timeless taste</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <p class="text-dark fs-6 fw-bold mb-0">beliForYou</p>
                        <a href="<?php echo $target_url; ?>" class="btn border border-secondary rounded-pill px-3 text-primary" style="font-size: 0.85rem;">
                            <i class="fa fa-utensils me-1"></i> Recipe
                        </a>
                    </div>
                </div>
            </div>
            <!-- Recipe 3 -->
            <?php
            $recipe_url = 'recipe.php?recipe=Kek%20Batik';
            $target_url = (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) ? $recipe_url : 'login.php?redirect=' . urlencode($recipe_url);
            ?>
            <div class="border border-primary rounded position-relative vesitable-item"
                 style="max-width: 280px; background: #fff; cursor: pointer;"
                 onclick="window.location.href='<?php echo $target_url; ?>'">
                <div class="vesitable-img" style="height: 280px; overflow: hidden; border-radius: 15px 15px 0 0;">
                    <img src="img/kek-batik.jpg" style="width: 100%; height: 100%; object-fit: cover;" alt="Kek Batik">
                </div>
                <div class="text-white bg-primary px-3 py-1 rounded position-absolute" style="top: 10px; right: 10px; z-index: 10; font-size: 0.85rem;">Dessert</div>
                <div class="p-4 rounded-bottom">
                    <h4 class="mb-1">Kek Batik</h4>
                    <p class="text-muted mb-3" style="font-size: 0.9rem;">Every bite tastes like heaven</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <p class="text-dark fs-6 fw-bold mb-0">beliForYou</p>
                        <a href="<?php echo $target_url; ?>" class="btn border border-secondary rounded-pill px-3 text-primary" style="font-size: 0.85rem;">
                            <i class="fa fa-utensils me-1"></i> Recipe
                        </a>
                    </div>
                </div>
            </div>
            <!-- Recipe 4 -->
            <?php
            $recipe_url = 'recipe.php?recipe=Teh%20Tarik';
            $target_url = (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) ? $recipe_url : 'login.php?redirect=' . urlencode($recipe_url);
            ?>
            <div class="border border-primary rounded position-relative vesitable-item"
                 style="max-width: 280px; background: #fff; cursor: pointer;"
                 onclick="window.location.href='<?php echo $target_url; ?>'">
                <div class="vesitable-img" style="height: 280px; overflow: hidden; border-radius: 15px 15px 0 0;">
                    <img src="img/teh-tarik.jpg" style="width: 100%; height: 100%; object-fit: cover;" alt="Teh Tarik">
                </div>
                <div class="text-white bg-primary px-3 py-1 rounded position-absolute" style="top: 10px; right: 10px; z-index: 10; font-size: 0.85rem;">Beverages</div>
                <div class="p-4 rounded-bottom">
                    <h4 class="mb-1">Teh Tarik</h4>
                    <p class="text-muted mb-3" style="font-size: 0.9rem;">Stay cool. Sip on</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <p class="text-dark fs-6 fw-bold mb-0">beliForYou</p>
                        <a href="<?php echo $target_url; ?>" class="btn border border-secondary rounded-pill px-3 text-primary" style="font-size: 0.85rem;">
                            <i class="fa fa-utensils me-1"></i> Recipe
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Fresh Recipe Shop End -->
<!-- Famous Recipe Start -->
<div class="container-fluid py-5" style="background-color: #f8f9fa;">
    <div class="container py-5">
        <div class="text-center mx-auto mb-5" style="max-width: 800px;">
            <h1 class="display-3 fw-bold text-dark">Famous Recipe</h1>
            <p class="text-muted fs-5">A taste you can't find anywhere else. Fresh ingredients, authentic flavors.</p>
        </div>
        <div class="row g-5 justify-content-center">
            <!-- Item 1 -->
            <?php
            $recipe_url_ng = 'recipe.php?recipe=Nasi%20Goreng';
            $target_url_ng = (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) ? $recipe_url_ng : 'login.php?redirect=' . urlencode($recipe_url_ng);
            ?>
            <div class="col-lg-6 col-xl-5">
                <div class="recipe-card bg-white rounded-4 shadow-sm overflow-hidden h-100"
                     style="transition: all 0.3s ease; cursor: pointer;"
                     onclick="window.location.href='<?php echo $target_url_ng; ?>'">
                    <div class="p-5 d-flex align-items-center">
                        <div class="me-4 flex-shrink-0" style="width: 160px; height: 160px; border-radius: 20px; overflow: hidden; box-shadow: 0 8px 20px rgba(0,0,0,0.15);">
                            <img src="img/fried-rice.jpg" class="w-100 h-100" style="object-fit: cover;" alt="Nasi Goreng">
                        </div>
                        <div class="recipe-content">
                            <h4 class="fw-bold mb-2 text-dark display-6">Nasi Goreng</h4>
                            <div class="d-flex align-items-center mb-3">
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star-half-alt text-warning"></i>
                                <span class="text-muted ms-2 fw-semibold">(4.5)</span>
                            </div>
                            <p class="text-primary fw-bold mb-4">beliForYou</p>
                            <a href="<?php echo $target_url_ng; ?>" class="btn btn-lg btn-outline-primary rounded-pill px-4 d-inline-flex align-items-center">
                                <i class="fa fa-utensils me-2"></i> Go to Recipe
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Item 2 -->
            <?php
            $recipe_url_ilt = 'recipe.php?recipe=Iced%20Lemon%20Tea';
            $target_url_ilt = (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true) ? $recipe_url_ilt : 'login.php?redirect=' . urlencode($recipe_url_ilt);
            ?>
            <div class="col-lg-6 col-xl-5">
                <div class="recipe-card bg-white rounded-4 shadow-sm overflow-hidden h-100"
                     style="transition: all 0.3s ease; cursor: pointer;"
                     onclick="window.location.href='<?php echo $target_url_ilt; ?>'">
                    <div class="p-5 d-flex align-items-center">
                        <div class="me-4 flex-shrink-0" style="width: 160px; height: 160px; border-radius: 20px; overflow: hidden; box-shadow: 0 8px 20px rgba(0,0,0,0.15);">
                            <img src="img/ilt.jpg" class="w-100 h-100" style="object-fit: cover;" alt="Iced Lemon Tea">
                        </div>
                        <div class="recipe-content">
                            <h4 class="fw-bold mb-2 text-dark display-6">Iced Lemon Tea</h4>
                            <div class="d-flex align-items-center mb-3">
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star text-warning me-2"></i>
                                <i class="fas fa-star text-warning"></i>
                                <span class="text-muted ms-2 fw-semibold">(5.0)</span>
                            </div>
                            <p class="text-primary fw-bold mb-4">beliForYou</p>
                            <a href="<?php echo $target_url_ilt; ?>" class="btn btn-lg btn-outline-primary rounded-pill px-4 d-inline-flex align-items-center">
                                <i class="fa fa-utensils me-2"></i> Go to Recipe
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Famous Recipe End -->
<!-- Fact Start -->
<div class="container-fluid py-5">
    <div class="container">
        <div class="bg-light p-5 rounded">
            <div class="row g-4 justify-content-center">
                <div class="col-md-6 col-lg-6 col-xl-3">
                    <div class="counter bg-white rounded p-5 text-center">
                        <i class="fa fa-users text-secondary mb-3"></i>
                        <h4>satisfied customers</h4>
                        <h1>1963</h1>
                    </div>
                </div>
                <div class="col-md-6 col-lg-6 col-xl-3">
                    <div class="counter bg-white rounded p-5 text-center">
                        <i class="fa fa-users text-secondary mb-3"></i>
                        <h4>quality of service</h4>
                        <h1>99%</h1>
                    </div>
                </div>
                <div class="col-md-6 col-lg-6 col-xl-3">
                    <div class="counter bg-white rounded p-5 text-center">
                        <i class="fa fa-users text-secondary mb-3"></i>
                        <h4>quality certificates</h4>
                        <h1>33</h1>
                    </div>
                </div>
                <div class="col-md-6 col-lg-6 col-xl-3">
                    <div class="counter bg-white rounded p-5 text-center">
                        <i class="fa fa-users text-secondary mb-3"></i>
                        <h4>Available Products</h4>
                        <h1>789</h1>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Fact End -->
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
                    <p class="mb-2">Payment Accepted</p>
                    <div class="d-flex gap-2 flex-wrap">
                        <div class="bg-white p-2 rounded shadow-sm">
                            <img src="img/cash.jpg" class="img-fluid" style="width: 60px; height: 40px; object-fit: contain;" alt="Cash Payment">
                        </div>
                        <div class="bg-white p-2 rounded shadow-sm">
                            <img src="img/fpx.jpg" class="img-fluid" style="width: 60px; height: 40px; object-fit: contain;" alt="FPX Payment">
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
<!-- Template Javascript -->
<script src="js/main.js"></script>
<script>
// ✅ FIX 5: Ensure data is always array
const dbRecipes = <?php echo !empty($recipesForSearch) ? json_encode($recipesForSearch, JSON_UNESCAPED_UNICODE) : '[]'; ?>;
const productsData = <?php echo !empty($productsForSearch) ? json_encode($productsForSearch, JSON_UNESCAPED_UNICODE) : '[]'; ?>;
const isLoggedIn = <?php echo (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn']) ? 'true' : 'false'; ?>;

// ==========================================
// RECIPE SEARCH MODAL
// ==========================================
function openSearchModal() {
    document.getElementById('searchModal').classList.add('active');
    document.getElementById('searchInput').focus();
}
function closeSearchModal() {
    document.getElementById('searchModal').classList.remove('active');
    document.getElementById('searchInput').value = '';
    document.getElementById('searchResults').innerHTML = '<div class="search-results-title">Start typing to search recipes</div>';
}
function closeSearchModalOutside(e) {
    if (e.target.id === 'searchModal') closeSearchModal();
}
function searchRecipes() {
    const term = document.getElementById('searchInput').value.toLowerCase().trim();
    const container = document.getElementById('searchResults');
    if (term === '') {
        container.innerHTML = '<div class="search-results-title">Start typing to search recipes</div>';
        return;
    }
    const filtered = dbRecipes.filter(r => r.name.toLowerCase().startsWith(term) || r.name.toLowerCase().includes(term));
    if (filtered.length === 0) {
        container.innerHTML = `
            <div class="no-results">
                <i class="fas fa-search"></i>
                <p class="main-message">We do not have that recipe</p>
                <p class="sub-message">Try other recipe!</p>
            </div>
        `;
    } else {
        container.innerHTML = `<div class="search-results-title">Found ${filtered.length} recipe(s) for "<span>${term}</span>"</div>` +
            filtered.map(r => `
                <div class="recipe-result-item" onclick="selectRecipe('${r.name.replace(/'/g, "\\'")}')">
                    <div class="recipe-result-name">${r.name}</div>
                    <div class="recipe-result-category">${r.category}</div>
                </div>
            `).join('');
    }
}
function selectRecipe(name) {
    window.location.href = `recipe.php?recipe=${encodeURIComponent(name)}`;
}

// ==========================================
// HERO PRODUCT SEARCH MODAL
// ==========================================
function openHeroSearchModal() {
    document.getElementById('heroSearchModal').classList.add('active');
    setTimeout(() => {
        document.getElementById('heroModalSearchInput').focus();
    }, 100);
}
function closeHeroSearchModal() {
    document.getElementById('heroSearchModal').classList.remove('active');
    document.getElementById('heroModalSearchInput').value = '';
    document.getElementById('heroModalSearchResults').innerHTML = '<div class="search-results-title">Start typing to search products</div>';
}
function closeHeroSearchModalOutside(e) {
    if (e.target.id === 'heroSearchModal') closeHeroSearchModal();
}
function searchProductsInModal() {
    const term = document.getElementById('heroModalSearchInput').value.toLowerCase().trim();
    const container = document.getElementById('heroModalSearchResults');
    if (term === '') {
        container.innerHTML = '<div class="search-results-title">Start typing to search products</div>';
        return;
    }
    const filtered = productsData.filter(p =>
        p.name.toLowerCase().startsWith(term) ||
        p.name.toLowerCase().includes(term)
    ).slice(0, 10);
    if (filtered.length === 0) {
        container.innerHTML = `
            <div class="no-results">
                <i class="fas fa-search"></i>
                <p class="main-message">We do not have that product</p>
                <p class="sub-message">Try other product!</p>
            </div>
        `;
    } else {
        container.innerHTML = `<div class="search-results-title">Found ${filtered.length} product(s) for "<span>${term}</span>"</div>` +
            filtered.map(p => `
                <div class="recipe-result-item" onclick="selectHeroProductFromModal('${p.name.replace(/'/g, "\\'")}')" style="display: flex; align-items: center; gap: 12px;">
                    <i class="fas fa-shopping-basket" style="color: #7cb342; font-size: 18px;"></i>
                    <div style="flex-grow: 1;">
                        <div class="recipe-result-name">${p.name}</div>
                        <div class="recipe-result-category">${p.category}</div>
                    </div>
                    <i class="fas fa-chevron-right" style="color: #ccc; font-size: 14px;"></i>
                </div>
            `).join('');
    }
}
function selectHeroProductFromModal(name) {
    closeHeroSearchModal();
    if (isLoggedIn) {
        window.location.href = `products.php?q=${encodeURIComponent(name)}`;
    } else {
        const redirectUrl = `products.php?q=${encodeURIComponent(name)}`;
        window.location.href = `login.php?redirect=${encodeURIComponent(redirectUrl)}&search=${encodeURIComponent(name)}`;
    }
}

// Close modal on ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeHeroSearchModal();
    }
});
</script>
</body>
</html>