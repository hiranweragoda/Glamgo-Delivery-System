<?php
session_start();
include 'db_connect.php'; // Ensure this file correctly connects to your database

$error = ''; // Initialize error message

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $_POST['email'];
    $password = $_POST['password'];

    // Define roles, their corresponding database tables, and dashboard pages
    $role_config = [
        'admin' => ['table' => 'admins', 'dashboard' => 'admin.php'],
        'staff' => ['table' => 'staff', 'dashboard' => 'staff_page.php'],
        'user' => ['table' => 'users', 'dashboard' => 'user_home_pg.php'],
        'ride' => ['table' => 'rides', 'dashboard' => 'rides_home.php'],
        'deliveryman' => ['table' => 'deliverymen', 'dashboard' => 'deliverymen_home.php']
    ];

    $found_user = false; // Flag to check if user is found in any table

    // Iterate through roles to find the user
    foreach ($role_config as $role_name => $config) {
        $table = $config['table'];
        $dashboard = $config['dashboard'];

        // Prepare and execute the query for the current table
        $stmt = $conn->prepare("SELECT id, password FROM $table WHERE email = ?");
        if ($stmt === false) {
            $error = "Database query preparation failed for table $table: " . $conn->error;
            continue;
        }
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            // Verify the hashed password
            if (password_verify($password, $row['password'])) {
                // User found and password verified
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['role'] = $role_name;
                $found_user = true;
                header("Location: $dashboard");
                exit();
            }
        }
        $stmt->close();
    }

    // If loop finishes and user is not found or password didn't match
    if (!$found_user) {
        $error = "Invalid email or password, or no account found for the provided credentials.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, rgba(236, 72, 153, 0.7), rgba(139, 92, 246, 0.7)), url('back.jpg') no-repeat center center fixed;
            background-size: cover;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 12px;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
            padding: 2.5rem;
            width: 100%;
            max-width: 400px;
            animation: fadeIn 0.5s ease-in-out;
        }
        @keyframes fadeIn {
            0% { opacity: 0; transform: translateY(20px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .form-input {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-input:focus {
            outline: none;
            border-color: #ec4899;
            box-shadow: 0 0 0 3px rgba(236, 72, 153, 0.2);
        }
        .btn-login {
            background: linear-gradient(to right, #ec4899, #f472b6);
            color: white;
            font-weight: 600;
            padding: 0.75rem;
            border-radius: 8px;
            transition: background 0.3s ease, transform 0.2s ease;
        }
        .btn-login:hover {
            background: linear-gradient(to right, #db2777, #e879f9);
            transform: scale(1.05);
        }
        .error-message {
            background-color: #fee2e2;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            text-align: center;
        }
        .success-message {
            background-color: #d1fae5;
            border-left: 4px solid #10b981;
            color: #065f46;
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            text-align: center;
        }
        .link-hover {
            color: #ec4899;
            transition: color 0.3s ease;
        }
        .link-hover:hover {
            color: #db2777;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h2 class="text-3xl font-bold text-gray-800 mb-6 text-center">GlamGo Login</h2>
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="success-message"><?php echo htmlspecialchars($_SESSION['success_message']); ?></div>
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>
        <form method="POST" action="">
            <div class="mb-5">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                <input type="email" name="email" id="email" class="form-input" required>
            </div>
            <div class="mb-5">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                <input type="password" name="password" id="password" class="form-input" required>
            </div>
            <button type="submit" class="btn-login w-full">Login</button>
        </form>
        <p class="mt-6 text-center text-sm text-gray-600">
            Don't have an account? <a href="signup.php" class="link-hover font-medium">Sign Up</a> |
            <a href="forget_password.php" class="link-hover font-medium">Change Password</a>
        </p>
    </div>
</body>
</html>
<?php
$conn->close();
?>