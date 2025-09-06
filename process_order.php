<?php
if ($_SERVER["REQUEST_METHOD"] == "POST") {
  $name = htmlspecialchars($_POST['name']);
  $email = htmlspecialchars($_POST['email']);
  $address = htmlspecialchars($_POST['address']);
  $payment = htmlspecialchars($_POST['payment']);

  // Simulate order processing (e.g., save to database or send email)
  $order_details = "Order placed by: $name\nEmail: $email\nAddress: $address\nPayment Method: $payment\n";
  file_put_contents('orders.txt', $order_details, FILE_APPEND);

  // Clear cart after order
  echo '<script>localStorage.removeItem("cart");</script>';
  
  // Display confirmation
  echo '<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order Confirmation - CosmoGlow</title>
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
  <link rel="stylesheet" href="styles.css">
</head>
<body class="bg-gray-100">
  <nav class="bg-pink-600 text-white p-4 sticky top-0">
    <div class="container mx-auto flex justify-between items-center">
      <h1 class="text-2xl font-bold">CosmoGlow</h1>
      <div>
        <a href="index.html" class="px-4 hover:underline">Home</a>
        <a href="cart.html" class="px-4 hover:underline">Cart (<span id="cart-count">0</span>)</a>
      </div>
    </div>
  </nav>
  <section class="py-12 text-center">
    <div class="container mx-auto">
      <h2 class="text-3xl font-bold mb-4">Thank You for Your Order!</h2>
      <p class="text-lg mb-6">Your order has been received. We will contact you soon at ' . $email . '.</p>
      <a href="index.html" class="bg-pink-600 text-white px-6 py-3 rounded-full hover:bg-pink-700">Continue Shopping</a>
    </div>
  </section>
  <footer class="bg-pink-600 text-white p-4 text-center">
    <p>&copy; 2025 CosmoGlow. All rights reserved.</p>
  </footer>
</body>
</html>';
}
?>