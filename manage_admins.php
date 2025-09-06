<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Initialize success and error messages
$success = '';
$error = '';

// Check for messages in session
if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Handle file upload
function uploadFile($file, $target_dir = "Uploads/", $prefix = "") {
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("File upload error: " . $file['error']);
    }
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
    $max_size = 5 * 1024 * 1024; // 5MB
    if (!in_array($file['type'], $allowed_types)) {
        throw new Exception("Invalid file type. Only JPEG, PNG, and GIF are allowed.");
    }
    if ($file['size'] > $max_size) {
        throw new Exception("File size exceeds 5MB limit.");
    }
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = $prefix . uniqid() . '.' . $ext;
    $target_path = $target_dir . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target_path)) {
        throw new Exception("Failed to move uploaded file.");
    }
    return $target_path;
}

// Handle add/update admin
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if ($_POST['action'] == 'add') {
        if (empty($name) || empty($email) || empty($password) || empty($confirm_password)) {
            $_SESSION['error_message'] = "All fields are required for adding an admin.";
        } elseif ($password !== $confirm_password) {
            $_SESSION['error_message'] = "Passwords do not match.";
        } else {
            try {
                // Check if email already exists
                $check_email = $conn->prepare("SELECT * FROM admins WHERE email = ?");
                $check_email->bind_param("s", $email);
                $check_email->execute();
                if ($check_email->get_result()->num_rows > 0) {
                    $_SESSION['error_message'] = "Email already exists.";
                } else {
                    $photo = NULL;
                    if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                        $photo = uploadFile($_FILES['photo'], "Uploads/", "admin_");
                    }

                    // Hash the password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO admins (name, email, password, role, photo) VALUES (?, ?, ?, 'admin', ?)");
                    if ($stmt) {
                        $stmt->bind_param("ssss", $name, $email, $hashed_password, $photo);
                        if ($stmt->execute()) {
                            $_SESSION['success_message'] = "Admin added successfully!";
                        } else {
                            throw new Exception("Error adding admin: " . $stmt->error);
                        }
                        $stmt->close();
                    } else {
                        throw new Exception("Database error preparing statement: " . $conn->error);
                    }
                }
                $check_email->close();
            } catch (Exception $e) {
                $_SESSION['error_message'] = $e->getMessage();
            }
        }
    } elseif ($_POST['action'] == 'update' && isset($_POST['admin_id'])) {
        $admin_id = $_POST['admin_id'];
        if (empty($name) || empty($email)) {
            $_SESSION['error_message'] = "Name and Email are required for updating an admin.";
        } elseif (!empty($password) && $password !== $confirm_password) {
            $_SESSION['error_message'] = "New passwords do not match.";
        } else {
            try {
                $photo = isset($_POST['existing_photo']) ? $_POST['existing_photo'] : NULL;
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $photo = uploadFile($_FILES['photo'], "Uploads/", "admin_");
                }

                // Only update password if provided
                if (!empty($password)) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE admins SET name = ?, email = ?, password = ?, photo = ? WHERE id = ?");
                    if ($stmt) {
                        $stmt->bind_param("ssssi", $name, $email, $hashed_password, $photo, $admin_id);
                    } else {
                        throw new Exception("Database error preparing statement: " . $conn->error);
                    }
                } else {
                    $stmt = $conn->prepare("UPDATE admins SET name = ?, email = ?, photo = ? WHERE id = ?");
                    if ($stmt) {
                        $stmt->bind_param("sssi", $name, $email, $photo, $admin_id);
                    } else {
                        throw new Exception("Database error preparing statement: " . $conn->error);
                    }
                }
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Admin updated successfully!";
                } else {
                    throw new Exception("Error updating admin: " . $stmt->error);
                }
                $stmt->close();
            } catch (Exception $e) {
                $_SESSION['error_message'] = $e->getMessage();
            }
        }
    }
    header("Location: manage_admins.php" . (isset($_GET['admin_search']) ? "?admin_search=" . urlencode($_GET['admin_search']) : ""));
    exit();
}

