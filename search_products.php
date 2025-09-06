<?php
include 'db_connect.php';

$shop_id = isset($_GET['shop_id']) ? $_GET['shop_id'] : '';
$query = isset($_GET['query']) ? $_GET['query'] : '';

if ($shop_id) {
    $sql = "SELECT * FROM products WHERE shop_id = '$shop_id'";
    if ($query) {
        $sql .= " AND name LIKE '%$query%'";
    }
    $products = $conn->query($sql);
} else {
    $products = null;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Results - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <nav class="bg-pink-600 text-white p-4">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="index.html" class="hover:text-pink-200">Home</a>
                <a href="about.html" class="hover:text-pink-200">About Us</a>
                <a href="shops.php" class="hover:text-pink-200">Shops</a>
                <a href="cart.php" class="hover:text-pink-200">Cart</a>
                <form action="search.php" method="GET" class="flex">
                    <input type="text" name="query" placeholder="Search Products" class="p-2 rounded-l text-black">
                    <button type="submit" class="bg-pink-800 p-2 rounded-r hover:bg-pink-700">Search</button>
                </form>
                <a href="login.php" class="hover:text-pink-200">Login/Signup</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Search Results</h2>
        <?php if ($shop_id && $products) { ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <?php while ($product = $products->fetch_assoc()) { ?>
                    <div class="bg-white p-4 rounded shadow">
                        <img src="<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" class="w-full h-48 object-cover mb-4 rounded">
                        <h3 class="text-lg font-semibold"><?php echo htmlspecialchars($product['name']); ?></h3>
                        <p class="text-gray-600">LKR <?php echo htmlspecialchars($product['price']); ?></p>
                        <a href="product_details.php?product_id=<?php echo htmlspecialchars($product['id']); ?>" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 mt-4 inline-block">View Details</a>
                    </div>
                <?php } ?>
            </div>
            <?php if ($products->num_rows == 0) { ?>
                <p class="text-center text-gray-600">No products found.</p>
            <?php } ?>
        <?php } else { ?>
            <p class="text-center text-gray-600">Please select a shop and enter a search query.</p>
        <?php } ?>
    </section>
</body>
</html>