<?php
include 'db_connect.php';
$district_search = isset($_GET['district_search']) ? $_GET['district_search'] : '';
$district_query = "SELECT DISTINCT district FROM shops";
if (!empty($district_search)) {
    $district_query .= " WHERE district LIKE ?";
}
$stmt = $conn->prepare($district_query);
if (!empty($district_search)) {
    $search_term = "%" . $district_search . "%";
    $stmt->bind_param("s", $search_term);
}
$stmt->execute();
$districts = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shops - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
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
                <a href="cart.php" class="hover:text-pink-200">Cart</a>
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Shops Section -->
    <section class="container mx-auto py-12 px-4">
        <h2 class="text-3xl font-semibold mb-8 text-center text-gray-800">Our Shops by District</h2>
        <!-- Search Districts -->
        <div class="mb-6 flex gap-2">
            <form method="GET" action="" class="flex gap-2 w-full max-w-md mx-auto">
                <input type="text" name="district_search" class="form-input" value="<?php echo htmlspecialchars($district_search); ?>" placeholder="Search by district...">
                <button type="submit" class="search-button">Search</button>
            </form>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php while ($row = $districts->fetch_assoc()) { ?>
                <div class="bg-white p-6 rounded-lg shadow-lg card-hover">
                    <h3 class="text-xl font-semibold text-gray-800 mb-3"><?php echo htmlspecialchars($row['district']); ?></h3>
                    <p class="text-gray-600 mb-4">Discover unique shops in <?php echo htmlspecialchars($row['district']); ?> offering top-notch services.</p>
                    <a href="user_shop_details.php?district=<?php echo urlencode($row['district']); ?>" 
                       class="bg-pink-600 text-white py-2 px-4 rounded-lg hover:bg-pink-700 transition duration-300 inline-block w-full text-center">
                        View Shops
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