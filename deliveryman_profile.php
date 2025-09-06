<?php
session_start();
include 'db_connect.php';

// Check if user is logged in and has role 'deliveryman'
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'deliveryman') {
    header("Location: login.php");
    exit();
}

// Fetch deliveryman details
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT name, email, image, district, vehicle_type, vehicle_brand, vehicle_number, password FROM deliverymen WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$deliveryman = $result->fetch_assoc();
$stmt->close();

// Handle profile update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $name = trim($_POST['name']);
    $password = trim($_POST['password']);
    $confirm_password = trim($_POST['confirm_password']);
    $old_password = trim($_POST['old_password']);
    $vehicle_type = trim($_POST['vehicle_type']);
    $vehicle_brand = trim($_POST['vehicle_brand']);
    $vehicle_number = trim($_POST['vehicle_number']);
    $error = '';
    $success = '';

    // Validate inputs
    if (empty($name)) {
        $error = "Name is required.";
    } elseif (!empty($password) && $password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (!empty($password) && empty($old_password)) {
        $error = "Old password is required to change the password.";
    } elseif (!empty($password) && !password_verify($old_password, $deliveryman['password'])) {
        $error = "Old password is incorrect.";
    }

    // Handle image upload
    $image_path = $deliveryman['image'];
    if (isset($_FILES['image']) && $_FILES['image']['error'] == UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['image']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed)) {
            $error = "Invalid image format. Allowed formats: jpg, jpeg, png, gif.";
        } else {
            // Ensure upload directory exists
            $upload_dir = 'uploads/deliveryman_images/';
            if (!is_dir($upload_dir)) {
                if (!mkdir($upload_dir, 0755, true)) {
                    $error = "Failed to create upload directory.";
                }
            }

            if (empty($error)) {
                $new_filename = uniqid() . '.' . $ext;
                $image_path = $upload_dir . $new_filename;

                // Check file size (max 5MB)
                if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                    $error = "Image file is too large. Maximum size is 5MB.";
                } elseif (!move_uploaded_file($_FILES['image']['tmp_name'], $image_path)) {
                    $error = "Failed to upload image.";
                } else {
                    // Delete old image if it exists and is different
                    if (!empty($deliveryman['image']) && file_exists($deliveryman['image']) && $deliveryman['image'] !== $image_path) {
                        unlink($deliveryman['image']);
                    }
                }
            }
        }
    } elseif (isset($_FILES['image']) && $_FILES['image']['error'] != UPLOAD_ERR_NO_FILE) {
        $error = "Image upload failed with error code: " . $_FILES['image']['error'];
    }

    if (empty($error)) {
        // Update deliveryman details
        if (!empty($password)) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE deliverymen SET name = ?, password = ?, image = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
            $stmt->bind_param("ssssssi", $name, $hashed_password, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number, $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE deliverymen SET name = ?, image = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
            $stmt->bind_param("sssssi", $name, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number, $user_id);
        }
        if ($stmt->execute()) {
            $success = "Profile updated successfully.";
            // Update session data
            $_SESSION['deliveryman_name'] = $name;
            $_SESSION['deliveryman_image'] = $image_path;
            // Update deliveryman details for display
            $deliveryman['name'] = $name;
            $deliveryman['image'] = $image_path;
            $deliveryman['vehicle_type'] = $vehicle_type;
            $deliveryman['vehicle_brand'] = $vehicle_brand;
            $deliveryman['vehicle_number'] = $vehicle_number;
        } else {
            $error = "Failed to update profile.";
        }
        $stmt->close();
    }

    if (!empty($error)) {
        $_SESSION['error'] = $error;
    } elseif (!empty($success)) {
        $_SESSION['success'] = $success;
    }
    header("Location: deliveryman_profile.php");
    exit();
}
?>

<!-- HTML remains unchanged -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Profile - GlamGo</title>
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
        .form-input, .form-select {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-input:focus, .form-select:focus {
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
    <nav class="bg-pink-600 text-white p-4 sticky top-0 z-10">
        <div class="container mx-auto flex justify-between items-center">
            <div class="nav-title">GlamGo Delivery Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="deliverymen_home.php" class="nav-link text-lg font-medium hover:text-pink-200">Back to Dashboard</a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
        <!-- Display Success/Error Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert-success fade-in" role="alert">
                <p><?php echo htmlspecialchars($_SESSION['success']); ?></p>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert-error fade-in" role="alert">
                <p><?php echo htmlspecialchars($_SESSION['error']); ?></p>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- Profile Update Form -->
        <div class="bg-white p-8 rounded-lg card-shadow max-w-md mx-auto fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6 text-center">Update Profile</h3>
            <form method="POST" action="" enctype="multipart/form-data">
                <div class="mb-4">
                    <label for="name" class="form-label">Full Name</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($_SESSION['deliveryman_name'] ?? $deliveryman['name']); ?>" class="form-input" required>
                </div>
                <div class="mb-4">
                    <label for="old_password" class="form-label">Old Password (required to change password)</label>
                    <input type="password" id="old_password" name="old_password" class="form-input">
                </div>
                <div class="mb-4">
                    <label for="password" class="form-label">New Password (leave blank to keep current)</label>
                    <input type="password" id="password" name="password" class="form-input">
                </div>
                <div class="mb-4">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-input">
                </div>
                <div class="mb-4">
                    <label for="vehicle_type" class="form-label">Vehicle Type</label>
                    <select id="vehicle_type" name="vehicle_type" class="form-select" required>
                        <option value="bike" <?php echo $deliveryman['vehicle_type'] == 'bike' ? 'selected' : ''; ?>>Bike</option>
                        <option value="threewheel" <?php echo $deliveryman['vehicle_type'] == 'threewheel' ? 'selected' : ''; ?>>Threewheel</option>
                        <option value="car" <?php echo $deliveryman['vehicle_type'] == 'car' ? 'selected' : ''; ?>>Car</option>
                        <option value="van" <?php echo $deliveryman['vehicle_type'] == 'van' ? 'selected' : ''; ?>>Van</option>
                    </select>
                </div>
                <div class="mb-4">
                    <label for="vehicle_brand" class="form-label">Vehicle Brand</label>
                    <input type="text" id="vehicle_brand" name="vehicle_brand" value="<?php echo htmlspecialchars($deliveryman['vehicle_brand'] ?? ''); ?>" class="form-input" required>
                </div>
                <div class="mb-4">
                    <label for="vehicle_number" class="form-label">Vehicle Number</label>
                    <input type="text" id="vehicle_number" name="vehicle_number" value="<?php echo htmlspecialchars($deliveryman['vehicle_number'] ?? ''); ?>" class="form-input" required>
                </div>
                <div class="mb-4">
                    <label for="image" class="form-label">Profile Image</label>
                    <input type="file" id="image" name="image" accept="image/*" class="form-file">
                    <?php if (!empty($_SESSION['deliveryman_image'] ?? $deliveryman['image'])): ?>
                        <p class="text-sm text-gray-600 mt-2">Current image: <a href="<?php echo htmlspecialchars($_SESSION['deliveryman_image'] ?? $deliveryman['image']); ?>" target="_blank" class="form-link">View</a></p>
                    <?php endif; ?>
                </div>

                <button type="submit" name="update_profile" class="action-button">Update Profile</button>
            </form>
        </div>
    </section>
</body>
</html>
<?php
$conn->close();
?>