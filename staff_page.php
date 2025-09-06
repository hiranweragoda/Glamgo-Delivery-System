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

    // Update order status to "order_in_shop_district_warehouse"
    $stmt = $conn->prepare("UPDATE orders SET status = 'order_in_shop_district_warehouse' WHERE id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();

    // Find the staff's district warehouse (first by id)
    $stmt = $conn->prepare("SELECT id FROM warehouses WHERE district = ? ORDER BY id ASC LIMIT 1");
    $stmt->bind_param("s", $staff_district);
    $stmt->execute();
    $warehouse_result = $stmt->get_result();
    if ($warehouse = $warehouse_result->fetch_assoc()) {
        $district_warehouse_id = $warehouse['id'];
        $assigned_at = date('Y-m-d H:i:s');

        // Assign order to staff's district warehouse
        $stmt = $conn->prepare("INSERT INTO order_warehouse_log (order_id, warehouse_id, assigned_at) VALUES (?, ?, ?)");
        $stmt->bind_param("iis", $order_id, $district_warehouse_id, $assigned_at);
        $stmt->execute();

        $_SESSION['success'] = "Order added to district warehouse successfully.";
    } else {
        $_SESSION['error'] = "No warehouse found in your district ($staff_district).";
    }
    $stmt->close();
    header("Location: staff_page.php");
    exit();
}

