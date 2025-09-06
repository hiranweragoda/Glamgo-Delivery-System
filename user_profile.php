<?php
session_start();
include 'db_connect.php'; // Make sure this path is correct for your database connection

if (!isset($_SESSION['user_id'])) {
    // If user is not logged in, redirect to login page
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = '';
$user_email = '';
$message = ''; // To store success or error messages
$message_type = ''; // 'success' or 'error'

// Fetch current user data
$stmt = $conn->prepare("SELECT name, email, password FROM users WHERE id = ?");
if ($stmt === false) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("i", $user_id);
if (!$stmt->execute()) {
    die("Execute failed: " . $stmt->error);
}
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $user_data = $result->fetch_assoc();
    $user_name = htmlspecialchars($user_data['name']);
    $user_email = htmlspecialchars($user_data['email']);
    $hashed_password_from_db = $user_data['password'];
} else {
    // User not found in database, something is wrong with session or database.
    // Invalidate session and redirect to login.
    session_destroy();
    header("Location: login.php");
    exit();
}
$stmt->close();

// Handle profile update form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_name = trim($_POST['name']);
    $new_email = trim($_POST['email']);
    $old_password = $_POST['old_password']; // Current password
    $new_password = $_POST['new_password']; // New password
    $re_enter_password = $_POST['re_enter_password']; // Re-entered new password

    $update_fields = [];
    $update_types = '';
    $update_params = [];

    // Check for name change
    if ($new_name !== $user_name) {
        $update_fields[] = "name = ?";
        $update_types .= "s";
        $update_params[] = $new_name;
    }

    // Check for email change
    if ($new_email !== $user_email) {
        // Basic email validation
        if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $message = "Invalid email format.";
            $message_type = "error";
        } else {
            // Check if new email already exists for another user
            $check_email_stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            if ($check_email_stmt === false) {
                die("Prepare failed: " . $conn->error);
            }
            $check_email_stmt->bind_param("si", $new_email, $user_id);
            $check_email_stmt->execute();
            $check_email_result = $check_email_stmt->get_result();
            if ($check_email_result->num_rows > 0) {
                $message = "This email is already registered to another account.";
                $message_type = "error";
            } else {
                $update_fields[] = "email = ?";
                $update_types .= "s";
                $update_params[] = $new_email;
            }
            $check_email_stmt->close();
        }
    }

    // Check for password change
    if (!empty($new_password)) {
        if (empty($old_password)) {
            $message = "Please enter your current password to change it.";
            $message_type = "error";
        } elseif (!password_verify($old_password, $hashed_password_from_db)) {
            $message = "Incorrect current password.";
            $message_type = "error";
        } elseif ($new_password !== $re_enter_password) {
            $message = "New password and re-entered password do not match.";
            $message_type = "error";
        } elseif (strlen($new_password) < 6) { // Example: minimum password length
            $message = "New password must be at least 6 characters long.";
            $message_type = "error";
        } else {
            $hashed_new_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_fields[] = "password = ?";
            $update_types .= "s";
            $update_params[] = $hashed_new_password;
        }
    }

    // If there are no error messages from validations, proceed with database update
    if (empty($message)) {
        if (!empty($update_fields)) {
            $sql_update = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE id = ?";
            $update_types .= "i"; // Add 'i' for user_id parameter
            $update_params[] = $user_id;

            $stmt_update = $conn->prepare($sql_update);
            if ($stmt_update === false) {
                $message = "Database update prepare failed: " . $conn->error;
                $message_type = "error";
            } else {
                // Create an array of references for bind_param
                $references = [];
                foreach ($update_params as $key => $value) {
                    $references[$key] = &$update_params[$key];
                }

                // Dynamically bind parameters
                call_user_func_array(
                    [$stmt_update, 'bind_param'],
                    array_merge([$update_types], $references)
                );

                if ($stmt_update->execute()) {
                    $message = "Profile updated successfully!";
                    $message_type = "success";
                    // Update the displayed user data immediately
                    $user_name = $new_name;
                    $user_email = $new_email;
                    if (!empty($new_password)) {
                        $hashed_password_from_db = $hashed_new_password; // Update stored hash for subsequent checks
                    }
                } else {
                    $message = "Error updating profile: " . $stmt_update->error;
                    $message_type = "error";
                }
                $stmt_update->close();
            }
        } else {
            $message = "No changes submitted.";
            $message_type = "info";
        }
    }
}

// Fetch pending messages for user (for navigation bar)
$pending_messages_query = "SELECT COUNT(*) as total_message_count FROM chat_messages WHERE receiver_id = ? AND seen = FALSE";
$stmt_pending = $conn->prepare($pending_messages_query);
if ($stmt_pending) {
    $stmt_pending->bind_param("i", $user_id);
    $stmt_pending->execute();
    $pending_result = $stmt_pending->get_result();
    $total_pending_messages = $pending_result->fetch_assoc()['total_message_count'];
    $stmt_pending->close();
} else {
    $total_pending_messages = 0; // Default to 0 if query fails
}

