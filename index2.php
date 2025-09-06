<?php
session_start();
include 'db_connect.php';
$activities = [];
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $sql_activities = "SELECT o.id AS order_id, o.status, o.order_date 
                       FROM orders o 
                       WHERE o.user_id = ? 
                       ORDER BY o.order_date DESC 
                       LIMIT 5";
    $stmt = $conn->prepare($sql_activities);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $activities = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Fetch admin for chat
    $admin_query = "SELECT id, name FROM users WHERE role = 'admin' LIMIT 1";
    $admin_result = $conn->query($admin_query);
    $admin = $admin_result->fetch_assoc();
}

// Fetch feedback for all orders
$sql_feedback = "SELECT f.name, f.feedback, f.rating, f.photo, f.created_at, o.id AS order_id 
                 FROM feedback f 
                 JOIN orders o ON f.order_id = o.id 
                 ORDER BY f.created_at DESC 
                 LIMIT 5";
$result_feedback = $conn->query($sql_feedback);
$feedbacks = $result_feedback->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cosmetic Delivery - Home - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://unpkg.com/swiper/swiper-bundle.min.css">
    <style>
        .order-tracker {
            display: flex;
            justify-content: space-between;
            position: relative;
            max-width: 500px;
            margin: 20px auto;
            padding-bottom: 20px;
        }
        .order-tracker::before {
            content: '';
            position: absolute;
            top: 22px;
            left: 5%;
            right: 5%;
            height: 4px;
            background: #e5e7eb;
            z-index: 1;
        }
        .order-step {
            position: relative;
            z-index: 2;
            width: 50px;
            height: 50px;
            background: #e5e7eb;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.7rem;
            font-weight: bold;
            transition: background-color 0.3s ease;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .order-step.active {
            background: #ec4899;
        }
        .order-step.completed {
            background: #10b981;
        }
        .order-details {
            text-align: center;
            margin-top: 10px;
        }
        .dropdown {
            position: relative;
            display: inline-block;
        }
        .dropdown-content {
            display: none;
            position: absolute;
            background-color: white;
            min-width: 160px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border-radius: 0.375rem;
            z-index: 10;
            top: 100%;
            left: 0;
            max-height: 200px;
            overflow-y: auto;
        }
        .dropdown:hover .dropdown-content {
            display: block;
        }
        .dropdown-item {
            padding: 0.5rem 1rem;
            color: #4b5563;
            cursor: pointer;
        }
        .dropdown-item:hover {
            background-color: #f9fafb;
        }
        .activity-item {
            padding: 0.5rem 1rem;
            color: #4b5563;
            cursor: pointer;
        }
        .activity-item:hover {
            background-color: #f9fafb;
        }
        .filter-form {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
            justify-content: center;
            padding: 1rem;
            background-color: #f9fafb;
            border-radius: 0.375rem;
        }
        .filter-form select, .filter-form input {
            padding: 0.5rem;
            border: 1px solid #e5e7eb;
            border-radius: 0.375rem;
            font-size: 0.875rem;
        }
        .filter-form button {
            padding: 0.5rem 1rem;
            background-color: #ec4899;
            color: white;
            border: none;
            border-radius: 0.375rem;
            cursor: pointer;
        }
        .filter-form button:hover {
            background-color: #db2777;
        }
        .feedback-photo {
            max-width: 100px;
            height: auto;
            border-radius: 0.375rem;
            margin-top: 0.5rem;
        }
        .star-rating {
            display: inline-flex;
            direction: rtl;
        }
        .star-rating input {
            display: none;
        }
        .star-rating label {
            cursor: pointer;
            font-size: 1.5rem;
            color: #d1d5db;
            padding: 0 2px;
        }
        .star-rating input:checked ~ label,
        .star-rating label:hover,
        .star-rating label:hover ~ label {
            color: #f59e0b;
        }
        .star-display {
            color: #f59e0b;
            font-size: 1.2rem;
        }
        .menu-bar {
            display: flex;
            justify-content: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .menu-bar a, .menu-bar .dropdown {
            padding: 0.5rem 1rem;
            background-color: #f9fafb;
            border-radius: 0.375rem;
            text-decoration: none;
            color: #4b5563;
        }
        .menu-bar a:hover, .menu-bar .dropdown:hover {
            background-color: #ec4899;
            color: white;
        }
        .hidden {
            display: none;
        }
        .skin-type-section {
            text-align: center;
            margin: 20px 0;
        }
        .skin-type-grid {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 10px;
        }
        .skin-type-card {
            cursor: pointer;
            text-align: center;
            width: 120px;
            transition: transform 0.2s, border 0.2s;
        }
        .skin-type-card img {
            width: 100%;
            height: auto;
            border-radius: 8px;
        }
        .skin-type-card p {
            margin-top: 5px;
            font-size: 0.9rem;
            color: #4b5563;
        }
        .skin-type-card:hover {
            opacity: 0.8;
        }
        .skin-type-card.selected {
            border: 2px solid #ec4899;
            transform: scale(1.05);
        }
        .skin-type-products {
            display: none;
            margin-top: 20px;
        }
        .skin-type-products.active {
            display: block;
        }
        .skin-type-products .grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 1.5rem;
        }
        @media (min-width: 768px) {
            .skin-type-products .grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }
        .stock-status {
            margin-top: 0.5rem;
            font-size: 0.9rem;
            color: #4b5563;
        }
        .stock-status.low-stock {
            color: #f59e0b;
        }
        .stock-status.out-of-stock {
            color: #dc2626;
        }
        .sold-count {
            margin-top: 0.5rem;
            font-size: 0.9rem;
            color: #6b7280;
        }
        .description-text {
            margin-top: 0.5rem;
            font-size: 0.9rem;
            color: #4b5563;
        }
        .chat-container {
            max-height: 70vh;
            overflow-y: auto;
            padding: 10px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #f9fafb;
        }
        .message {
            max-width: 70%;
            margin-bottom: 10px;
            padding: 8px 12px;
            border-radius: 8px;
        }
        .sent-message {
            background-color: #ec4899;
            color: white;
            margin-left: auto;
        }
        .received-message {
            background-color: #e0f7fa;
        }
        .message-time {
            font-size: 0.7em;
            color: #666;
        }
        .chat-box {
            display: none;
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 300px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            z-index: 1000;
        }
        .chat-box.active {
            display: block;
        }
        .chat-header {
            background: #ec4899;
            color: white;
            padding: 10px;
            border-top-left-radius: 8px;
            border-top-right-radius: 8px;
            cursor: pointer;
        }
        .chat-content {
            padding: 10px;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .modal.active {
            display: flex;
        }
        .modal-content {
            background-color: white;
            border-radius: 0.375rem;
            max-width: 500px;
            width: 90%;
            padding: 1.5rem;
            position: relative;
            max-height: 90vh;
            overflow-y: auto;
        }
        .modal-close {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 1.5rem;
            cursor: pointer;
            color: #4b5563;
        }
        .modal-close:hover {
            color: #ec4899;
        }
        .swiper-container {
            width: 100%;
            height: 300px;
            margin-bottom: 1rem;
        }
        .swiper-slide img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 0.375rem;
        }
        .swiper-button-prev, .swiper-button-next {
            color: #ec4899;
        }
        .swiper-pagination-bullet-active {
            background: #ec4899;
        }
        .comment-section {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #e5e7eb;
        }
        .comment {
            margin-bottom: 1rem;
            padding: 0.5rem;
            border-radius: 0.375rem;
            background: #f9fafb;
        }
        .comment.reply {
            margin-left: 2rem;
            background: #e0f7fa;
        }
        .comment p {
            margin: 0.25rem 0;
        }
        .comment-form {
            margin-top: 1rem;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        .comment-form textarea {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #e5e7eb;
            border-radius: 0.375rem;
            resize: vertical;
        }
        .comment-form input[type="file"] {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #e5e7eb;
            border-radius: 0.375rem;
            margin-top: 0.5rem;
        }
        .comment-form button {
            margin-top: 0.5rem;
            background-color: #ec4899;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            border: none;
            cursor: pointer;
        }
        .comment-form button:hover {
            background-color: #db2777;
        }
        .comment-photo {
            max-width: 100px;
            height: auto;
            border-radius: 0.375rem;
            margin-top: 0.5rem;
        }
        .buy-now-button {
            margin-top: 0.5rem;
            background-color: #10b981;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            text-align: center;
            display: inline-block;
            text-decoration: none;
        }
        .buy-now-button:hover {
            background-color: #059669;
        }
    </style>
</head>
<body class="bg-gray-100">
    <!-- Navigation Bar -->
    <nav class="bg-pink-600 text-white p-4">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="index.php" class="hover:text-pink-200">Home</a>
                <a href="#about" class="hover:text-pink-200">About Us</a>
                <a href="shops.php" class="hover:text-pink-200">Shops</a>
                <a href="login.php" class="hover:text-pink-200">Login/Signup</a>
                <!-- Auto-submit Search Form -->
                <form id="searchForm" action="search.php" method="GET" class="flex items-center">
                    <input type="text" name="query" id="searchInput" placeholder="Search Products" class="p-2 rounded text-black focus:outline-none" autocomplete="off">
                </form>
            </div>
        </div>
    </nav>

    <!-- Product Modal -->
    <div class="modal" id="productModal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal()">×</span>
            <div id="modalContent"></div>
            <div class="comment-section" id="commentSection">
                <h3 class="text-lg font-semibold mb-4">Comments</h3>
                <div id="commentsList"></div>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <form id="commentForm" class="comment-form" enctype="multipart/form-data">
                        <input type="hidden" id="productId" name="product_id">
                        <textarea id="commentText" name="comment" placeholder="Add a comment..." required></textarea>
                        <input type="file" id="commentPhoto" name="photo" accept="image/jpeg,image/png,image/gif" class="mt-2">
                        <button type="submit">Post Comment</button>
                    </form>
                <?php else: ?>
                    <p class="text-gray-600">Please <a href="login.php" class="text-pink-600 hover:underline">log in</a> to post a comment.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Hero Section -->
    <section class="bg-pink-100 py-20 text-center">
        <div class="container mx-auto">
            <h1 class="text-4xl font-bold mb-4">Welcome to GlamGo</h1>
            <p class="text-lg mb-6">Discover the best cosmetics delivered to your doorstep!</p>
            <a href="shops.php" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700">Shop Now</a>
        </div>
    </section>

    <!-- About Us Section -->
    <section id="about" class="bg-white py-16">
        <div class="container mx-auto px-4">
            <h2 class="text-2xl font-bold mb-6 text-center">About Us</h2>
            <div class="max-w-3xl mx-auto text-center text-gray-700">
                <p class="mb-4">
                    At <strong>GlamGo</strong>, we believe that beauty should be accessible, effortless, and delivered right to your doorstep.
                    We're a cosmetic delivery platform that connects you with trusted beauty shops across the island, bringing you 
                    the latest products, expert recommendations, and unbeatable convenience.
                </p>
                <p>
                    Whether you're searching for skincare, makeup, haircare, or personal grooming items, GlamGo ensures a seamless shopping experience.
                    We partner with local shops to support small businesses while delivering top-notch service to you.
                </p>
            </div>
        </div>
    </section>

    <!-- Feedback Display Section -->
    <?php if (!empty($feedbacks)): ?>
        <section class="container mx-auto py-10">
            <h2 class="text-2xl font-bold mb-6 text-center">Customer Feedback</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 max-w-4xl mx-auto">
                <?php foreach ($feedbacks as $feedback): ?>
                    <div class="bg-white p-6 rounded-lg shadow">
                        <p class="font-semibold"><?php echo htmlspecialchars($feedback['name']); ?></p>
                        <p class="text-gray-600 text-sm mb-2">Order #<?php echo htmlspecialchars($feedback['order_id']); ?> - <?php echo htmlspecialchars($feedback['created_at']); ?></p>
                        <div class="star-display mb-2">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <span class="<?php echo $i <= $feedback['rating'] ? 'text-yellow-500' : 'text-gray-300'; ?>">★</span>
                            <?php endfor; ?>
                        </div>
                        <p class="text-gray-700"><?php echo htmlspecialchars($feedback['feedback']); ?></p>
                        <?php if (!empty($feedback['photo'])): ?>
                            <img src="<?php echo htmlspecialchars($feedback['photo']); ?>" alt="Feedback Photo" class="feedback-photo">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Browse by Skin Type Section -->
    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Browse by Your Skin Type</h2>
        <div class="skin-type-section">
            <div class="skin-type-grid">
                <div class="skin-type-card" data-skin-type="combination">
                    <img src="https://via.placeholder.com/120x150.png?text=Combination+Skin" alt="Combination Skin">
                    <p>Combination Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="sensitive">
                    <img src="https://via.placeholder.com/120x150.png?text=Sensitive+Skin" alt="Sensitive Skin">
                    <p>Sensitive Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="dry">
                    <img src="https://via.placeholder.com/120x150.png?text=Dry+Skin" alt="Dry Skin">
                    <p>Dry Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="normal">
                    <img src="https://via.placeholder.com/120x150.png?text=Normal+Skin" alt="Normal Skin">
                    <p>Normal Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="oily">
                    <img src="https://via.placeholder.com/120x150.png?text=Oily+Skin" alt="Oily Skin">
                    <p>Oily Skin</p>
                </div>
            </div>
            <div class="skin-type-products" id="skinTypeProducts">
                <div class="grid"></div>
            </div>
        </div>
    </section>

    <!-- All Products -->
    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">All Products</h2>
        <nav class="menu-bar">
            <div class="dropdown">
                <a href="#" data-filter="category">Womens</a>
                <div class="dropdown-content" id="womensDropdown">
                    <?php
                    $sql_womens = "SELECT DISTINCT name FROM products WHERE category = 'women' ORDER BY name ASC";
                    $result_womens = $conn->query($sql_womens);
                    while ($row = $result_womens->fetch_assoc()) {
                        echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="category">Mens</a>
                <div class="dropdown-content" id="mensDropdown">
                    <?php
                    $sql_mens = "SELECT DISTINCT name FROM products WHERE category = 'men' ORDER BY name ASC";
                    $result_mens = $conn->query($sql_mens);
                    while ($row = $result_mens->fetch_assoc()) {
                        echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="category">Childrens</a>
                <div class="dropdown-content" id="childrensDropdown">
                    <?php
                    $sql_childrens = "SELECT DISTINCT name FROM products WHERE category = 'children' ORDER BY name ASC";
                    $result_childrens = $conn->query($sql_childrens);
                    while ($row = $result_childrens->fetch_assoc()) {
                        echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="type">Natural Products</a>
                <div class="dropdown-content" id="naturalProductsDropdown">
                    <?php
                    $sql_natural = "SELECT DISTINCT name FROM products WHERE type = 'natural_products' ORDER BY name ASC";
                    $result_natural = $conn->query($sql_natural);
                    while ($row = $result_natural->fetch_assoc()) {
                        echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="type">Gifts & Deals</a>
                <div class="dropdown-content" id="giftsDealsDropdown">
                    <?php
                    $sql_gifts = "SELECT DISTINCT name FROM products WHERE type = 'gift_items' ORDER BY name ASC";
                    $result_gifts = $conn->query($sql_gifts);
                    while ($row = $result_gifts->fetch_assoc()) {
                        echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="type">Grooming Tools</a>
                <div class="dropdown-content" id="groomingToolsDropdown">
                    <?php
                    $sql_grooming = "SELECT DISTINCT name FROM products WHERE type = 'grooming_tools' ORDER BY name ASC";
                    $result_grooming = $conn->query($sql_grooming);
                    while ($row = $result_grooming->fetch_assoc()) {
                        echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="brand">Brands</a>
                <div class="dropdown-content" id="brandsDropdown">
                    <?php
                    $sql_brands = "SELECT DISTINCT brand FROM products ORDER BY brand ASC";
                    $result_brands = $conn->query($sql_brands);
                    while ($row = $result_brands->fetch_assoc()) {
                        echo '<div class="dropdown-item" data-filter="brand" data-value="' . htmlspecialchars($row['brand']) . '">' . htmlspecialchars($row['brand']) . '</div>';
                    }
                    ?>
                </div>
            </div>
        </nav>
        <form id="filterForm" class="filter-form">
            <select id="filterName" name="name">
                <option value="">All Names</option>
                <?php
                $sql_names = "SELECT DISTINCT name FROM products ORDER BY name ASC";
                $result_names = $conn->query($sql_names);
                while ($row = $result_names->fetch_assoc()) {
                    echo '<option value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</option>';
                }
                ?>
            </select>
            <input type="number" id="filterMinPrice" name="min_price" placeholder="Min Price" min="0" step="0.01">
            <input type="number" id="filterMaxPrice" name="max_price" placeholder="Max Price" min="0" step="0.01">
            <select id="filterBrand" name="brand">
                <option value="">All Brands</option>
                <?php
                $sql_brands = "SELECT DISTINCT brand FROM products ORDER BY brand ASC";
                $result_brands = $conn->query($sql_brands);
                while ($row = $result_brands->fetch_assoc()) {
                    echo '<option value="' . htmlspecialchars($row['brand']) . '">' . htmlspecialchars($row['brand']) . '</option>';
                }
                ?>
            </select>
            <select id="filterDistrict" name="district">
                <option value="">All Districts</option>
                <?php
                $sql_districts = "SELECT DISTINCT district FROM shops ORDER BY district ASC";
                $result_districts = $conn->query($sql_districts);
                while ($row = $result_districts->fetch_assoc()) {
                    echo '<option value="' . htmlspecialchars($row['district']) . '">' . htmlspecialchars($row['district']) . '</option>';
                }
                ?>
            </select>
            <button type="button" onclick="applyFilters()">Apply Filters</button>
        </form>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6" id="productGrid">
            <?php
            $sql_products = "SELECT p.*, s.name AS shop_name, s.district 
                             FROM products p 
                             JOIN shops s ON p.shop_id = s.id";
            $result = $conn->query($sql_products);
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo '
                    <div class="bg-white p-4 rounded shadow product-item" 
                         data-id="' . htmlspecialchars($row['id']) . '" 
                         data-category="' . htmlspecialchars($row['category']) . '" 
                         data-type="' . htmlspecialchars($row['type']) . '" 
                         data-brand="' . htmlspecialchars($row['brand']) . '" 
                         data-name="' . htmlspecialchars($row['name']) . '" 
                         data-skin-type="' . htmlspecialchars($row['skin_type']) . '" 
                         data-stock-type="' . htmlspecialchars($row['stock_type']) . '" 
                         data-quantity="' . htmlspecialchars($row['quantity']) . '" 
                         data-sold-count="' . htmlspecialchars($row['sold_count']) . '" 
                         data-price="' . htmlspecialchars($row['price']) . '" 
                         data-district="' . htmlspecialchars($row['district']) . '" 
                         data-discount="' . htmlspecialchars($row['discount'] ?? '0') . '"
                         data-description="' . htmlspecialchars($row['description'] ?? '') . '">
                        <img src="' . htmlspecialchars($row['image']) . '" alt="' . htmlspecialchars($row['name']) . '" class="w-full h-48 object-cover mb-4">
                        <h3 class="text-lg font-semibold">' . htmlspecialchars($row['name']) . '</h3>
                        <p class="description-text">' . (!empty($row['description']) ? htmlspecialchars($row['description']) : 'No description') . '</p>
                        <p class="text-gray-600">LKR ' . htmlspecialchars($row['price']) . '</p>';
                    if ($row['category'] !== 'all') {
                        echo '<p class="text-gray-500 text-sm">For ' . ucfirst(htmlspecialchars($row['category'])) . '</p>';
                    }
                    if (isset($row['discount']) && $row['discount'] > 0) {
                        echo '<p class="text-red-600 text-sm">' . htmlspecialchars($row['discount']) . '% Off</p>';
                    }
                    if ($row['type'] !== 'other') {
                        echo '<p class="text-gray-500 text-sm">' . ucfirst(str_replace('_', ' ', htmlspecialchars($row['type']))) . '</p>';
                    }
                    echo '<p class="text-gray-500 text-sm">Brand: ' . htmlspecialchars($row['brand']) . '</p>';
                    echo '<p class="text-gray-500 text-sm">Shop: ' . htmlspecialchars($row['shop_name']) . '</p>';
                    echo '<p class="text-gray-500 text-sm">District: ' . htmlspecialchars($row['district']) . '</p>';
                    if ($row['sold_count'] > 0) {
                        echo '<p class="sold-count">Sold: ' . htmlspecialchars($row['sold_count']) . ' units</p>';
                    }
                    if ($row['stock_type'] === 'low_stock') {
                        echo '<p class="stock-status low-stock">Low Stock: ' . htmlspecialchars($row['quantity']) . ' left</p>';
                    } elseif ($row['stock_type'] === 'out_of_stock') {
                        echo '<p class="stock-status out-of-stock">Out of Stock</p>';
                    }
                    echo '<a href="cart.php?action=add&id=' . htmlspecialchars($row['id']) . '" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 mt-4 inline-block">Add to Cart</a>
                          <a href="cart.php?action=buy_now&id=' . htmlspecialchars($row['id']) . '" class="buy-now-button mt-2 inline-block">Buy Now</a>
                    </div>';
                }
            } else {
                echo '<p class="text-center text-gray-600">No products available.</p>';
            }
            ?>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-pink-600 text-white p-6">
        <div class="container mx-auto">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <h3 class="text-lg font-bold mb-4">Quick Links</h3>
                    <ul class="space-y-2">
                        <li><a href="index.php" class="hover:text-pink-200">Home</a></li>
                        <li><a href="#about" class="hover:text-pink-200">About Us</a></li>
                        <li><a href="shops.php" class="hover:text-pink-200">Shops</a></li>
                        <li><a href="login.php" class="hover:text-pink-200">Login/Signup</a></li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-lg font-bold mb-4">Contact Us</h3>
                    <p class="mb-2">Address: 123 Beauty Lane, Colombo 00700, Sri Lanka</p>
                    <p class="mb-2">Email: support@glamgo.lk</p>
                    <p>Phone: +94 112 345 678</p>
                </div>
                <div>
                    <h3 class="text-lg font-bold mb-4">Follow Us</h3>
                    <div class="flex space-x-4">
                        <a href="https://www.facebook.com/glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-facebook-f text-xl"></i>
                        </a>
                        <a href="https://www.instagram.com/glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-instagram text-xl"></i>
                        </a>
                        <a href="https://www.tiktok.com/@glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-tiktok text-xl"></i>
                        </a>
                        <a href="https://www.twitter.com/glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-twitter text-xl"></i>
                        </a>
                    </div>
                </div>
            </div>
            <div class="mt-6 text-center">
                <p>© 2025 GlamGo. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script src="https://unpkg.com/swiper/swiper-bundle.min.js"></script>
    <script>
        const searchInput = document.getElementById('searchInput');
        const searchForm = document.getElementById('searchForm');
        let typingTimer;
        const typingDelay = 500;

        searchInput.addEventListener('input', () => {
            clearTimeout(typingTimer);
            if (searchInput.value.trim().length > 1) {
                typingTimer = setTimeout(() => {
                    searchForm.submit();
                }, typingDelay);
            }
        });

        document.querySelectorAll('.menu-bar .dropdown-item, .menu-bar a').forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const filterType = item.getAttribute('data-filter');
                let filterValue = item.getAttribute('data-value');
                const productItems = document.querySelectorAll('.product-item');

                if (filterType === 'category' && !filterValue) {
                    filterValue = item.textContent.trim().toLowerCase();
                } else if (filterType === 'type' && !filterValue) {
                    filterValue = item.textContent.trim().replace(/ & /g, ' ').toLowerCase().replace(/ /g, '_');
                }

                productItems.forEach(item => {
                    const category = item.getAttribute('data-category');
                    const type = item.getAttribute('data-type');
                    const brand = item.getAttribute('data-brand');
                    const name = item.getAttribute('data-name');

                    if (filterType === 'category') {
                        item.classList.toggle('hidden', filterValue !== 'all' && category !== filterValue);
                    } else if (filterType === 'type') {
                        item.classList.toggle('hidden', type !== filterValue);
                    } else if (filterType === 'brand') {
                        item.classList.toggle('hidden', brand !== filterValue);
                    } else if (filterType === 'product') {
                        item.classList.toggle('hidden', name !== filterValue);
                    }
                });
            });
        });

        let currentSkinType = null;
        const skinTypeProductsContainer = document.getElementById('skinTypeProducts');
        const skinTypeProductsGrid = skinTypeProductsContainer.querySelector('.grid');

        document.querySelectorAll('.skin-type-card').forEach(card => {
            card.addEventListener('click', () => {
                const skinType = card.getAttribute('data-skin-type');

                if (currentSkinType === skinType) {
                    card.classList.remove('selected');
                    skinTypeProductsContainer.classList.remove('active');
                    skinTypeProductsGrid.innerHTML = '';
                    currentSkinType = null;
                } else {
                    document.querySelectorAll('.skin-type-card').forEach(c => c.classList.remove('selected'));
                    card.classList.add('selected');
                    currentSkinType = skinType;

                    skinTypeProductsGrid.innerHTML = '';
                    const productItems = document.querySelectorAll('.product-item');
                    let hasProducts = false;
                    productItems.forEach(item => {
                        const itemSkinType = item.getAttribute('data-skin-type');
                        if (itemSkinType === skinType) {
                            const clone = item.cloneNode(true);
                            const stockType = clone.getAttribute('data-stock-type');
                            const quantity = parseInt(clone.getAttribute('data-quantity'), 10);
                            const soldCount = parseInt(clone.getAttribute('data-sold-count'), 10);

                            const stockStatusElement = clone.querySelector('.stock-status');
                            if (stockStatusElement) {
                                stockStatusElement.remove();
                            }
                            const stockDiv = document.createElement('div');
                            stockDiv.className = 'stock-status';
                            if (stockType === 'low_stock') {
                                stockDiv.textContent = `Low Stock: ${quantity} left`;
                                stockDiv.classList.add('low-stock');
                            } else if (stockType === 'out_of_stock') {
                                stockDiv.textContent = 'Out of Stock';
                                stockDiv.classList.add('out-of-stock');
                            }
                            if (stockType !== 'in_stock' && stockDiv.textContent) {
                                clone.appendChild(stockDiv);
                            }

                            const soldCountElement = clone.querySelector('.sold-count');
                            if (soldCountElement) {
                                soldCountElement.remove();
                            }
                            if (soldCount > 0) {
                                const soldDiv = document.createElement('div');
                                soldDiv.className = 'sold-count';
                                soldDiv.textContent = `Sold: ${soldCount} units`;
                                clone.appendChild(soldDiv);
                            }

                            clone.classList.remove('hidden');
                            skinTypeProductsGrid.appendChild(clone);
                            hasProducts = true;

                            clone.addEventListener('click', (e) => {
                                if (e.target.tagName !== 'A') {
                                    openModal(clone);
                                }
                            });
                        }
                    });

                    if (hasProducts) {
                        skinTypeProductsContainer.classList.add('active');
                    } else {
                        skinTypeProductsGrid.innerHTML = '<p class="text-center text-gray-600 col-span-full">No products available for this skin type.</p>';
                        skinTypeProductsContainer.classList.add('active');
                    }
                }

                document.querySelectorAll('.product-item').forEach(item => item.classList.remove('hidden'));
            });
        });

        function openModal(product) {
            const modal = document.getElementById('productModal');
            const modalContent = document.getElementById('modalContent');
            const productId = product.getAttribute('data-id');
            const stockType = product.getAttribute('data-stock-type');
            const quantity = parseInt(product.getAttribute('data-quantity'), 10);
            const soldCount = parseInt(product.getAttribute('data-sold-count'), 10);
            const discount = parseInt(product.getAttribute('data-discount'), 10);
            const description = product.getAttribute('data-description');

            fetch(`get_product_photos.php?product_id=${productId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Failed to fetch product photos');
                    }
                    return response.json();
                })
                .then(photos => {
                    const allPhotos = [product.querySelector('img').src, ...photos.map(p => p.photo_url)];
                    modalContent.innerHTML = `
                        <div class="swiper-container">
                            <div class="swiper-wrapper">
                                ${allPhotos.map(photo => `
                                    <div class="swiper-slide">
                                        <img src="${photo}" alt="${product.getAttribute('data-name')}">
                                    </div>
                                `).join('')}
                            </div>
                            <div class="swiper-button-prev"></div>
                            <div class="swiper-button-next"></div>
                            <div class="swiper-pagination"></div>
                        </div>
                        <h2 class="text-xl font-bold mb-2">${product.getAttribute('data-name')}</h2>
                        <p class="description-text mb-2">${description ? description : 'No description'}</p>
                        <p class="text-gray-600 mb-2">LKR ${product.getAttribute('data-price')}</p>
                        ${product.getAttribute('data-category') !== 'all' ? `<p class="text-gray-500 text-sm mb-2">For ${product.getAttribute('data-category').charAt(0).toUpperCase() + product.getAttribute('data-category').slice(1)}</p>` : ''}
                        ${discount > 0 ? `<p class="text-red-600 text-sm mb-2">${discount}% Off</p>` : ''}
                        ${product.getAttribute('data-type') !== 'other' ? `<p class="text-gray-500 text-sm mb-2">${product.getAttribute('data-type').replace(/_/g, ' ').split(' ').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ')}</p>` : ''}
                        <p class="text-gray-500 text-sm mb-2">Brand: ${product.getAttribute('data-brand')}</p>
                        <p class="text-gray-500 text-sm mb-2">Shop: ${product.querySelector('p:nth-child(8)').textContent.replace('Shop: ', '')}</p>
                        <p class="text-gray-500 text-sm mb-2">District: ${product.getAttribute('data-district')}</p>
                        ${soldCount > 0 ? `<p class="sold-count mb-2">Sold: ${soldCount} units</p>` : ''}
                        ${stockType === 'low_stock' ? `<p class="stock-status low-stock mb-2">Low Stock: ${quantity} left</p>` : stockType === 'out_of_stock' ? `<p class="stock-status out-of-stock mb-2">Out of Stock</p>` : ''}
                        <a href="cart.php?action=add&id=${product.getAttribute('data-id')}" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 inline-block w-full text-center">Add to Cart</a>
                        <a href="cart.php?action=buy_now&id=${product.getAttribute('data-id')}" class="buy-now-button mt-2 inline-block w-full text-center">Buy Now</a>
                    `;
                    document.getElementById('productId').value = productId;
                    modal.classList.add('active');

                    new Swiper('.swiper-container', {
                        navigation: {
                            nextEl: '.swiper-button-next',
                            prevEl: '.swiper-button-prev',
                        },
                        pagination: {
                            el: '.swiper-pagination',
                            clickable: true,
                        },
                        loop: true,
                    });

                    loadComments(productId);
                })
                .catch(error => {
                    console.error('Error fetching photos:', error);
                    alert('Failed to load product details. Please try again.');
                });
        }

        function closeModal() {
            const modal = document.getElementById('productModal');
            modal.classList.remove('active');
            document.getElementById('commentsList').innerHTML = '';
        }

        document.querySelectorAll('.product-item').forEach(item => {
            item.addEventListener('click', (e) => {
                if (e.target.tagName !== 'A') {
                    openModal(item);
                }
            });
        });

        document.getElementById('productModal').addEventListener('click', (e) => {
            if (e.target === document.getElementById('productModal')) {
                closeModal();
            }
        });

        function loadComments(productId) {
            fetch(`fetch_comments.php?product_id=${productId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Failed to fetch comments');
                    }
                    return response.json();
                })
                .then(data => {
                    const commentsList = document.getElementById('commentsList');
                    commentsList.innerHTML = '';

                    const commentsMap = new Map();
                    data.forEach(comment => {
                        if (!commentsMap.has(comment.id)) {
                            commentsMap.set(comment.id, { ...comment, replies: [] });
                        }
                        if (comment.parent_comment_id) {
                            if (!commentsMap.has(comment.parent_comment_id)) {
                                commentsMap.set(comment.parent_comment_id, { id: comment.parent_comment_id, replies: [] });
                            }
                            commentsMap.get(comment.parent_comment_id).replies.push(comment);
                        }
                    });

                    commentsMap.forEach((comment, id) => {
                        if (!comment.parent_comment_id) {
                            const commentDiv = document.createElement('div');
                            commentDiv.className = 'comment';
                            commentDiv.innerHTML = `
                                <p><strong>${comment.user_name}</strong> (${comment.created_at})</p>
                                <p>${comment.comment}</p>
                                ${comment.photo ? `<img src="${comment.photo}" alt="Comment Photo" class="comment-photo">` : ''}
                            `;

                            if (comment.replies.length > 0) {
                                const repliesDiv = document.createElement('div');
                                comment.replies.forEach(reply => {
                                    const replyDiv = document.createElement('div');
                                    replyDiv.className = 'comment reply';
                                    replyDiv.innerHTML = `
                                        <p><strong>${reply.user_name}</strong> (${reply.created_at})</p>
                                        <p>${reply.comment}</p>
                                        ${reply.photo ? `<img src="${reply.photo}" alt="Reply Photo" class="comment-photo">` : ''}
                                    `;
                                    repliesDiv.appendChild(replyDiv);
                                });
                                commentDiv.appendChild(repliesDiv);
                            }

                            commentsList.appendChild(commentDiv);
                        }
                    });

                    commentsList.scrollTop = commentsList.scrollHeight;
                })
                .catch(error => {
                    console.error('Error fetching comments:', error);
                    alert('Failed to load comments. Please try again.');
                });
        }

        document.getElementById('commentForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch('submit_comment.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Failed to post comment');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    document.getElementById('commentText').value = '';
                    document.getElementById('commentPhoto').value = '';
                    loadComments(document.getElementById('productId').value);
                } else {
                    alert('Failed to post comment: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Failed to post comment. Please try again.');
            });
        });

        let chatVisible = false;
        function toggleChat() {
            const chatBox = document.getElementById('chatBox');
            chatVisible = !chatVisible;
            chatBox.classList.toggle('active', chatVisible);
            if (chatVisible) {
                loadChat();
                document.getElementById('chatToggleIcon').textContent = '▲';
            } else {
                document.getElementById('chatToggleIcon').textContent = '▼';
            }
        }

        function toggleChatContent() {
            const chatContent = document.querySelector('#chatBox .chat-content');
            if (chatContent.style.display === 'none' || !chatContent.style.display) {
                chatContent.style.display = 'block';
                document.getElementById('chatToggleIcon').textContent = '▲';
            } else {
                chatContent.style.display = 'none';
                document.getElementById('chatToggleIcon').textContent = '▼';
            }
        }

        function loadChat() {
            const receiverId = document.getElementById('receiverId').value;
            if (!receiverId) return;

            fetch('fetch_messages.php?receiver_id=' + encodeURIComponent(receiverId))
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Failed to fetch messages');
                    }
                    return response.json();
                })
                .then(data => {
                    const chatMessages = document.getElementById('chatMessages');
                    chatMessages.innerHTML = '';
                    data.forEach(msg => {
                        const messageDiv = document.createElement('div');
                        messageDiv.className = `message ${msg.sender_id == <?php echo isset($_SESSION['user_id']) ? htmlspecialchars($_SESSION['user_id']) : '0'; ?> ? 'sent-message' : 'received-message'}`;
                        messageDiv.innerHTML = `
                            <strong>${msg.sender_name}</strong>
                            <p>${msg.message}</p>
                            <span class="message-time">${msg.timestamp}</span>
                        `;
                        chatMessages.appendChild(messageDiv);
                    });
                    chatMessages.scrollTop = chatMessages.scrollHeight;
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Failed to load chat messages. Please try again.');
                });
        }

        document.getElementById('chatForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch('send_message.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Failed to send message');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    document.getElementById('message').value = '';
                    loadChat();
                } else {
                    alert('Failed to send message: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Failed to send message. Please try again.');
            });
        });

        setInterval(() => {
            if (chatVisible) {
                loadChat();
            }
            if (document.getElementById('productModal').classList.contains('active')) {
                loadComments(document.getElementById('productId').value);
            }
        }, 5000);

        function applyFilters() {
            const filterName = document.getElementById('filterName').value.toLowerCase();
            const minPrice = parseFloat(document.getElementById('filterMinPrice').value) || 0;
            const maxPrice = parseFloat(document.getElementById('filterMaxPrice').value) || Infinity;
            const filterBrand = document.getElementById('filterBrand').value.toLowerCase();
            const filterDistrict = document.getElementById('filterDistrict').value.toLowerCase();
            const productItems = document.querySelectorAll('.product-item');

            productItems.forEach(item => {
                const name = item.getAttribute('data-name').toLowerCase();
                const price = parseFloat(item.getAttribute('data-price'));
                const brand = item.getAttribute('data-brand').toLowerCase();
                const district = item.getAttribute('data-district').toLowerCase();

                const nameMatch = !filterName || name.includes(filterName);
                const priceMatch = price >= minPrice && price <= maxPrice;
                const brandMatch = !filterBrand || brand === filterBrand;
                const districtMatch = !filterDistrict || district === filterDistrict;

                item.classList.toggle('hidden', !(nameMatch && priceMatch && brandMatch && districtMatch));
            });
        }
    </script>
</body>
</html>
<?php
$conn->close();
?>