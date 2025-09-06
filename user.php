<?php
session_start();
include 'db_connect.php';

// Ensure database connection is successful
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if (empty($username) || empty($password)) {
        $_SESSION['message'] = "Username and password are required.";
    } else {
        // Prepare and execute the query to check user credentials
        $stmt = $conn->prepare("SELECT id, username, password FROM users WHERE username = ?");
        if ($stmt === false) {
            $_SESSION['message'] = "Database query preparation failed: " . htmlspecialchars($conn->error);
        } else {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();

            // Verify password and set session
            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true); // Enhance session security
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['message'] = "Login successful! Welcome, " . htmlspecialchars($user['username']) . ".";
                header("Location: user.php");
                exit();
            } else {
                $_SESSION['message'] = "Invalid username or password.";
            }
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Login - CosmoShop</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <!-- Navigation Bar -->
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
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="logout.php" class="hover:text-pink-200">Logout</a>
                <?php else: ?>
                    <a href="user.php" class="hover:text-pink-200">Login/Signup</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Login Section -->
    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Login to Your Account</h2>
        <div class="bg-white p-6 rounded shadow max-w-md mx-auto">
            <?php
            if (isset($_SESSION['message'])) {
                echo "<p class='text-red-600 text-center mb-4'>" . htmlspecialchars($_SESSION['message']) . "</p>";
                unset($_SESSION['message']);
            }
            ?>
            <?php if (!isset($_SESSION['user_id'])): ?>
                <form action="user.php" method="POST">
                    <div class="mb-4">
                        <label for="username" class="block text-gray-700">Username</label>
                        <input type="text" id="username" name="username" class="w-full p-2 border rounded" required>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="block text-gray-700">Password</label>
                        <input type="password" id="password" name="password" class="w-full p-2 border rounded" required>
                    </div>
                    <button type="submit" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 w-full">Login</button>
                </form>
                <p class="mt-4 text-center">Don't have an account? <a href="signup.php" class="text-pink-600 hover:underline">Sign up here</a>.</p>
            <?php else: ?>
                <p class="text-center text-gray-700">Welcome, <?php echo htmlspecialchars(isset($_SESSION['username']) ? $_SESSION['username'] : 'User'); ?>!</p>
                <p class="text-center mt-4"><a href="cart.php" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700">Go to Cart</a></p>
            <?php endif; ?>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-pink-600 text-white p-4 text-center">
        <p>© 2025 CosmoShop. All rights reserved.</p>
    </footer>
</body>
</html>