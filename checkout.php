<?php
session_start();
include 'db_connect.php';

// Redirect to login if user is not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?redirect=checkout.php");
    exit();
}

// Redirect to cart if cart is empty
if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit();
}

$error_message = '';
$districts = [
    'Ampara', 'Anuradhapura', 'Badulla', 'Batticaloa', 'Colombo',
    'Galle', 'Gampaha', 'Hambantota', 'Jaffna', 'Kalutara',
    'Kandy', 'Kegalle', 'Kilinochchi', 'Kurunegala', 'Mannar',
    'Matale', 'Matara', 'Moneragala', 'Mullaitivu', 'Nuwara Eliya',
    'Polonnaruwa', 'Puttalam', 'Ratnapura', 'Trincomalee', 'Vavuniya'
];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $user_id = (int)$_SESSION['user_id'];
    $name = trim($_POST['name']);
    $address = trim($_POST['address']);
    $phone = trim($_POST['phone']);
    $district = $_POST['district'];
    $payment_method = $_POST['payment_method'];

    // Validate inputs
    $valid_payment_methods = ['Cash on Delivery', 'Card Payment', 'Koko Payment'];
    if (!in_array($payment_method, $valid_payment_methods)) {
        $error_message = "Invalid payment method selected.";
    } elseif (!in_array($district, $districts)) {
        $error_message = "Invalid district selected.";
    } elseif (empty($name) || empty($address) || empty($phone)) {
        $error_message = "Please fill in all required fields.";
    } elseif (!preg_match('/^(?:\+94|0)[1-9]\d{8}$/', $phone)) {
        $error_message = "Please enter a valid Sri Lankan phone number (e.g., +94XXXXXXXXX or 0XXXXXXXXX).";
    }

    // Validate payment-specific fields
    $installment_months = $payment_method === 'Koko Payment' ? intval($_POST['installment_months'] ?? 0) : null;
    $koko_number = $payment_method === 'Koko Payment' ? trim($_POST['koko_number'] ?? '') : null;
    $card_number = $payment_method === 'Card Payment' ? trim($_POST['card_number'] ?? '') : null;
    if ($payment_method === 'Koko Payment') {
        if ($installment_months < 3 || $installment_months > 5) {
            $error_message = "Installment months must be between 3 and 5.";
        } elseif (empty($koko_number) || !preg_match('/^KOKO\d+$/', $koko_number)) {
            $error_message = "Please provide a valid Koko number (e.g., KOKO123456).";
        }
    }

    if ($payment_method === 'Card Payment') {
        $expiry_date = trim($_POST['expiry_date'] ?? '');
        $cvv = trim($_POST['cvv'] ?? '');
        if (empty($card_number) || !preg_match('/^\d{16}$/', $card_number)) {
            $error_message = "Please enter a valid 16-digit card number.";
        } elseif (empty($expiry_date) || strtotime($expiry_date) < time()) {
            $error_message = "Please enter a valid expiry date in the future.";
        } elseif (empty($cvv) || !preg_match('/^\d{3}$/', $cvv)) {
            $error_message = "Please enter a valid 3-digit CVV.";
        }
    }

    // Validate and prepare cart items
    $cart_items = [];
    $shop_subtotals = [];
    $total_subtotal = 0;
    foreach ($_SESSION['cart'] as $product_id => $cart_item) {
        $product_id = (int)$product_id;
        if ($product_id <= 0 || (int)$cart_item['quantity'] <= 0) {
            $error_message = "Invalid product or quantity in cart.";
            break;
        }

        // Validate product against database
        $stmt = $conn->prepare("SELECT p.name, p.price, p.image, p.shop_id, p.quantity, p.stock_type, p.discount, s.name AS shop_name 
                                FROM products p 
                                JOIN shops s ON p.shop_id = s.id 
                                WHERE p.id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $error_message = "Product ID $product_id not found.";
            break;
        }
        $product = $result->fetch_assoc();
        $stmt->close();

        // Check stock
        if ($product['stock_type'] === 'out_of_stock') {
            $error_message = "Product '{$product['name']}' is out of stock.";
            break;
        } elseif ($product['stock_type'] === 'low_stock' && $cart_item['quantity'] > $product['quantity']) {
            $error_message = "Product '{$product['name']}' has only {$product['quantity']} items left in stock.";
            break;
        }

        // Apply discount
        $price = $product['price'] - ($product['price'] * ($product['discount'] / 100));
        $item_subtotal = $price * $cart_item['quantity'];
        $shop_id = $product['shop_id'];
        $total_subtotal += $item_subtotal;
        $shop_subtotals[$shop_id] = ($shop_subtotals[$shop_id] ?? 0) + $item_subtotal;

        $cart_items[$product_id] = [
            'name' => $product['name'],
            'price' => $price,
            'image' => $product['image'],
            'quantity' => $cart_item['quantity'],
            'shop_id' => $product['shop_id'],
            'shop_name' => $product['shop_name'],
            'subtotal' => $item_subtotal
        ];
    }

    // Apply delivery fees per shop
    $shop_delivery_fees = [];
    $total_delivery_fee = 0;
    foreach ($shop_subtotals as $shop_id => $shop_subtotal) {
        $shop_delivery_fees[$shop_id] = $shop_subtotal < 5000 ? 250 : 0;
        $total_delivery_fee += $shop_delivery_fees[$shop_id];
    }
    $total = $total_subtotal + $total_delivery_fee;

    // Validate Koko Payment eligibility
    if ($payment_method === 'Koko Payment' && $total_subtotal <= 10000) {
        $error_message = "Koko Payment is only available for orders over LKR 10,000.";
    }

    // Process order if no errors
    if (empty($error_message)) {
        $order_date = date('Y-m-d H:i:s');
        $status = 'pending';
        $order_ids = [];
        $conn->begin_transaction();
        try {
            foreach ($cart_items as $product_id => $item) {
                $shop_id = $item['shop_id'];
                // Distribute shop's delivery fee across its items
                $shop_item_count = count(array_filter($cart_items, fn($i) => $i['shop_id'] === $shop_id));
                $item_delivery_fee = $shop_delivery_fees[$shop_id] / $shop_item_count;
                $item_total = $item['subtotal'] + $item_delivery_fee;

                $stmt = $conn->prepare("INSERT INTO orders (user_id, shop_id, product_id, name, address, phone, district, payment_method, subtotal, delivery_fee, total, product_name, quantity, order_date, status, installment_months, koko_number, card_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param(
                    "iiisssssdddsisssss",
                    $user_id,
                    $shop_id,
                    $product_id,
                    $name,
                    $address,
                    $phone,
                    $district,
                    $payment_method,
                    $item['subtotal'],
                    $item_delivery_fee,
                    $item_total,
                    $item['name'],
                    $item['quantity'],
                    $order_date,
                    $status,
                    $installment_months,
                    $koko_number,
                    $card_number
                );
                if (!$stmt->execute()) {
                    throw new Exception("Error saving order for product ID $product_id.");
                }
                $order_ids[] = $conn->insert_id;
                $stmt->close();
            }
            $conn->commit();

            // Clear cart
            unset($_SESSION['cart']);
            header("Location: order_confirmation.php?order_id=" . $order_ids[0]);
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $error_message = "Failed to process order. Please try again.";
            error_log("Order insertion failed: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - GlamGo</title>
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
        .input-field, .textarea-field, .select-field {
            border: 1px solid #d1d5db;
            border-radius: 0.375rem;
            padding: 0.75rem;
            width: 100%;
            transition: border-color 0.2s;
        }
        .input-field:focus, .textarea-field:focus, .select-field:focus {
            border-color: #ec4899;
            box-shadow: 0 0 0 2px rgba(236, 72, 153, 0.2);
            outline: none;
        }
        .error-border {
            border-color: #dc2626;
        }
        .submit-btn {
            background-color: #ec4899;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 0.375rem;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
            width: 100%;
        }
        .submit-btn:hover {
            background-color: #db2777;
        }
        .icon-text i {
            font-size: 1.1rem;
            color: white;
        }
        .radio-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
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
            .submit-btn {
                padding: 0.5rem 1rem;
            }
            .input-field, .textarea-field, .select-field {
                padding: 0.5rem;
            }
        }
    </style>
    <script>
        function togglePaymentFields() {
            const paymentMethod = document.querySelector('input[name="payment_method"]:checked')?.value;
            const cardFields = document.getElementById('card-fields');
            const kokoFields = document.getElementById('koko-fields');

            cardFields.classList.toggle('hidden', paymentMethod !== 'Card Payment');
            kokoFields.classList.toggle('hidden', paymentMethod !== 'Koko Payment');

            const cardInputs = cardFields.querySelectorAll('input');
            const kokoInputs = kokoFields.querySelectorAll('input, select');
            cardInputs.forEach(input => input.required = paymentMethod === 'Card Payment');
            kokoInputs.forEach(input => input.required = paymentMethod === 'Koko Payment');
        }

        function validateForm(event) {
            const form = event.target;
            const name = form.querySelector('input[name="name"]').value.trim();
            const address = form.querySelector('textarea[name="address"]').value.trim();
            const phone = form.querySelector('input[name="phone"]').value.trim();
            const district = form.querySelector('select[name="district"]').value;
            const paymentMethod = form.querySelector('input[name="payment_method"]:checked');
            let valid = true;

            // Reset error borders
            form.querySelectorAll('.input-field, .textarea-field, .select-field').forEach(field => {
                field.classList.remove('error-border');
            });

            // Validate required fields
            if (!name) {
                form.querySelector('input[name="name"]').classList.add('error-border');
                valid = false;
            }
            if (!address) {
                form.querySelector('textarea[name="address"]').classList.add('error-border');
                valid = false;
            }
            if (!phone) {
                form.querySelector('input[name="phone"]').classList.add('error-border');
                valid = false;
            }
            if (!district) {
                form.querySelector('select[name="district"]').classList.add('error-border');
                valid = false;
            }
            if (!paymentMethod) {
                alert('Please select a payment method.');
                valid = false;
            }

            if (!valid) {
                alert('Please fill in all required fields.');
                event.preventDefault();
                return false;
            }
            return true;
        }

        function handleImageError(img) {
            img.style.display = 'none';
            const fallback = img.nextElementSibling;
            if (fallback && fallback.classList.contains('product-image-fallback')) {
                fallback.style.display = 'flex';
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const radios = document.querySelectorAll('input[name="payment_method"]');
            togglePaymentFields();
            radios.forEach(radio => radio.addEventListener('change', togglePaymentFields));
            document.querySelector('form').addEventListener('submit', validateForm);
        });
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

    <section class="container mx-auto py-12">
        <h2 class="text-2xl font-bold mb-6 text-center fade-in" aria-label="Checkout">Checkout</h2>
        <div class="bg-white p-8 rounded-lg card-shadow max-w-3xl mx-auto fade-in">
            <?php if (!empty($error_message)): ?>
                <div class="error-message mb-6"><?php echo htmlspecialchars($error_message); ?></div>
            <?php endif; ?>

            <?php if (!empty($_SESSION['cart'])): ?>
                <h3 class="text-xl font-semibold mb-4">Order Summary</h3>
                <?php
                $shops = [];
                $total_subtotal = 0;
                foreach ($_SESSION['cart'] as $product_id => $cart_item) {
                    $product_id = (int)$product_id;
                    $stmt = $conn->prepare("SELECT p.name, p.price, p.image, p.shop_id, p.quantity, p.stock_type, p.discount, s.name AS shop_name 
                                            FROM products p 
                                            JOIN shops s ON p.shop_id = s.id 
                                            WHERE p.id = ?");
                    $stmt->bind_param("i", $product_id);
                    $stmt->execute();
                    $product = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if ($product) {
                        $price = $product['price'] - ($product['price'] * ($product['discount'] / 100));
                        $item_subtotal = $price * $cart_item['quantity'];
                        $shop_id = $product['shop_id'];
                        $total_subtotal += $item_subtotal;

                        if (!isset($shops[$shop_id])) {
                            $shops[$shop_id] = [
                                'shop_name' => $product['shop_name'],
                                'items' => [],
                                'subtotal' => 0
                            ];
                        }
                        $shops[$shop_id]['items'][] = [
                            'name' => $product['name'],
                            'image' => $product['image'],
                            'quantity' => $cart_item['quantity'],
                            'price' => $price,
                            'subtotal' => $item_subtotal
                        ];
                        $shops[$shop_id]['subtotal'] += $item_subtotal;
                    }
                }

                // Calculate delivery fees per shop
                $shop_delivery_fees = [];
                $total_delivery_fee = 0;
                foreach ($shops as $shop_id => &$shop) {
                    $shop['delivery_fee'] = $shop['subtotal'] < 5000 ? 250 : 0;
                    $shop_delivery_fees[$shop_id] = $shop['delivery_fee'];
                    $total_delivery_fee += $shop['delivery_fee'];
                }
                unset($shop);
                $total = $total_subtotal + $total_delivery_fee;
                ?>

                <?php foreach ($shops as $shop_id => $shop): ?>
                    <div class="card-shadow p-4 mb-6 rounded-lg bg-gray-50">
                        <h4 class="font-semibold text-lg mb-2">Shop: <?php echo htmlspecialchars($shop['shop_name']); ?></h4>
                        <div class="grid grid-cols-1 gap-4 mb-4">
                            <?php foreach ($shop['items'] as $item): ?>
                                <div class="flex items-center">
                                    <img src="<?php echo htmlspecialchars($item['image']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" class="product-image" onerror="handleImageError(this)">
                                    <div class="product-image-fallback">No Image</div>
                                    <div class="ml-4 flex-1">
                                        <p class="font-semibold"><?php echo htmlspecialchars($item['name']); ?></p>
                                        <p class="text-gray-600">Qty: <?php echo htmlspecialchars($item['quantity']); ?> x LKR <?php echo htmlspecialchars(number_format($item['price'], 2)); ?> = LKR <?php echo htmlspecialchars(number_format($item['subtotal'], 2)); ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="text-right">
                            <p class="font-bold">Shop Subtotal: LKR <?php echo htmlspecialchars(number_format($shop['subtotal'], 2)); ?></p>
                            <p class="font-bold">Shop Delivery Fee: LKR <?php echo htmlspecialchars(number_format($shop['delivery_fee'], 2)); ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="card-shadow p-4 mb-6 rounded-lg bg-gray-50 text-right">
                    <p class="font-bold text-lg">Total Subtotal: LKR <?php echo htmlspecialchars(number_format($total_subtotal, 2)); ?></p>
                    <p class="font-bold text-lg">Total Delivery Fee: LKR <?php echo htmlspecialchars(number_format($total_delivery_fee, 2)); ?></p>
                    <p class="font-bold text-xl">Grand Total: LKR <?php echo htmlspecialchars(number_format($total, 2)); ?></p>
                    <?php if ($total_delivery_fee === 0): ?>
                        <p class="success-message mt-2 font-bold">Congratulations! You qualify for free delivery on all shops.</p>
                    <?php endif; ?>
                </div>

                <form method="POST" action="" class="space-y-6">
                    <p class="text-red-600 font-bold text-center">Notice: We do not return any products. Therefore, please choose the product carefully.</p>
                    <h4 class="text-lg font-semibold mb-2">Delivery Details</h4>
                    <div class="space-y-4">
                        <div>
                            <label for="name" class="block text-gray-700 font-medium">Full Name</label>
                            <input type="text" name="name" id="name" class="input-field" required value="<?php echo htmlspecialchars($_SESSION['name'] ?? ''); ?>" aria-label="Full Name">
                        </div>
                        <div>
                            <label for="address" class="block text-gray-700 font-medium">Delivery Address</label>
                            <textarea name="address" id="address" class="textarea-field" required rows="4" aria-label="Delivery Address"></textarea>
                        </div>
                        <div>
                            <label for="phone" class="block text-gray-700 font-medium">Phone Number</label>
                            <input type="tel" name="phone" id="phone" class="input-field" required pattern="^(?:\+94|0)[1-9]\d{8}$" placeholder="+94XXXXXXXXX or 0XXXXXXXXX" aria-label="Phone Number">
                        </div>
                        <div>
                            <label for="district" class="block text-gray-700 font-medium">District</label>
                            <select name="district" id="district" class="select-field" required aria-label="District">
                                <option value="">Select District</option>
                                <?php foreach ($districts as $dist): ?>
                                    <option value="<?php echo htmlspecialchars($dist); ?>"><?php echo htmlspecialchars($dist); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <h4 class="text-lg font-semibold mb-2 mt-6">Payment Details</h4>
                    <div class="space-y-2">
                        <label class="block text-gray-700 font-medium">Payment Method</label>
                        <div class="space-y-2">
                            <label class="radio-label"><input type="radio" name="payment_method" value="Cash on Delivery" required> Cash on Delivery</label>
                            <label class="radio-label"><input type="radio" name="payment_method" value="Card Payment" required> Card Payment</label>
                            <?php if ($total_subtotal > 10000): ?>
                                <label class="radio-label"><input type="radio" name="payment_method" value="Koko Payment" required> Koko Payment (Installment Plan)</label>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div id="card-fields" class="hidden space-y-4">
                        <div>
                            <label for="card_number" class="block text-gray-700 font-medium">Card Number</label>
                            <input type="text" name="card_number" id="card_number" class="input-field" placeholder="1234 5678 9012 3456" pattern="\d{16}" aria-label="Card Number">
                        </div>
                        <div class="flex space-x-4">
                            <div class="w-1/2">
                                <label for="expiry_date" class="block text-gray-700 font-medium">Expiry Date</label>
                                <input type="month" name="expiry_date" id="expiry_date" class="input-field" aria-label="Expiry Date">
                            </div>
                            <div class="w-1/2">
                                <label for="cvv" class="block text-gray-700 font-medium">CVV</label>
                                <input type="text" name="cvv" id="cvv" class="input-field" placeholder="123" pattern="\d{3}" aria-label="CVV">
                            </div>
                        </div>
                        <p class="text-red-600 text-sm">Note: Card information is saved for payment processing.</p>
                    </div>
                    <div id="koko-fields" class="hidden space-y-4">
                        <div>
                            <label for="installment_months" class="block text-gray-700 font-medium">Installment Months</label>
                            <select name="installment_months" id="installment_months" class="select-field" aria-label="Installment Months">
                                <option value="3">3 Months</option>
                                <option value="4">4 Months</option>
                                <option value="5">5 Months</option>
                            </select>
                        </div>
                        <div>
                            <label for="koko_number" class="block text-gray-700 font-medium">Koko Number</label>
                            <input type="text" name="koko_number" id="koko_number" class="input-field" placeholder="KOKO123456" aria-label="Koko Number">
                        </div>
                    </div>
                    <button type="submit" class="submit-btn"><i class="fas fa-paper-plane icon-text"></i> Place Order</button>
                </form>
            <?php else: ?>
                <div class="card-shadow p-6 rounded-lg bg-gray-50 text-center">
                    <p class="text-gray-600">Your cart is empty. <a href="cart.php" class="text-pink-600 hover:underline">Go back to cart</a>.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

</body>
</html>