// Handle delete admin
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $admin_id = $_GET['delete'];
    try {
        $stmt = $conn->prepare("DELETE FROM admins WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $admin_id);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Admin deleted successfully!";
            } else {
                throw new Exception("Error deleting admin: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Database error preparing statement: " . $conn->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    header("Location: manage_admins.php" . (isset($_GET['admin_search']) ? "?admin_search=" . urlencode($_GET['admin_search']) : ""));
    exit();
}

// Handle search parameters
$admin_search = isset($_GET['admin_search']) ? $_GET['admin_search'] : '';

// Fetch all admins
$admins_query = "SELECT id, name, email, photo FROM admins WHERE role = 'admin'";
if (!empty($admin_search)) {
    $admins_query .= " AND (name LIKE ? OR email LIKE ?)";
    $stmt = $conn->prepare($admins_query);
    $search_term = "%" . $admin_search . "%";
    $stmt->bind_param("ss", $search_term, $search_term);
} else {
    $stmt = $conn->prepare($admins_query);
}
$stmt->execute();
$admins_result = $stmt->get_result();
$admins = $admins_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Admins - GlamGo Admin Dashboard</title>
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
            text-align: center;
        }
        .alert-error {
            background-color: #fee2e2;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            text-align: center;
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
        .action-button-update {
            background-color: #22c55e;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-update:hover {
            background-color: #16a34a;
            transform: translateY(-2px);
        }
        .action-button-delete {
            background-color: #ef4444;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .action-button-delete:hover {
            background-color: #dc2626;
            transform: translateY(-2px);
        }
        .search-button {
            background: linear-gradient(to right, #d4af37, #f4d03f); /* Gold gradient */
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .search-button:hover {
            background: linear-gradient(to right, #b8860b, #d4af37); /* Darker gold gradient on hover */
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
        .staff-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 50%;
        }
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
        }
        .table-header {
            background: #f9fafb;
            color: #1f2937;
            font-weight: 600;
        }
        .table-header th {
            padding: 1rem;
        }
        .table-header th:first-child {
            border-top-left-radius: 8px;
            border-bottom-left-radius: 8px;
        }
        .table-header th:last-child {
            border-top-right-radius: 8px;
            border-bottom-right-radius: 8px;
        }
        .table-body td {
            padding: 1rem;
        }
        .table-row-hover:hover {
            background-color: #f9fafb;
        }
        .update-form-row {
            display: none; /* Hidden by default */
            background-color: #f0f4f8; /* Light blue-grey background for distinction */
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Admins</h2>
        <?php if ($error): ?>
            <div class="alert-error fade-in"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert-success fade-in"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-10">
            <div class="bg-white p-6 rounded-lg card-shadow fade-in">
                <h3 class="text-xl font-semibold text-gray-800 mb-4">Add New Admin</h3>
                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="add">
                    <div class="mb-4">
                        <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                        <input type="text" name="name" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                        <input type="email" name="email" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                        <input type="password" name="password" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Re-enter Password</label>
                        <input type="password" name="confirm_password" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="photo" class="block text-sm font-medium text-gray-700 mb-1">Profile Image (Optional, JPEG/PNG/GIF, Max 5MB)</label>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/gif" class="form-input">
                    </div>
                    <button type="submit" class="action-button">Add Admin</button>
                </form>
            </div>

            <div class="table-container fade-in">
                <h3 class="text-xl font-semibold text-gray-800 mb-4">Manage Admins</h3>
                <form method="GET" action="" class="mb-4 flex gap-2">
                    <input type="text" name="admin_search" class="form-input" value="<?php echo htmlspecialchars($admin_search); ?>" placeholder="Search by admin name or email...">
                    <button type="submit" class="search-button">Search</button>
                </form>
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Image</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php if (!empty($admins)): ?>
                            <?php foreach ($admins as $admin): ?>
                                <tr class="table-row-hover">
                                    <td>
                                        <?php if (!empty($admin['photo'])): ?>
                                            <img src="<?php echo htmlspecialchars($admin['photo']); ?>" alt="Profile" class="staff-image">
                                        <?php else: ?>
                                            No Image
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($admin['name']); ?></td>
                                    <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                    <td>
                                        <button type="button" onclick="toggleUpdateForm('update-admin-<?php echo $admin['id']; ?>')" class="action-button-update">Update</button>
                                        <form method="GET" action="" class="inline">
                                            <input type="hidden" name="delete" value="<?php echo $admin['id']; ?>">
                                            <button type="submit" class="action-button-delete" onclick="return confirm('Are you sure you want to delete this admin?')">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                                <tr id="update-admin-<?php echo $admin['id']; ?>" class="update-form-row">
                                    <td colspan="4">
                                        <div class="p-4">
                                            <h4 class="text-lg font-semibold text-gray-800 mb-3">Update Admin: <?php echo htmlspecialchars($admin['name']); ?></h4>
                                            <form method="POST" action="" enctype="multipart/form-data">
                                                <input type="hidden" name="action" value="update">
                                                <input type="hidden" name="admin_id" value="<?php echo $admin['id']; ?>">
                                                <input type="hidden" name="existing_photo" value="<?php echo htmlspecialchars($admin['photo']); ?>">
                                                <div class="mb-4">
                                                    <label for="name-<?php echo $admin['id']; ?>" class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                                                    <input type="text" name="name" id="name-<?php echo $admin['id']; ?>" value="<?php echo htmlspecialchars($admin['name']); ?>" class="form-input" required>
                                                </div>
                                                <div class="mb-4">
                                                    <label for="email-<?php echo $admin['id']; ?>" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                                    <input type="email" name="email" id="email-<?php echo $admin['id']; ?>" value="<?php echo htmlspecialchars($admin['email']); ?>" class="form-input" required>
                                                </div>
                                                <div class="mb-4">
                                                    <label for="password-<?php echo $admin['id']; ?>" class="block text-sm font-medium text-gray-700 mb-1">New Password (Leave blank to keep current)</label>
                                                    <input type="password" name="password" id="password-<?php echo $admin['id']; ?>" class="form-input">
                                                </div>
                                                <div class="mb-4">
                                                    <label for="confirm_password-<?php echo $admin['id']; ?>" class="block text-sm font-medium text-gray-700 mb-1">Re-enter New Password</label>
                                                    <input type="password" name="confirm_password" id="confirm_password-<?php echo $admin['id']; ?>" class="form-input">
                                                </div>
                                                <div class="mb-4">
                                                    <label for="photo-<?php echo $admin['id']; ?>" class="block text-sm font-medium text-gray-700 mb-1">Profile Image (Optional, JPEG/PNG/GIF, Max 5MB)</label>
                                                    <?php if (!empty($admin['photo'])): ?>
                                                        <p class="text-sm text-gray-600 mb-2">Current: <img src="<?php echo htmlspecialchars($admin['photo']); ?>" alt="Current Profile" class="staff-image"></p>
                                                    <?php endif; ?>
                                                    <input type="file" name="photo" id="photo-<?php echo $admin['id']; ?>" accept="image/jpeg,image/png,image/gif" class="form-input">
                                                </div>
                                                <button type="submit" class="action-button-update">Update Admin</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="p-4 text-center text-gray-600">No admins found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <script>
        function toggleUpdateForm(id) {
            const formRow = document.getElementById(id);
            if (formRow.style.display === "none" || formRow.style.display === "") {
                formRow.style.display = "table-row";
            } else {
                formRow.style.display = "none";
            }
        }
    </script>
</body>
</html>
<?php
$conn->close();
?>