// Fetch recent activities for dropdown (for navigation bar)
$sql_activities_nav = "SELECT o.id AS order_id, o.status, o.order_date
                       FROM orders o
                       WHERE o.user_id = ?
                       ORDER BY o.order_date DESC
                       LIMIT 5";
$stmt_activities_nav = $conn->prepare($sql_activities_nav);
if ($stmt_activities_nav === false) {
    die("Prepare failed: " . $conn->error);
}
$stmt_activities_nav->bind_param("i", $user_id);
if (!$stmt_activities_nav->execute()) {
    die("Execute failed: " . $stmt_activities_nav->error);
}
$activities_nav = $stmt_activities_nav->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_activities_nav->close();

// Fetch notifications for dropdown (for navigation bar)
$sql_notifications_nav = "SELECT n.id, n.type, n.message, n.product_id, n.order_id, n.created_at
                          FROM notifications n
                          WHERE n.user_id = ? AND n.seen = FALSE
                          ORDER BY n.created_at DESC
                          LIMIT 5";
$stmt_notifications_nav = $conn->prepare($sql_notifications_nav);
if ($stmt_notifications_nav === false) {
    die("Prepare failed: " . $conn->error);
}
$stmt_notifications_nav->bind_param("i", $user_id);
if (!$stmt_notifications_nav->execute()) {
    die("Execute failed: " . $stmt_notifications_nav->error);
}
$notifications_nav = $stmt_notifications_nav->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_notifications_nav->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GlamGo - User Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f3f4f6;
        }
        .nav-gradient {
            background: linear-gradient(to right, #ec4899, #f472b6);
        }
        .nav-title {
            color: white;
            font-size: 1.875rem;
            font-weight: 700;
            letter-spacing: -0.025em;
        }
        .nav-link {
            transition: color 0.3s ease;
        }
        .nav-link:hover {
            color: #f472b6;
        }
        .card-shadow {
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }
        @keyframes fadeIn {
            0% { opacity: 0; transform: translateY(10px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .alert-success {
            background-color: #d1fae5;
            border-left: 4px solid #10b981;
            color: #065f46;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        .alert-error {
            background-color: #fee2e2;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        .alert-info {
            background-color: #e0f2fe;
            border-left: 4px solid #3b82f6;
            color: #1e40af;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        .action-button {
            background: linear-gradient(to right, #2563eb, #3b82f6);
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .action-button:hover {
            background: linear-gradient(to right, #1d4ed8, #2563eb);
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
        .form-label {
            color: #1f2937;
            font-weight: 500;
            margin-bottom: 0.5rem;
            display: block;
        }
        .new-message-indicator {
            display: inline-block;
            background-color: #dc2626;
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            text-align: center;
            font-size: 0.8rem;
            line-height: 18px;
            margin-left: 5px;
        }
        .dropdown {
            position: relative;
            display: inline-block;
        }
        .dropdown-content {
            display: none;
            position: absolute;
            background-color: white;
            min-width: 160px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border-radius: 0.375rem;
            z-index: 10;
            top: 100%;
            left: 0;
            max-height: 200px;
            overflow-y: auto;
        }
        .dropdown:hover .dropdown-content {
            display: block;
        }
        .dropdown-item, .notification-item {
            padding: 0.5rem 1rem;
            color: #4b5563;
            cursor: pointer;
        }
        .dropdown-item:hover, .notification-item:hover {
            background-color: #f9fafb;
        }
        .activity-item {
            padding: 0.5rem 1rem;
            color: #4b5563;
            cursor: pointer;
        }
        .activity-item:hover {
            background-color: #f9fafb;
        }
    </style>
</head>
<body>
    <nav class="bg-pink-600 text-white p-4 sticky top-0 z-10">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="user_home_pg.php" class="hover:text-pink-200">Home</a>
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
        <!-- Display Success/Error Messages -->
        <?php if ($message): ?>
            <div class="<?php echo $message_type === 'success' ? 'alert-success' : ($message_type === 'info' ? 'alert-info' : 'alert-error'); ?> fade-in" role="alert">
                <p><?php echo htmlspecialchars($message); ?></p>
            </div>
        <?php endif; ?>

        <!-- Profile Update Form -->
        <div class="bg-white p-8 rounded-lg card-shadow max-w-md mx-auto fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6 text-center">Update Profile</h3>
            <form method="POST" action="">
                <div class="mb-4">
                    <label for="name" class="form-label">Name</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($user_name); ?>" class="form-input" required>
                </div>
                <div class="mb-4">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user_email); ?>" class="form-input" required>
                </div>
                <div class="mb-4">
                    <label for="old_password" class="form-label">Old Password (required to change password)</label>
                    <input type="password" id="old_password" name="old_password" class="form-input">
                </div>
                <div class="mb-4">
                    <label for="new_password" class="form-label">New Password (leave blank to keep current)</label>
                    <input type="password" id="new_password" name="new_password" class="form-input">
                </div>
                <div class="mb-4">
                    <label for="re_enter_password" class="form-label">Confirm New Password</label>
                    <input type="password" id="re_enter_password" name="re_enter_password" class="form-input">
                </div>
                <button type="submit" class="action-button">Update Profile</button>
            </form>
        </div>
    </section>
</body>
</html>
<?php
$conn->close();
?>