<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Handle search parameters
$warehouse_search = isset($_GET['warehouse_search']) ? $_GET['warehouse_search'] : '';
$order_search = isset($_GET['order_search']) ? $_GET['order_search'] : '';

// Delete Order from Warehouse
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_order'])) {
    $order_id = filter_var($_POST['order_id'], FILTER_SANITIZE_NUMBER_INT);

    // Delete related order_warehouse_log entries
    $stmt = $conn->prepare("DELETE FROM order_warehouse_log WHERE order_id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->close();

    // Delete related order_status_log entries
    $stmt = $conn->prepare("DELETE FROM order_status_log WHERE order_id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->close();

    // Delete related ride_orders entries (if applicable)
    $stmt = $conn->prepare("DELETE FROM ride_orders WHERE order_id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->close();

    // Delete the order
    $stmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->close();

    $_SESSION['success'] = "Order deleted successfully.";
    header("Location: orders.php" . ($warehouse_search || $order_search ? "?" . http_build_query(['warehouse_search' => $warehouse_search, 'order_search' => $order_search]) : ""));
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - GlamGo</title>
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
        .action-button {
            background: linear-gradient(to right, #2563eb, #3b82f6);
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .action-button:hover {
            background: linear-gradient(to right, #1d4ed8, #2563eb);
            transform: translateY(-2px);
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
        .form-label {
            color: #1f2937;
            font-weight: 500;
            margin-bottom: 0.5rem;
            display: block;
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
        .main-warehouse {
            background-color: #f1e7e9;
            font-weight: 600;
        }
        .subpanel {
            display: none;
        }
        .subpanel.active {
            display: table-row;
        }
    </style>
    <script>
        function toggleOrdersSubpanel(warehouseId) {
            const subpanel = document.getElementById('orders-subpanel-' + warehouseId);
            subpanel.classList.toggle('active');
        }
    </script>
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Orders by Warehouse</h2>
        <!-- Display Success/Error Messages -->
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

        <!-- Search Warehouses -->
        <div class="table-container fade-in mb-6">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Warehouses</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="warehouse_search" class="form-input" value="<?php echo htmlspecialchars($warehouse_search); ?>" placeholder="Search by warehouse name...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <!-- Search Orders -->
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Orders</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="order_search" class="form-input" value="<?php echo htmlspecialchars($order_search); ?>" placeholder="Search by order ID or customer name...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Orders by Warehouse</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Warehouse Name</th>
                            <th>Address</th>
                            <th>District</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php
                        $warehouse_query = "SELECT * FROM warehouses";
                        if (!empty($warehouse_search)) {
                            $warehouse_query .= " WHERE name LIKE ?";
                            $stmt = $conn->prepare($warehouse_query);
                            $search_term = "%" . $warehouse_search . "%";
                            $stmt->bind_param("s", $search_term);
                        } else {
                            $stmt = $conn->prepare($warehouse_query);
                        }
                        $stmt->execute();
                        $warehouses = $stmt->get_result();
                        while ($warehouse = $warehouses->fetch_assoc()) {
                            $isMainWarehouse = ($warehouse['district'] === 'Colombo');
                            echo "<tr class='table-row-hover " . ($isMainWarehouse ? 'main-warehouse' : '') . "'>";
                            echo "<td>" . htmlspecialchars($warehouse['name']) . "</td>";
                            echo "<td>" . htmlspecialchars($warehouse['address']) . "</td>";
                            echo "<td>" . htmlspecialchars($warehouse['district']) . "</td>";
                            echo "<td>";
                            echo "<button onclick='toggleOrdersSubpanel(\"{$warehouse['id']}\")' class='action-button'>View Orders</button>";
                            echo "</td>";
                            echo "</tr>";
                            echo "<tr id='orders-subpanel-{$warehouse['id']}' class='subpanel'>";
                            echo "<td colspan='4' class='bg-gray-50 p-4'>";
                            echo "<div class='p-4 rounded'>";
                            echo "<h4 class='text-lg font-semibold text-gray-800 mb-4'>Orders Assigned to " . htmlspecialchars($warehouse['name']) . "</h4>";
                            $order_query = "SELECT owl.id AS log_id, o.id AS order_id, o.order_date, u.email AS user_email, 
                                            s.name AS shop_name, s.district AS shop_district, o.district AS order_district, 
                                            o.payment_method, o.name AS customer_name, o.phone, owl.assigned_at
                                            FROM order_warehouse_log owl
                                            JOIN orders o ON owl.order_id = o.id
                                            JOIN users u ON o.user_id = u.id
                                            JOIN shops s ON o.shop_id = s.id
                                            WHERE owl.warehouse_id = ?";
                            if (!empty($order_search)) {
                                $order_query .= " AND (o.id LIKE ? OR o.name LIKE ?)";
                            }
                            $order_stmt = $conn->prepare($order_query);
                            if (!empty($order_search)) {
                                $search_term = "%" . $order_search . "%";
                                $order_stmt->bind_param("iss", $warehouse['id'], $search_term, $search_term);
                            } else {
                                $order_stmt->bind_param("i", $warehouse['id']);
                            }
                            $order_stmt->execute();
                            $orders = $order_stmt->get_result();
                            if ($orders->num_rows > 0) {
                                echo "<div class='overflow-x-auto'>";
                                echo "<table class='w-full text-left border-separate border-spacing-y-2'>";
                                echo "<thead>
                                        <tr class='table-header'>
                                            <th>Order ID</th>
                                            <th>User Email</th>
                                            <th>Shop Name</th>
                                            <th>Shop District</th>
                                            <th>Order District</th>
                                            <th>Payment Method</th>
                                            <th>Customer Name</th>
                                            <th>Phone</th>
                                            <th>Assigned At</th>
                                            <th>Actions</th>
                                        </tr>
                                      </thead>
                                      <tbody class='table-body'>";
                                while ($order = $orders->fetch_assoc()) {
                                    echo "<tr class='table-row-hover'>";
                                    echo "<td>" . htmlspecialchars($order['order_id']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['user_email']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['shop_name']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['shop_district']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['order_district']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['payment_method']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['customer_name']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['phone']) . "</td>";
                                    echo "<td>" . htmlspecialchars($order['assigned_at']) . "</td>";
                                    echo "<td>";
                                    echo "<form method='POST' action='' class='inline'>
                                            <input type='hidden' name='order_id' value='" . htmlspecialchars($order['order_id']) . "'>
                                            <button type='submit' name='delete_order' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this order?\")'>Delete</button>
                                          </form>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                                echo "</tbody></table>";
                                echo "</div>";
                            } else {
                                echo "<p class='text-gray-600'>No orders assigned to this warehouse.</p>";
                            }
                            $order_stmt->close();
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        $warehouses->free();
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