<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Fetch admin details
$admin_id = $_SESSION['user_id'];
$admin_query = "SELECT name, email, photo FROM admins WHERE id = ?";
$stmt = $conn->prepare($admin_query);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin_result = $stmt->get_result();
$admin = $admin_result->fetch_assoc();
$stmt->close();

// Fetch counts for dashboard
$users_count_query = "SELECT COUNT(*) as count FROM users WHERE role = 'user'";
$staff_count_query = "SELECT COUNT(*) as count FROM staff";
$rides_count_query = "SELECT COUNT(*) as count FROM rides";
$deliverymen_count_query = "SELECT COUNT(*) as count FROM deliverymen";
$shops_count_query = "SELECT COUNT(*) as count FROM shops";
$products_count_query = "SELECT COUNT(*) as count FROM products";
$orders_count_query = "SELECT COUNT(*) as count FROM orders";
$refunds_count_query = "SELECT COUNT(*) as count FROM refunds";
$warehouses_count_query = "SELECT COUNT(*) as count FROM warehouses";
$canceled_orders_count_query = "SELECT COUNT(*) as count FROM canceled_orders";
$admins_count_query = "SELECT COUNT(*) as count FROM admins";
$order_status_log_count_query = "SELECT COUNT(*) as count FROM order_status_log";

$users_count_result = $conn->query($users_count_query);
$staff_count_result = $conn->query($staff_count_query);
$rides_count_result = $conn->query($rides_count_query);
$deliverymen_count_result = $conn->query($deliverymen_count_query);
$shops_count_result = $conn->query($shops_count_query);
$products_count_result = $conn->query($products_count_query);
$orders_count_result = $conn->query($orders_count_query);
$refunds_count_query_result = $conn->query($refunds_count_query);
$warehouses_count_result = $conn->query($warehouses_count_query);
$canceled_orders_count_result = $conn->query($canceled_orders_count_query);
$admins_count_result = $conn->query($admins_count_query);
$order_status_log_count_result = $conn->query($order_status_log_count_query);

// Check for query errors and fetch counts
if ($users_count_result && $staff_count_result && $rides_count_result && 
    $deliverymen_count_result && $shops_count_result && $products_count_result &&
    $orders_count_result && $refunds_count_query_result && $warehouses_count_result &&
    $canceled_orders_count_result && $admins_count_result && $order_status_log_count_result) {
    $users_count = $users_count_result->fetch_assoc()['count'];
    $staff_count = $staff_count_result->fetch_assoc()['count'];
    $rides_count = $rides_count_result->fetch_assoc()['count'];
    $deliverymen_count = $deliverymen_count_result->fetch_assoc()['count'];
    $shops_count = $shops_count_result->fetch_assoc()['count'];
    $products_count = $products_count_result->fetch_assoc()['count'];
    $orders_count = $orders_count_result->fetch_assoc()['count'];
    $refunds_count = $refunds_count_query_result->fetch_assoc()['count'];
    $warehouses_count = $warehouses_count_result->fetch_assoc()['count'];
    $canceled_orders_count = $canceled_orders_count_result->fetch_assoc()['count'];
    $admins_count = $admins_count_result->fetch_assoc()['count'];
    $order_status_log_count = $order_status_log_count_result->fetch_assoc()['count'];
} else {
    die("Error fetching dashboard counts: " . $conn->error);
}

$users_query = "SELECT id, name FROM users WHERE role = 'user'";
$users_result = $conn->query($users_query);
if ($users_result) {
    $users = $users_result->fetch_all(MYSQLI_ASSOC);
} else {
    die("Error fetching users: " . $conn->error);
}

$pending_messages_query = "SELECT sender_id, COUNT(*) as message_count 
                          FROM chat_messages 
                          WHERE receiver_id = ? AND seen = FALSE 
                          GROUP BY sender_id";
