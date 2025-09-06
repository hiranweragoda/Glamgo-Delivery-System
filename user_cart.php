<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$has_out_of_stock = false; // Flag to track if any product is out of stock

if (isset($_GET['action'])) {
    $id = (int)$_GET['id'];
    if ($_GET['action'] == 'add' || $_GET['action'] == 'buy_now') {
        // Fetch product details including stock and discount
        $stmt = $conn->prepare("SELECT p.id, p.name, p.price, p.quantity, p.stock_type, p.discount, p.image, p.shop_id, s.name AS shop_name 
                                FROM products p 
                                JOIN shops s ON p.shop_id = s.id 
                                WHERE p.id = ?");
        if ($stmt === false) {
            error_log("Prepare failed for product query: " . $conn->error);
            $_SESSION['error_message'] = "Failed to fetch product details.";
            header("Location: cart.php");
            exit();
        }
        $stmt->bind_param("i", $id);
        if (!$stmt->execute()) {
            error_log("Execute failed for product query: " . $stmt->error);
            $_SESSION['error_message'] = "Failed to fetch product details.";
            $stmt->close();
            header("Location: cart.php");
            exit();
        }
        $result = $stmt->get_result();
        $product = $result->fetch_assoc();
        if ($product) {
            // Check stock availability before adding
            if ($product['stock_type'] === 'out_of_stock') {
                $_SESSION['error_message'] = "Cannot add '{$product['name']}' from {$product['shop_name']} to cart: Out of stock.";
                header("Location: cart.php");
                exit();
            } elseif ($product['stock_type'] === 'low_stock' && $product['quantity'] <= 0) {
                $_SESSION['error_message'] = "Cannot add '{$product['name']}' from {$product['shop_name']} to cart: Insufficient stock.";
                header("Location: cart.php");
                exit();
            }

            $current_quantity = isset($_SESSION['cart'][$id]['quantity']) ? $_SESSION['cart'][$id]['quantity'] : 0;
            if ($product['stock_type'] === 'low_stock' && ($current_quantity + 1) > $product['quantity']) {
                $_SESSION['error_message'] = "Cannot add more of '{$product['name']}' from {$product['shop_name']}': Only {$product['quantity']} left in stock.";
                header("Location: cart.php");
                exit();
            }

            // Apply discount to price
            $discounted_price = $product['price'] - ($product['price'] * ($product['discount'] / 100));

            $_SESSION['cart'][$id] = [
                'name' => $product['name'],
                'original_price' => $product['price'],
                'price' => $discounted_price,
                'quantity' => $current_quantity + 1,
                'image' => $product['image'],
                'shop_id' => $product['shop_id'],
                'shop_name' => $product['shop_name'],
                'stock_type' => $product['stock_type'],
                'available_quantity' => $product['quantity'],
                'discount' => $product['discount']
            ];

            if ($_GET['action'] == 'buy_now') {
                header("Location: checkout.php");
                exit();
            }
        } else {
            $_SESSION['error_message'] = "Product not found.";
        }
        $stmt->close();
    } elseif ($_GET['action'] == 'increase') {
        if (isset($_SESSION['cart'][$id])) {
            $item = $_SESSION['cart'][$id];
            if ($item['stock_type'] === 'low_stock' && $item['quantity'] >= $item['available_quantity']) {
                $_SESSION['error_message'] = "Cannot increase quantity of '{$item['name']}' from {$item['shop_name']}: Only {$item['available_quantity']} left in stock.";
                header("Location: cart.php");
                exit();
            }
            $_SESSION['cart'][$id]['quantity']++;
        }
    } elseif ($_GET['action'] == 'decrease') {
        if (isset($_SESSION['cart'][$id]) && $_SESSION['cart'][$id]['quantity'] > 1) {
            $_SESSION['cart'][$id]['quantity']--;
        } elseif (isset($_SESSION['cart'][$id]) && $_SESSION['cart'][$id]['quantity'] == 1) {
            unset($_SESSION['cart'][$id]);
        }
    } elseif ($_GET['action'] == 'delete') {
        if (isset($_SESSION['cart'][$id])) {
            unset($_SESSION['cart'][$id]);
        }
    }
    header("Location: cart.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cart - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
        .nav-gradient {
            background: linear-gradient(90deg, #ec4899, #f472b6);
        }
        .card-shadow {
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1), 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }
        @keyframes fadeIn {
            0% { opacity: 0; transform: translateY(10px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .product-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 0.375rem;
        }
        .product-image-fallback {
            width: 80px;
            height: 80px;
            background-color: #e5e7eb;
            display: none;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            font-size: 0.75rem;
            border-radius: 0.375rem;
        }
        .action-btn {
            background-color: #ec4899;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
        }
        .action-btn:hover {
            background-color: #db2777;
        }
        .delete-btn {
            background-color: #dc2626;
        }
        .delete-btn:hover {
            background-color: #b91c1c;
        }
        .disabled-btn {
            background-color: #d1d5db;
            cursor: not-allowed;
        }
        .disabled-btn:hover {
            background-color: #d1d5db;
        }
        .icon-text i {
            font-size: 1.1rem;
            color: white;
        }
        .stock-status {
            font-size: 0.9rem;
            margin-top: 0.5rem;
            font-weight: 500;
        }
        .stock-status.low-stock {
            color: #f59e0b;
        }
        .stock-status.out-of-stock {
            color: #dc2626;
        }
        .original-price {
            text-decoration: line-through;
            color: #6b7280;
            font-size: 0.9rem;
            margin-right: 0.5rem;
        }
        .discounted-price {
            color: #ec4899;
            font-weight: bold;
        }
        .error-message {
            background-color: #fee2e2;
            border-left: 4px solid #dc2626;
            padding: 1rem;
            border-radius: 0.375rem;
            color: #dc2626;
        }
        .success-message {
            background-color: #d1fae5;
            border-left: 4px solid #10b981;
            padding: 1rem;
            border-radius: 0.375rem;
            color: #10b981;
        }
        .shop-section {
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e5e7eb;
        }
        footer {
            background-color: #ec4899;
            color: white;
            padding: 1.5rem;
            text-align: center;
            margin-top: 2rem;
        }
        @media (max-width: 640px) {
            .product-image, .product-image-fallback {
                width: 60px;
                height: 60px;
            }
            .action-btn {
                padding: 0.5rem;
                font-size: 0.9rem;
            }
            .shop-section {
                padding-bottom: 0.5rem;
            }
            .action-btn i {
                font-size: 0.9rem;
            }
        }
    </style>
    <script>
        function handleImageError(img) {
            img.style.display = 'none';
            const fallback = img.nextElementSibling;
            if (fallback && fallback.classList.contains('product-image-fallback')) {
                fallback.style.display = 'flex';
            }
        }
    </script>
</head>
<body class="bg-gray-100">
    <!-- Navigation Bar -->
         <nav class="bg-pink-600 text-white p-4 sticky top-0 z-10">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="user_home_pg.php" class="hover:text-pink-200">Home</a>
                <a href="user_shops.php" class="hover:text-pink-200">Shops</a>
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
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="error-message mx-auto max-w-2xl mt-4">
            <p><?php echo htmlspecialchars($_SESSION['error_message']); ?></p>
            <?php unset($_SESSION['error_message']); ?>
        </div>
    <?php endif; ?>

    <section class="container mx-auto py-12">
        <h2 class="text-2xl font-bold mb-6 text-center fade-in" aria-label="Your Cart">Your Cart</h2>
        <div class="bg-white p-8 rounded-lg card-shadow max-w-3xl mx-auto fade-in">
            <?php
            if (empty($_SESSION['cart'])) {
                echo "<div class='text-center p-6 bg-gray-50 rounded-lg'>";
                echo "<p class='text-gray-600'>Your cart is empty. <a href='user_shops.php' class='text-pink-600 hover:underline'>Start shopping</a>.</p>";
                echo "</div>";
            } else {
                // Group cart items by shop
                $shops = [];
                $total_subtotal = 0;
                $total_delivery_fee = 0;
                foreach ($_SESSION['cart'] as $id => $item) {
                    $shop_id = $item['shop_id'];
                    if ($item['stock_type'] === 'out_of_stock') {
                        $has_out_of_stock = true;
                    }
                    if (!isset($shops[$shop_id])) {
                        $shops[$shop_id] = [
                            'shop_name' => $item['shop_name'],
                            'items' => [],
                            'subtotal' => 0
                        ];
                    }
                    $item_total = $item['price'] * $item['quantity'];
                    $shops[$shop_id]['items'][$id] = $item;
                    $shops[$shop_id]['subtotal'] += $item_total;
                    $total_subtotal += $item_total;
                }

                // Calculate delivery fees per shop
                foreach ($shops as $shop_id => &$shop) {
                    $shop['delivery_fee'] = $shop['subtotal'] < 5000 ? 250 : 0;
                    $total_delivery_fee += $shop['delivery_fee'];
                }
                unset($shop); // Break reference
                $total = $total_subtotal + $total_delivery_fee;

                // Display items grouped by shop
                foreach ($shops as $shop_id => $shop) {
                    echo "<div class='shop-section card-shadow p-4 rounded-lg bg-gray-50'>";
                    echo "<h3 class='text-lg font-semibold mb-4'>Shop: " . htmlspecialchars($shop['shop_name']) . "</h3>";
                    echo "<div class='space-y-4'>";
                    foreach ($shop['items'] as $id => $item) {
                        $item_total = $item['price'] * $item['quantity'];
                        echo "<div class='flex items-center justify-between flex-wrap gap-4'>";
                        echo "<div class='flex items-center'>";
                        echo "<img src='" . htmlspecialchars($item['image']) . "' alt='" . htmlspecialchars($item['name']) . "' class='product-image' onerror='handleImageError(this)' aria-label='Product image: " . htmlspecialchars($item['name']) . "'>";
                        echo "<div class='product-image-fallback'>No Image</div>";
                        echo "<div class='ml-4'>";
                        echo "<p class='font-semibold'>" . htmlspecialchars($item['name']) . "</p>";
                        if ($item['stock_type'] !== 'in_stock') {
                            echo "<p class='stock-status " . ($item['stock_type'] === 'low_stock' ? 'low-stock' : 'out-of-stock') . "'>";
                            echo $item['stock_type'] === 'low_stock' ? "Low Stock: {$item['available_quantity']} left" : "Out of Stock";
                            echo "</p>";
                        }
                        echo "</div>";
                        echo "</div>";
                        echo "<div class='flex items-center space-x-4'>";
                        echo "<div class='text-right'>";
                        if ($item['discount'] > 0) {
                            echo "<span class='original-price'>LKR " . htmlspecialchars(number_format($item['original_price'], 2)) . "</span>";
                            echo "<span class='discounted-price'>LKR " . htmlspecialchars(number_format($item['price'], 2)) . "</span>";
                        } else {
                            echo "<span>LKR " . htmlspecialchars(number_format($item['price'], 2)) . "</span>";
                        }
                        echo "<p>LKR " . htmlspecialchars(number_format($item_total, 2)) . "</p>";
                        echo "</div>";
                        echo "<div class='flex items-center space-x-2'>";
                        echo "<form action='cart.php' method='GET' class='inline-flex'>";
                        echo "<input type='hidden' name='id' value='$id'>";
                        echo "<input type='hidden' name='action' value='decrease'>";
                        echo "<button type='submit' class='action-btn' " . ($item['quantity'] <= 1 ? 'disabled' : '') . " aria-label='Decrease quantity of " . htmlspecialchars($item['name']) . "'>";
                        echo "<i class='fas fa-minus icon-text'></i>";
                        echo "</button>";
                        echo "</form>";
                        echo "<span class='px-2'>" . htmlspecialchars($item['quantity']) . "</span>";
                        echo "<form action='cart.php' method='GET' class='inline-flex'>";
                        echo "<input type='hidden' name='id' value='$id'>";
                        echo "<input type='hidden' name='action' value='increase'>";
                        echo "<button type='submit' class='action-btn' " . ($item['stock_type'] === 'low_stock' && $item['quantity'] >= $item['available_quantity'] ? 'disabled' : '') . " aria-label='Increase quantity of " . htmlspecialchars($item['name']) . "'>";
                        echo "<i class='fas fa-plus icon-text'></i>";
                        echo "</button>";
                        echo "</form>";
                        echo "<form action='cart.php' method='GET'>";
                        echo "<input type='hidden' name='id' value='$id'>";
                        echo "<input type='hidden' name='action' value='delete'>";
                        echo "<button type='submit' class='action-btn delete-btn' aria-label='Delete " . htmlspecialchars($item['name']) . " from cart'>";
                        echo "<i class='fas fa-trash icon-text'></i>";
                        echo "</button>";
                        echo "</form>";
                        echo "</div>";
                        echo "</div>";
                        echo "</div>";
                    }
                    echo "</div>";
                    echo "<div class='mt-4 text-right'>";
                    echo "<p class='font-bold'>Shop Subtotal: LKR " . htmlspecialchars(number_format($shop['subtotal'], 2)) . "</p>";
                    if ($shop['delivery_fee'] > 0) {
                        echo "<p class='font-bold'>Shop Delivery Fee: LKR " . htmlspecialchars(number_format($shop['delivery_fee'], 2)) . "</p>";
                    } else {
                        echo "<p class='success-message font-bold'>Free Delivery for this shop!</p>";
                    }
                    echo "</div>";
                    echo "</div>";
                }

                // Display cart totals
                echo "<div class='card-shadow p-4 mt-6 rounded-lg bg-gray-50 text-right'>";
                echo "<p class='font-bold text-lg'>Total Subtotal: LKR " . htmlspecialchars(number_format($total_subtotal, 2)) . "</p>";
                echo "<p class='font-bold text-lg'>Total Delivery Fee: LKR " . htmlspecialchars(number_format($total_delivery_fee, 2)) . "</p>";
                echo "<p class='font-bold text-xl'>Grand Total: LKR " . htmlspecialchars(number_format($total, 2)) . "</p>";
                if ($total_delivery_fee === 0) {
                    echo "<p class='success-message mt-2 font-bold'>Congratulations! You qualify for free delivery on all shops.</p>";
                }
                echo "</div>";

                // Checkout button
                echo "<div class='mt-6 text-center'>";
                echo "<a href='checkout.php' class='action-btn inline-block " . ($has_out_of_stock ? 'disabled-btn' : '') . "' " . ($has_out_of_stock ? 'onclick="return false;"' : '') . " aria-label='Proceed to checkout'>";
                echo "<i class='fas fa-paper-plane icon-text'></i> Proceed to Checkout</a>";
                if ($has_out_of_stock) {
                    echo "<p class='error-message mt-2'>Please remove out-of-stock items to proceed to checkout.</p>";
                }
                echo "</div>";
            }
            ?>
        </div>
    </section>

    
</body>
</html>
<?php
$conn->close();
?>