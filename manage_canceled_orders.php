<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';
$notes = ''; // Initialize $notes to avoid undefined variable notice
$order_search = isset($_GET['order_search']) ? trim($_GET['order_search']) : '';

// Handle delete request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order']) && isset($_POST['canceled_order_id'])) {
    $canceled_order_id = $_POST['canceled_order_id'];

    try {
        $conn->begin_transaction();

        // Delete from canceled_orders
        $stmt = $conn->prepare("DELETE FROM canceled_orders WHERE id = ?");
        if ($stmt === false) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("i", $canceled_order_id);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        $success_message = 'Canceled order deleted successfully!';
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = 'Failed to delete canceled order: ' . htmlspecialchars($e->getMessage());
    }
    // Redirect to preserve search term
    header("Location: manage_canceled_orders.php" . ($order_search ? "?order_search=" . urlencode($order_search) : ""));
    exit();
}

// Handle refund request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['refund_order']) && isset($_POST['canceled_order_id'])) {
    $canceled_order_id = $_POST['canceled_order_id'];
    $user_credit_card_number = trim($_POST['user_credit_card_number'] ?? '');
    $admin_credit_card_number = trim($_POST['admin_credit_card_number'] ?? '');
    $admin_card_expiry = trim($_POST['admin_card_expiry'] ?? '');
    $admin_card_cvv = trim($_POST['admin_card_cvv'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if (empty($user_credit_card_number) || empty($admin_credit_card_number) || empty($admin_card_expiry) || empty($admin_card_cvv)) {
        $error_message = 'All credit card fields (number, expiry, CVV) are required for refund.';
    } else {
        // Basic credit card number validation
        $user_credit_card_number = preg_replace('/\s+|-/', '', $user_credit_card_number);
        $admin_credit_card_number = preg_replace('/\s+|-/', '', $admin_credit_card_number);
        // Validate expiry date format (MM/YY)
        if (!preg_match('/^(0[1-9]|1[0-2])\/[0-9]{2}$/', $admin_card_expiry)) {
            $error_message = 'Invalid admin card expiry date format (use MM/YY).';
        } 
        // Validate CVV (3-4 digits)
        elseif (!preg_match('/^\d{3,4}$/', $admin_card_cvv)) {
            $error_message = 'Invalid admin card CVV (must be 3-4 digits).';
        } 
        // Validate credit card number format
        elseif (!preg_match('/^\d{13,19}$/', $user_credit_card_number) || !preg_match('/^\d{13,19}$/', $admin_credit_card_number)) {
            $error_message = 'Invalid credit card number format for user or admin.';
        } else {
            try {
                $conn->begin_transaction();

                // Fetch order details from canceled_orders
                $stmt = $conn->prepare("
                    SELECT co.order_id, co.user_id, co.total, co.payment_method, co.card_number 
                    FROM canceled_orders co 
                    LEFT JOIN refunds r ON co.order_id = r.order_id 
                    WHERE co.id = ? AND r.id IS NULL
                ");
                if ($stmt === false) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                $stmt->bind_param("i", $canceled_order_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $order = $result->fetch_assoc();
                $stmt->close();

                if ($order) {
                    // Validate the provided user credit card matches the original (if intended)
                    if ($order['payment_method'] === 'Card Payment' && $order['card_number'] && $order['card_number'] !== $user_credit_card_number) {
                        $error_message = 'User refund credit card must match the original payment card.';
                        $conn->rollback();
                    } else {
                        // Insert into refunds table
                        $stmt = $conn->prepare("
                            INSERT INTO refunds (order_id, user_id, amount, status, notes, processed_at)
                            VALUES (?, ?, ?, 'successful', ?, NOW())
                        ");
                        if ($stmt === false) {
                            throw new Exception("Prepare failed: " . $conn->error);
                        }
                        $stmt->bind_param("iids", $order['order_id'], $order['user_id'], $order['total'], $notes);
                        $stmt->execute();
                        $stmt->close();

                        // Update canceled_orders to mark as refunded
                        $stmt = $conn->prepare("UPDATE canceled_orders SET status = 'refunded' WHERE id = ?");
                        if ($stmt === false) {
                            throw new Exception("Prepare failed: " . $conn->error);
                        }
                        $stmt->bind_param("i", $canceled_order_id);
                        $stmt->execute();
                        $stmt->close();

                        $conn->commit();
                        $success_message = 'Refund processed successfully!';
                    }
                } else {
                    $conn->rollback();
                    $error_message = 'Order not found or already refunded.';
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error_message = 'Failed to process refund: ' . htmlspecialchars($e->getMessage());
            }
        }
    }
    // Redirect to preserve search term
    header("Location: manage_canceled_orders.php" . ($order_search ? "?order_search=" . urlencode($order_search) : ""));
    exit();
}

// Fetch canceled orders with search filter
$sql = "
    SELECT co.id, co.order_id, co.user_id, co.product_id, co.product_name, co.quantity, 
           co.subtotal, co.total, co.address, co.district, co.phone, co.payment_method, 
           co.installment_months, co.koko_number, co.order_date, co.status, co.canceled_at, 
           co.card_number, co.cancel_reason, u.name AS user_name
    FROM canceled_orders co
    JOIN users u ON co.user_id = u.id
";
if (!empty($order_search)) {
    $sql .= " WHERE co.order_id LIKE ? OR u.name LIKE ? OR co.product_name LIKE ? OR co.cancel_reason LIKE ?";
}
$sql .= " ORDER BY co.canceled_at DESC";
$stmt = $conn->prepare($sql);
if ($stmt === false) {
    die("Prepare failed: " . $conn->error);
}
if (!empty($order_search)) {
    $search_term = "%" . $order_search . "%";
    $stmt->bind_param("ssss", $search_term, $search_term, $search_term, $search_term);
}
$stmt->execute();
$result = $stmt->get_result();
$canceled_orders = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Canceled Orders - GlamGo Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f3f4f6;
        }
        .nav-gradient {
            background: linear-gradient(to right, #ec4899, #f472b6);
        }
        .nav-title {
            color: white;
            font-size: 1.875rem;
            font-weight: 700;
            letter-spacing: -0.025em;
        }
        .nav-link {
            transition: color 0.3s ease;
        }
        .nav-link:hover {
            color: #f472b6;
        }
        .card-shadow {
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }
        @keyframes fadeIn {
            0% { opacity: 0; transform: translateY(10px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .alert-success {
            background-color: #d1fae5;
            border-left: 4px solid #10b981;
            color: #065f46;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            text-align: center;
        }
        .alert-error {
            background-color: #fee2e2;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            text-align: center;
        }
        .action-button-delete {
            background-color: #ef4444;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-delete:hover {
            background-color: #dc2626;
            transform: translateY(-2px);
        }
        .action-button-refund {
            background-color: #22c55e;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-refund:hover {
            background-color: #16a34a;
            transform: translateY(-2px);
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
        .form-input.error-border {
            border-color: #ef4444;
        }
        .action-form {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
            overflow-x: auto;
        }
        .table-header {
            background: #f9fafb;
            color: #1f2937;
            font-weight: 600;
        }
        .table-header th {
            padding: 1rem;
        }
        .table-header th:first-child {
            border-top-left-radius: 8px;
            border-bottom-left-radius: 8px;
        }
        .table-header th:last-child {
            border-top-right-radius: 8px;
            border-bottom-right-radius: 8px;
        }
        .table-body td {
            padding: 1rem;
        }
        .table-row-hover:hover {
            background-color: #f9fafb;
        }
        .action-column {
            min-width: 300px;
            padding: 0.5rem;
        }
        .footer {
            background: linear-gradient(to right, #ec4899, #f472b6);
            color: white;
            padding: 1rem;
            text-align: center;
            margin-top: 2.5rem;
        }
    </style>
</head>
<body>
    <nav class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 shadow-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="nav-title">GlamGo Admin Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="admin.php" class="nav-link text-lg font-medium hover:text-pink-200">Home</a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Canceled Orders</h2>
        <?php if ($success_message): ?>
            <div class="alert-success fade-in"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert-error fade-in"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>
        <div class="table-container fade-in">
            <h3 class="text-xl font-semibold text-gray-800 mb-4">Search Canceled Orders</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="order_search" class="form-input" value="<?php echo htmlspecialchars($order_search); ?>" placeholder="Search by Order ID, User Name, Product Name, or Cancel Reason...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <?php if (empty($canceled_orders)): ?>
                <p class="text-center text-gray-600">No canceled orders found.</p>
            <?php else: ?>
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Canceled ID</th>
                            <th>Order ID</th>
                            <th>User</th>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th>Quantity</th>
                            <th>Subtotal (LKR)</th>
                            <th>Total (LKR)</th>
                            <th>Address</th>
                            <th>District</th>
                            <th>Phone</th>
                            <th>Payment Method</th>
                            <th>Installment Months</th>
                            <th>Koko Number</th>
                            <th>Card Number</th>
                            <th>Order Date</th>
                            <th>Status</th>
                            <th>Canceled At</th>
                            <th>Cancel Reason</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php foreach ($canceled_orders as $order): ?>
                            <tr class="table-row-hover">
                                <td><?php echo htmlspecialchars($order['id']); ?></td>
                                <td><?php echo htmlspecialchars($order['order_id']); ?></td>
                                <td><?php echo htmlspecialchars($order['user_name']); ?></td>
                                <td><?php echo htmlspecialchars($order['product_id']); ?></td>
                                <td><?php echo htmlspecialchars($order['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($order['quantity']); ?></td>
                                <td><?php echo htmlspecialchars(number_format($order['subtotal'], 2)); ?></td>
                                <td><?php echo htmlspecialchars(number_format($order['total'], 2)); ?></td>
                                <td><?php echo htmlspecialchars($order['address']); ?></td>
                                <td><?php echo htmlspecialchars($order['district']); ?></td>
                                <td><?php echo htmlspecialchars($order['phone'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($order['payment_method']); ?></td>
                                <td><?php echo htmlspecialchars($order['installment_months'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($order['koko_number'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($order['card_number'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($order['order_date']); ?></td>
                                <td><?php echo htmlspecialchars($order['status']); ?></td>
                                <td><?php echo htmlspecialchars($order['canceled_at']); ?></td>
                                <td><?php echo htmlspecialchars($order['cancel_reason'] ?? 'N/A'); ?></td>
                                <td class="action-column">
                                    <form method="POST" action="" onsubmit="return confirmDelete();" class="mb-2">
                                        <input type="hidden" name="canceled_order_id" value="<?php echo htmlspecialchars($order['id']); ?>">
                                        <button type="submit" name="delete_order" class="action-button-delete">Delete</button>
                                    </form>
                                    <?php if ($order['status'] !== 'refunded'): ?>
                                        <form method="POST" action="" onsubmit="return validateRefundForm(this);" class="action-form">
                                            <input type="hidden" name="canceled_order_id" value="<?php echo htmlspecialchars($order['id']); ?>">
                                            <input type="text" name="user_credit_card_number" value="<?php echo htmlspecialchars($order['card_number'] ?? ''); ?>" placeholder="User Credit Card Number" class="form-input mb-2" pattern="\d{13,19}" title="Credit card number must be 13-19 digits">
                                            <input type="text" name="admin_credit_card_number" placeholder="Admin Credit Card Number" class="form-input mb-2" pattern="\d{13,19}" title="Credit card number must be 13-19 digits">
                                            <input type="text" name="admin_card_expiry" placeholder="Admin Card Expiry (MM/YY)" class="form-input mb-2" pattern="(0[1-9]|1[0-2])/[0-9]{2}" title="Expiry date must be in MM/YY format">
                                            <input type="text" name="admin_card_cvv" placeholder="Admin Card CVV" class="form-input mb-2" pattern="\d{3,4}" title="CVV must be 3-4 digits">
                                            <textarea name="notes" placeholder="Refund notes (optional)" class="form-input mb-2"><?php echo htmlspecialchars($notes ?? ''); ?></textarea>
                                            <button type="submit" name="refund_order" class="action-button-refund">Refund</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>

    <script>
        function confirmDelete() {
            return confirm('Are you sure you want to delete this canceled order?');
        }

        function validateRefundForm(form) {
            const userCreditCard = form.querySelector('input[name="user_credit_card_number"]').value.trim();
            const adminCreditCard = form.querySelector('input[name="admin_credit_card_number"]').value.trim();
            const adminCardExpiry = form.querySelector('input[name="admin_card_expiry"]').value.trim();
            const adminCardCvv = form.querySelector('input[name="admin_card_cvv"]').value.trim();
            const userCreditCardInput = form.querySelector('input[name="user_credit_card_number"]');
            const adminCreditCardInput = form.querySelector('input[name="admin_credit_card_number"]');
            const adminCardExpiryInput = form.querySelector('input[name="admin_card_expiry"]');
            const adminCardCvvInput = form.querySelector('input[name="admin_card_cvv"]');
            let isValid = true;

            // Validate user credit card
            if (!userCreditCard || !/^\d{13,19}$/.test(userCreditCard.replace(/\s+|-/g, ''))) {
                userCreditCardInput.classList.add('error-border');
                isValid = false;
            } else {
                userCreditCardInput.classList.remove('error-border');
            }

            // Validate admin credit card
            if (!adminCreditCard || !/^\d{13,19}$/.test(adminCreditCard.replace(/\s+|-/g, ''))) {
                adminCreditCardInput.classList.add('error-border');
                isValid = false;
            } else {
                adminCreditCardInput.classList.remove('error-border');
            }

            // Validate expiry date (MM/YY)
            if (!adminCardExpiry || !/^(0[1-9]|1[0-2])\/[0-9]{2}$/.test(adminCardExpiry)) {
                adminCardExpiryInput.classList.add('error-border');
                isValid = false;
            } else {
                adminCardExpiryInput.classList.remove('error-border');
            }

            // Validate CVV (3-4 digits)
            if (!adminCardCvv || !/^\d{3,4}$/.test(adminCardCvv)) {
                adminCardCvvInput.classList.add('error-border');
                isValid = false;
            } else {
                adminCardCvvInput.classList.remove('error-border');
            }

            if (!isValid) {
                alert('Please provide valid credit card details: card number (13-19 digits), expiry date (MM/YY), and CVV (3-4 digits).');
                return false;
            }

            return confirm('Are you sure you want to process a refund for this order?');
        }
    </script>
</body>
</html>
<?php
$conn->close();
?>