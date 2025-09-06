<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['user_id'];
$success = "";
$error = "";

// Ensure Uploads directory exists
$upload_dir = 'Uploads/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = filter_var($_POST['name'], FILTER_SANITIZE_SPECIAL_CHARS);
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $old_password = $_POST['old_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validate email uniqueness
    $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ? AND id != ?");
    $stmt->bind_param("si", $email, $admin_id);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        $error = "Email is already in use by another admin.";
    }
    $stmt->close();

    // Fetch current admin data
    $stmt = $conn->prepare("SELECT password, photo FROM admins WHERE id = ?");
    if (!$stmt) {
        $error = "Database error: " . $conn->error;
    } else {
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if (!$result) {
            $error = "Error fetching admin data: " . $conn->error;
        } else {
            $admin = $result->fetch_assoc();
            $stmt->close();

            // Handle file upload
            $photo = $admin['photo'];
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                $max_size = 5 * 1024 * 1024; // 5MB
                
                // Verify image is valid using getimagesize
                $image_info = @getimagesize($_FILES['photo']['tmp_name']);
                if ($image_info === false) {
                    $error = "Uploaded file is not a valid image.";
                } elseif (!in_array($_FILES['photo']['type'], $allowed_types)) {
                    $error = "Only JPEG, PNG, or GIF images are allowed.";
                } elseif ($_FILES['photo']['size'] > $max_size) {
                    $error = "Image file is too large. Maximum size is 5MB.";
                } else {
                    $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                    $photo = $upload_dir . 'admin_' . $admin_id . '_' . uniqid() . '.' . $ext;
                    // Delete old photo if exists
                    if (!empty($admin['photo']) && file_exists($admin['photo'])) {
                        unlink($admin['photo']);
                    }
                    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $photo)) {
                        $error = "Failed to upload photo.";
                    }
                }
            }

            // Validate password change
            if (!empty($new_password) || !empty($confirm_password)) {
                if (empty($old_password)) {
                    $error = "Old password is required to change the password.";
                } elseif (!password_verify($old_password, $admin['password'])) {
                    $error = "Incorrect old password.";
                } elseif ($new_password !== $confirm_password) {
                    $error = "New password and confirmation do not match.";
                } elseif (strlen($new_password) < 8) {
                    $error = "New password must be at least 8 characters long.";
                } else {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                }
            }

            // Update profile if no errors
            if (empty($error)) {
                $update_query = "UPDATE admins SET name = ?, email = ?, photo = ?";
                $params = [$name, $email, $photo];
                $types = "sss";
                
                if (!empty($new_password) && !empty($hashed_password)) {
                    $update_query .= ", password = ?";
                    $params[] = $hashed_password;
                    $types .= "s";
                }
                
                $update_query .= " WHERE id = ?";
                $params[] = $admin_id;
                $types .= "i";

                $stmt = $conn->prepare($update_query);
                if (!$stmt) {
                    $error = "Error preparing update query: " . $conn->error;
                } else {
                    $stmt->bind_param($types, ...$params);
                    if ($stmt->execute()) {
                        $success = "Profile updated successfully.";
                        // Update session data
                        $_SESSION['name'] = $name;
                        $_SESSION['email'] = $email;
                        $_SESSION['photo'] = $photo;
                    } else {
                        $error = "Error updating profile: " . $conn->error;
                    }
                    $stmt->close();
                }
            }
        }
    }
}

// Fetch current admin data for form
$stmt = $conn->prepare("SELECT name, email, photo FROM admins WHERE id = ?");
if (!$stmt) {
    $error = "Error preparing fetch query: " . $conn->error;
} else {
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if (!$result) {
        $error = "Error fetching admin data: " . $conn->error;
    } else {
        $admin = $result->fetch_assoc();
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        .form-file {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
        }
        .form-link {
            color: #2563eb;
            text-decoration: underline;
            transition: color 0.3s ease;
        }
        .form-link:hover {
            color: #1d4ed8;
        }
        .profile-image {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #ec4899;
        }
        .no-image {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 2px solid #ec4899;
            background-color: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            margin: 0 auto 1rem;
        }
    </style>
</head>
<body>
    <nav class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 shadow-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="nav-title">GlamGo Admin Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="admin.php" class="nav-link text-lg font-medium hover:text-pink-200">Home</a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
        <!-- Display Success/Error Messages -->
        <?php if (!empty($success)): ?>
            <div class="alert-success fade-in" role="alert">
                <p><?php echo htmlspecialchars($success); ?></p>
            </div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="alert-error fade-in" role="alert">
                <p><?php echo htmlspecialchars($error); ?></p>
            </div>
        <?php endif; ?>

        <!-- Profile Update Form -->
        <div class="bg-white p-8 rounded-lg card-shadow max-w-md mx-auto fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6 text-center">Update Profile</h3>
            <form method="POST" enctype="multipart/form-data">
                <div class="mb-4">
                    <label for="photo" class="form-label">Profile Image (JPEG, PNG, or GIF, max 5MB)</label>
                    <?php if (!empty($admin['photo']) && file_exists($admin['photo'])): ?>
                        <img src="<?php echo htmlspecialchars($admin['photo']); ?>" alt="Profile Image" class="profile-image mb-2">
                        <p class="text-sm text-gray-600 mt-2">Current image: <a href="<?php echo htmlspecialchars($admin['photo']); ?>" target="_blank" class="form-link">View</a></p>
                    <?php else: ?>
                        <div class="no-image">No Image</div>
                    <?php endif; ?>
                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/gif" class="form-file">
                </div>
                <div class="mb-4">
                    <label for="name" class="form-label">Name</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($admin['name']); ?>" class="form-input" required>
                </div>
                <div class="mb-4">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($admin['email']); ?>" class="form-input" required>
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
                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-input">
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