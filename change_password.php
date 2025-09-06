<?php
session_start();
include 'db_connect.php';

$error = '';
$success = '';
$account_type = '';
$account_found = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $_POST['email'];
    $old_password = $_POST['old_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Validate inputs
    if (empty($email) || empty($old_password) || empty($new_password) || empty($confirm_password)) {
        $error = "All fields are required";
    } elseif ($new_password !== $confirm_password) {
        $error = "New passwords do not match";
    } elseif (strlen($new_password) < 8) {
        $error = "New password must be at least 8 characters long";
    } else {
        // Check tables in order: users, staff, rides, deliverymen
        $tables = [
            'users' => 'users',
            'staff' => 'staff',
            'rides' => 'ride',
            'deliverymen' => 'deliveryman'
        ];

        foreach ($tables as $table => $role) {
            $sql = "SELECT * FROM $table WHERE email = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $account_found = true;
                $account_type = $role;
                $row = $result->fetch_assoc();

                // Verify old password
                if ($old_password === $row['password']) {
                    // Update password
                    $sql_update = "UPDATE $table SET password = ? WHERE email = ?";
                    $stmt_update = $conn->prepare($sql_update);
                    $stmt_update->bind_param("ss", $new_password, $email);
                    
                    if ($stmt_update->execute()) {
                        $success = "Password updated successfully for $role account";
                    } else {
                        $error = "Error updating password";
                    }
                    $stmt_update->close();
                    break;
                } else {
                    $error = "Incorrect old password";
                    break;
                }
            }
            $stmt->close();
        }

        if (!$account_found) {
            $error = "No account found with this email";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - CosmoShop</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 flex items-center justify-center h-screen">
    <div class="bg-white p-8 rounded shadow-md w-full max-w-md">
        <h2 class="text-2xl font-bold mb-6 text-center">Change Password</h2>
        
        <?php if ($error): ?>
            <p class="text-red-500 mb-4"><?php echo $error; ?></p>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <p class="text-green-500 mb-4"><?php echo $success; ?></p>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-4">
                <label for="email" class="block text-gray-700">Email</label>
                <input type="email" name="email" class="w-full p-2 border rounded" required
                       value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>">
            </div>
            <div class="mb-4">
                <label for="old_password" class="block text-gray-700">Current Password</label>
                <input type="password" name="old_password" class="w-full p-2 border rounded" required>
            </div>
            <div class="mb-4">
                <label for="new_password" class="block text-gray-700">New Password</label>
                <input type="password" name="new_password" class="w-full p-2 border rounded" required>
            </div>
            <div class="mb-4">
                <label for="confirm_password" class="block text-gray-700">Confirm New Password</label>
                <input type="password" name="confirm_password" class="w-full p-2 border rounded" required>
            </div>
            <button type="submit" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 w-full">
                Change Password
            </button>
        </form>
        <p class="mt-4 text-center">
            Back to <a href="login.php" class="text-pink-600 hover:underline">Login</a>
        </p>
    </div>
</body>
</html>