<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Initialize variables for messages
$success_message = '';
$error_message = '';
$order_search = isset($_GET['order_search']) ? trim($_GET['order_search']) : '';

// Check for messages in session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Delete Order
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_order'])) {
    $order_id = $_POST['order_id'];
    $sql = "UPDATE orders SET status = 'deleted' WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $order_id);
    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Order deleted successfully!";
    } else {
        $_SESSION['error_message'] = "Error: " . $conn->error;
    }
    $stmt->close();
    header("Location: processing_orders.php" . ($order_search ? "?order_search=" . urlencode($order_search) : ""));
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processing Orders - GlamGo</title>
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
        .delete-button {
            background-color: #dc2626;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .delete-button:hover {
            background-color: #b91c1c;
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
        .status-pending-delivery {
            background-color: #17a2b8;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-order-ready {
            background-color: #f0ad4e;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-on-the-way {
            background-color: #5cb85c;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-complete {
            background-color: #0275d8;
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Processing Orders</h2>
        <?php if ($success_message): ?>
            <div class="alert-success fade-in" role="alert">
                <p><?php echo htmlspecialchars($success_message); ?></p>
            </div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert-error fade-in" role="alert">
                <p><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        <?php endif; ?>
        <div class="table-container fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Orders</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="order_search" class="form-input" value="<?php echo htmlspecialchars($order_search); ?>" placeholder="Search by Order ID, Address, District, or Deliveryman Name...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Processing Orders</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Order ID</th>
                            <th>User Address</th>
                            <th>User District</th>
                            <th>Payment Method</th>
                            <th>Delivery Man</th>
                            <th>Order Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php
                        $sql = "SELECT o.id AS order_id, o.address, o.district, o.payment_method, o.order_date, o.status,
                                d.name AS deliveryman_name
                                FROM orders o
                                LEFT JOIN deliverymen d ON d.district = o.district
                                WHERE o.status IN ('pending_delivery', 'order_ready_to_delivery', 'on_the_way', 'complete')";
                        if (!empty($order_search)) {
                            $sql .= " AND (o.id LIKE ? OR o.address LIKE ? OR o.district LIKE ? OR d.name LIKE ?)";
                            $stmt = $conn->prepare($sql);
                            $search_term = "%" . $order_search . "%";
                            $stmt->bind_param("ssss", $search_term, $search_term, $search_term, $search_term);
                        } else {
                            $stmt = $conn->prepare($sql);
                        }
                        $stmt->execute();
                        $orders = $stmt->get_result();
                        while ($order = $orders->fetch_assoc()) {
                            echo "<tr class='table-row-hover'>";
                            echo "<td>" . htmlspecialchars($order['order_id']) . "</td>";
                            echo "<td>" . htmlspecialchars($order['address']) . "</td>";
                            echo "<td>" . htmlspecialchars($order['district']) . "</td>";
                            echo "<td>" . htmlspecialchars($order['payment_method']) . "</td>";
                            echo "<td>" . ($order['deliveryman_name'] ? htmlspecialchars($order['deliveryman_name']) : 'Not Assigned') . "</td>";
                            echo "<td>" . htmlspecialchars($order['order_date']) . "</td>";
                            echo "<td>";
                            if ($order['status'] === 'pending_delivery') {
                                echo "<span class='status-pending-delivery'>Pending Delivery</span>";
                            } elseif ($order['status'] === 'order_ready_to_delivery') {
                                echo "<span class='status-order-ready'>Order Ready to Delivery</span>";
                            } elseif ($order['status'] === 'on_the_way') {
                                echo "<span class='status-on-the-way'>On the Way</span>";
                            } elseif ($order['status'] === 'complete') {
                                echo "<span class='status-complete'>Complete</span>";
                                echo "<form method='POST' action='' class='inline ml-2'>
                                        <input type='hidden' name='order_id' value='" . htmlspecialchars($order['order_id']) . "'>
                                        <button type='submit' name='delete_order' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this completed order?\")'>Delete</button>
                                      </form>";
                            }
                            echo "</td>";
                            echo "</tr>";
                        }
                        if ($orders->num_rows === 0) {
                            echo "<tr><td colspan='7' class='p-2 text-center text-gray-600'>No processing orders found.</td></tr>";
                        }
                        $orders->free();
                        $stmt->close();
                        ?>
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