<?php
include 'db_connect.php';
$district = isset($_GET['district']) ? $_GET['district'] : '';
$shop_search = isset($_GET['shop_search']) ? $_GET['shop_search'] : '';
$shops_query = "SELECT * FROM shops WHERE district = ?";
if (!empty($shop_search)) {
    $shops_query .= " AND name LIKE ?";
}
$stmt = $conn->prepare($shops_query);
if (!empty($shop_search)) {
    $search_term = "%" . $shop_search . "%";
    $stmt->bind_param("ss", $district, $search_term);
} else {
    $stmt->bind_param("s", $district);
}
$stmt->execute();
$shops = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shops in <?php echo htmlspecialchars($district); ?> - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
        .card-hover {
            transition: transform 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease;
            border: 1px solid transparent;
            position: relative;
            overflow: hidden;
        }
        .card-hover::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(
                90deg,
                transparent,
                rgba(255, 215, 0, 0.2),
                transparent
            );
            transition: 0.5s;
        }
        .card-hover:hover::before {
            left: 100%;
        }
        .card-hover:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            border-color: #ffd700; /* Gold border on hover */
        }
        .gradient-bg {
            background: linear-gradient(135deg, #ec4899 0%, #f472b6 100%);
        }
        .icon-text {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .icon-text i {
            color: #ec4899; /* Pink icon color to match theme */
            font-size: 1.0rem;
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
    </style>
</head>
<body class="bg-gray-50">
    <!-- Navigation Bar -->
    <nav class="bg-pink-600 text-white p-4">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="user_home_pg.php" class="hover:text-pink-200">Home</a>
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Shops Section -->
    <section class="container mx-auto py-12 px-4">
        <h2 class="text-3xl font-semibold mb-8 text-center text-gray-800">Our Shops in <?php echo htmlspecialchars($district); ?></h2>
        <!-- Search Shops -->
        <div class="mb-6 flex gap-2">
            <form method="GET" action="" class="flex gap-2 w-full max-w-md mx-auto">
                <input type="hidden" name="district" value="<?php echo htmlspecialchars($district); ?>">
                <input type="text" name="shop_search" class="form-input" value="<?php echo htmlspecialchars($shop_search); ?>" placeholder="Search by shop name...">
                <button type="submit" class="search-button">Search</button>
            </form>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php while ($shop = $shops->fetch_assoc()) { ?>
                <div class="bg-white p-6 rounded-lg shadow-lg card-hover">
                    <?php if (isset($shop['photo']) && $shop['photo']) { ?>
                        <img src="<?php echo htmlspecialchars($shop['photo']); ?>" alt="<?php echo htmlspecialchars($shop['name']); ?>" class="w-full h-48 object-cover mb-4 rounded-lg">
                    <?php } else { ?>
                        <div class="w-full h-48 bg-gray-200 flex items-center justify-center mb-4 rounded-lg">
                            <span class="text-gray-500">No Photo Available</span>
                        </div>
                    <?php } ?>
                    <h3 class="text-xl font-semibold text-gray-800 mb-2"><?php echo htmlspecialchars($shop['name']); ?></h3>
                    <p class="text-gray-600 mb-2 icon-text"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($shop['address']); ?></p>
                    <p class="text-gray-600 mb-4 icon-text"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($shop['phone']); ?></p>
                    <a href="user_products.php?shop_id=<?php echo htmlspecialchars($shop['id']); ?>" 
                       class="bg-pink-600 text-white py-2 px-4 rounded-lg hover:bg-pink-700 transition duration-300 inline-block w-full text-center">
                        View Products
                    </a>
                </div>
            <?php } ?>
        </div>
    </section>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>