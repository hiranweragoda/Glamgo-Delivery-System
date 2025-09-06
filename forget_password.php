<?php
session_start();
include 'db_connect.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $_POST['email'];
    $old_password = $_POST['old_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Initialize variables
    $table = '';
    $account_type = '';
    $account_found = false;

    // Check admins table first
    $stmt = $conn->prepare("SELECT * FROM admins WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $table = 'admins';
        $account_type = 'admin';
        $account_found = true;
        $stored_password = $row['password'];
        $stmt->close();
    } else {
        $stmt->close();
        // Check users table
        $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $table = 'users';
            $account_type = $row['role'];
            $account_found = true;
            $stored_password = $row['password'];
            $stmt->close();
        } else {
            $stmt->close();
            // Check staff table
            $stmt = $conn->prepare("SELECT * FROM staff WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $table = 'staff';
                $account_type = 'staff';
                $account_found = true;
                $stored_password = $row['password'];
                $stmt->close();
            } else {
                $stmt->close();
                // Check rides table
                $stmt = $conn->prepare("SELECT * FROM rides WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    $table = 'rides';
                    $account_type = 'ride';
                    $account_found = true;
                    $stored_password = $row['password'];
                    $stmt->close();
                } else {
                    $stmt->close();
                    // Check deliverymen table
                    $stmt = $conn->prepare("SELECT * FROM deliverymen WHERE email = ?");
                    $stmt->bind_param("s", $email);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($result->num_rows > 0) {
                        $row = $result->fetch_assoc();
                        $table = 'deliverymen';
                        $account_type = 'deliveryman';
                        $account_found = true;
                        $stored_password = $row['password'];
                        $stmt->close();
                    }
                }
            }
        }
    }

    // Process password change if account is found
    if ($account_found) {
        // Verify old password
        if (password_verify($old_password, $stored_password)) {
            // Verify new passwords match
            if ($new_password === $confirm_password) {
                // Hash the new password
                $hashed_new_password = password_hash($new_password, PASSWORD_DEFAULT);
                // Update password in the appropriate table
                $stmt = $conn->prepare("UPDATE $table SET password = ? WHERE email = ?");
                $stmt->bind_param("ss", $hashed_new_password, $email);
                if ($stmt->execute()) {
                    $success = "Password changed successfully for $account_type account!";
                } else {
                    $error = "Error updating password: " . $conn->error;
                }
                $stmt->close();
            } else {
                $error = "New passwords do not match";
            }
        } else {
            $error = "Invalid old password";
        }
    } else {
        $error = "No account found with this email";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - GlamGo</title>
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
        .password-card {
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
        .btn-password {
            background: linear-gradient(to right, #ec4899, #f472b6);
            color: white;
            font-weight: 600;
            padding: 0.75rem;
            border-radius: 8px;
            transition: background 0.3s ease, transform 0.2s ease;
        }
        .btn-password:hover {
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
    <div class="password-card">
        <h2 class="text-3xl font-bold text-gray-800 mb-6 text-center">Change Password</h2>
        <?php if (isset($error)): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if (isset($success)): ?>
            <div class="success-message"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <form method="POST" action="">
            <div class="mb-5">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                <input type="email" name="email" id="email" class="form-input" required>
            </div>
            <div class="mb-5">
                <label for="old_password" class="block text-sm font-medium text-gray-700 mb-2">Old Password</label>
                <input type="password" name="old_password" id="old_password" class="form-input" required>
            </div>
            <div class="mb-5">
                <label for="new_password" class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                <input type="password" name="new_password" id="new_password" class="form-input" required>
            </div>
            <div class="mb-6">
                <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                <input type="password" name="confirm_password" id="confirm_password" class="form-input" required>
            </div>
            <button type="submit" class="btn-password w-full">Change Password</button>
        </form>
        <p class="mt-6 text-center text-sm text-gray-600">
            Back to <a href="login.php" class="link-hover font-medium">Login</a>
        </p>
    </div>
</body>
</html>
<?php
$conn->close();
?>