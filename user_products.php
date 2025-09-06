<?php
session_start();
include 'db_connect.php';

$shop_id = isset($_GET['shop_id']) ? $_GET['shop_id'] : '';
$query = isset($_GET['query']) ? $_GET['query'] : '';

if ($shop_id) {
    $sql = "SELECT p.*, s.name AS shop_name, s.district 
            FROM products p 
            JOIN shops s ON p.shop_id = s.id 
            WHERE p.shop_id = ?";
    if ($query) {
        $sql .= " AND p.name LIKE ?";
        $query_param = "%$query%";
    }
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        die("Prepare failed: " . $conn->error);
    }
    if ($query) {
        $stmt->bind_param("ss", $shop_id, $query_param);
    } else {
        $stmt->bind_param("s", $shop_id);
    }
    $stmt->execute();
    $products = $stmt->get_result();

    $stmt_shop = $conn->prepare("SELECT * FROM shops WHERE id = ?");
    if ($stmt_shop === false) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt_shop->bind_param("s", $shop_id);
    $stmt_shop->execute();
    $shop = $stmt_shop->get_result()->fetch_assoc();
    $stmt_shop->close();
} else {
    $products = null;
    $shop = null;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - GlamGo</title>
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
            top: 38px;
            left: 5%;
            right: 5%;
            height: 4px;
            background: linear-gradient(to right, #FFD700, #ec4899);
            z-index: 1;
        }
        .order-step {
            position: relative;
            z-index: 2;
            width: 80px;
            height: 80px;
            background: radial-gradient(circle, #e5e7eb, #f3f4f6);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.8rem;
            font-weight: bold;
            font-family: 'Poppins', sans-serif;
            transition: background-color 0.3s ease, transform 0.3s ease, box-shadow 0.3s ease;
        }
        .order-step.active {
            background: radial-gradient(circle, #ec4899, #db2777);
            box-shadow: 0 0 10px rgba(236, 72, 153, 0.6);
            transform: scale(1.1);
        }
        .order-step.completed {
            background: radial-gradient(circle, #10b981, #059669);
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.6);
            transform: scale(1.1);
        }
        .order-details {
            text-align: center;
            margin-top: 10px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.9rem;
            color: #374151;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.1);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            padding: 5px;
            border-radius: 4px;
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
        .dropdown-item, .notification-item {
            padding: 0.5rem 1rem;
            color: #4b5563;
            cursor: pointer;
        }
        .dropdown-item:hover, .notification-item:hover {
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
            gap: 24px;
            margin-top: 10px;
            flex-wrap: nowrap;
            padding: 0 1rem;
        }
        .skin-type-card {
            cursor: pointer;
            text-align: center;
            width: 100%;
            max-width: 240px;
            transition: transform 0.2s, border 0.2s;
            flex: 0 0 auto;
        }
        .skin-type-card img {
            width: 100%;
            height: 220px;
            object-fit: cover;
            border-radius: 8px;
        }
        .skin-type-card p {
            margin-top: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
            color: #ec4899;
            text-transform: capitalize;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.1);
            letter-spacing: 0.02em;
        }
        .skin-type-card:hover {
            opacity: 0.8;
        }
        .skin-type-card.selected {
            transform: scale(1.05);
        }
        .skin-type-card.selected img {
            border: 2px solid #FFD700;
            box-shadow: 0 0 10px rgba(255, 215, 0, 0.5);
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
            padding: 0 1rem;
        }
        .product-item {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            padding: 0.75rem;
            transition: transform 0.2s, box-shadow 0.2s, box-shadow 0.3s ease;
            max-width: 320px;
            margin: 0 auto;
        }
        .product-item:hover {
            transform: scale(1.08);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2), 0 0 15px rgba(235, 3, 143, 0.7);
        }
        .product-item img {
            width: 100%;
            height: 180px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 0.5rem;
        }
        .product-item h3 {
            font-size: 1.3rem;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
            color: #333;
            margin: 0.5rem 0;
            text-align: center;
        }
        .product-item .description-text {
            font-size: 0.95rem;
            font-family: 'Poppins', sans-serif;
            color: #4b5563;
            text-align: center;
            margin-bottom: 0.5rem;
        }
        .product-item .text-gray-600 {
            font-size: 1rem;
            font-family: 'Poppins', sans-serif;
            color: #4b5563;
            text-align: center;
        }
        .product-item .text-gray-500 {
            font-size: 0.9rem;
            font-family: 'Poppins', sans-serif;
            color: #6b7280;
            text-align: center;
        }
        .product-item .text-red-600 {
            font-size: 0.9rem;
            font-family: 'Poppins', sans-serif;
            color: #dc2626;
            text-align: center;
        }
        .product-item .stock-status {
            font-size: 1rem;
            font-family: 'Poppins', sans-serif;
            text-align: center;
        }
        .product-item .stock-status.low-stock {
            color: #f59e0b;
        }
        .product-item .stock-status.out-of-stock {
            color: #dc2626;
        }
        .product-item .sold-count {
            font-size: 0.95rem;
            color: #6b7280;
            font-family: 'Poppins', sans-serif;
            text-align: center;
            margin-top: 0.5rem;
        }
        .product-item .bg-pink-600 {
            background-color: #ec4899;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            text-align: center;
            padding: 0.5rem 1rem;
            transition: background-color 0.2s;
            display: block;
        }
        .product-item .bg-pink-600:hover {
            background-color: #db2777;
        }
        .product-item .buy-now-button {
            color: #fff;
            background-color: #10b981;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            text-align: center;
            text-decoration: none;
            padding: 0.5rem 1rem;
            display: block;
            border-radius: 6px;
            transition: background-color 0.2s;
        }
        .product-item .buy-now-button:hover {
            background-color: #059669;
        }
        #productGrid, .skin-type-products .grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 1.5rem;
            padding: 0 1rem;
        }
        @media (min-width: 768px) {
            #productGrid, .skin-type-products .grid {
                grid-template-columns: repeat(3, minmax(0, 320px));
                justify-content: center;
            }
        }
        @media (max-width: 640px) {
            .skin-type-card {
                width: 100%;
                max-width: 180px;
            }
            .skin-type-card img {
                width: 100%;
                height: 180px;
            }
            .skin-type-card p {
                font-size: 1rem;
            }
            .skin-type-grid {
                gap: 16px;
                flex-wrap: nowrap;
            }
            .product-item {
                max-width: 270px;
            }
            .product-item img {
                height: 150px;
            }
            .product-item h3 {
                font-size: 1.1rem;
            }
            .product-item .stock-status {
                font-size: 0.9rem;
            }
            .product-item .sold-count {
                font-size: 0.85rem;
            }
            .product-item .description-text {
                font-size: 0.85rem;
            }
            .product-item .text-gray-600 {
                font-size: 0.9rem;
            }
            .product-item .text-gray-500 {
                font-size: 0.85rem;
            }
            .product-item .text-red-600 {
                font-size: 0.85rem;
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
            color: rgb(237, 4, 4);
        }
        .product-popup {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) scale(0.8);
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
            padding: 1.5rem;
            max-width: 600px;
            width: 90%;
            z-index: 1000;
            opacity: 0;
            transition: opacity 0.3s ease, transform 0.3s ease;
        }
        .product-popup.active {
            display: block;
            opacity: 1;
            transform: translate(-50%, -50%) scale(1);
        }
        .product-popup-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            z-index: 999;
        }
        .product-popup-overlay.active {
            display: block;
        }
        .product-popup-close {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            background: #ec4899;
            color: #fff;
            font-family: 'Poppins', sans-serif;
            font-size: 1rem;
            width: 2rem;
            height: 2rem;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .product-popup-close:hover {
            background-color: #db2777;
        }
        .swiper-container {
            width: 100%;
            height: 350px;
            margin-bottom: 1.5rem;
            position: relative;
        }
        .swiper-slide img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            transition: transform 0.5s ease;
        }
        .swiper-slide-active img {
            transform: scale(1.02);
        }
        .swiper-button-prev, .swiper-button-next {
            color: #fff;
            background: #ec4899;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s, transform 0.2s;
        }
        .swiper-button-prev:hover, .swiper-button-next:hover {
            background-color: #db2777;
            transform: scale(1.1);
        }
        .swiper-button-prev::after, .swiper-button-next::after {
            font-size: 1rem;
        }
        .swiper-pagination {
            position: absolute;
            bottom: 10px;
        }
        .swiper-pagination-bullet {
            background: #d1d5db;
            opacity: 0.7;
            width: 10px;
            height: 10px;
        }
        .swiper-pagination-bullet-active {
            background: #ec4899;
            opacity: 1;
        }
        @media (max-width: 640px) {
            .product-popup {
                padding: 1rem;
                max-width: 95%;
            }
            .swiper-container {
                height: 250px;
            }
            .swiper-button-prev, .swiper-button-next {
                width: 32px;
                height: 32px;
            }
            .swiper-button-prev::after, .swiper-button-next::after {
                font-size: 0.9rem;
            }
            .swiper-pagination-bullet {
                width: 8px;
                height: 8px;
            }
            .product-popup-close {
                width: 1.5rem;
                height: 1.5rem;
                font-size: 0.9rem;
            }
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
        .new-message-indicator {
            display: inline-block;
            background-color: #dc2626;
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            text-align: center;
            font-size: 0.8rem;
            line-height: 18px;
            margin-left: 5px;
        }
        .search-button {
            background: linear-gradient(to right, #d4af37, #f4d03f);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .search-button:hover {
            background: linear-gradient(to right, #b8860b, #d4af37);
            transform: translateY(-2px);
        }
        .form-input {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-input:focus {
            outline: none;
            border-color: #ec4899;
            box-shadow: 0 0 0 3px rgba(236, 72, 153, 0.2);
        }
    </style>
</head>
<body class="bg-gray-100">
    <nav class="bg-pink-600 text-white p-4">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="user_home_pg.php" class="hover:text-pink-200">Home</a>
                <a href="user_shops.php" class="hover:text-pink-200">Shops</a>
                <a href="cart.php" class="hover:text-pink-200">Cart</a>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="order_history.php" class="hover:text-pink-200">Order History</a>
                    <a href="logout.php" class="hover:text-pink-200">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="hover:text-pink-200">Login/Signup</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Messages -->
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mx-auto max-w-2xl mt-4">
            <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
            <?php unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mx-auto max-w-2xl mt-4">
            <p><?php echo htmlspecialchars($_SESSION['error_message']); ?></p>
            <?php unset($_SESSION['error_message']); ?>
        </div>
    <?php endif; ?>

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

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center"><?php echo $shop ? htmlspecialchars($shop['name']) : 'Products'; ?></h2>
        <?php if ($shop): ?>
            <div class="mb-6 flex gap-2">
                <form method="GET" action="" class="flex gap-2 w-full max-w-md mx-auto">
                    <input type="hidden" name="shop_id" value="<?php echo htmlspecialchars($shop_id); ?>">
                    <input type="text" name="query" class="form-input" value="<?php echo htmlspecialchars($query); ?>" placeholder="Search products in this shop...">
                    <button type="submit" class="search-button">Search</button>
                </form>
            </div>
            <nav class="menu-bar">
                <div class="dropdown">
                    <a href="#" data-filter="category">Womens</a>
                    <div class="dropdown-content" id="womensDropdown">
                        <?php
                        $sql_womens = "SELECT DISTINCT name FROM products WHERE shop_id = ? AND category = 'women' ORDER BY name ASC";
                        $stmt_womens = $conn->prepare($sql_womens);
                        if ($stmt_womens === false) {
                            die("Prepare failed: " . $conn->error);
                        }
                        $stmt_womens->bind_param("s", $shop_id);
                        $stmt_womens->execute();
                        $result_womens = $stmt_womens->get_result();
                        while ($row = $result_womens->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt_womens->close();
                        ?>
                    </div>
                </div>
                <div class="dropdown">
                    <a href="#" data-filter="category">Mens</a>
                    <div class="dropdown-content" id="mensDropdown">
                        <?php
                        $sql_mens = "SELECT DISTINCT name FROM products WHERE shop_id = ? AND category = 'men' ORDER BY name ASC";
                        $stmt_mens = $conn->prepare($sql_mens);
                        if ($stmt_mens === false) {
                            die("Prepare failed: " . $conn->error);
                        }
                        $stmt_mens->bind_param("s", $shop_id);
                        $stmt_mens->execute();
                        $result_mens = $stmt_mens->get_result();
                        while ($row = $result_mens->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt_mens->close();
                        ?>
                    </div>
                </div>
                <div class="dropdown">
                    <a href="#" data-filter="category">Childrens</a>
                    <div class="dropdown-content" id="childrensDropdown">
                        <?php
                        $sql_childrens = "SELECT DISTINCT name FROM products WHERE shop_id = ? AND category = 'children' ORDER BY name ASC";
                        $stmt_childrens = $conn->prepare($sql_childrens);
                        if ($stmt_childrens === false) {
                            die("Prepare failed: " . $conn->error);
                        }
                        $stmt_childrens->bind_param("s", $shop_id);
                        $stmt_childrens->execute();
                        $result_childrens = $stmt_childrens->get_result();
                        while ($row = $result_childrens->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt_childrens->close();
                        ?>
                    </div>
                </div>
                <div class="dropdown">
                    <a href="#" data-filter="type">Natural Products</a>
                    <div class="dropdown-content" id="naturalProductsDropdown">
                        <?php
                        $sql_natural = "SELECT DISTINCT name FROM products WHERE shop_id = ? AND type = 'natural_products' ORDER BY name ASC";
                        $stmt_natural = $conn->prepare($sql_natural);
                        if ($stmt_natural === false) {
                            die("Prepare failed: " . $conn->error);
                        }
                        $stmt_natural->bind_param("s", $shop_id);
                        $stmt_natural->execute();
                        $result_natural = $stmt_natural->get_result();
                        while ($row = $result_natural->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt_natural->close();
                        ?>
                    </div>
                </div>
                <div class="dropdown">
                    <a href="#" data-filter="type">Gifts & Deals</a>
                    <div class="dropdown-content" id="giftsDealsDropdown">
                        <?php
                        $sql_gifts = "SELECT DISTINCT name FROM products WHERE shop_id = ? AND type = 'gift_items' ORDER BY name ASC";
                        $stmt_gifts = $conn->prepare($sql_gifts);
                        if ($stmt_gifts === false) {
                            die("Prepare failed: " . $conn->error);
                        }
                        $stmt_gifts->bind_param("s", $shop_id);
                        $stmt_gifts->execute();
                        $result_gifts = $stmt_gifts->get_result();
                        while ($row = $result_gifts->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt_gifts->close();
                        ?>
                    </div>
                </div>
                <div class="dropdown">
                    <a href="#" data-filter="type">Grooming Tools</a>
                    <div class="dropdown-content" id="groomingToolsDropdown">
                        <?php
                        $sql_grooming = "SELECT DISTINCT name FROM products WHERE shop_id = ? AND type = 'grooming_tools' ORDER BY name ASC";
                        $stmt_grooming = $conn->prepare($sql_grooming);
                        if ($stmt_grooming === false) {
                            die("Prepare failed: " . $conn->error);
                        }
                        $stmt_grooming->bind_param("s", $shop_id);
                        $stmt_grooming->execute();
                        $result_grooming = $stmt_grooming->get_result();
                        while ($row = $result_grooming->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt_grooming->close();
                        ?>
                    </div>
                </div>
                <div class="dropdown">
                    <a href="#" data-filter="brand">Brands</a>
                    <div class="dropdown-content" id="brandsDropdown">
                        <?php
                        $sql_brands = "SELECT DISTINCT brand FROM products WHERE shop_id = ? ORDER BY brand ASC";
                        $stmt_brands = $conn->prepare($sql_brands);
                        if ($stmt_brands === false) {
                            die("Prepare failed: " . $conn->error);
                        }
                        $stmt_brands->bind_param("s", $shop_id);
                        $stmt_brands->execute();
                        $result_brands = $stmt_brands->get_result();
                        while ($row = $result_brands->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="brand" data-value="' . htmlspecialchars($row['brand']) . '">' . htmlspecialchars($row['brand']) . '</div>';
                        }
                        $stmt_brands->close();
                        ?>
                    </div>
                </div>
            </nav>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6" id="productGrid">
                <?php if ($products && $products->num_rows > 0): ?>
                    <?php while ($product = $products->fetch_assoc()): ?>
                        <div class="bg-white p-4 rounded shadow product-item" 
                             data-id="<?php echo htmlspecialchars($product['id']); ?>"
                             data-category="<?php echo htmlspecialchars($product['category']); ?>" 
                             data-type="<?php echo htmlspecialchars($product['type']); ?>" 
                             data-brand="<?php echo htmlspecialchars($product['brand']); ?>" 
                             data-name="<?php echo htmlspecialchars($product['name']); ?>"
                             data-skin-type="<?php echo htmlspecialchars($product['skin_type'] ?? ''); ?>"
                             data-stock-type="<?php echo htmlspecialchars($product['stock_type'] ?? 'in_stock'); ?>"
                             data-quantity="<?php echo htmlspecialchars($product['quantity'] ?? 0); ?>"
                             data-sold-count="<?php echo htmlspecialchars($product['sold_count'] ?? 0); ?>"
                             data-price="<?php echo htmlspecialchars($product['price']); ?>"
                             data-district="<?php echo htmlspecialchars($product['district']); ?>"
                             data-discount="<?php echo htmlspecialchars($product['discount'] ?? '0'); ?>"
                             data-description="<?php echo htmlspecialchars($product['description'] ?? ''); ?>">
                            <img src="<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" class="w-full h-48 object-cover mb-4">
                            <h3 class="text-lg font-semibold"><?php echo htmlspecialchars($product['name']); ?></h3>
                            <p class="description-text"><?php echo !empty($product['description']) ? htmlspecialchars($product['description']) : 'No description'; ?></p>
                            <p class="text-gray-600">LKR <?php echo htmlspecialchars($product['price']); ?></p>
                            <?php if ($product['category'] !== 'all'): ?>
                                <p class="text-gray-500 text-sm">For <?php echo ucfirst(htmlspecialchars($product['category'])); ?></p>
                            <?php endif; ?>
                            <?php if (isset($product['discount']) && $product['discount'] > 0): ?>
                                <p class="text-red-600 text-sm"><?php echo htmlspecialchars($product['discount']); ?>% Off</p>
                            <?php endif; ?>
                            <?php if ($product['type'] !== 'other'): ?>
                                <p class="text-gray-500 text-sm"><?php echo ucfirst(str_replace('_', ' ', htmlspecialchars($product['type']))); ?></p>
                            <?php endif; ?>
                            <p class="text-gray-500 text-sm">Brand: <?php echo htmlspecialchars($product['brand']); ?></p>
                            <p class="text-gray-500 text-sm">Shop: <?php echo htmlspecialchars($product['shop_name']); ?></p>
                            <p class="text-gray-500 text-sm">District: <?php echo htmlspecialchars($product['district']); ?></p>
                            <?php if (($product['sold_count'] ?? 0) > 0): ?>
                                <p class="sold-count">Sold: <?php echo htmlspecialchars($product['sold_count']); ?> units</p>
                            <?php endif; ?>
                            <?php if (($product['stock_type'] ?? 'in_stock') === 'low_stock'): ?>
                                <p class="stock-status low-stock">Low Stock: <?php echo htmlspecialchars($product['quantity']); ?> left</p>
                            <?php elseif (($product['stock_type'] ?? 'in_stock') === 'out_of_stock'): ?>
                                <p class="stock-status out-of-stock">Out of Stock</p>
                            <?php endif; ?>
                            <a href="cart.php?action=add&id=<?php echo htmlspecialchars($product['id']); ?>" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 mt-4 inline-block">Add to Cart</a>
                            <a href="cart.php?action=buy_now&id=<?php echo htmlspecialchars($product['id']); ?>" class="buy-now-button mt-2 inline-block">Buy Now</a>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="text-center col-span-full text-red-600 text-xl font-semibold" style="font-family: 'Poppins', sans-serif; text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.1); letter-spacing: 0.02em; padding: 1.5rem;">No products found.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="text-center text-gray-600">Shop not found.</p>
        <?php endif; ?>
        <?php if ($products): ?>
            <?php $stmt->close(); ?>
        <?php endif; ?>
    </section>

    <script src="https://unpkg.com/swiper/swiper-bundle.min.js"></script>
    <script>
        function searchProducts() {
            const query = document.querySelector('input[name="query"]').value;
            const url = new URL(window.location.href);
            if (query) {
                url.searchParams.set('query', query);
            } else {
                url.searchParams.delete('query');
            }
            window.location.href = url.toString();
        }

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
                        <p class="text-gray-500 text-sm mb-2">Shop: ${product.getAttribute('data-shop-name')}</p>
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
                            nextEl: '.swiper-button-prev',
                            prevEl: '.swiper-button-next',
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

        function loadComments(productId) {
            fetch(`fetch_comments.php?product_id=${productId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    const commentsList = document.getElementById('commentsList');
                    commentsList.innerHTML = '';
                    if (data.status === 'success' && Array.isArray(data.data)) {
                        const commentsMap = new Map();
                        data.data.forEach(comment => {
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
                                    <p><strong>${comment.commenter_name}</strong> (${comment.created_at})</p>
                                    <p>${comment.comment}</p>
                                    ${comment.photo ? `<img src="${comment.photo}" alt="Comment Photo" class="comment-photo">` : ''}
                                `;

                                if (comment.replies.length > 0) {
                                    const repliesDiv = document.createElement('div');
                                    comment.replies.forEach(reply => {
                                        const replyDiv = document.createElement('div');
                                        replyDiv.className = 'comment reply';
                                        replyDiv.innerHTML = `
                                            <p><strong>${reply.commenter_name}</strong> (${reply.created_at})</p>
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
                    } else {
                        alert(data.message || 'Failed to load comments. Please try again.');
                    }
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
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        document.getElementById('commentText').value = '';
                        document.getElementById('commentPhoto').value = '';
                        loadComments(document.getElementById('productId').value);
                    }
                });
        });

        setInterval(() => {
            if (document.getElementById('productModal').classList.contains('active')) {
                loadComments(document.getElementById('productId').value);
            }
        }, 5000);

        document.addEventListener('DOMContentLoaded', () => {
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
        });
    </script>
</body>
</html>
<?php
if (isset($conn)) {
    $conn->close();
}
?>