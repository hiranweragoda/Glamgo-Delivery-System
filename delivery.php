<?php
session_start();
include 'db_connect.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['message'] = "Please log in to proceed to checkout.";
    header("Location: user.php");
    exit();
}

// Handle delivery form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $address = isset($_POST['address']) ? trim($_POST['address']) : '';
    $city = isset($_POST['city']) ? trim($_POST['city']) : '';
    $postal_code = isset($_POST['postal_code']) ? trim($_POST['postal_code']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';

    if (empty($address) || empty($city) || empty($postal_code) || empty($phone)) {
        $_SESSION['message'] = "All delivery fields are required.";
    } else {
        // Store delivery info in session (or database, depending on your needs)
        $_SESSION['delivery_info'] = [
            'address' => $address,
            'city' => $city,
            'postal_code' => $postal_code,
            'phone' => $phone
        ];
        $_SESSION['message'] = "Delivery information saved. Proceed to payment.";
        header("Location: checkout.php"); // Redirect to final checkout page
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Information - CosmoShop</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <nav class="bg-pink-600 text-white p-4">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">CosmoShop</div>
            <div class="flex space-x-4 items-center">
                <a href="index.php" class="hover:text-pink-200">Home</a>
                <a href="about.php" class="hover:text-pink-200">About Us</a>
                <a href="shops.php" class="hover:text-pink-200">Shops</a>
                <a href="cart.php" class="hover:text-pink-200">Cart</a>
                <form action="search.php" method="GET" class="flex">
                    <input type="text" name="query" placeholder="Search Products" class="p-2 rounded-l text-black">
                    <button type="submit" class="bg-pink-800 p-2 rounded-r hover:bg-pink-700">Search</button>
                </form>
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Enter Delivery Information</h2>
        <div class="bg-white p-6 rounded shadow max-w-md mx-auto">
            <?php
            if (isset($_SESSION['message'])) {
                echo "<p class='text-red-600 text-center mb-4'>" . htmlspecialchars($_SESSION['message']) . "</p>";
                unset($_SESSION['message']);
            }
            ?>
            <form action="delivery.php" method="POST">
                <div class="mb-4">
                    <label for="address" class="block text-gray-700">Address</label>
                    <input type="text" id="address" name="address" class="w-full p-2 border rounded" required>
                </div>
                <div class="mb-4">
                    <label for="city" class="block text-gray-700">City</label>
                    <input type="text" id="city" name="city" class="w-full p-2 border rounded" required>
                </div>
                <div class="mb-4">
                    <label for="postal_code" class="block text-gray-700">Postal Code</label>
                    <input type="text" id="postal_code" name="postal_code" class="w-full p-2 border rounded" required>
                </div>
                <div class="mb-4">
                    <label for="phone" class="block text-gray-700">Phone Number</label>
                    <input type="text" id="phone" name="phone" class="w-full p-2 border rounded" required>
                </div>
                <button type="submit" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 w-full">Save and Proceed</button>
            </form>
        </div>
    </section>

    <footer class="bg-pink-600 text-white p-4 text-center">
        <p>© 2025 CosmoShop. All rights reserved.</p>
    </footer>
</body>
</html>