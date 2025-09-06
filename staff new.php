<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

// Fetch staff details
$staff_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM staff WHERE id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$result = $stmt->get_result();
$staff = $result->fetch_assoc();
$staff_district = $staff['district'];

// Handle "Add to Warehouse" action
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_to_warehouse'])) {
    $order_id = (int)$_POST['order_id'];

    // Update order status to "Add to Warehouse"
    $stmt = $conn->prepare("UPDATE orders SET status = 'Add to Warehouse' WHERE id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->close();

    // Find the staff's district warehouse (first by id)
    $stmt = $conn->prepare("SELECT id FROM warehouses WHERE district = ? ORDER BY id ASC LIMIT 1");
    $stmt->bind_param("s", $staff_district);
    $stmt->execute();
    $warehouse_result = $stmt->get_result();
    if ($warehouse = $warehouse_result->fetch_assoc()) {
        $district_warehouse_id = $warehouse['id'];

        // Assign order to staff's district warehouse
        $assigned_at = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("INSERT INTO order_warehouse_log (order_id, warehouse_id, assigned_at) VALUES (?, ?, ?)");
        $stmt->bind_param("iis", $order_id, $district_warehouse_id, $assigned_at);
        $stmt->execute();
        $stmt->close();

        $_SESSION['success'] = "Order #$order_id added to warehouse successfully.";
    } else {
        $_SESSION['error'] = "No warehouse found in your district: $staff_district";
    }
    header("Location: staff_page.php");
    exit();
}

// Fetch orders where shop district matches staff district and status is 'Transferred'
$stmt = $conn->prepare("SELECT o.id AS order_id, o.order_date, o.status, o.district AS order_district, u.email AS user_email, s.name AS shop_name, s.district AS shop_district
                       FROM orders o
                       JOIN users u ON o.user_id = u.id
                       JOIN shops s ON o.shop_id = s.id
                       WHERE s.district = ? AND o.status = 'Transferred'
                       ORDER BY o.order_date DESC");
$stmt->bind_param("s", $staff_district);
$stmt->execute();
$transferred_orders = $stmt->get_result();

// Fetch order history where shop district matches staff district and status is 'Add to Warehouse'
$stmt = $conn->prepare("SELECT o.id AS order_id, o.order_date, o.status, o.district AS order_district, u.email AS user_email, s.name AS shop_name, s.district AS shop_district
                       FROM orders o
                       JOIN users u ON o.user_id = u.id
                       JOIN shops s ON o.shop_id = s.id
                       WHERE s.district = ? AND o.status = 'Add to Warehouse'
                       ORDER BY o.order_date DESC");
$stmt->bind_param("s", $staff_district);
$stmt->execute();
$warehouse_orders = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - CosmoShop</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .table-row-hover:hover {
            background-color: #f9fafb;
        }
        .btn-hover:hover {
            transform: scale(1.05);
            transition: transform 0.2s ease-in-out;
        }
    </style>
</head>
<body class="bg-gray-100">
    <nav class="bg-pink-600 text-white p-4">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">CosmoShop Staff</div>
            <div class="flex space-x-4 items-center">
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Staff Dashboard</h2>
        <?php if (isset($_SESSION['success'])): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-8" role="alert">
                <p><?php echo htmlspecialchars($_SESSION['success']); ?></p>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        <?php if (isset($_SESSION['error'])): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-8" role="alert">
                <p><?php echo htmlspecialchars($_SESSION['error']); ?></p>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
        <div class="bg-white p-6 rounded shadow-md mb-6">
            <h3 class="text-lg font-semibold mb-4">Welcome, <?php echo htmlspecialchars($staff['name']); ?>!</h3>
            <p class="mb-2"><strong>Email:</strong> <?php echo htmlspecialchars($staff['email']); ?></p>
            <p class="mb-2"><strong>District:</strong> <?php echo htmlspecialchars($staff['district']); ?></p>
        </div>

        <!-- Display Transferred Orders -->
        <div class="bg-white p-6 rounded shadow-md mb-8">
            <h3 class="text-lg font-semibold mb-4">Transferred Orders in Your District (<?php echo htmlspecialchars($staff_district); ?>)</h3>
            <?php if ($transferred_orders->num_rows > 0): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-separate border-spacing-y-2">
                        <thead>
                            <tr class="text-gray-600">
                                <th class="p-2 bg-gray-100 rounded-l-lg">Order ID</th>
                                <th class="p-2 bg-gray-100">User Email</th>
                                <th class="p-2 bg-gray-100">Shop Name</th>
                                <th class="p-2 bg-gray-100">Shop District</th>
                                <th class="p-2 bg-gray-100">Order District</th>
                                <th class="p-2 bg-gray-100">Order Date</th>
                                <th class="p-2 bg-gray-100">Status</th>
                                <th class="p-2 bg-gray-100 rounded-r-lg">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($order = $transferred_orders->fetch_assoc()): ?>
                                <tr class="table-row-hover">
                                    <td class="p-2 bg-gray-50 rounded-l-lg"><?php echo htmlspecialchars($order['order_id']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['user_email']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['shop_name']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['shop_district']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['order_district']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['order_date']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['status']); ?></td>
                                    <td class="p-2 bg-gray-50 rounded-r-lg">
                                        <?php if ($order['status'] !== 'Add to Warehouse'): ?>
                                            <form method="POST" action="" class="inline">
                                                <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                                <button type="submit" name="add_to_warehouse" class="bg-blue-600 text-white py-1 px-2 rounded hover:bg-blue-700 btn-hover" onclick="return confirm('Are you sure you want to add this order to the warehouse?')">Add to Warehouse</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-gray-500">Already Added</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-gray-600">No transferred orders found in your district.</p>
            <?php endif; ?>
        </div>

        <!-- Display Warehouse Order History -->
        <div class="bg-white p-6 rounded shadow-md">
            <h3 class="text-lg font-semibold mb-4">Warehouse Order History in Your District (<?php echo htmlspecialchars($staff_district); ?>)</h3>
            <?php if ($warehouse_orders->num_rows > 0): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-separate border-spacing-y-2">
                        <thead>
                            <tr class="text-gray-600">
                                <th class="p-2 bg-gray-100 rounded-l-lg">Order ID</th>
                                <th class="p-2 bg-gray-100">User Email</th>
                                <th class="p-2 bg-gray-100">Shop Name</th>
                                <th class="p-2 bg-gray-100">Shop District</th>
                                <th class="p-2 bg-gray-100">Order District</th>
                                <th class="p-2 bg-gray-100">Order Date</th>
                                <th class="p-2 bg-gray-100 rounded-r-lg">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($order = $warehouse_orders->fetch_assoc()): ?>
                                <tr class="table-row-hover">
                                    <td class="p-2 bg-gray-50 rounded-l-lg"><?php echo htmlspecialchars($order['order_id']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['user_email']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['shop_name']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['shop_district']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['order_district']); ?></td>
                                    <td class="p-2 bg-gray-50"><?php echo htmlspecialchars($order['order_date']); ?></td>
                                    <td class="p-2 bg-gray-50 rounded-r-lg"><?php echo htmlspecialchars($order['status']); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-gray-600">No orders have been added to the warehouse in your district.</p>
            <?php endif; ?>
        </div>
    </section>
</body>
</html>