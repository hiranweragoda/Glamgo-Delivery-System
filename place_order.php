<?php
session_start();
include 'db_connect.php';

// Check if user is logged in (optional, depending on your setup)
if (!isset($_SESSION['user_id']) && !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit();
}

// Check if the request method is POST (form submission)
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    die("Invalid request method.");
}

// Retrieve form data
$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : NULL; // NULL if user is not logged in
$shop_id = isset($_POST['shop_id']) ? (int)$_POST['shop_id'] : 0; // Shop ID from form
$name = $_POST['name'] ?? '';
$address = $_POST['address'] ?? '';
$phone = $_POST['phone'] ?? '';
$district = $_POST['district'] ?? '';
$payment_method = $_POST['payment_method'] ?? '';
$subtotal = isset($_POST['subtotal']) ? (float)$_POST['subtotal'] : 0.00;
$delivery_fee = isset($_POST['delivery_fee']) ? (float)$_POST['delivery_fee'] : 0.00;
$total = isset($_POST['total']) ? (float)$_POST['total'] : 0.00;
$order_items = $_POST['order_items'] ?? ''; // Could be JSON or serialized data
$status = 'Pending'; // Default status for new orders
$installment_months = isset($_POST['installment_months']) ? (int)$_POST['installment_months'] : NULL;
$koko_number = $_POST['koko_number'] ?? NULL;

// Validate required fields
if (empty($shop_id) || $shop_id <= 0) {
    die("Error: Invalid or missing shop ID.");
}
if (empty($name) || empty($address) || empty($phone) || empty($district) || empty($payment_method) || empty($order_items)) {
    die("Error: Missing required fields.");
}
if ($subtotal <= 0 || $delivery_fee < 0 || $total <= 0) {
    die("Error: Invalid pricing information.");
}

// Validate that the shop_id exists in the shops table
$stmt = $conn->prepare("SELECT id FROM shops WHERE id = ?");
$stmt->bind_param("i", $shop_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    die("Error: Shop ID does not exist.");
}
$stmt->close();

// Insert the order into the orders table
$stmt = $conn->prepare("INSERT INTO orders (user_id, shop_id, name, address, phone, district, payment_method, subtotal, delivery_fee, total, order_items, order_date, status, installment_months, koko_number) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)");
$stmt->bind_param("iisssssdddsiss", 
    $user_id, 
    $shop_id, 
    $name, 
    $address, 
    $phone, 
    $district, 
    $payment_method, 
    $subtotal, 
    $delivery_fee, 
    $total, 
    $order_items, 
    $status, 
    $installment_months, 
    $koko_number
);

if ($stmt->execute()) {
    // Order placed successfully
    $order_id = $stmt->insert_id; // Get the ID of the newly inserted order
    $_SESSION['success'] = "Order placed successfully! Order ID: $order_id";
    header("Location: order_confirmation.php");
    exit();
} else {
    die("Error placing order: " . $stmt->error);
}

$stmt->close();
$conn->close();
?>