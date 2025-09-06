<?php
session_start();
include 'db_connect.php';

// Check if the user is logged in and has the role 'ride'
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'ride') {
    header("Location: login.php");
    exit();
}

// Fetch rider details
$ride_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT r.*, w1.name as from_name, w1.district as from_district, w2.name as to_name, w2.district as to_district 
                        FROM rides r 
                        JOIN warehouses w1 ON r.from_warehouse_id = w1.id 
                        JOIN warehouses w2 ON r.to_warehouse_id = w2.id 
                        WHERE r.id = ?");
$stmt->bind_param("i", $ride_id);
$stmt->execute();
$result = $stmt->get_result();
$ride = $result->fetch_assoc();

// Handle "Move to Warehouse" action
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['move_order'])) {
    $order_id = (int)$_POST['order_id'];
    $to_warehouse_id = $ride['to_warehouse_id'];
    $current_timestamp = date('Y-m-d H:i:s');

    // Update order_warehouse_log to move the order to the "To Warehouse"
    $stmt = $conn->prepare("INSERT INTO order_warehouse_log (order_id, warehouse_id, assigned_at, ride_id) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iisi", $order_id, $to_warehouse_id, $current_timestamp, $ride_id);
    $stmt->execute();

    // Update order status to reflect it has reached the destination warehouse
    $stmt = $conn->prepare("UPDATE orders SET status = 'order_in_your_district_warehouse' WHERE id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();

    // Delete the old entry from the "From Warehouse"
    $from_warehouse_id = $ride['from_warehouse_id'];
    $stmt = $conn->prepare("DELETE FROM order_warehouse_log WHERE order_id = ? AND warehouse_id = ?");
    $stmt->bind_param("ii", $order_id, $from_warehouse_id);
    $stmt->execute();

    $_SESSION['success'] = "Order moved to destination warehouse successfully.";
    $stmt->close();
    header("Location: rides_home.php");
    exit();
}

// Handle "Delete Order" action
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_order'])) {
    $order_id = (int)$_POST['order_id'];

    // Verify the order is completed
    $stmt = $conn->prepare("SELECT status FROM orders WHERE id = ? AND status = 'completed'");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        // Delete related order_warehouse_log entries
        $stmt = $conn->prepare("DELETE FROM order_warehouse_log WHERE order_id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        // Delete related order_status_log entries
        $stmt = $conn->prepare("DELETE FROM order_status_log WHERE order_id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        // Delete the order
        $stmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();

        $_SESSION['success'] = "Completed order deleted successfully.";
    } else {
        $_SESSION['error'] = "Order not found or not in completed status.";
    }
    $stmt->close();
    header("Location: rides_home.php");
    exit();
}

// Fetch count of orders added to destination warehouse by this rider
$stmt = $conn->prepare("SELECT COUNT(*) as count 
                        FROM order_warehouse_log owl 
                        WHERE owl.warehouse_id = ? AND owl.ride_id = ?");
$stmt->bind_param("ii", $ride['to_warehouse_id'], $ride_id);
$stmt->execute();
$added_to_warehouse_count = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Fetch count of orders in source warehouse to pick up
$stmt = $conn->prepare("SELECT COUNT(*) as count 
                        FROM order_warehouse_log owl
                        JOIN orders o ON owl.order_id = o.id
                        JOIN shops s ON o.shop_id = s.id
                        WHERE owl.warehouse_id = ? AND s.district = ? AND o.district = ?");
$stmt->bind_param("iss", $ride['from_warehouse_id'], $ride['from_district'], $ride['to_district']);
$stmt->execute();
$pending_pickup_count = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Fetch orders assigned to this ride from order_warehouse_log
$stmt = $conn->prepare("SELECT o.id AS order_id, o.order_date, o.status, u.email AS user_email, s.name AS shop_name, s.district AS shop_district, o.district AS order_district
                        FROM order_warehouse_log owl
                        JOIN orders o ON owl.order_id = o.id
                        JOIN users u ON o.user_id = u.id
                        JOIN shops s ON o.shop_id = s.id
                        WHERE owl.ride_id = ? AND owl.warehouse_id = ?");
$stmt->bind_param("ii", $ride_id, $ride['from_warehouse_id']);
$stmt->execute();
$assigned_orders = $stmt->get_result();

// Fetch orders in the "From Warehouse" that match the rider's districts
$stmt = $conn->prepare("SELECT o.id AS order_id, o.order_date, u.email AS user_email, s.name AS shop_name, owl.assigned_at, s.district AS shop_district, o.district AS order_district
                        FROM order_warehouse_log owl
                        JOIN orders o ON owl.order_id = o.id
                        JOIN users u ON o.user_id = u.id
                        JOIN shops s ON o.shop_id = s.id
                        WHERE owl.warehouse_id = ? AND s.district = ? AND o.district = ?");
$stmt->bind_param("iss", $ride['from_warehouse_id'], $ride['from_district'], $ride['to_district']);
$stmt->execute();
$warehouse_orders = $stmt->get_result();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rider Dashboard - GlamGo</title>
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
        .status-completed {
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
            <div class="text-3xl font-bold tracking-tight">GlamGo Rider Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="rider_profile.php" class="nav-link text-lg font-medium hover:text-pink-200">Profile</a>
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

        <!-- Rider Details -->
        <div class="bg-white p-8 rounded-lg card-shadow max-w-md mx-auto mb-12 fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6 text-center">Your Ride Details</h3>
            <div class="space-y-4 text-gray-700 text-center">
                <?php if (!empty($ride['image'])): ?>
                    <img src="<?php echo htmlspecialchars($ride['image']); ?>" alt="Profile Image" class="profile-image mx-auto mb-4">
                <?php else: ?>
                    <div class="no-image">No Image</div>
                <?php endif; ?>
                <div class="profile-detail">
                    <i class="fas fa-user profile-icon"></i>
                    <p><strong class="text-gray-900">Name:</strong> <?php echo htmlspecialchars($ride['name']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-envelope profile-icon"></i>
                    <p><strong class="text-gray-900">Email:</strong> <?php echo htmlspecialchars($ride['email']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-warehouse profile-icon"></i>
                    <p><strong class="text-gray-900">From Warehouse:</strong> <?php echo htmlspecialchars($ride['from_name']) . " (" . htmlspecialchars($ride['from_district']) . ")"; ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-warehouse profile-icon"></i>
                    <p><strong class="text-gray-900">To Warehouse:</strong> <?php echo htmlspecialchars($ride['to_name']) . " (" . htmlspecialchars($ride['to_district']) . ")"; ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-car profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Type:</strong> <?php echo htmlspecialchars($ride['vehicle_type'] ?? 'Not specified'); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-copyright profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Brand:</strong> <?php echo htmlspecialchars($ride['vehicle_brand'] ?? 'Not specified'); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-id-card profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Registration Number:</strong> <?php echo htmlspecialchars($ride['vehicle_number'] ?? 'Not specified'); ?></p>
                </div>
            </div>
        </div>

        <!-- Dashboard Counts -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-10">
            <div class="dashboard-card fade-in">
                <i class="fas fa-warehouse dashboard-icon"></i>
                <h3>Orders Moved to Destination Warehouse</h3>
                <p><?php echo htmlspecialchars($added_to_warehouse_count); ?></p>
            </div>
            <div class="dashboard-card fade-in">
                <i class="fas fa-truck-loading dashboard-icon"></i>
                <h3>Orders to Pick Up from Source Warehouse</h3>
                <p><?php echo htmlspecialchars($pending_pickup_count); ?></p>
            </div>
        </div>

    

        <!-- Orders in From Warehouse -->
        <div class="table-container fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Orders in <?php echo htmlspecialchars($ride['from_name']); ?> Ready to Pick Up</h3>
            <?php if ($warehouse_orders->num_rows > 0): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-separate border-spacing-y-2">
                        <thead>
                            <tr class="table-header">
                                <th>Order ID</th>
                                <th>User Email</th>
                                <th>Shop Name</th>
                                <th>Shop District</th>
                                <th>Order District</th>
                                <th>Assigned At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody class="table-body">
                            <?php while ($order = $warehouse_orders->fetch_assoc()): ?>
                                <tr class="table-row-hover">
                                    <td><?php echo htmlspecialchars($order['order_id']); ?></td>
                                    <td><?php echo htmlspecialchars($order['user_email']); ?></td>
                                    <td><?php echo htmlspecialchars($order['shop_name']); ?></td>
                                    <td><?php echo htmlspecialchars($order['shop_district']); ?></td>
                                    <td><?php echo htmlspecialchars($order['order_district']); ?></td>
                                    <td><?php echo htmlspecialchars($order['assigned_at']); ?></td>
                                    <td>
                                        <form method="POST" action="">
                                            <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['order_id']); ?>">
                                            <button type="submit" name="move_order" class="action-button btn-hover" onclick="return confirm('Are you sure you want to move this order to <?php echo htmlspecialchars($ride['to_name']); ?>?')">Move to Warehouse</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-gray-600 text-lg text-center">No orders currently in <?php echo htmlspecialchars($ride['from_name']); ?> matching the districts.</p>
            <?php endif; ?>
        </div>
    </section>
</body>
</html>