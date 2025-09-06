<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'deliveryman') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Fetch deliveryman details using prepared statement
$stmt = $conn->prepare("SELECT * FROM deliverymen WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$deliveryman = $result->fetch_assoc();
$stmt->close();

// Handle order deletion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_order'])) {
    $order_id = filter_var($_POST['order_id'], FILTER_SANITIZE_NUMBER_INT);

    // Verify the order is completed
    $stmt = $conn->prepare("SELECT id FROM orders WHERE id = ? AND status = 'complete'");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        // Delete related order_deliveryman_log entries
        $stmt_log = $conn->prepare("DELETE FROM order_deliveryman_log WHERE order_id = ?");
        $stmt_log->bind_param("i", $order_id);
        $stmt_log->execute();
        $stmt_log->close();

        // Delete related order_status_log entries
        $stmt_status = $conn->prepare("DELETE FROM order_status_log WHERE order_id = ?");
        $stmt_status->bind_param("i", $order_id);
        $stmt_status->execute();
        $stmt_status->close();

        // Delete related ride_orders entries (if applicable)
        $stmt_ride = $conn->prepare("DELETE FROM ride_orders WHERE order_id = ?");
        $stmt_ride->bind_param("i", $order_id);
        $stmt_ride->execute();
        $stmt_ride->close();

        // Delete the order
        $stmt_order = $conn->prepare("DELETE FROM orders WHERE id = ?");
        $stmt_order->bind_param("i", $order_id);
        $stmt_order->execute();
        $stmt_order->close();

        $_SESSION['success'] = "Completed order deleted successfully.";
    } else {
        $_SESSION['error'] = "Order not found or not in completed status.";
    }
    $stmt->close();
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Fetch all relevant orders for the deliveryman in a single query
// This query now includes orders assigned to the deliveryman and those in their district warehouse, with product_name
$stmt = $conn->prepare("
    (SELECT o.id AS order_id, o.order_date, o.address AS delivery_address, o.status, 
            u.name AS user_name, s.name AS shop_name, s.district AS shop_district, o.district AS order_district, 
            o.payment_method, o.phone, odl.assigned_at, 'assigned' as type, o.product_name
    FROM order_deliveryman_log odl
    JOIN orders o ON odl.order_id = o.id
    JOIN users u ON o.user_id = u.id
    JOIN shops s ON o.shop_id = s.id
    WHERE odl.deliveryman_id = ?)
    UNION
    (SELECT o.id AS order_id, o.order_date, o.address AS delivery_address, o.status, 
            u.name AS user_name, s.name AS shop_name, s.district AS shop_district, o.district AS order_district, 
            o.payment_method, o.phone, owl.assigned_at, 'available' as type, o.product_name
    FROM orders o
    JOIN order_warehouse_log owl ON o.id = owl.order_id
    JOIN warehouses w ON owl.warehouse_id = w.id
    JOIN users u ON o.user_id = u.id
    JOIN shops s ON o.shop_id = s.id
    WHERE o.status = 'order_in_your_district_warehouse' 
    AND w.district = ? 
    AND NOT EXISTS (
        SELECT 1 FROM order_deliveryman_log odl WHERE odl.order_id = o.id
    ))
    ORDER BY order_date DESC
");
$stmt->bind_param("is", $user_id, $deliveryman['district']);
$stmt->execute();
$orders_result = $stmt->get_result();
$orders = $orders_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch deliveryman stats
$stmt = $conn->prepare("SELECT 
                             (SELECT COUNT(*) FROM orders o
                             JOIN order_deliveryman_log odl ON o.id = odl.order_id
                             WHERE odl.deliveryman_id = ? AND o.status = 'complete') as completed_orders,
                             (SELECT COUNT(*) FROM orders o
                             JOIN order_deliveryman_log odl ON o.id = odl.order_id
                             WHERE odl.deliveryman_id = ? AND o.status != 'complete') as orders_to_deliver");
$stmt->bind_param("ii", $user_id, $user_id);
$stmt->execute();
$stats_result = $stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stmt->close();

// Fetch recent activity
$stmt = $conn->prepare("SELECT o.id AS order_id, o.status, o.order_date, odl.id AS log_id
                         FROM orders o
                         JOIN order_deliveryman_log odl ON o.id = odl.order_id
                         WHERE odl.deliveryman_id = ?
                         ORDER BY o.order_date DESC LIMIT 5");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$activity_result = $stmt->get_result();
$activities = $activity_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deliveryman Dashboard - GlamGo</title>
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
        .status-confirmed {
            background-color: #2563eb;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 8px;
        }
        .status-order_ready_to_delivery {
            background-color: #7c3aed;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 8px;
        }
        .status-on_the_way {
            background-color: #f59e0b;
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
        .action-button-ready {
            background-color: #2563eb;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-ready:hover {
            background-color: #1d4ed8;
            transform: translateY(-2px);
        }
        .action-button-on-the-way {
            background-color: #f59e0b;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-on-the-way:hover {
            background-color: #d97706;
            transform: translateY(-2px);
        }
        .action-button-delivered {
            background-color: #10b981;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-delivered:hover {
            background-color: #059669;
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
        .action-buttons {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 shadow-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="nav-title">GlamGo Delivery Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="deliveryman_profile.php" class="nav-link text-lg font-medium hover:text-pink-200">Profile</a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Main Section -->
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

        <!-- Deliveryman Details -->
        <div class="bg-white p-8 rounded-lg card-shadow max-w-md mx-auto mb-12 fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6 text-center">Your Profile Details</h3>
            <div class="space-y-4 text-gray-700 text-center">
                <?php if (!empty($deliveryman['image'])): ?>
                    <img src="<?php echo htmlspecialchars($deliveryman['image']); ?>" alt="Profile Image" class="profile-image mx-auto mb-4">
                <?php else: ?>
                    <div class="no-image">No Image</div>
                <?php endif; ?>
                <div class="profile-detail">
                    <i class="fas fa-user profile-icon"></i>
                    <p><strong class="text-gray-900">Full Name:</strong> <?php echo htmlspecialchars($deliveryman['name']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-envelope profile-icon"></i>
                    <p><strong class="text-gray-900">Email Address:</strong> <?php echo htmlspecialchars($deliveryman['email']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-map-marker-alt profile-icon"></i>
                    <p><strong class="text-gray-900">Assigned District:</strong> <?php echo htmlspecialchars($deliveryman['district']); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-car profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Type:</strong> <?php echo htmlspecialchars($deliveryman['vehicle_type'] ?? 'Not specified'); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-copyright profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Brand:</strong> <?php echo htmlspecialchars($deliveryman['vehicle_brand'] ?? 'Not specified'); ?></p>
                </div>
                <div class="profile-detail">
                    <i class="fas fa-id-card profile-icon"></i>
                    <p><strong class="text-gray-900">Vehicle Registration Number:</strong> <?php echo htmlspecialchars($deliveryman['vehicle_number'] ?? 'Not specified'); ?></p>
                </div>
            </div>
        </div>

        <!-- Stats Section -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-10 fade-in">
            <div class="dashboard-card">
                <i class="fas fa-check-circle dashboard-icon"></i>
                <h3>Completed Orders</h3>
                <p><?php echo htmlspecialchars($stats['completed_orders']); ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-truck dashboard-icon"></i>
                <h3>Orders to Deliver</h3>
                <p><?php echo htmlspecialchars($stats['orders_to_deliver']); ?></p>
            </div>
        </div>

        <!-- Unified Orders Section -->
        <?php if ($orders && count($orders) > 0): ?>
            <div class="table-container fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Orders in Your District</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-separate border-spacing-y-2">
                        <thead>
                            <tr class="table-header">
                                <th>Order ID</th>
                                <th>Product Name</th>
                                <th>Phone</th>
                                <th>User Name</th>
                                <th>Delivery Address</th>
                                <th>Shop Name</th>
                                <th>Shop District</th>
                                <th>Order District</th>
                                <th>Payment Method</th>
                                <th>Order Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody class="table-body">
                            <?php foreach ($orders as $order): ?>
                                <tr class="table-row-hover">
                                    <td><?php echo htmlspecialchars($order['order_id']); ?></td>
                                    <td><?php echo htmlspecialchars($order['product_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($order['phone']); ?></td>
                                    <td><?php echo htmlspecialchars($order['user_name']); ?></td>
                                    <td><?php echo htmlspecialchars($order['delivery_address']); ?></td>
                                    <td><?php echo htmlspecialchars($order['shop_name']); ?></td>
                                    <td><?php echo htmlspecialchars($order['shop_district']); ?></td>
                                    <td><?php echo htmlspecialchars($order['order_district']); ?></td>
                                    <td><?php echo htmlspecialchars($order['payment_method']); ?></td>
                                    <td><?php echo htmlspecialchars($order['order_date']); ?></td>
                                    <td>
                                        <span class="<?php 
                                            switch ($order['status']) {
                                                case 'confirmed':
                                                    echo 'status-confirmed';
                                                    break;
                                                case 'order_ready_to_delivery':
                                                    echo 'status-order_ready_to_delivery';
                                                    break;
                                                case 'on_the_way':
                                                    echo 'status-on_the_way';
                                                    break;
                                                case 'complete':
                                                    echo 'status-complete';
                                                    break;
                                                case 'order_in_your_district_warehouse':
                                                    echo 'status-default';
                                                    break;
                                                default:
                                                    echo 'status-default';
                                            }
                                        ?>">
                                            <?php 
                                                switch ($order['status']) {
                                                    case 'confirmed':
                                                        echo 'Confirmed';
                                                        break;
                                                    case 'order_ready_to_delivery':
                                                        echo 'Order Ready to Delivery';
                                                        break;
                                                    case 'on_the_way':
                                                        echo 'On the Way';
                                                        break;
                                                    case 'complete':
                                                        echo 'Delivered';
                                                        break;
                                                    case 'order_in_your_district_warehouse':
                                                        echo 'Available (in warehouse)';
                                                        break;
                                                    default:
                                                        echo 'Pending';
                                                }
                                            ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <?php if ($order['status'] !== 'complete'): ?>
                                                <form action="update_order_status.php" method="POST">
                                                    <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['order_id']); ?>">
                                                    <button type="submit" name="status" value="order_ready_to_delivery" class="action-button-ready btn-hover">Ready for Delivery</button>
                                                    <button type="submit" name="status" value="on_the_way" class="action-button-on-the-way btn-hover">On the Way</button>
                                                    <button type="submit" name="status" value="complete" class="action-button-delivered btn-hover">Delivered</button>
                                                </form>
                                            <?php else: ?>
                                                <form action="" method="POST">
                                                    <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['order_id']); ?>">
                                                    <button type="submit" name="delete_order" class="delete-button btn-hover" onclick="return confirm('Are you sure you want to delete this completed order?')">Delete</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="table-container fade-in">
                <p class="text-gray-600 text-lg text-center">No orders available or assigned to you at the moment.</p>
            </div>
        <?php endif; ?>
    </section>
</body>
</html>
<?php
$conn->close();
?>