$stmt = $conn->prepare($pending_messages_query);
if ($stmt) {
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $pending_result = $stmt->get_result();
    $pending_users = [];
    while ($row = $pending_result->fetch_assoc()) {
        $pending_users[$row['sender_id']] = $row['message_count'];
    }
    $stmt->close();
} else {
    die("Error preparing pending messages query: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
       body {
            font-family: 'Poppins', sans-serif;
            background-image: url('images (1).jpeg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
        }
        .chat-container {
            max-height: 70vh;
            overflow-y: auto;
            padding: 1rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #f9fafb;
        }
        .message {
            max-width: 70%;
            margin-bottom: 1rem;
            padding: 0.75rem 1rem;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        .sent-message {
            background: linear-gradient(to right, #ec4899, #f472b6);
            color: white;
            margin-left: auto;
        }
        .received-message {
            background: #e0f7fa;
            color: #1f2937;
        }
        .message-time {
            font-size: 0.75rem;
            color: #6b7280;
            margin-top: 0.25rem;
        }
        .chat-box {
            display: none;
        }
        .chat-box.active {
            display: block;
        }
        .new-message-indicator {
            display: inline-block;
            background: #dc2626;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            text-align: center;
            font-size: 0.75rem;
            line-height: 20px;
            margin-left: 0.5rem;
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
        .dashboard-icon {
            font-size: 2rem;
            color: #ec4899;
            margin-bottom: 0.5rem;
        }
        .admin-photo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #fff;
        }
    </style>
</head>
<body class="bg-gray-50">
    <nav class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 shadow-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-3xl font-bold tracking-tight">GlamGo Admin</div>
            <div class="flex space-x-6 items-center">
                <a href="profile.php" class="nav-link text-lg font-medium hover:text-pink-200 flex items-center">
                    <img src="<?php echo htmlspecialchars($admin['photo'] ?: 'default_profile.jpg'); ?>" alt="Admin Photo" class="admin-photo mr-2">
                    Profile
                </a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
        <h2 class="text-3xl font-bold mb-8 text-center text-gray-800">Admin Dashboard</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
            <div class="dashboard-card">
                <i class="fas fa-users dashboard-icon"></i>
                <h3>Users</h3>
                <p><?php echo $users_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-user-tie dashboard-icon"></i>
                <h3>Staff</h3>
                <p><?php echo $staff_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-car dashboard-icon"></i>
                <h3>Rides</h3>
                <p><?php echo $rides_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-shipping-fast dashboard-icon"></i>
                <h3>Deliverymen</h3>
                <p><?php echo $deliverymen_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-store dashboard-icon"></i>
                <h3>Shops</h3>
                <p><?php echo $shops_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-box-open dashboard-icon"></i>
                <h3>Products</h3>
                <p><?php echo $products_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-shopping-cart dashboard-icon"></i>
                <h3>Orders</h3>
                <p><?php echo $orders_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-undo-alt dashboard-icon"></i>
                <h3>Refunds</h3>
                <p><?php echo $refunds_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-warehouse dashboard-icon"></i>
                <h3>Warehouses</h3>
                <p><?php echo $warehouses_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-ban dashboard-icon"></i>
                <h3>Canceled Orders</h3>
                <p><?php echo $canceled_orders_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-user-shield dashboard-icon"></i>
                <h3>Admins</h3>
                <p><?php echo $admins_count; ?></p>
            </div>
            <div class="dashboard-card">
                <i class="fas fa-history dashboard-icon"></i>
                <h3>Order Status Logs</h3>
                <p><?php echo $order_status_log_count; ?></p>
            </div>
        </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
    <a href="manage_shops_products.php" class="action-button flex items-center justify-center">
        <i class="fas fa-store mr-2"></i> Manage Shops & Products
    </a>
    <a href="manage_staff.php" class="action-button flex items-center justify-center">
        <i class="fas fa-user-tie mr-2"></i> Manage Staff
    </a>
    <a href="manage_warehouses.php" class="action-button flex items-center justify-center">
        <i class="fas fa-warehouse mr-2"></i> Manage Warehouses
    </a>
    <a href="orders.php" class="action-button flex items-center justify-center">
        <i class="fas fa-shopping-cart mr-2"></i> Orders
    </a>
    <a href="manage_rides.php" class="action-button flex items-center justify-center">
        <i class="fas fa-car mr-2"></i> Manage Rides
    </a>
    <a href="manage_deliverymen.php" class="action-button flex items-center justify-center">
        <i class="fas fa-shipping-fast mr-2"></i> Manage Delivery Men
    </a>
    <a href="processing_orders.php" class="action-button flex items-center justify-center">
        <i class="fas fa-cog mr-2"></i> Processing Orders
    </a>
    <a href="admin_chat.php" class="action-button flex items-center justify-center">
        <i class="fas fa-comments mr-2"></i> Chat with Users
    </a>
    <a href="all_orders.php" class="action-button flex items-center justify-center">
        <i class="fas fa-list-alt mr-2"></i> All Orders Management
    </a>
    <a href="manage_comments.php" class="action-button flex items-center justify-center">
        <i class="fas fa-comment-dots mr-2"></i> Manage Product Comments
    </a>
    <a href="manage_admins.php" class="action-button flex items-center justify-center">
        <i class="fas fa-user-shield mr-2"></i> Manage Admins
    </a>
    <a href="manage_canceled_orders.php" class="action-button flex items-center justify-center">
        <i class="fas fa-undo-alt mr-2"></i> Manage Refunds
    </a>
</div>
    </section>
</body>
</html>