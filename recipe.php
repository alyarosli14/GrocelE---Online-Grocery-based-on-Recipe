<?php
$host = '127.0.0.1';
$dbname = 'grocele';
$username = 'root';
$password = '';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['isLoggedIn']) || $_SESSION['isLoggedIn'] !== true) {
    $current_url = "recipe.php";
    if (!empty($_GET['recipe'])) { $current_url .= "?recipe=" . urlencode($_GET['recipe']); }
    header("Location: login.php?redirect=" . urlencode($current_url));
    exit();
}

if (!isset($_SESSION['cart'])) { $_SESSION['cart'] = []; }

function calculateCartTotal() {
    $total = 0;
    if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $item) { $total += intval($item['qty'] ?? 0); }
    }
    return $total;
}
$cart_total = calculateCartTotal();

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("Database connection failed: " . $e->getMessage()); }

// HANDLE AJAX CART ADD FOR RECIPES
// Dalam bahagian AJAX handler:
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_recipe') {
    header('Content-Type: application/json');
    try {
        $recipe_name = trim($_POST['recipe_name'] ?? 'Unknown Recipe');
        $recipe_image = $_POST['recipe_image'] ?? 'img/placeholder.jpg';
        $items_json = $_POST['items'] ?? '[]';
        $items = json_decode($items_json, true);
        
        if (!is_array($items) || empty($items)) { echo json_encode(['success' => false, 'message' => 'No items provided']); exit(); }
        
        // Ensure cart exists
        $user_id = $_SESSION['user_id'] ?? '';
        if (!isset($_SESSION['cart_id']) || empty($_SESSION['cart_id'])) {
            $stmt_cart = $pdo->prepare("SELECT cart_id FROM cart WHERE id_cust = ?");
            $stmt_cart->execute([$user_id]);
            $cartData = $stmt_cart->fetch(PDO::FETCH_ASSOC);
            if ($cartData) {
                $_SESSION['cart_id'] = $cartData['cart_id'];
            } else {
                $stmt_new = $pdo->prepare("INSERT INTO cart (id_cust) VALUES (?)");
                $stmt_new->execute([$user_id]);
                $_SESSION['cart_id'] = $pdo->lastInsertId();
            }
        }
        $cart_id = $_SESSION['cart_id'];
        
        $added_count = 0;
        
        foreach ($items as $item) {
            $product_id = $item['product_id'] ?? $item['ingredient_id'] ?? '';
            $ingredient_name = trim($item['ingredient_name'] ?? '');
            $price = floatval($item['price'] ?? 0);
            $qty = intval($item['qty'] ?? 1);
            $image = $item['image'] ?? $recipe_image;
            
            if (empty($product_id) || empty($ingredient_name) || $qty < 1) { continue; }
            
            // ✅ Guna product_id je untuk cart key
            $cart_key = "product_{$product_id}";
            
            if (isset($_SESSION['cart'][$cart_key])) {
                $new_qty = $_SESSION['cart'][$cart_key]['qty'] + $qty;
                $_SESSION['cart'][$cart_key]['qty'] = $new_qty;
                
                // Update dalam database
                $stmt = $pdo->prepare("UPDATE cart_items SET quantity = ? WHERE cart_id = ? AND product_id = ?");
                $stmt->execute([$new_qty, $cart_id, $product_id]);
            } else {
                $_SESSION['cart'][$cart_key] = [
                    'id' => $product_id,
                    'name' => $ingredient_name,
                    'price' => $price,
                    'image' => $image,
                    'qty' => $qty,
                    'is_recipe' => true,
                    'recipe_name' => $recipe_name
                ];
                
                // Insert ke database
                $stmt = $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, quantity, price, added_at) VALUES (?, ?, ?, ?, NOW())");
                $stmt->execute([$cart_id, $product_id, $qty, $price]);
            }
            
            $added_count++;
        }
        
        echo json_encode(['success' => true, 'cart_count' => calculateCartTotal(), 'items_added' => $added_count]);
        exit();
    } catch (Exception $e) { echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]); exit(); }
}

$categoryMap = [
    'MALAY CUISINE' => 'malay', 'WESTERN CUISINE' => 'western',
    'DESSERT' => 'dessert', 'BEVERAGES' => 'beverages'
];

$recipeInstructions = [
    'NASI LEMAK' => ["Wash rice and add coconut milk, salt, and ginger.","Cook rice until fluffy.","Blend chillies and onion, cook into sambal with sugar and salt.","Fry anchovies until crispy.","Boil eggs and slice cucumber.","Serve with sambal, egg, anchovies, and cucumber."],
    'NASI GORENG' => ["Heat oil and sauté garlic, onion, and chillies.","Add anchovies and cook.","Crack egg and scramble.","Add rice and mix well.","Add carrot, salt, and sugar.","Stir-fry and serve."],
    'ROTI CANAI' => ["Mix flour, salt, sugar, butter, and condensed milk with water.","Knead dough and let it rest.","Divide into small balls.","Stretch thin and fold.","Cook on pan until golden.","Serve warm."],
    'CHICKEN MASAK LEMAK CILI API' => ["Blend chillies, garlic, onion, and ginger.","Cook blended ingredients.","Add chicken and mix.","Pour coconut milk.","Add salt and sugar.","Simmer until cooked."],
    'SATAY' => ["Cut chicken and beef into pieces.","Marinate with garlic, lemongrass, salt, and sugar.","Skewer the meat.","Grill while brushing oil.","Cook until slightly charred.","Serve with cucumber and onion."],
    'CHICKEN CHOP' => ["Season chicken with salt, pepper, soy sauce, and oyster sauce.","Coat with flour.","Fry until golden brown.","Sauté garlic and onion with butter.","Add sauce and cook until thick.","Serve with potato."],
    'LASAGNA' => ["Cook beef with tomatoes, onion, and pepper.","Prepare white sauce (butter, flour, milk).","Layer pasta, meat sauce, and white sauce.","Add mozzarella cheese.","Bake until cooked."],
    'PIZZA' => ["Make dough with flour and salt, let rise.","Roll into base.","Spread marinara sauce.","Add chicken, pineapple, onion, tuna, olives.","Bake until cooked."],
    'MAC AND CHEESE' => ["Boil macaroni.","Melt butter and add flour.","Pour milk and stir.","Add cheese.","Add salt and pepper.","Mix with pasta and serve."],
    'BEEF BOLOGNESE SPAGHETTI' => ["Boil spaghetti.","Heat oil and sauté onion.","Add beef and cook.","Add tomatoes, carrot, mushroom.","Simmer until thick.","Serve with spaghetti."],
    'KEK BATIK' => ["Melt butter and mix with cocoa powder.","Add condensed milk and egg.","Stir until smooth.","Add biscuits and mix.","Press into tray and chill."],
    'CHEESECAKE' => ["Crush biscuits and mix with butter.","Press into base.","Beat cream cheese, sugar, whipping cream.","Pour onto base.","Chill until set."],
    'BROWNIES' => ["Melt butter and chocolate.","Mix with sugar and eggs.","Add flour and cocoa powder.","Pour into pan.","Bake and cool."],
    'APAM BALIK' => ["Mix flour, egg, sugar, and water.","Pour batter into pan.","Add butter and corn.","Cook until bubbles form.","Fold and serve."],
    'FRUIT COCKTAIL' => ["Cut fruits into pieces.","Mix with canned fruits.","Add condensed and evaporated milk.","Stir and chill.","Serve cold."],
    'TEH TARIK' => ["Brew tea leaves in hot water.","Add condensed and evaporated milk.","Add a pinch of salt.","Pour between cups to foam.","Serve hot."],
    'HOT CHOCOLATE' => ["Heat milk.","Add chocolate and stir until melted.","Add chocolate sauce.","Stir until smooth.","Top with whipping cream."],
    'ICED LEMON TEA' => ["Brew tea and add sugar.","Let cool.","Add lemon juice.","Pour over ice.","Serve."],
    'TROPICAL SMOOTHIE' => ["Cut fruits.","Add fruits and milk into blender.","Blend until smooth.","Serve cold."],
    'BERRIES FRAPPE' => ["Add berries, mango, milk, and lemon into blender.","Add ice.","Blend until smooth.","Serve chilled."]
];

