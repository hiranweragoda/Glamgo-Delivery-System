<?php
session_start();
include 'db_connect.php';

// Check if user is logged in and has role 'admin'
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Initialize search term
$order_search = isset($_GET['order_search']) ? trim($_GET['order_search']) : '';

// Fetch all orders with related user and shop details
$sql = "SELECT o.id AS order_id, o.user_id, o.shop_id, o.name AS order_name, o.address, o.phone, 
               o.district AS order_district, o.payment_method, o.order_date, o.product_name, o.quantity, o.status,
               COALESCE(u.name, u.email, o.name) AS user_name, s.name AS shop_name, s.district AS shop_district
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        JOIN shops s ON o.shop_id = s.id";
if (!empty($order_search)) {
    $sql .= " WHERE o.id LIKE ? OR COALESCE(u.name, u.email, o.name) LIKE ? OR s.name LIKE ? OR o.product_name LIKE ? OR o.district LIKE ?";
}
$sql .= " ORDER BY o.order_date DESC";

if (!empty($order_search)) {
    $stmt = $conn->prepare($sql);
    $search_term = "%" . $order_search . "%";
    $stmt->bind_param("sssss", $search_term, $search_term, $search_term, $search_term, $search_term);
} else {
    $stmt = $conn->prepare($sql);
}
$stmt->execute();
$result = $stmt->get_result();
$orders = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Handle actions (Deliver, Transfer, Delete, Confirm)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['order_id'])) {
    $order_id = (int)$_POST['order_id'];
    $action = $_POST['action'];

    if ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['success'] = "Order deleted successfully.";
    } elseif ($action === 'transfer') {
        // Get the shop's district for the order
        $stmt = $conn->prepare("SELECT s.district FROM orders o JOIN shops s ON o.shop_id = s.id WHERE o.id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $order = $result->fetch_assoc();
        $shop_district = $order['district'];
        $stmt->close();

        // Find a staff member in the shop's district
        $stmt = $conn->prepare("SELECT id FROM staff WHERE district = ? LIMIT 1");
        $stmt->bind_param("s", $shop_district);
        $stmt->execute();
        $result = $stmt->get_result();
        $staff = $result->fetch_assoc();
        $stmt->close();

        if ($staff) {
            $staff_id = $staff['id'];
            $assigned_at = date('Y-m-d H:i:s');
            // Assign the order to the staff in order_staff_log
            $stmt = $conn->prepare("INSERT INTO order_staff_log (order_id, staff_id, assigned_at) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $order_id, $staff_id, $assigned_at);
            $stmt->execute();
            $stmt->close();

            // Update order status to pending_transfer
            $new_status = 'pending_transfer';
            $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $new_status, $order_id);
            $stmt->execute();
            $stmt->close();
            $_SESSION['success'] = "Order assigned to staff in $shop_district district.";
        } else {
            $_SESSION['error'] = "No staff found in the shop's district ($shop_district).";
        }
    } elseif ($action === 'deliver') {
        // Get the order's district
        $stmt = $conn->prepare("SELECT district FROM orders WHERE id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $order = $result->fetch_assoc();
        $order_district = $order['district'];
        $stmt->close();

        // Find a deliveryman in the order's district
        $stmt = $conn->prepare("SELECT id FROM deliverymen WHERE district = ? LIMIT 1");
        $stmt->bind_param("s", $order_district);
        $stmt->execute();
        $result = $stmt->get_result();
        $deliveryman = $result->fetch_assoc();
        $stmt->close();

        if ($deliveryman) {
            $deliveryman_id = $deliveryman['id'];
            $assigned_at = date('Y-m-d H:i:s');
            // Assign the order to the deliveryman in order_deliveryman_log
            $stmt = $conn->prepare("INSERT INTO order_deliveryman_log (order_id, deliveryman_id, assigned_at) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $order_id, $deliveryman_id, $assigned_at);
            $stmt->execute();
            $stmt->close();

            // Update order status to pending_delivery
            $new_status = 'pending_delivery';
            $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $new_status, $order_id);
            $stmt->execute();
            $stmt->close();
            $_SESSION['success'] = "Order assigned to deliveryman in $order_district district.";
        } else {
            $_SESSION['error'] = "No deliveryman found in the order's district ($order_district).";
        }
    } elseif ($action === 'confirm') {
        $new_status = 'confirmed';
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $new_status, $order_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['success'] = "Order confirmed successfully.";
    }
    header("Location: all_orders.php" . ($order_search ? "?order_search=" . urlencode($order_search) : ""));
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Orders - GlamGo Admin</title>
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
        }
        .alert-error {
            background-color: #fee2e2;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        .action-button-confirm {
            background-color: #8b5cf6;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-confirm:hover {
            background-color: #7c3aed;
            transform: translateY(-2px);
        }
        .action-button-deliver {
            background-color: #22c55e;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-deliver:hover {
            background-color: #16a34a;
            transform: translateY(-2px);
        }
        .action-button-transfer {
            background-color: #3b82f6;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-transfer:hover {
            background-color: #2563eb;
            transform: translateY(-2px);
        }
        .action-button-delete {
            background-color: #ef4444;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-delete:hover {
            background-color: #dc2626;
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
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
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
        .status-pending-transfer {
            background-color: #3b82f6;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-pending-delivery {
            background-color: #22c55e;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-confirmed {
            background-color: #8b5cf6;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-order-in-shop-district-warehouse {
            background-color: #f59e0b;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-default {
            background-color: #6b7280;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">All Orders</h2>
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert-success fade-in" role="alert">
                <p><?php echo htmlspecialchars($_SESSION['success']); ?></p>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert-error fade-in" role="alert">
                <p><?php echo htmlspecialchars($_SESSION['error']); ?></p>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
        <div class="table-container fade-in max-w-4xl mx-auto">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Orders</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="order_search" class="form-input" value="<?php echo htmlspecialchars($order_search); ?>" placeholder="Search by Order ID, User Name, Shop Name, Product, or Order District...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Order ID</th>
                            <th>User Name</th>
                            <th>Shop Name</th>
                            <th>Shop District</th>
                            <th>Order District</th>
                            <th>Order Date</th>
                            <th>Product</th>
                            <th>Payment Method</th>
                            <th>Phone Number</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php foreach ($orders as $order): ?>
                            <tr class="table-row-hover">
                                <td><?php echo htmlspecialchars($order['order_id']); ?></td>
                                <td><?php echo htmlspecialchars($order['user_name']); ?></td>
                                <td><?php echo htmlspecialchars($order['shop_name']); ?></td>
                                <td><?php echo htmlspecialchars($order['shop_district']); ?></td>
                                <td><?php echo htmlspecialchars($order['order_district']); ?></td>
                                <td><?php echo htmlspecialchars($order['order_date']); ?></td>
                                <td><?php echo htmlspecialchars($order['product_name'] . ' (Qty: ' . $order['quantity'] . ')'); ?></td>
                                <td><?php echo htmlspecialchars($order['payment_method']); ?></td>
                                <td><?php echo htmlspecialchars($order['phone']); ?></td>
                                <td>
                                    <span class="<?php 
                                        echo $order['status'] === 'pending_transfer' ? 'status-pending-transfer' : 
                                             ($order['status'] === 'pending_delivery' ? 'status-pending-delivery' : 
                                             ($order['status'] === 'confirmed' ? 'status-confirmed' : 
                                             ($order['status'] === 'order_in_shop_district_warehouse' ? 'status-order-in-shop-district-warehouse' : 'status-default'))); 
                                        ?>">
                                        <?php echo $order['status'] === 'confirmed' ? 'Your order is confirmed' : htmlspecialchars($order['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                            <input type="hidden" name="action" value="confirm">
                                            <button type="submit" class="action-button-confirm">Confirm</button>
                                        </form>
                                        <form method="POST" class="inline" onsubmit="return confirm('Are you sure you want to assign this order for delivery?');">
                                            <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                            <input type="hidden" name="action" value="deliver">
                                            <button type="submit" class="action-button-deliver">Deliver</button>
                                        </form>
                                        <form method="POST" class="inline" onsubmit="return confirm('Are you sure you want to assign this order for transfer?');">
                                            <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                            <input type="hidden" name="action" value="transfer">
                                            <button type="submit" class="action-button-transfer">Transfer</button>
                                        </form>
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button type="submit" class="action-button-delete" onclick="return confirm('Are you sure you want to delete this order?')">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($orders)): ?>
                            <tr>
                                <td colspan="11" class="p-4 text-center text-gray-600">No orders found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</body>
</html>
<?php
$conn->close();
?>