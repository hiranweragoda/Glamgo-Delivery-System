<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

$staff_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Fetch current staff details
$stmt = $conn->prepare("SELECT name, email, image FROM staff WHERE id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$result = $stmt->get_result();
$staff = $result->fetch_assoc();

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = trim($_POST['name']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // Validate inputs
    if (empty($name)) {
        $error = "Name is required.";
    } elseif (strlen($name) > 55) {
        $error = "Name cannot exceed 55 characters.";
    } elseif (!empty($password) && $password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (!empty($password) && strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } else {
        // Handle image upload
        $image_path = $staff['image'];
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif'];
            $filename = $_FILES['image']['name'];
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            
            if (in_array($ext, $allowed)) {
                $new_filename = uniqid() . '.' . $ext;
                $upload_path = 'uploads/staff/' . $new_filename;
                
                if (!is_dir('uploads/staff')) {
                    mkdir('uploads/staff', 0777, true);
                }
                
                if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_path)) {
                    $image_path = $upload_path;
                    // Delete old image if exists
                    if ($staff['image'] && file_exists($staff['image'])) {
                        unlink($staff['image']);
                    }
                } else {
                    $error = "Failed to upload image.";
                }
            } else {
                $error = "Invalid image format. Allowed formats: jpg, jpeg, png, gif.";
            }
        }

        if (empty($error)) {
            // Update staff details
            if (!empty($password)) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE staff SET name = ?, password = ?, image = ? WHERE id = ?");
                $stmt->bind_param("sssi", $name, $hashed_password, $image_path, $staff_id);
            } else {
                $stmt = $conn->prepare("UPDATE staff SET name = ?, image = ? WHERE id = ?");
                $stmt->bind_param("ssi", $name, $image_path, $staff_id);
            }

            if ($stmt->execute()) {
                $success = "Profile updated successfully.";
                // Update session with new name
                $_SESSION['name'] = $name;
            } else {
                $error = "Failed to update profile.";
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
    <title>Update Profile - CosmoShop</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .nav-gradient {
            background: linear-gradient(90deg, #ec4899, #f472b6);
        }
        .card-shadow {
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1), 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        .profile-image {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #ec4899;
        }
        .fade-in {
            animation: fadeIn 0.5s ease-out;
        }
        @keyframes fadeIn {
            0% { opacity: 0; transform: translateY(10px); }
            100% { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body class="bg-gray-50 font-sans">
    <nav class="nav-gradient text-white p-6 sticky top-0 z-10">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-3xl font-extrabold tracking-tight">Glamgo  Staff Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="staff_page.php" class="hover:text-pink-100 transition duration-300">Dashboard</a>
                <a href="logout.php" class="hover:text-pink-100 transition duration-300">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12">
        <!-- Display Messages -->
        <?php if ($success): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-8 fade-in" role="alert">
                <p><?php echo htmlspecialchars($success); ?></p>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-8 fade-in" role="alert">
                <p><?php echo htmlspecialchars($error); ?></p>
            </div>
        <?php endif; ?>

        <!-- Profile Update Form -->
        <div class="bg-white p-8 rounded-lg card-shadow max-w-lg mx-auto fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6 text-center">Update Your Profile</h3>
            <form method="POST" enctype="multipart/form-data" class="space-y-6">
                <!-- Name -->
                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700">Full Name</label>
                    <input type="text" name="name" id="name" value="<?php echo htmlspecialchars($staff['name']); ?>" 
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-pink-500 focus:ring-pink-500" 
                           required maxlength="55">
                </div>

                <!-- Email (Display Only) -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Email Address</label>
                    <p class="mt-1 text-gray-600"><?php echo htmlspecialchars($staff['email']); ?></p>
                </div>

                <!-- Password -->
                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700">New Password (Leave blank to keep current)</label>
                    <input type="password" name="password" id="password" 
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-pink-500 focus:ring-pink-500" 
                           minlength="8">
                </div>

                <!-- Confirm Password -->
                <div>
                    <label for="confirm_password" class="block text-sm font-medium text-gray-700">Confirm New Password</label>
                    <input type="password" name="confirm_password" id="confirm_password" 
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-pink-500 focus:ring-pink-500">
                </div>

                <!-- Image -->
                <div>
                    <label for="image" class="block text-sm font-medium text-gray-700">Profile Image</label>
                    <?php if ($staff['image']): ?>
                        <img src="<?php echo htmlspecialchars($staff['image']); ?>" alt="Current Profile Image" class="profile-image mx-auto mb-4">
                    <?php else: ?>
                        <div class="profile-image mx-auto mb-4 bg-gray-200 flex items-center justify-center text-gray-500">No Image</div>
                    <?php endif; ?>
                    <input type="file" name="image" id="image" accept="image/*" 
                           class="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-pink-50 file:text-pink-700 hover:file:bg-pink-100">
                </div>

                <!-- Submit Button -->
                <div class="text-center">
                    <button type="submit" class="bg-pink-600 text-white py-2 px-6 rounded-md hover:bg-pink-700 focus:outline-none focus:ring-2 focus:ring-pink-500 focus:ring-offset-2">
                        Update Profile
                    </button>
                </div>
            </form>
        </div>
    </section>
</body>
</html>