// Handle "Delete Order" action
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_order'])) {
    $order_id = (int)$_POST['order_id'];

    // Verify the order is completed before deletion
    $stmt = $conn->prepare("SELECT status FROM orders WHERE id = ? AND status = 'complete'");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        // Delete related order_staff_log entries
        $stmt = $conn->prepare("DELETE FROM order_staff_log WHERE order_id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        // Delete related order_warehouse_log entries
        $stmt = $conn->prepare("DELETE FROM order_warehouse_log WHERE order_id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        // Delete related order_status_log entries
        $stmt = $conn->prepare("DELETE FROM order_status_log WHERE order_id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        // Delete related ride_orders entries (if applicable)
        $stmt = $conn->prepare("DELETE FROM ride_orders WHERE order_id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        // Delete the order
        $stmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        $_SESSION['success'] = "Completed order deleted successfully.";
    } else {
        $_SESSION['error'] = "Order not found or not in complete status.";
    }
    $stmt->close();
    header("Location: staff_page.php");
    exit();
}

// Fetch count of orders added to warehouse (in staff's district)
$stmt = $conn->prepare("SELECT COUNT(*) as count 
                        FROM order_warehouse_log owl 
                        JOIN warehouses w ON owl.warehouse_id = w.id 
                        WHERE w.district = ?");
$stmt->bind_param("s", $staff_district);
$stmt->execute();
$added_to_warehouse_count = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Fetch count of pending transfer orders assigned to staff
$stmt = $conn->prepare("SELECT COUNT(*) as count 
                        FROM order_staff_log osl 
                        JOIN staff s ON osl.staff_id = s.id 
                        JOIN orders o ON osl.order_id = o.id
                        WHERE s.district = ? AND o.status = 'pending_transfer'");
$stmt->bind_param("s", $staff_district);
$stmt->execute();
$pending_transfer_count = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Fetch orders assigned to staff via order_staff_log where staff district matches
$stmt = $conn->prepare("SELECT o.id AS order_id, o.order_date, o.status, o.district AS order_district, o.product_name, o.quantity, u.email AS user_email, s.name AS shop_name, s.district AS shop_district
                       FROM order_staff_log osl
                       JOIN orders o ON osl.order_id = o.id
                       JOIN users u ON o.user_id = u.id
                       JOIN shops s ON o.shop_id = s.id
                       JOIN staff st ON osl.staff_id = st.id
                       WHERE st.district = ? AND o.status IN ('pending_transfer', 'complete')
                       ORDER BY o.order_date DESC");
$stmt->bind_param("s", $staff_district);
$stmt->execute();
$orders = $stmt->get_result();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - GlamGo</title>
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
        .dashboard-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
            text-align: center;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        }
        .dashboard-card h3 {
            font-size: 1.125rem;
            font-weight: 600;
            color: #1f2937;
        }
        .dashboard-card p {
            font-size: 1.75rem;
            font-weight: 700;
            color: #ec4899;
        }
        .dashboard-icon {
            font-size: 2rem;
            color: #ec4899;
            margin-bottom: 0.5rem;
        }
        .nav-link {
            transition: color 0.3s ease;
        }
        .nav-link:hover {
            color: #f472b6;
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
        .profile-image {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #ec4899;
        }
        .no-image {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 2px solid #ec4899;
            background-color: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            margin: 0 auto 1rem;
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
        .table-row-hover:hover {
            background-color: #f9fafb;
        }
        .btn-hover:hover {
            transform: scale(1.05);
            transition: transform 0.2s ease-in-out;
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
        .status-pending {
            background-color: #2563eb;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 8px;
        }
        .status-complete {
            background-color: #10b981;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 8px;
        }
        .status-default {
            background-color: #6b7280;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 8px;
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
            padding: 0.25rem 0.5rem;
            border-radius: 8px;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .delete-button:hover {
            background-color: #b91c1c;
            transform: translateY(-2px);
        }
        .table-body td {
            padding: 1rem;
            background-color: #f9fafb;
        }
        .table-body td:first-child {
            border-top-left-radius: 8px;
            border-bottom-left-radius: 8px;
        }
        .table-body td:last-child {
            border-top-right-radius: 8px;
            border-bottom-right-radius: 8px;
        }
        .profile-detail {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        .profile-icon {
            font-size: 1.5rem;
            color: #ec4899;
        }
    </style>
</head>
<body>
    <nav class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 shadow-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="nav-title">GlamGo Staff Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="update_profile.php" class="nav-link text-lg font-medium hover:text-pink-200">Profile</a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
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

        <!-- Staff Details -->
        <div class="bg-white p-8 rounded-lg card-shadow max-w-md mx-auto mb-12 fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6 text-center">Your Profile Details</h3>
            <div class="space-y-4 text-gray-700 text-center">
                <?php if (!empty($staff['image'])): ?>
                    <img src="<?php echo htmlspecialchars($staff['image']); ?>" alt="Profile Image" class="profile-image mx-auto mb-4">
                <?php else: ?>
                    <div class="no-image">No Image</div>
                <?php endif; ?>
                <div class="profile-detail">
                    <i class="fas fa-user profile-icon"></i>
                    <p><strong class="text-gray-900">Full Name:</strong> <?php echo htmlspecialchars($staff['name']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-envelope profile-icon"></i>
                    <p><strong class="text-gray-900">Email Address:</strong> <?php echo htmlspecialchars($staff['email']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-map-marker-alt profile-icon"></i>
                    <p><strong class="text-gray-900">Assigned District:</strong> <?php echo htmlspecialchars($staff['district']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-car profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Type:</strong> <?php echo htmlspecialchars($staff['vehicle_type'] ?? 'Not specified'); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-copyright profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Brand:</strong> <?php echo htmlspecialchars($staff['vehicle_brand'] ?? 'Not specified'); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-id-card profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Registration Number:</strong> <?php echo htmlspecialchars($staff['vehicle_number'] ?? 'Not specified'); ?></p>
                </div>
            </div>
        </div>

        <!-- Dashboard Counts -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-10">
            <div class="dashboard-card fade-in">
                <i class="fas fa-warehouse dashboard-icon"></i>
                <h3>Orders Added to Warehouse</h3>
                <p><?php echo htmlspecialchars($added_to_warehouse_count); ?></p>
            </div>
            <div class="dashboard-card fade-in">
                <i class="fas fa-truck-loading dashboard-icon"></i>
                <h3>Orders Pending Transfer</h3>
                <p><?php echo htmlspecialchars($pending_transfer_count); ?></p>
            </div>
        </div>

        <!-- Display Orders -->
        <div class="table-container fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Orders in Your District (<?php echo htmlspecialchars($staff_district); ?>)</h3>
            <?php if ($orders->num_rows > 0): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-separate border-spacing-y-2">
                        <thead>
                            <tr class="table-header">
                                <th>Order ID</th>
                                <th>Product Name</th>
                                <th>Quantity</th>
                                <th>User Email</th>
                                <th>Shop Name</th>
                                <th>Shop District</th>
                                <th>Order District</th>
                                <th>Order Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody class="table-body">
                            <?php while ($order = $orders->fetch_assoc()): ?>
                                <tr class="table-row-hover">
                                    <td><?php echo htmlspecialchars($order['order_id']); ?></td>
                                    <td><?php echo htmlspecialchars($order['product_name']); ?></td>
                                    <td><?php echo htmlspecialchars($order['quantity']); ?></td>
                                    <td><?php echo htmlspecialchars($order['user_email']); ?></td>
                                    <td><?php echo htmlspecialchars($order['shop_name']); ?></td>
                                    <td><?php echo htmlspecialchars($order['shop_district']); ?></td>
                                    <td><?php echo htmlspecialchars($order['order_district']); ?></td>
                                    <td><?php echo htmlspecialchars($order['order_date']); ?></td>
                                    <td>
                                        <span class="<?php 
                                            echo $order['status'] === 'pending_transfer' ? 'status-pending' : 
                                                 ($order['status'] === 'complete' ? 'status-complete' : 'status-default'); 
                                            ?>">
                                            <?php echo htmlspecialchars($order['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($order['status'] == 'pending_transfer'): ?>
                                            <form method="POST" action="">
                                                <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                                <button type="submit" name="add_to_warehouse" class="action-button btn-hover" onclick="return confirm('Are you sure you want to add this order to the warehouse?')">Add to Warehouse</button>
                                            </form>
                                        <?php elseif ($order['status'] == 'complete'): ?>
                                            <form method="POST" action="">
                                                <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                                <button type="submit" name="delete_order" class="delete-button btn-hover" onclick="return confirm('Are you sure you want to delete this completed order?')">Delete Order</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-gray-600 text-lg text-center">No orders assigned to you in your district.</p>
            <?php endif; ?>
        </div>
    </section>
</body>
</html>
<?php
$conn->close();
?>