<?php
session_start();
include 'db_connect.php';

if (!isset($_GET['order_id']) || !is_numeric($_GET['order_id'])) {
    die("Invalid order ID.");
}

$order_id = intval($_GET['order_id']);

// Fetch the reference order to get user_id and order_date
$stmt = $conn->prepare("SELECT user_id, order_date, name, address, phone, district, payment_method, 
                               installment_months, koko_number, status 
                        FROM orders WHERE id = ?");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Order not found.");
}

$reference_order = $result->fetch_assoc();
$stmt->close();

// Fetch all orders in the same checkout session (within 1 minute of order_date)
$order_date = $reference_order['order_date'];
$user_id = $reference_order['user_id'];
$start_time = date('Y-m-d H:i:s', strtotime($order_date . ' -1 minute'));
$end_time = date('Y-m-d H:i:s', strtotime($order_date . ' +1 minute'));

$stmt = $conn->prepare("SELECT o.id, o.shop_id, o.product_id, o.product_name, o.quantity, o.subtotal, 
                               o.delivery_fee, o.total, p.image, p.price, s.name AS shop_name
                        FROM orders o
                        JOIN products p ON o.product_id = p.id
                        JOIN shops s ON o.shop_id = s.id
                        WHERE o.user_id = ? AND o.order_date BETWEEN ? AND ?
                        ORDER BY o.shop_id, o.product_name");
$stmt->bind_param("iss", $user_id, $start_time, $end_time);
$stmt->execute();
$result = $stmt->get_result();
$orders = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Calculate total subtotal, delivery fee, and grand total
$total_subtotal = 0;
$total_delivery_fee = 0;
$total = 0;
foreach ($orders as $order) {
    $total_subtotal += $order['subtotal'];
    $total_delivery_fee += $order['delivery_fee'];
    $total += $order['total'];
}

// Group orders by shop
$orders_by_shop = [];
foreach ($orders as $order) {
    $shop_id = $order['shop_id'];
    if (!isset($orders_by_shop[$shop_id])) {
        $orders_by_shop[$shop_id] = [
            'shop_name' => $order['shop_name'],
            'items' => []
        ];
    }
    $orders_by_shop[$shop_id]['items'][] = $order;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
        .confirmation-card {
            background: #fff;
            border-radius: 0.375rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            max-width: 4xl;
            margin: 0 auto;
        }
        .shop-section {
            background: #f9fafb;
            border-radius: 0.375rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        .product-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 0.375rem;
            margin-right: 1rem;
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
            margin-right: 1rem;
        }
        .action-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            justify-content: center;
        }
        .action-btn {
            background-color: #ec4899;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 0.375rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
        }
        .action-btn:hover {
            background-color: #db2777;
        }
        .icon-text i {
            font-size: 1.1rem;
            color: white;
        }
        .order-details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .order-details-grid p {
            margin: 0;
        }
        .totals-section {
            background: #f3f4f6;
            padding: 1rem;
            border-radius: 0.375rem;
            text-align: right;
        }
        footer {
            background-color: #ec4899;
            color: white;
            padding: 1.5rem;
            text-align: center;
            margin-top: 2rem;
        }
        @media (max-width: 640px) {
            .confirmation-card {
                padding: 1rem;
            }
            .shop-section {
                padding: 1rem;
            }
            .product-image, .product-image-fallback {
                width: 60px;
                height: 60px;
            }
            .action-btn {
                padding: 0.5rem 1rem;
                width: 100%;
                justify-content: center;
            }
            .order-details-grid {
                grid-template-columns: 1fr;
            }
            .totals-section {
                text-align: left;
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
                   
                <?php endif; ?>
              
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Order Confirmation</h2>
        <div class="confirmation-card">
            <h3 class="text-xl font-semibold mb-4 text-center">Thank You for Your Order!</h3>
            <p class="mb-4 text-center">Your order has been successfully placed! Order IDs: 
                <strong><?php echo htmlspecialchars(implode(', ', array_column($orders, 'id'))); ?></strong>
            </p>

            <div class="order-details-grid">
                <div>
                    <h4 class="font-semibold mb-2">Customer Details:</h4>
                    <p><strong>Name:</strong> <?php echo htmlspecialchars($reference_order['name']); ?></p>
                    <p><strong>Address:</strong> <?php echo htmlspecialchars($reference_order['address']); ?></p>
                    <p><strong>Phone:</strong> <?php echo htmlspecialchars($reference_order['phone']); ?></p>
                    <p><strong>District:</strong> <?php echo htmlspecialchars($reference_order['district']); ?></p>
                </div>
                <div>
                    <h4 class="font-semibold mb-2">Order Details:</h4>
                    <p><strong>Payment Method:</strong> <?php echo htmlspecialchars($reference_order['payment_method']); ?></p>
                    <?php if ($reference_order['payment_method'] === 'Koko Payment'): ?>
                        <p><strong>Installment Months:</strong> <?php echo htmlspecialchars($reference_order['installment_months']); ?></p>
                        <p><strong>Koko Number:</strong> <?php echo htmlspecialchars($reference_order['koko_number']); ?></p>
                    <?php endif; ?>
                    <p><strong>Order Date:</strong> <?php echo htmlspecialchars($reference_order['order_date']); ?></p>
                    <p><strong>Status:</strong> <?php echo htmlspecialchars($reference_order['status']); ?></p>
                </div>
            </div>

            <div class="totals-section">
                <p class="font-bold">Subtotal: LKR <?php echo htmlspecialchars(number_format($total_subtotal, 2)); ?></p>
                <p class="font-bold">Delivery Fee: LKR <?php echo htmlspecialchars(number_format($total_delivery_fee, 2)); ?></p>
                <p class="font-bold text-lg">Total: LKR <?php echo htmlspecialchars(number_format($total, 2)); ?></p>
            </div>

            <div class="mt-6">
                <h4 class="font-semibold mb-2">Order Items:</h4>
                <?php foreach ($orders_by_shop as $shop): ?>
                    <div class="shop-section">
                        <h5 class="font-semibold text-lg mb-2">Shop: <?php echo htmlspecialchars($shop['shop_name']); ?></h5>
                        <?php foreach ($shop['items'] as $item): ?>
                            <div class="flex items-center mb-4">
                                <?php if (!empty($item['image'])): ?>
                                    <img src="<?php echo htmlspecialchars($item['image']); ?>" alt="<?php echo htmlspecialchars($item['product_name']); ?>" class="product-image" onerror="handleImageError(this)">
                                    <div class="product-image-fallback">No Image</div>
                                <?php else: ?>
                                    <div class="product-image-fallback" style="display: flex;">No Image</div>
                                <?php endif; ?>
                                <div>
                                    <p class="font-semibold"><?php echo htmlspecialchars($item['product_name']); ?></p>
                                    <p>Quantity: <?php echo htmlspecialchars($item['quantity']); ?></p>
                                    <p>Price per Unit: LKR <?php echo htmlspecialchars(number_format($item['price'], 2)); ?></p>
                                    <p>Subtotal: LKR <?php echo htmlspecialchars(number_format($item['subtotal'], 2)); ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

         <p class="mb-6 text-center" style="color: #0000FF;">We will deliver your order within 2-3 working days.</p>

            <div class="action-buttons">
                <a href="user_home_pg.php" class="action-btn"><i class="fas fa-shopping-cart icon-text"></i> Continue Shopping</a>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="order_history.php" class="action-btn"><i class="fas fa-history icon-text"></i> View Order History</a>
                <?php endif; ?>
            </div>
        </div>
    </section>

</body>
</html>
<?php
$conn->close();
?>