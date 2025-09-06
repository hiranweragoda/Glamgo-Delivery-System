<?php
session_start();
include 'db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$success_message = '';

// Handle address and district update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_address']) && isset($_POST['order_id']) && isset($_POST['new_address']) && isset($_POST['new_district'])) {
    $order_id = $_POST['order_id'];
    $new_address = trim($_POST['new_address']);
    $new_district = $_POST['new_district'];
    
    if (empty($new_address) || empty($new_district)) {
        $success_message = '<p class="text-red-600 text-center">Address and district are required.</p>';
    } else {
        $stmt = $conn->prepare("UPDATE orders SET address = ?, district = ? WHERE id = ? AND user_id = ? AND status = 'pending'");
        $stmt->bind_param("ssii", $new_address, $new_district, $order_id, $user_id);
        if ($stmt->execute()) {
            $success_message = '<p class="text-green-600 text-center">Address updated successfully!</p>';
        } else {
            $success_message = '<p class="text-red-600 text-center">Failed to update address.</p>';
        }
        $stmt->close();
    }
}

// Handle order deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order']) && isset($_POST['order_id']) && isset($_POST['cancel_reason'])) {
    $order_id = $_POST['order_id'];
    $cancel_reason = trim($_POST['cancel_reason']);

    // Begin transaction to ensure data consistency
    $conn->begin_transaction();

    try {
        // Fetch order details before deletion
        $stmt = $conn->prepare("
            SELECT product_id, product_name, quantity, subtotal, total, address, district, phone, 
                   payment_method, installment_months, koko_number, order_date, status, card_number 
            FROM orders 
            WHERE id = ? AND user_id = ? AND status = 'pending'
        ");
        $stmt->bind_param("ii", $order_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $order = $result->fetch_assoc();
        $stmt->close();

        if ($order) {
            // Insert into canceled_orders table with cancellation reason
            $stmt = $conn->prepare("
                INSERT INTO canceled_orders (order_id, user_id, product_id, product_name, quantity, subtotal, total, 
                                            address, district, phone, payment_method, installment_months, 
                                            koko_number, order_date, status, canceled_at, card_number, cancel_reason)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)
            ");
            $stmt->bind_param(
                "iiisiddssssisssss",
                $order_id,
                $user_id,
                $order['product_id'],
                $order['product_name'],
                $order['quantity'],
                $order['subtotal'],
                $order['total'],
                $order['address'],
                $order['district'],
                $order['phone'],
                $order['payment_method'],
                $order['installment_months'],
                $order['koko_number'],
                $order['order_date'],
                $order['status'],
                $order['card_number'],
                $cancel_reason
            );
            $stmt->execute();
            $stmt->close();

            // Delete from orders table
            $stmt = $conn->prepare("DELETE FROM orders WHERE id = ? AND user_id = ? AND status = 'pending'");
            $stmt->bind_param("ii", $order_id, $user_id);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $success_message = '<p class="text-green-600 text-center">Order canceled successfully!</p>';
        } else {
            $conn->rollback();
            $success_message = '<p class="text-red-600 text-center">Order not found or cannot be canceled.</p>';
        }
    } catch (Exception $e) {
        $conn->rollback();
        $success_message = '<p class="text-red-600 text-center">Failed to cancel order: ' . htmlspecialchars($e->getMessage()) . '</p>';
    }
}

// Fetch all orders for the logged-in user with product details
$stmt = $conn->prepare("
    SELECT o.*, p.name AS product_name_from_products, p.image AS product_image
    FROM orders o
    LEFT JOIN products p ON o.product_id = p.id
    WHERE o.user_id = ?
    ORDER BY o.order_date DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$orders = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order History - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
        .order-card {
            background: #fff;
            border-radius: 0.375rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            transition: transform 0.2s;
        }
        .order-card:hover {
            transform: translateY(-2px);
        }
        .product-image {
            width: 64px;
            height: 64px;
            object-fit: cover;
            border-radius: 0.375rem;
            margin-right: 1rem;
        }
        .product-image-fallback {
            width: 64px;
            height: 64px;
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
            gap: 0.75rem;
            align-items: center;
            flex-wrap: wrap;
        }
        .error-border {
            border-color: #ef4444;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background-color: white;
            padding: 1.5rem;
            border-radius: 0.375rem;
            width: 90%;
            max-width: 400px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .modal-close {
            float: right;
            font-size: 1.25rem;
            cursor: pointer;
            color: #374151;
            transition: color 0.2s;
        }
        .modal-close:hover {
            color: #ec4899;
        }
        .update-btn {
            background-color: #ec4899;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
        }
        .update-btn:hover {
            background-color: #db2777;
        }
        .cancel-btn {
            background-color: #dc2626;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
        }
        .cancel-btn:hover {
            background-color: #b91c1c;
        }
        .details-link {
            color: #ec4899;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.2s;
        }
        .details-link:hover {
            color: #db2777;
            text-decoration: underline;
        }
        .icon-text i {
            font-size: 1.1rem;
            color: #ec4899;
        }
        .cancel-btn i, .modal-content button i {
            color: white;
            font-size: 1.1rem;
        }
        .modal-content button {
            background-color: #dc2626;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            transition: background-color 0.2s;
        }
        .modal-content button:hover {
            background-color: #b91c1c;
        }
        @media (max-width: 640px) {
            .order-card {
                padding: 1rem;
            }
            .product-image, .product-image-fallback {
                width: 48px;
                height: 48px;
            }
            .action-buttons {
                flex-direction: column;
                align-items: flex-start;
            }
            .update-btn, .cancel-btn {
                padding: 0.5rem;
                width: 100%;
                justify-content: center;
            }
            .modal-content {
                padding: 1rem;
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

        function validateAddressForm(form) {
            const address = form.querySelector('input[name="new_address"]').value.trim();
            const district = form.querySelector('select[name="new_district"]').value;
            const addressInput = form.querySelector('input[name="new_address"]');
            const districtSelect = form.querySelector('select[name="new_district"]');
            let valid = true;

            if (!address) {
                addressInput.classList.add('error-border');
                valid = false;
            } else {
                addressInput.classList.remove('error-border');
            }

            if (!district) {
                districtSelect.classList.add('error-border');
                valid = false;
            } else {
                districtSelect.classList.remove('error-border');
            }

            if (!valid) {
                alert('Please fill in both address and district fields.');
            }

            return valid;
        }

        function showCancelModal(orderId) {
            const modal = document.getElementById('cancelModal');
            const form = document.getElementById('cancelForm');
            if (form) {
                form.querySelector('input[name="order_id"]').value = orderId;
            }
            modal.style.display = 'flex';
            return false;
        }

        function closeModal() {
            const modal = document.getElementById('cancelModal');
            modal.style.display = 'none';
        }

        function submitCancelForm(form) {
            const cancelReason = form.querySelector('select[name="cancel_reason"]').value;
            if (!cancelReason) {
                alert('Please select a cancellation reason.');
                return false;
            }
            form.submit();
            return true;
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
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Order History</h2>
        <?php if ($success_message): ?>
            <div class="bg-white p-4 rounded shadow max-w-4xl mx-auto mb-6">
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        <div class="max-w-4xl mx-auto">
            <?php if (empty($orders)): ?>
                <div class="bg-white p-6 rounded shadow text-center">
                    <p class="text-gray-600">You have no orders yet. <a href="index.php" class="text-pink-600 hover:underline">Start shopping now!</a></p>
                </div>
            <?php else: ?>
                <?php foreach ($orders as $order): ?>
                    <div class="order-card">
                        <div class="flex justify-between items-center mb-4">
                            <div>
                                <h3 class="text-lg font-semibold">Order ID: <?php echo htmlspecialchars($order['id']); ?></h3>
                                <p class="text-gray-600 text-sm">Placed on: <?php echo htmlspecialchars($order['order_date']); ?></p>
                            </div>
                            <div class="text-right">
                                <p class="font-bold">Total: LKR <?php echo htmlspecialchars(number_format($order['total'], 2)); ?></p>
                                <p class="text-gray-600 text-sm">Status: <?php echo htmlspecialchars($order['status']); ?></p>
                            </div>
                        </div>
                        <div class="mb-4">
                            <p><strong>Payment Method:</strong> <?php echo htmlspecialchars($order['payment_method']); ?></p>
                            <?php if ($order['payment_method'] === 'Koko Payment'): ?>
                                <p><strong>Installment Months:</strong> <?php echo htmlspecialchars($order['installment_months']); ?></p>
                                <p><strong>Koko Number:</strong> <?php echo htmlspecialchars($order['koko_number']); ?></p>
                            <?php endif; ?>
                            <?php if ($order['status'] === 'pending'): ?>
                                <form method="POST" action="" class="mt-4" onsubmit="return validateAddressForm(this);">
                                    <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['id']); ?>">
                                    <label for="new_address_<?php echo $order['id']; ?>" class="block text-sm font-medium text-gray-700">Delivery Address:</label>
                                    <input type="text" id="new_address_<?php echo $order['id']; ?>" name="new_address" value="<?php echo htmlspecialchars($order['address']); ?>" class="mt-1 p-2 border rounded w-full mb-2 focus:outline-none focus:ring-2 focus:ring-pink-600">
                                    <label for="new_district_<?php echo $order['id']; ?>" class="block text-sm font-medium text-gray-700">District:</label>
                                    <select id="new_district_<?php echo $order['id']; ?>" name="new_district" class="mt-1 p-2 border rounded w-full mb-2 focus:outline-none focus:ring-2 focus:ring-pink-600">
                                        <option value="" disabled <?php echo empty($order['district']) ? 'selected' : ''; ?>>Select District</option>
                                        <option value="Ampara" <?php echo htmlspecialchars($order['district']) === 'Ampara' ? 'selected' : ''; ?>>Ampara</option>
                                        <option value="Anuradhapura" <?php echo htmlspecialchars($order['district']) === 'Anuradhapura' ? 'selected' : ''; ?>>Anuradhapura</option>
                                        <option value="Badulla" <?php echo htmlspecialchars($order['district']) === 'Badulla' ? 'selected' : ''; ?>>Badulla</option>
                                        <option value="Batticaloa" <?php echo htmlspecialchars($order['district']) === 'Batticaloa' ? 'selected' : ''; ?>>Batticaloa</option>
                                        <option value="Colombo" <?php echo htmlspecialchars($order['district']) === 'Colombo' ? 'selected' : ''; ?>>Colombo</option>
                                        <option value="Galle" <?php echo htmlspecialchars($order['district']) === 'Galle' ? 'selected' : ''; ?>>Galle</option>
                                        <option value="Gampaha" <?php echo htmlspecialchars($order['district']) === 'Gampaha' ? 'selected' : ''; ?>>Gampaha</option>
                                        <option value="Hambantota" <?php echo htmlspecialchars($order['district']) === 'Hambantota' ? 'selected' : ''; ?>>Hambantota</option>
                                        <option value="Jaffna" <?php echo htmlspecialchars($order['district']) === 'Jaffna' ? 'selected' : ''; ?>>Jaffna</option>
                                        <option value="Kalutara" <?php echo htmlspecialchars($order['district']) === 'Kalutara' ? 'selected' : ''; ?>>Kalutara</option>
                                        <option value="Kandy" <?php echo htmlspecialchars($order['district']) === 'Kandy' ? 'selected' : ''; ?>>Kandy</option>
                                        <option value="Kegalle" <?php echo htmlspecialchars($order['district']) === 'Kegalle' ? 'selected' : ''; ?>>Kegalle</option>
                                        <option value="Kilinochchi" <?php echo htmlspecialchars($order['district']) === 'Kilinochchi' ? 'selected' : ''; ?>>Kilinochchi</option>
                                        <option value="Kurunegala" <?php echo htmlspecialchars($order['district']) === 'Kurunegala' ? 'selected' : ''; ?>>Kurunegala</option>
                                        <option value="Mannar" <?php echo htmlspecialchars($order['district']) === 'Mannar' ? 'selected' : ''; ?>>Mannar</option>
                                        <option value="Matale" <?php echo htmlspecialchars($order['district']) === 'Matale' ? 'selected' : ''; ?>>Matale</option>
                                        <option value="Matara" <?php echo htmlspecialchars($order['district']) === 'Matara' ? 'selected' : ''; ?>>Matara</option>
                                        <option value="Moneragala" <?php echo htmlspecialchars($order['district']) === 'Moneragala' ? 'selected' : ''; ?>>Moneragala</option>
                                        <option value="Mullaitivu" <?php echo htmlspecialchars($order['district']) === 'Mullaitivu' ? 'selected' : ''; ?>>Mullaitivu</option>
                                        <option value="Nuwara Eliya" <?php echo htmlspecialchars($order['district']) === 'Nuwara Eliya' ? 'selected' : ''; ?>>Nuwara Eliya</option>
                                        <option value="Polonnaruwa" <?php echo htmlspecialchars($order['district']) === 'Polonnaruwa' ? 'selected' : ''; ?>>Polonnaruwa</option>
                                        <option value="Puttalam" <?php echo htmlspecialchars($order['district']) === 'Puttalam' ? 'selected' : ''; ?>>Puttalam</option>
                                        <option value="Ratnapura" <?php echo htmlspecialchars($order['district']) === 'Ratnapura' ? 'selected' : ''; ?>>Ratnapura</option>
                                        <option value="Trincomalee" <?php echo htmlspecialchars($order['district']) === 'Trincomalee' ? 'selected' : ''; ?>>Trincomalee</option>
                                        <option value="Vavuniya" <?php echo htmlspecialchars($order['district']) === 'Vavuniya' ? 'selected' : ''; ?>>Vavuniya</option>
                                    </select>
                                    <div class="action-buttons">
                                        <button type="submit" name="update_address" class="update-btn"><i class="fas fa-edit icon-text"></i> Update Address</button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <p><strong>Delivery Address:</strong> <?php echo htmlspecialchars($order['address']); ?>, <?php echo htmlspecialchars($order['district']); ?></p>
                                <p><strong>Phone:</strong> <?php echo htmlspecialchars($order['phone']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="mb-4">
                            <h4 class="font-semibold">Items:</h4>
                            <div class="flex items-center mb-2">
                                <?php
                                // Use product_name from orders table, fallback to products table if needed
                                $product_name = !empty($order['product_name']) ? $order['product_name'] : ($order['product_name_from_products'] ?? 'Unknown Product');
                                $product_image = $order['product_image'] ?? '';
                                ?>
                                <?php if (!empty($product_image)): ?>
                                    <img src="<?php echo htmlspecialchars($product_image); ?>" alt="<?php echo htmlspecialchars($product_name); ?>" class="product-image" onerror="handleImageError(this)">
                                    <div class="product-image-fallback">No Image</div>
                                <?php else: ?>
                                    <div class="product-image-fallback" style="display: flex;">No Image</div>
                                <?php endif; ?>
                                <div>
                                    <p class="font-semibold"><?php echo htmlspecialchars($product_name); ?></p>
                                    <p>Qty: <?php echo htmlspecialchars($order['quantity']); ?> x LKR <?php echo htmlspecialchars(number_format($order['subtotal'] / $order['quantity'], 2)); ?> = LKR <?php echo htmlspecialchars(number_format($order['subtotal'], 2)); ?></p>
                                </div>
                            </div>
                        </div>
                        <div class="action-buttons">
                            <?php if ($order['status'] === 'pending'): ?>
                                <button type="button" onclick="showCancelModal(<?php echo $order['id']; ?>)" class="cancel-btn"><i class="fas fa-trash icon-text"></i> Cancel Order</button>
                            <?php endif; ?>
                            <a href="order_confirmation.php?order_id=<?php echo htmlspecialchars($order['id']); ?>" class="details-link"><i class="fas fa-info-circle icon-text"></i> View Full Details</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- Cancellation Modal -->
    <div id="cancelModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal()"><i class="fas fa-times"></i></span>
            <h3 class="text-lg font-semibold mb-4">Cancel Order</h3>
            <form id="cancelForm" method="POST" action="" onsubmit="return submitCancelForm(this);">
                <input type="hidden" name="order_id" value="">
                <div class="mb-4">
                    <label for="cancel_reason" class="block text-sm font-medium text-gray-700">Reason for Cancellation:</label>
                    <select id="cancel_reason" name="cancel_reason" class="mt-1 p-2 border rounded w-full focus:outline-none focus:ring-2 focus:ring-pink-600">
                        <option value="" disabled selected>Select a reason</option>
                        <option value="Ordered by Mistake">Ordered by Mistake</option>
                        <option value="Found a Better Price Elsewhere">Found a Better Price Elsewhere</option>
                        <option value="Change of Mind">Change of Mind</option>
                        <option value="Shipping Time Too Long">Shipping Time Too Long</option>
                        <option value="Wrong Product or Address Selected">Wrong Product or Address Selected</option>
                    </select>
                </div>
                <button type="submit" name="delete_order"><i class="fas fa-trash icon-text"></i> Confirm Cancellation</button>
            </form>
        </div>
    </div>
</body>
</html>
<?php
$conn->close();
?>