$recipesByCategory = [
    'malay' => ['title' => 'Malay Cuisine', 'subtitle' => 'Traditional Malaysian flavors and aromatic dishes', 'recipes' => []],
    'western' => ['title' => 'Western Cuisine', 'subtitle' => 'Classic Western dishes from around the world', 'recipes' => []],
    'dessert' => ['title' => 'Dessert', 'subtitle' => 'Sweet treats and delightful confections', 'recipes' => []],
    'beverages' => ['title' => 'Beverages', 'subtitle' => 'Refreshing drinks for every occasion', 'recipes' => []]
];

$recipeDatabase = [];
$allDetailedRecipes = [];

// ✅ FIXED: recipeID is VARCHAR(10) not INT
$stmtAll = $pdo->query("SELECT recipeID, recipeName, recipeCategory, recipeSteps, recipeImage FROM recipe ORDER BY FIELD(recipeCategory, 'MALAY CUISINE', 'WESTERN CUISINE', 'DESSERT', 'BEVERAGES'), recipeName");
$allRecipes = $stmtAll->fetchAll(PDO::FETCH_ASSOC);

foreach ($allRecipes as $r) {
    $rNameDisplay = ucwords(strtolower($r['recipeName']));
    $rNameDB = $r['recipeName'];
    $rID = $r['recipeID']; // VARCHAR like 'MC01', 'WC01'
    $catKey = $categoryMap[$r['recipeCategory']] ?? null;
    
    $dbImage = trim($r['recipeImage'] ?? '');
    $imgPath = !empty($dbImage) && file_exists($dbImage) ? $dbImage : "img/" . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rNameDisplay)) . ".jpg";
    
    if ($catKey) {
        $recipesByCategory[$catKey]['recipes'][] = ['name' => $rNameDisplay, 'id' => $rID, 'image' => $imgPath];
        $recipeDatabase[] = ['id' => $rID, 'name' => $rNameDisplay, 'category' => $recipesByCategory[$catKey]['title']];
    }
    
    // ✅ FIXED: Use product_id instead of IngredientID
    $stmtIng = $pdo->prepare("SELECT `product_id` FROM recipe_products WHERE recipeID = ?");
    $stmtIng->execute([$rID]);
    $ingIDs = $stmtIng->fetchAll(PDO::FETCH_COLUMN);
    
    $ingredients = [];
    if (!empty($ingIDs)) {
        $placeholders = str_repeat('?,', count($ingIDs) - 1) . '?';
        // ✅ FIXED: Use product_id and `price (RM)` with backticks
        $stmtProd = $pdo->prepare("SELECT `product_id`, `itemName`, `measurement`, `price (RM)` FROM products WHERE `product_id` IN ($placeholders)");
        $stmtProd->execute($ingIDs);
        
        while ($row = $stmtProd->fetch(PDO::FETCH_ASSOC)) {
            $itemName = ucwords(strtolower(trim($row['itemName'])));
            $measurement = trim($row['measurement']);
            
            $ingredients[] = [
                'id' => $row['product_id'],
                'name' => $itemName,
                'package' => $measurement,
                'price' => (float)$row['price (RM)'],
                'image' => $imgPath
            ];
        }
    }
    
    $stepsFromDb = trim($r['recipeSteps'] ?? '');
    $instructions = [];
    if (!empty($stepsFromDb)) {
        $rawSteps = preg_split('/\r\n|\r|\n/', $stepsFromDb);
        foreach ($rawSteps as $step) { $step = trim($step); if (!empty($step)) { $instructions[] = $step; } }
    }
    if (empty($instructions)) { $instructions = $recipeInstructions[$rNameDB] ?? ["Prepare all ingredients as needed.","Follow cooking steps.","Serve hot and enjoy!"]; }
    
    $allDetailedRecipes[$rNameDisplay] = [
        'name' => $rNameDisplay, 'image' => $imgPath, 'description' => "Delicious recipe made with fresh ingredients.",
        'ingredients' => $ingredients, 'instructions' => $instructions, 'rating' => number_format(rand(45, 50) / 10, 1), 'reviews' => rand(100, 400)
    ];
}

$recipeDetail = null;
if (isset($_GET['recipe']) && !empty($_GET['recipe'])) {
    $recipeName = $_GET['recipe'];
    if (isset($allDetailedRecipes[$recipeName])) { $recipeDetail = $allDetailedRecipes[$recipeName]; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Recipes | GrocelE'</title>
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
.recipe-detail-page { display: none; padding: 40px 5%; background: linear-gradient(135deg, #f5f7fa 0%, #c3e1c3 100%); min-height: 600px; margin-top: 150px; }
.recipe-detail-page.active { display: block; animation: fadeIn 0.5s ease; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
.back-button { display: inline-flex; align-items: center; gap: 8px; background: white; border: 2px solid #7cb342; color: #7cb342; padding: 10px 20px; border-radius: 25px; font-size: 14px; font-weight: 600; cursor: pointer; margin-bottom: 30px; transition: all 0.3s; }
.back-button:hover { background: #7cb342; color: white; transform: translateX(-5px); }
.recipe-detail-header { margin-bottom: 30px; }
.recipe-detail-title { font-size: 42px; font-weight: 700; color: #333; margin-bottom: 10px; }
.recipe-detail-description { font-size: 18px; color: #666; line-height: 1.6; }
.recipe-detail-content { display: grid; grid-template-columns: 1fr 1.2fr; gap: 40px; align-items: start; }
.recipe-image-container { background: transparent; border-radius: 20px; overflow: hidden; width: 100%; height: 100%; min-height: 550px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); display: flex; align-items: center; justify-content: center; }
.recipe-detail-image { width: 100%; height: 100%; min-height: 550px; object-fit: cover; border-radius: 20px; display: block; }
.ingredients-card { background: white; border-radius: 20px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
.select-all-row { display: flex; justify-content: space-between; align-items: center; padding: 15px 0; border-bottom: 2px solid #eee; margin-bottom: 10px; }
.select-all-left { display: flex; align-items: center; gap: 12px; }
.select-all-checkbox { width: 22px; height: 22px; cursor: pointer; accent-color: #7cb342; }
.select-all-label { font-size: 16px; font-weight: 700; color: #333; cursor: pointer; }
.select-all-count { font-size: 13px; color: #7cb342; font-weight: 600; background: #e8f5e9; padding: 4px 12px; border-radius: 15px; }
.ingredient-item { display: grid; grid-template-columns: auto 1fr auto auto; align-items: center; gap: 15px; padding: 18px 0; border-bottom: 1px solid #f0f0f0; }
.ingredient-item:last-child { border-bottom: none; }
.ingredient-checkbox { width: 22px; height: 22px; cursor: pointer; accent-color: #7cb342; order: 1; }
.ingredient-name-wrap { order: 2; display: flex; align-items: center; gap: 8px; }
.ingredient-name { font-size: 18px; color: #333; font-weight: 500; }
.ingredient-package { font-size: 14px; color: #999; font-weight: 400; }
.ingredient-price { font-size: 16px; font-weight: 700; color: #7cb342; min-width: 80px; text-align: right; order: 3; }
.quantity-controls { display: flex; align-items: center; gap: 8px; order: 4; }
.qty-btn { width: 26px; height: 26px; border: 2px solid #ddd; background: white; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 12px; color: #666; transition: all 0.3s; }
.qty-btn:hover { border-color: #7cb342; color: #7cb342; }
.qty-value { font-size: 14px; font-weight: 600; color: #333; min-width: 24px; text-align: center; }
.recipe-total { margin-top: 20px; padding-top: 20px; border-top: 2px solid #333; display: flex; justify-content: space-between; align-items: center; }
.total-label { font-size: 24px; font-weight: 700; color: #333; }
.total-amount { font-size: 28px; font-weight: 700; color: #7cb342; }
.add-to-cart-btn { width: 100%; margin-top: 20px; padding: 18px 40px; background: #1a237e; color: white; border: none; border-radius: 12px; font-size: 18px; font-weight: 700; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; justify-content: center; gap: 10px; }
.add-to-cart-btn:hover { background: #283593; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(26, 35, 126, 0.3); }
.add-to-cart-btn:disabled { background: #999; cursor: not-allowed; transform: none; }
.missing-ingredients-notice { margin-top: 15px; padding: 14px 18px; background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%); border-left: 4px solid #ff9800; border-radius: 10px; display: none; align-items: center; gap: 12px; }
.missing-ingredients-notice.show { display: flex; }
.notice-icon { width: 32px; height: 32px; background: #ff9800; color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
.notice-text { font-size: 14px; color: #e65100; font-weight: 600; flex-grow: 1; }
.notice-text strong { color: #d84315; font-size: 16px; }
.notice-dismiss { background: none; border: none; color: #ff9800; cursor: pointer; font-size: 18px; padding: 5px; }
.instructions-section { margin-top: 40px; background: white; border-radius: 20px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
.instructions-title { font-size: 24px; font-weight: 700; color: #333; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 3px solid #7cb342; }
.instructions-list { padding-left: 20px; }
.instructions-list li { margin-bottom: 15px; color: #555; line-height: 1.8; font-size: 16px; }
.recipes-hero { position: relative; height: 400px; background-image: url('img/recipesheader.jpg'); background-size: cover; background-position: center; display: flex; align-items: center; justify-content: center; margin-top: 150px; }
.recipes-hero::before { content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0,0,0,0.5); }
.recipes-hero-content { position: relative; z-index: 1; text-align: center; }
.recipes-hero-title { font-size: 72px; font-weight: bold; color: white; text-shadow: 2px 2px 4px rgba(0,0,0,0.5); }
.filter-promo-container { display: flex; padding: 30px 5%; background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); gap: 20px; }
.promo-slider-wrapper { width: 75%; }
.promo-slider { position: relative; width: 100%; height: 400px; overflow: hidden; border-radius: 20px; box-shadow: 0 8px 30px rgba(0,0,0,0.15); }
.promo-slides { display: flex; transition: transform 0.5s ease-in-out; height: 100%; }
.promo-slide { min-width: 100%; height: 100%; position: relative; }
.promo-slide img { width: 100%; height: 100%; object-fit: cover; border-radius: 20px; }
.promo-slider-btn { position: absolute; top: 50%; transform: translateY(-50%); background-color: white; border: none; width: 50px; height: 50px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 20px; color: #333; box-shadow: 0 2px 10px rgba(0,0,0,0.2); transition: all 0.3s; z-index: 10; }
.promo-slider-btn:hover { background-color: #7cb342; color: white; }
.promo-slider-btn.prev { left: 20px; }
.promo-slider-btn.next { right: 20px; }
.promo-slider-dots { position: absolute; bottom: 20px; left: 50%; transform: translateX(-50%); display: flex; gap: 10px; z-index: 10; }
.promo-dot { width: 12px; height: 12px; border-radius: 50%; background-color: rgba(255,255,255,0.5); cursor: pointer; transition: all 0.3s; }
.promo-dot.active { background-color: white; width: 30px; border-radius: 6px; }
.recipe-of-day-container { width: 25%; }
.recipe-of-day { position: relative; height: 400px; border-radius: 20px; overflow: hidden; box-shadow: 0 8px 30px rgba(0,0,0,0.15); cursor: pointer; transition: transform 0.3s, box-shadow 0.3s; }
.recipe-of-day:hover { transform: translateY(-5px); box-shadow: 0 12px 40px rgba(0,0,0,0.25); }
.recipe-of-day-bg-image { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background-size: cover; background-position: center; transition: transform 0.5s; }
.recipe-of-day:hover .recipe-of-day-bg-image { transform: scale(1.05); }
.recipe-of-day-overlay { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: linear-gradient(to bottom, rgba(0,0,0,0.3) 0%, rgba(0,0,0,0.6) 100%); }
.recipe-of-day-content { position: relative; z-index: 2; padding: 25px; height: 100%; display: flex; flex-direction: column; justify-content: space-between; color: white; }
.recipe-badge-simple { display: inline-flex; align-items: center; gap: 6px; background: rgba(255,255,255,0.95); color: #7cb342; padding: 8px 16px; border-radius: 20px; font-size: 11px; font-weight: 700; align-self: flex-start; margin-bottom: 15px; }
.recipe-title-simple { font-size: 28px; font-weight: 700; margin-bottom: 5px; text-shadow: 2px 2px 4px rgba(0,0,0,0.5); color: #ffffff; }
.recipe-day-simple { font-size: 13px; opacity: 0.95; margin-bottom: 15px; font-weight: 500; }
.recipe-rating-simple { display: flex; align-items: center; gap: 8px; margin-bottom: 15px; }
.stars-simple { display: flex; gap: 2px; }
.stars-simple i { color: #FFD700; font-size: 14px; }
.rating-text-simple { font-size: 13px; font-weight: 600; }
.recipe-description-simple { font-size: 13px; line-height: 1.5; opacity: 0.95; margin-bottom: 20px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.view-recipe-btn-simple { width: 100%; padding: 12px; background: white; color: #7cb342; border: none; border-radius: 12px; font-size: 14px; font-weight: 700; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; justify-content: center; gap: 8px; }
.view-recipe-btn-simple:hover { background: #7cb342; color: white; transform: translateY(-2px); }
.recipe-fade { animation: fadeRecipe 0.6s ease; }
@keyframes fadeRecipe { 0% { opacity: 0; transform: scale(0.95); } 100% { opacity: 1; transform: scale(1); } }
.recipe-categories-section { padding: 60px 5%; background-color: white; }
.categories-section-title { text-align: center; font-size: 32px; font-weight: 700; color: #333; margin-bottom: 15px; position: relative; }
.categories-section-title::after { content: ''; display: block; width: 80px; height: 4px; background: linear-gradient(135deg, #7cb342 0%, #558b2f 100%); margin: 15px auto 0; border-radius: 2px; }
.categories-subtitle { text-align: center; font-size: 16px; color: #666; margin-bottom: 50px; }
.recipe-categories-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 30px; max-width: 1400px; margin: 0 auto; }
.recipe-category-card { position: relative; height: 320px; border-radius: 20px; overflow: hidden; cursor: pointer; box-shadow: 0 8px 25px rgba(0,0,0,0.12); transition: all 0.4s; }
.recipe-category-card:hover { transform: translateY(-15px) scale(1.02); box-shadow: 0 15px 40px rgba(0,0,0,0.2); }
.recipe-category-card.active { border: 3px solid #7cb342; box-shadow: 0 15px 40px rgba(124,179,66,0.4); }
.recipe-category-image { width: 100%; height: 100%; object-fit: cover; transition: transform 0.5s ease; }
.recipe-category-card:hover .recipe-category-image { transform: scale(1.15); }
.recipe-category-overlay { position: absolute; bottom: 0; left: 0; right: 0; height: 50%; background: linear-gradient(to top, rgba(0,0,0,0.85) 0%, rgba(0,0,0,0.4) 50%, transparent 100%); display: flex; flex-direction: column; justify-content: flex-end; padding: 25px; transition: all 0.3s ease; }
.recipe-category-card:hover .recipe-category-overlay { height: 60%; background: linear-gradient(to top, rgba(124,179,66,0.95) 0%, rgba(124,179,66,0.6) 70%, transparent 100%); }
.recipe-category-icon { position: absolute; top: 20px; right: 20px; width: 50px; height: 50px; background-color: rgba(255,255,255,0.95); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 22px; color: #7cb342; box-shadow: 0 4px 10px rgba(0,0,0,0.2); transition: all 0.3s ease; }
.recipe-category-card:hover .recipe-category-icon { background-color: #7cb342; color: white; transform: rotate(360deg); }
.recipe-category-name { font-size: 24px; font-weight: 700; color: white; margin-bottom: 8px; text-shadow: 2px 2px 4px rgba(0,0,0,0.3); }
.content-area { min-height: 400px; padding: 60px 5%; background: linear-gradient(135deg, #f5f7fa 0%, #c3e1c3 100%); display: none; }
.content-area.active { display: block; animation: fadeInContent 0.5s ease; }
@keyframes fadeInContent { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
.content-section-title { text-align: center; font-size: 36px; font-weight: 700; color: #333; margin-bottom: 10px; }
.content-section-subtitle { text-align: center; font-size: 16px; color: #666; margin-bottom: 50px; }
.recipe-cards-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 30px; max-width: 1400px; margin: 0 auto; }
.recipe-card { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: all 0.4s; cursor: pointer; }
.recipe-card:hover { transform: translateY(-10px) scale(1.02); box-shadow: 0 20px 40px rgba(124,179,66,0.25); }
.recipe-card-image { width: 100%; height: 220px; object-fit: cover; transition: all 0.3s; }
.recipe-card:hover .recipe-card-image { transform: scale(1.05); }
.recipe-card-content { padding: 25px; }
.recipe-card-name { font-size: 22px; font-weight: 700; color: #333; margin-bottom: 8px; }
.recipe-card-category { font-size: 14px; color: #7cb342; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
.search-modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: linear-gradient(135deg, rgba(124, 179, 66, 0.15) 0%, rgba(85, 139, 47, 0.1) 100%); backdrop-filter: blur(8px); z-index: 1000; justify-content: center; align-items: flex-start; padding-top: 180px; }
.search-modal-overlay.active { display: flex; animation: fadeIn 0.3s ease; }
.search-modal { background: white; width: 90%; max-width: 600px; border-radius: 24px; box-shadow: 0 20px 60px rgba(0,0,0,0.15); overflow: hidden; }
.search-modal-header { background: linear-gradient(135deg, #7cb342 0%, #8bc34a 100%); padding: 30px 25px; position: relative; }
.search-modal-title { color: white; font-size: 26px; font-weight: 700; margin-bottom: 20px; }
.search-input-wrapper { position: relative; display: flex; align-items: center; }
.search-input-wrapper i { position: absolute; left: 22px; color: #7cb342; font-size: 18px; }
.search-input { width: 100%; padding: 16px 20px 16px 52px; border: none; border-radius: 16px; font-size: 16px; outline: none; background: white; }
.close-search { position: absolute; top: 25px; right: 25px; background: rgba(255,255,255,0.2); border: none; color: white; font-size: 22px; cursor: pointer; width: 38px; height: 38px; border-radius: 50%; }
.search-results { padding: 25px; max-height: 450px; overflow-y: auto; }
.search-results-title { font-size: 13px; color: #999; margin-bottom: 20px; padding-bottom: 12px; border-bottom: 2px solid #f0f0f0; }
.search-results-title span { color: #7cb342; font-weight: 700; }
.recipe-result-item { padding: 16px 20px; border-radius: 14px; margin-bottom: 10px; cursor: pointer; background: #fafafa; }
.recipe-result-item:hover { background: #e8f5e9; transform: translateX(8px); }
.recipe-result-name { font-size: 17px; font-weight: 600; color: #333; margin-bottom: 4px; }
.recipe-result-category { font-size: 13px; color: #7cb342; font-weight: 500; }
.no-results { text-align: center; padding: 50px 20px; color: #e65100; background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%); border-radius: 16px; margin: 10px 0; }
.no-results i { font-size: 48px; color: #ff9800; margin-bottom: 15px; display: block; }
.no-results p { margin: 8px 0; font-size: 16px; }
.no-results .main-message { font-size: 20px; font-weight: 700; color: #d84315; }
.no-results .sub-message { font-size: 14px; color: #e65100; font-weight: 500; }
.notification-popup { position: fixed; top: 20px; left: 50%; transform: translateX(-50%) translateY(-100px); background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 12px; padding: 15px 25px; display: flex; align-items: center; gap: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); z-index: 9999; opacity: 0; transition: all 0.4s; min-width: 300px; max-width: 500px; }
.notification-popup.show { transform: translateX(-50%) translateY(0); opacity: 1; }
.notification-popup.success { background: #d4edda; border-color: #c3e6cb; }
.notification-popup.purple { background: #f3e5f5; border-color: #e1bee7; }
.notification-popup.yellow { background: #fff3cd; border-color: #ffeeba; }
.notification-popup.blue { background: #d1ecf1; border-color: #bee5eb; }
.notification-icon { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-weight: bold; font-size: 16px; }
.notification-popup .notification-icon { background: #dc3545; color: white; }
.notification-popup.success .notification-icon { background: #28a745; color: white; }
.notification-popup.purple .notification-icon { background: #8e24aa; color: white; }
.notification-popup.yellow .notification-icon { background: #ffc107; color: white; }
.notification-popup.blue .notification-icon { background: #17a2b8; color: white; }
.notification-message { flex-grow: 1; font-size: 15px; color: #721c24; font-weight: 500; }
.notification-popup.success .notification-message { color: #155724; }
.notification-popup.purple .notification-message { color: #4a148c; }
.notification-popup.yellow .notification-message { color: #856404; }
.notification-popup.blue .notification-message { color: #0c5460; }
@media (max-width: 1200px) { .recipe-categories-grid { grid-template-columns: repeat(2, 1fr); } .recipe-detail-content { grid-template-columns: 1fr; } .filter-promo-container { flex-direction: column; } .promo-slider-wrapper, .recipe-of-day-container { width: 100%; } }
@media (max-width: 768px) { .promo-slider { height: 250px; } .recipe-categories-grid { grid-template-columns: 1fr; } .recipe-category-card { height: 280px; } .recipe-detail-content { grid-template-columns: 1fr; } .recipe-image-container { min-height: 350px; } .recipe-detail-image { min-height: 350px; } }
</style>
</head>
<body>
<div class="notification-popup" id="notificationPopup"><div class="notification-icon"><i class="fas fa-check"></i></div><div class="notification-message" id="notificationMessage">Item added to cart!</div></div>
<div id="spinner" class="show w-100 vh-100 bg-white position-fixed translate-middle top-50 start-50 d-flex align-items-center justify-content-center"><div class="spinner-grow text-primary" role="status"></div></div>
<div class="container-fluid fixed-top">
<div class="container topbar bg-primary d-none d-lg-block">
<div class="d-flex justify-content-between">
<div class="top-info ps-2"><small class="me-3"><i class="fas fa-map-marker-alt me-2 text-secondary"></i> <a href="#" class="text-white"> Kuala Lumpur, Malaysia </a></small><small class="me-3"><i class="fas fa-envelope me-2 text-secondary"></i><a href="#" class="text-white">grocele@email.com</a></small></div>
<div class="top-link pe-2">
<?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
<a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a><small class="text-white mx-2">|</small>
<?php if(($_SESSION['role'] ?? '') === 'staff'): ?><a href="staff-dashboard.php" class="text-white"><small class="text-white mx-2">Back to Admin Dashboard</small></a><?php else: ?><a href="my-account.php" class="text-white text-decoration-none fw-semibold"><i class="fas fa-user-circle me-1"></i> Hi, <?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?></a><?php endif; ?>
<?php else: ?><a href="contact.php" class="text-white"><small class="text-white mx-2">Contact Us</small></a><?php endif; ?>
</div></div></div>
<div class="container px-0">
<nav class="navbar navbar-light bg-white navbar-expand-xl">
<a href="index.php" class="navbar-brand"><h1 class="text-primary display-6">GrocelE'</h1></a>
<button class="navbar-toggler py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse"><span class="fa fa-bars text-primary"></span></button>
<div class="collapse navbar-collapse bg-white" id="navbarCollapse">
<div class="navbar-nav mx-auto">
<a href="index.php" class="nav-item nav-link">Home</a>
<?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
<a href="products.php" class="nav-item nav-link">Product</a>
<a href="recipe.php" class="nav-item nav-link active"><i class="fas fa-utensils me-1"></i>Recipe</a>
<?php endif; ?>
<a href="about.php" class="nav-item nav-link">About Us</a>
</div>
<div class="d-flex m-3 me-0 align-items-center">
<button class="btn-search btn border border-secondary btn-md-square rounded-circle bg-white me-4" onclick="openSearchModal()"><i class="fas fa-search text-primary"></i></button>
<?php if(isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] == true): ?>
<a href="cart.php" class="position-relative me-4 my-auto" title="View Cart"><i class="fa fa-shopping-bag fa-2x text-primary"></i><span class="position-absolute bg-primary rounded-circle d-flex align-items-center justify-content-center text-white px-1" style="top:-5px; left:15px; height:20px; min-width:20px; font-size:11px;" id="cart-badge"><?php echo $cart_total; ?></span></a>
<a href="logout.php" class="my-auto" title="Logout"><i class="fas fa-sign-out-alt fa-2x text-primary"></i></a>
<?php else: ?><a href="login.php" class="my-auto" title="Login"><i class="fas fa-user fa-2x text-primary"></i></a><?php endif; ?>
</div></div></nav></div></div>
<div class="search-modal-overlay" id="searchModal" onclick="closeSearchModalOutside(event)">
<div class="search-modal" onclick="event.stopPropagation()">
<div class="search-modal-header"><h3 class="search-modal-title">Search Recipes</h3><div class="search-input-wrapper"><i class="fas fa-search"></i><input type="text" class="search-input" id="searchInput" placeholder="Search for recipes..." oninput="searchRecipes()"></div><button class="close-search" onclick="closeSearchModal()"><i class="fas fa-times"></i></button></div>
<div class="search-results" id="searchResults"><div class="search-results-title">Start typing to search recipes</div></div>
</div></div>
<section class="recipes-hero"><div class="recipes-hero-content"><h1 class="recipes-hero-title">Recipes</h1></div></section>
<section class="filter-promo-container">
<div class="promo-slider-wrapper">
<div class="promo-slider">
<div class="promo-slides">
<div class="promo-slide"><img src="img/promo1.png" alt="Promotion 1"></div>
<div class="promo-slide"><img src="img/promo22.png" alt="Promotion 2"></div>
<div class="promo-slide"><img src="img/promo33.png" alt="Promotion 3"></div>
<div class="promo-slide"><img src="img/promo4.jpeg" alt="Promotion 4"></div>
</div>
<button class="promo-slider-btn prev" onclick="moveSlide(-1)"><i class="fas fa-chevron-left"></i></button>
<button class="promo-slider-btn next" onclick="moveSlide(1)"><i class="fas fa-chevron-right"></i></button>
<div class="promo-slider-dots"><span class="promo-dot active" onclick="goToSlide(0)"></span><span class="promo-dot" onclick="goToSlide(1)"></span><span class="promo-dot" onclick="goToSlide(2)"></span><span class="promo-dot" onclick="goToSlide(3)"></span></div>
</div></div>
<div class="recipe-of-day-container">
<div class="recipe-of-day" onclick="viewRecipe()">
<div class="recipe-of-day-bg-image" id="rotBgImage" style="background-image: url('img/tt.jpg')"></div>
<div class="recipe-of-day-overlay"></div>
<div class="recipe-of-day-content" id="rotContent">
<div>
<div class="recipe-badge-simple"><i class="fas fa-star"></i> RECIPE OF THE DAY</div>
<h2 class="recipe-title-simple" id="rotTitle">Loading...</h2>
<p class="recipe-day-simple" id="rotDay">Today's Special</p>
<div class="recipe-rating-simple"><div class="stars-simple" id="rotStars"></div><span class="rating-text-simple" id="rotRating">4.5 (128 reviews)</span></div>
<p class="recipe-description-simple" id="rotDescription">Loading today's delicious recipe...</p>
</div>
<button class="view-recipe-btn-simple"><i class="fas fa-book-open"></i> View Full Recipe</button>
</div></div></div>
</section>
<section class="recipe-categories-section" id="categoriesSection" style="<?= $recipeDetail ? 'display: none;' : '' ?>">
<h2 class="categories-section-title">Explore Recipe Categories</h2>
<p class="categories-subtitle">Discover delicious recipes from around the world</p>
<div class="recipe-categories-grid">
<div class="recipe-category-card" onclick="selectCategory('malay', this)"><img src="img/mc.jpg" alt="Malay Cuisine" class="recipe-category-image"><div class="recipe-category-icon"><i class="fas fa-utensils"></i></div><div class="recipe-category-overlay"><h3 class="recipe-category-name">Malay Cuisine</h3></div></div>
<div class="recipe-category-card" onclick="selectCategory('western', this)"><img src="img/wc.jpg" alt="Western Cuisine" class="recipe-category-image"><div class="recipe-category-icon"><i class="fas fa-hamburger"></i></div><div class="recipe-category-overlay"><h3 class="recipe-category-name">Western Cuisine</h3></div></div>
<div class="recipe-category-card" onclick="selectCategory('dessert', this)"><img src="img/des.jpg" alt="Dessert" class="recipe-category-image"><div class="recipe-category-icon"><i class="fas fa-cookie-bite"></i></div><div class="recipe-category-overlay"><h3 class="recipe-category-name">Dessert</h3></div></div>
<div class="recipe-category-card" onclick="selectCategory('beverages', this)"><img src="img/beve.jpg" alt="Beverages" class="recipe-category-image"><div class="recipe-category-icon"><i class="fas fa-coffee"></i></div><div class="recipe-category-overlay"><h3 class="recipe-category-name">Beverages</h3></div></div>
</div></section>
<section class="content-area" id="contentArea"><h2 class="content-section-title" id="contentTitle"></h2><p class="content-section-subtitle" id="contentSubtitle"></p><div class="recipe-cards-grid" id="recipeCardsGrid"></div></section>
<section class="recipe-detail-page <?= $recipeDetail ? 'active' : '' ?>" id="recipeDetailPage">
<button class="back-button" onclick="goBack()"><i class="fas fa-arrow-left"></i> Back to Categories</button>
<div class="recipe-detail-header"><h1 class="recipe-detail-title" id="detailTitle"></h1><p class="recipe-detail-description" id="detailDescription"></p></div>
<div class="recipe-detail-content">
<div class="recipe-image-container"><img id="detailImage" src="" alt="" class="recipe-detail-image"></div>
<div class="ingredients-card">
<div class="select-all-row">
<div class="select-all-left"><input type="checkbox" class="select-all-checkbox" id="selectAllCheckbox" onchange="toggleSelectAll()" checked><label for="selectAllCheckbox" class="select-all-label">Select All Ingredients</label></div>
<span class="select-all-count" id="selectedCount">0/0 selected</span>
</div>
<div id="ingredientsList"></div>
<div class="missing-ingredients-notice" id="missingNotice"><div class="notice-icon"><i class="fas fa-exclamation"></i></div><div class="notice-text" id="missingText">You haven't selected <strong>0 ingredients</strong> yet!</div><button class="notice-dismiss" onclick="dismissNotice()"><i class="fas fa-times"></i></button></div>
<div class="recipe-total"><span class="total-label">Total</span><span class="total-amount" id="totalAmount">RM0.00</span></div>
<button class="add-to-cart-btn" id="addToCartBtn" onclick="addToCart()"><i class="fas fa-shopping-cart"></i> Add to Cart</button>
</div></div>
<div class="instructions-section"><h2 class="instructions-title">Step-by-Step Instructions</h2><ol class="instructions-list" id="instructionsList"></ol></div>
</section>
<div class="container-fluid bg-dark text-white-50 footer pt-5 mt-5">
<div class="container py-5">
<div class="pb-4 mb-4" style="border-bottom: 1px solid rgba(226, 175, 24, 0.5);">
<div class="row g-4">
<div class="col-lg-3"><a href="#"><h1 class="text-primary mb-0">GrocelE'</h1><p class="text-secondary mb-0">Famous with Recipe.</p></a></div>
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
<div class="col-lg-3 col-md-6"><div class="footer-item"><h4 class="text-light mb-3">Contact</h4><p>Address: Kuala Lumpur, Malaysia</p><p>Email: GrocelE'@gmail.com</p><p>Phone: +0123 4567 8910</p></div></div>
</div></div></div>
<div class="container-fluid copyright bg-dark py-4"><div class="container"><div class="row"><div class="col-md-6 text-center text-md-start mb-3 mb-md-0"><span class="text-light"><a href="#"><i class="fas fa-copyright text-light me-2"></i>GrocelE'</a>, All rights reserved.</span></div><div class="col-md-6 my-auto text-center text-md-end text-white"></div></div></div></div>
<a href="#" class="btn btn-primary border-3 border-primary rounded-circle back-to-top"><i class="fa fa-arrow-up"></i></a>
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="lib/easing/easing.min.js"></script>
<script src="lib/waypoints/waypoints.min.js"></script>
<script src="lib/lightbox/js/lightbox.min.js"></script>
<script src="lib/owlcarousel/owl.carousel.min.js"></script>
<script src="js/main.js"></script>
<script>
const recipesByCategory = <?= json_encode($recipesByCategory, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const detailedRecipes = <?= json_encode($allDetailedRecipes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const recipeDatabase = <?= json_encode($recipeDatabase, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const allRecipesForRotation = <?= json_encode(array_keys($allDetailedRecipes)) ?>;
let currentView = 'categories'; let previousView = null; let noticeDismissed = false;
function showNotification(message, type = 'success') {
const popup = document.getElementById('notificationPopup'); const msgEl = document.getElementById('notificationMessage'); const iconEl = popup.querySelector('.notification-icon i');
popup.classList.remove('success', 'purple', 'yellow', 'blue'); msgEl.textContent = message;
if (type === 'success') { popup.classList.add('success'); iconEl.className = 'fas fa-check'; } else if (type === 'purple' || type === 'info') { popup.classList.add('purple'); iconEl.className = 'fas fa-book-open'; } else if (type === 'yellow') { popup.classList.add('yellow'); iconEl.className = 'fas fa-search'; } else if (type === 'blue') { popup.classList.add('blue'); iconEl.className = 'fas fa-th-large'; } else { iconEl.className = 'fas fa-exclamation'; }
popup.classList.add('show'); setTimeout(() => { popup.classList.remove('show'); }, 3000);
}
let currentSlide = 0; const slides = document.querySelectorAll('.promo-slide'); const dots = document.querySelectorAll('.promo-dot'); const totalSlides = slides.length;
function updateSlider() { document.querySelector('.promo-slides').style.transform = `translateX(-${currentSlide * 100}%)`; dots.forEach((dot, index) => dot.classList.toggle('active', index === currentSlide)); }
function moveSlide(direction) { currentSlide += direction; if (currentSlide >= totalSlides) currentSlide = 0; else if (currentSlide < 0) currentSlide = totalSlides - 1; updateSlider(); }
function goToSlide(index) { currentSlide = index; updateSlider(); }
setInterval(() => moveSlide(1), 2000);
function openSearchModal() { document.getElementById('searchModal').classList.add('active'); setTimeout(() => { document.getElementById('searchInput').focus(); }, 100); }
function closeSearchModal() { document.getElementById('searchModal').classList.remove('active'); document.getElementById('searchInput').value = ''; document.getElementById('searchResults').innerHTML = '<div class="search-results-title">Start typing to search recipes</div>'; }
function closeSearchModalOutside(e) { if (e.target.id === 'searchModal') closeSearchModal(); }
function searchRecipes() {
const term = document.getElementById('searchInput').value.toLowerCase().trim(); const container = document.getElementById('searchResults');
if (term === '') { container.innerHTML = '<div class="search-results-title">Start typing to search recipes</div>'; return; }
const filtered = recipeDatabase.filter(r => r.name.toLowerCase().startsWith(term) || r.name.toLowerCase().includes(term));
if (filtered.length === 0) { container.innerHTML = `<div class="no-results"><i class="fas fa-search"></i><p class="main-message">We do not have that recipe</p><p class="sub-message">Try other recipe!</p></div>`; }
else { container.innerHTML = `<div class="search-results-title">Found ${filtered.length} recipe(s) for "<span>${term}</span>"</div>` + filtered.map(r => `<div class="recipe-result-item" onclick="selectRecipe('${r.name.replace(/'/g, "\\'")}')"><div class="recipe-result-name">${r.name}</div><div class="recipe-result-category">${r.category}</div></div>`).join(''); }
}
function selectRecipe(name) { viewRecipeDetail(name); closeSearchModal(); showNotification(`Showing ${name} recipe`, 'yellow'); }
function selectCategory(category, clickedElement) {
previousView = currentView; currentView = 'categories';
document.querySelectorAll('.recipe-category-card').forEach(card => card.classList.remove('active'));
if (clickedElement) clickedElement.classList.add('active');
const data = recipesByCategory[category]; const contentArea = document.getElementById('contentArea'); const grid = document.getElementById('recipeCardsGrid');
document.getElementById('contentTitle').textContent = data.title; document.getElementById('contentSubtitle').textContent = data.subtitle; grid.innerHTML = '';
data.recipes.forEach(recipe => {
const card = document.createElement('div'); card.className = 'recipe-card';
card.innerHTML = `<img src="${recipe.image}" alt="${recipe.name}" class="recipe-card-image"><div class="recipe-card-content"><h3 class="recipe-card-name">${recipe.name}</h3><div class="recipe-card-category">${data.title}</div></div>`;
card.onclick = () => { viewRecipeDetail(recipe.name); showNotification(`Viewing ${recipe.name} recipe`, 'purple'); };
grid.appendChild(card);
});
document.getElementById('recipeDetailPage').classList.remove('active'); contentArea.classList.add('active');
setTimeout(() => contentArea.scrollIntoView({ behavior: 'smooth' }), 100);
showNotification(`Showing ${data.title} recipes`, 'blue');
}
function viewRecipeDetail(recipeName) {
previousView = currentView; currentView = 'detail'; noticeDismissed = false;
const details = detailedRecipes[recipeName]; if (!details) return;
document.getElementById('detailTitle').textContent = recipeName; document.getElementById('detailDescription').textContent = details.description;
document.getElementById('detailImage').src = details.image; document.getElementById('detailImage').alt = recipeName;
const ingredientsList = document.getElementById('ingredientsList'); ingredientsList.innerHTML = '';
details.ingredients.forEach((ing, index) => {
const div = document.createElement('div'); div.className = 'ingredient-item';
div.innerHTML = `<input type="checkbox" class="ingredient-checkbox" id="check-${index}" checked onchange="onIngredientChange()"><div class="ingredient-name-wrap"><span class="ingredient-name">${ing.name}</span><span class="ingredient-package">(${ing.package})</span></div><span class="ingredient-price">RM${ing.price.toFixed(2)}</span><div class="quantity-controls"><button class="qty-btn" onclick="updateQuantity(${index}, -1)">−</button><span class="qty-value" id="qty-${index}">1</span><button class="qty-btn" onclick="updateQuantity(${index}, 1)">+</button></div>`;
ingredientsList.appendChild(div);
});
const instructionsList = document.getElementById('instructionsList'); instructionsList.innerHTML = '';
details.instructions.forEach(step => { const li = document.createElement('li'); li.textContent = step; instructionsList.appendChild(li); });
document.getElementById('recipeDetailPage').dataset.currentRecipe = JSON.stringify(details);
document.getElementById('selectAllCheckbox').checked = true; onIngredientChange();
document.getElementById('categoriesSection').style.display = 'none'; document.getElementById('contentArea').classList.remove('active'); document.getElementById('recipeDetailPage').classList.add('active');
const newUrl = `recipe.php?recipe=${encodeURIComponent(recipeName)}`; window.history.pushState({path: newUrl}, '', newUrl);
}
function toggleSelectAll() { const selectAllCheckbox = document.getElementById('selectAllCheckbox'); const checkboxes = document.querySelectorAll('.ingredient-checkbox'); checkboxes.forEach(cb => cb.checked = selectAllCheckbox.checked); onIngredientChange(); }
function onIngredientChange() {
const checkboxes = document.querySelectorAll('.ingredient-checkbox'); const total = checkboxes.length; const checked = Array.from(checkboxes).filter(cb => cb.checked).length;
const selectAllCheckbox = document.getElementById('selectAllCheckbox'); selectAllCheckbox.checked = checked === total; selectAllCheckbox.indeterminate = checked > 0 && checked < total;
document.getElementById('selectedCount').textContent = `${checked}/${total} selected`;
const missing = total - checked; const notice = document.getElementById('missingNotice');
if (missing > 0 && !noticeDismissed) { document.getElementById('missingText').innerHTML = `You haven't selected <strong>${missing} ingredient${missing > 1 ? 's' : ''}</strong> yet! Complete your list for the best results.`; notice.classList.add('show'); } else { notice.classList.remove('show'); }
calculateTotal();
}
function dismissNotice() { noticeDismissed = true; document.getElementById('missingNotice').classList.remove('show'); }
function updateQuantity(index, change) { const qtyEl = document.getElementById(`qty-${index}`); let val = parseInt(qtyEl.textContent) + change; if (val < 1) val = 1; if (val > 10) val = 10; qtyEl.textContent = val; calculateTotal(); }
function calculateTotal() { const details = JSON.parse(document.getElementById('recipeDetailPage').dataset.currentRecipe || '{}'); let total = 0; details.ingredients.forEach((ing, index) => { const cb = document.getElementById(`check-${index}`); const qty = parseInt(document.getElementById(`qty-${index}`).textContent); if (cb && cb.checked) total += ing.price * qty; }); document.getElementById('totalAmount').textContent = `RM${total.toFixed(2)}`; }
function addToCart() {
const details = JSON.parse(document.getElementById('recipeDetailPage').dataset.currentRecipe || '{}'); const recipeName = document.getElementById('detailTitle').textContent; const recipeImage = details.image || 'img/placeholder.jpg';
let items = []; details.ingredients.forEach((ing, i) => { const cb = document.getElementById(`check-${i}`); const qty = parseInt(document.getElementById(`qty-${i}`).textContent); if (cb && cb.checked) { items.push({ product_id: ing.id, ingredient_name: ing.name, price: ing.price, qty: qty, image: ing.image || recipeImage }); } });
if (items.length === 0) { showNotification("Please select at least one ingredient!", 'purple'); return; }
const btn = document.getElementById('addToCartBtn'); const originalText = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
const formData = new FormData(); formData.append('action', 'add_recipe'); formData.append('recipe_name', recipeName); formData.append('recipe_image', recipeImage); formData.append('items', JSON.stringify(items));
fetch('recipe.php', { method: 'POST', body: formData, credentials: 'same-origin' })
.then(response => response.json()).then(data => {
if (data.success) { const cartBadge = document.getElementById('cart-badge'); if (cartBadge && data.cart_count !== undefined) { cartBadge.textContent = data.cart_count; } showNotification(`Added ${data.items_added} ingredient(s) for ${recipeName} to cart!`, 'success'); btn.disabled = false; btn.innerHTML = originalText; }
else { showNotification(data.message || 'Failed to add to cart', 'error'); btn.disabled = false; btn.innerHTML = originalText; }
}).catch(error => { showNotification('Failed to add items to cart. Please try again.', 'error'); btn.disabled = false; btn.innerHTML = originalText; });
}
function goBack() { document.getElementById('recipeDetailPage').classList.remove('active'); document.getElementById('categoriesSection').style.display = 'block'; const grid = document.getElementById('recipeCardsGrid'); if (grid.children.length > 0) { document.getElementById('contentArea').classList.add('active'); setTimeout(() => document.getElementById('contentArea').scrollIntoView({ behavior: 'smooth' }), 100); } else { setTimeout(() => document.getElementById('categoriesSection').scrollIntoView({ behavior: 'smooth' }), 100); } currentView = 'categories'; window.history.pushState({}, '', 'recipe.php'); }
let currentRecipeIndex = 0;
function generateStars(rating) { let html = ''; for (let i = 1; i <= 5; i++) { if (i <= rating) html += '<i class="fas fa-star"></i>'; else if (i - 0.5 <= rating) html += '<i class="fas fa-star-half-alt"></i>'; else html += '<i class="far fa-star"></i>'; } return html; }
function loadRecipeOfTheDay() { const recipeName = allRecipesForRotation[currentRecipeIndex]; const details = detailedRecipes[recipeName]; const content = document.getElementById('rotContent'); const bgImage = document.getElementById('rotBgImage'); content.classList.remove('recipe-fade'); bgImage.classList.remove('recipe-fade'); void content.offsetWidth; content.classList.add('recipe-fade'); bgImage.classList.add('recipe-fade'); document.getElementById('rotTitle').textContent = recipeName; document.getElementById('rotDay').textContent = "Today's Special"; document.getElementById('rotBgImage').style.backgroundImage = `url('${details.image}')`; document.getElementById('rotStars').innerHTML = generateStars(details.rating); document.getElementById('rotRating').textContent = `${details.rating} (${details.reviews} reviews)`; document.getElementById('rotDescription').textContent = details.description; }
function rotateRecipe() { currentRecipeIndex = (currentRecipeIndex + 1) % allRecipesForRotation.length; loadRecipeOfTheDay(); }
function viewRecipe() { const recipeName = document.getElementById('rotTitle').textContent; viewRecipeDetail(recipeName); showNotification(`Viewing ${recipeName} recipe`, 'purple'); }
window.onload = function() { loadRecipeOfTheDay(); setInterval(rotateRecipe, 60000); setTimeout(() => { document.getElementById('spinner')?.classList.remove('show'); }, 500); <?php if ($recipeDetail): ?> viewRecipeDetail("<?= addslashes($recipeDetail['name']) ?>"); setTimeout(() => { const detailPage = document.getElementById('recipeDetailPage'); if (detailPage) { const yOffset = -120; const y = detailPage.getBoundingClientRect().top + window.pageYOffset + yOffset; window.scrollTo({top: y, behavior: 'smooth'}); } }, 300); <?php endif; ?> };
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeSearchModal(); });
</script>
</body>
</html>