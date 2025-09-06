<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Ensure uploads directory exists
$upload_dir = 'Uploads/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Initialize variables to avoid undefined issues
$success_message = '';
$error_message = '';
$ride_search = isset($_GET['ride_search']) ? $_GET['ride_search'] : '';

// Check for messages in session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Add Ride
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_ride'])) {
    $name = $_POST['name'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $phone = $_POST['phone'];
    $from_warehouse_id = $_POST['from_warehouse_id'];
    $to_warehouse_id = $_POST['to_warehouse_id'];
    $vehicle_type = $_POST['vehicle_type'];
    $vehicle_brand = $_POST['vehicle_brand'];
    $vehicle_number = $_POST['vehicle_number'];
    $image_path = NULL;

    // Check if passwords match
    if ($password !== $confirm_password) {
        $_SESSION['error_message'] = "Passwords do not match";
    } else {
        // Handle image upload
    $image_path = $rider['image'];
    if (isset($_FILES['image']) && $_FILES['image']['error'] == UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['image']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed)) {
            $error = "Invalid image format. Allowed formats: jpg, jpeg, png, gif.";
        } else {
            // Ensure upload directory exists
            $upload_dir = 'Uploads/rider_images/';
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
                    if (!empty($rider['image']) && file_exists($rider['image']) && $rider['image'] !== $image_path) {
                        unlink($rider['image']);
                    }
                }
            }
        }
    } elseif (isset($_FILES['image']) && $_FILES['image']['error'] != UPLOAD_ERR_NO_FILE) {
        $error = "Image upload failed with error code: " . $_FILES['image']['error'];
    }

        if (!isset($_SESSION['error_message'])) {
            // Hash the password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $conn->prepare("INSERT INTO rides (name, email, password, phone, image, from_warehouse_id, to_warehouse_id, vehicle_type, vehicle_brand, vehicle_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssiisss", $name, $email, $hashed_password, $phone, $image_path, $from_warehouse_id, $to_warehouse_id, $vehicle_type, $vehicle_brand, $vehicle_number);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Ride added successfully!";
            } else {
                $_SESSION['error_message'] = "Error: " . $conn->error;
            }
            $stmt->close();
        }
    }
    header("Location: manage_rides.php" . ($ride_search ? "?ride_search=" . urlencode($ride_search) : ""));
    exit();
}

// Update Ride
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_ride'])) {
    $id = $_POST['ride_id'];
    $name = $_POST['name'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $phone = $_POST['phone'];
    $from_warehouse_id = $_POST['from_warehouse_id'];
    $to_warehouse_id = $_POST['to_warehouse_id'];
    $vehicle_type = $_POST['vehicle_type'];
    $vehicle_brand = $_POST['vehicle_brand'];
    $vehicle_number = $_POST['vehicle_number'];
    $image_path = $_POST['current_image'];

    // Check if passwords match if password is provided
    if ($password && $password !== $confirm_password) {
        $_SESSION['error_message'] = "Passwords do not match";
    } else {
        // Handle image upload
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $image = $_FILES['image'];
            $image_name = uniqid() . '_' . basename($image['name']);
            $image_path = $upload_dir . $image_name;
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            if (in_array($image['type'], $allowed_types) && $image['size'] <= 2000000) { // 2MB limit
                // Delete old image if exists
                if (!empty($_POST['current_image']) && file_exists($_POST['current_image'])) {
                    unlink($_POST['current_image']);
                }
                move_uploaded_file($image['tmp_name'], $image_path);
            } else {
                $_SESSION['error_message'] = "Invalid image or file too large";
            }
        }

        if (!isset($_SESSION['error_message'])) {
            // Only update password if provided
            if ($password) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE rides SET name = ?, email = ?, password = ?, phone = ?, image = ?, from_warehouse_id = ?, to_warehouse_id = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
                $stmt->bind_param("sssssiisssi", $name, $email, $hashed_password, $phone, $image_path, $from_warehouse_id, $to_warehouse_id, $vehicle_type, $vehicle_brand, $vehicle_number, $id);
            } else {
                $stmt = $conn->prepare("UPDATE rides SET name = ?, email = ?, phone = ?, image = ?, from_warehouse_id = ?, to_warehouse_id = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
                $stmt->bind_param("ssssiisssi", $name, $email, $phone, $image_path, $from_warehouse_id, $to_warehouse_id, $vehicle_type, $vehicle_brand, $vehicle_number, $id);
            }
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Ride updated successfully!";
            } else {
                $_SESSION['error_message'] = "Error: " . $conn->error;
            }
            $stmt->close();
        }
    }
    header("Location: manage_rides.php" . ($ride_search ? "?ride_search=" . urlencode($ride_search) : ""));
    exit();
}

// Delete Ride
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_ride'])) {
    $id = $_POST['ride_id'];
    // Delete image file if exists
    $stmt = $conn->prepare("SELECT image FROM rides WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        if (!empty($row['image']) && file_exists($row['image'])) {
            unlink($row['image']);
        }
    }
    $stmt->close();
    
    $stmt = $conn->prepare("DELETE FROM rides WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Ride deleted successfully!";
    } else {
        $_SESSION['error_message'] = "Error: " . $conn->error;
    }
    $stmt->close();
    header("Location: manage_rides.php" . ($ride_search ? "?ride_search=" . urlencode($ride_search) : ""));
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Rides - GlamGo</title>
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
        .update-button {
            background: linear-gradient(to right, #16a34a, #22c55e);
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .update-button:hover {
            background: linear-gradient(to right, #15803d, #16a34a);
            transform: translateY(-2px);
        }
        .delete-button {
            background-color: #dc2626;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .delete-button:hover {
            background-color: #b91c1c;
            transform: translateY(-2px);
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
        .form-input, .form-select, .form-file {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-input:focus, .form-select:focus, .form-file:focus {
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
        .ride-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 50%;
            border: 1px solid #e5e7eb;
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 50;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.2);
        }
        .close-button {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 1.5rem;
            cursor: pointer;
            color: #1f2937;
        }
        .modal-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }
    </style>
    <script>
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
        }
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target == modal) {
                    modal.style.display = 'none';
                }
            }
        }
    </script>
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Rides</h2>
        <?php if ($success_message): ?>
            <div class="alert-success fade-in" role="alert">
                <p><?php echo htmlspecialchars($success_message); ?></p>
            </div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert-error fade-in" role="alert">
                <p><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        <?php endif; ?>
        <div class="grid grid-cols-1 gap-6 mb-10">
            <!-- Add Ride -->
            <div class="bg-white p-8 rounded-lg card-shadow fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Add New Ride</h3>
                <form method="POST" action="" enctype="multipart/form-data" class="modal-grid">
                    <div class="mb-4">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" name="name" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" name="email" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="tel" name="phone" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" name="password" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Re-enter Password</label>
                        <input type="password" name="confirm_password" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="from_warehouse_id" class="form-label">From Warehouse</label>
                        <select name="from_warehouse_id" class="form-select" required>
                            <?php
                            $warehouses = $conn->query("SELECT * FROM warehouses");
                            while ($warehouse = $warehouses->fetch_assoc()) {
                                echo "<option value='{$warehouse['id']}'>" . htmlspecialchars($warehouse['name']) . " (" . htmlspecialchars($warehouse['district']) . ")</option>";
                            }
                            $warehouses->data_seek(0);
                            ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="to_warehouse_id" class="form-label">To Warehouse</label>
                        <select name="to_warehouse_id" class="form-select" required>
                            <?php
                            while ($warehouse = $warehouses->fetch_assoc()) {
                                echo "<option value='{$warehouse['id']}'>" . htmlspecialchars($warehouse['name']) . " (" . htmlspecialchars($warehouse['district']) . ")</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="vehicle_type" class="form-label">Vehicle Type</label>
                        <select name="vehicle_type" class="form-select" required>
                            <option value="bike">Bike</option>
                            <option value="threewheel">Threewheel</option>
                            <option value="car">Car</option>
                            <option value="van">Van</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="vehicle_brand" class="form-label">Vehicle Brand</label>
                        <input type="text" name="vehicle_brand" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="vehicle_number" class="form-label">Vehicle Number</label>
                        <input type="text" name="vehicle_number" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="image" class="form-label">Profile Image</label>
                        <input type="file" name="image" accept="image/jpeg,image/png,image/gif" class="form-file">
                    </div>
                    <div class="col-span-2">
                        <button type="submit" name="add_ride" class="action-button w-full">Add Ride</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Search Rides -->
        <div class="table-container fade-in mb-6">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Rides</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="ride_search" class="form-input" value="<?php echo htmlspecialchars($ride_search); ?>" placeholder="Search by name or email...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Manage Rides</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Image</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>From Warehouse</th>
                            <th>To Warehouse</th>
                            <th>Vehicle Type</th>
                            <th>Vehicle Brand</th>
                            <th>Vehicle Number</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php
                        $ride_query = "SELECT r.*, w1.name as from_name, w1.district as from_district, w2.name as to_name, w2.district as to_district 
                                       FROM rides r 
                                       JOIN warehouses w1 ON r.from_warehouse_id = w1.id 
                                       JOIN warehouses w2 ON r.to_warehouse_id = w2.id";
                        if (!empty($ride_search)) {
                            $ride_query .= " WHERE r.name LIKE ? OR r.email LIKE ?";
                            $stmt = $conn->prepare($ride_query);
                            $search_term = "%" . $ride_search . "%";
                            $stmt->bind_param("ss", $search_term, $search_term);
                        } else {
                            $stmt = $conn->prepare($ride_query);
                        }
                        $stmt->execute();
                        $rides = $stmt->get_result();
                        while ($ride = $rides->fetch_assoc()) {
                            echo "<tr class='table-row-hover'>";
                            echo "<td>";
                            if (!empty($ride['image'])) {
                                echo "<img src='" . htmlspecialchars($ride['image']) . "' alt='Profile' class='ride-image'>";
                            } else {
                                echo "<span class='text-gray-600'>No Image</span>";
                            }
                            echo "</td>";
                            echo "<td>" . htmlspecialchars($ride['name']) . "</td>";
                            echo "<td>" . htmlspecialchars($ride['email']) . "</td>";
                            echo "<td>" . htmlspecialchars($ride['phone']) . "</td>";
                            echo "<td>" . htmlspecialchars($ride['from_name']) . " (" . htmlspecialchars($ride['from_district']) . ")</td>";
                            echo "<td>" . htmlspecialchars($ride['to_name']) . " (" . htmlspecialchars($ride['to_district']) . ")</td>";
                            echo "<td>" . htmlspecialchars($ride['vehicle_type']) . "</td>";
                            echo "<td>" . htmlspecialchars($ride['vehicle_brand']) . "</td>";
                            echo "<td>" . htmlspecialchars($ride['vehicle_number']) . "</td>";
                            echo "<td class='flex space-x-2'>";
                            echo "<button onclick='openModal(\"update-ride-{$ride['id']}\")' class='update-button'>Update</button>";
                            echo "<form method='POST' action='' class='inline'>
                                    <input type='hidden' name='ride_id' value='{$ride['id']}'>
                                    <button type='submit' name='delete_ride' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this ride?\")'>Delete</button>
                                  </form>";
                            echo "</td>";
                            echo "</tr>";

                            // Update Modal
                            echo "<div id='update-ride-{$ride['id']}' class='modal'>";
                            echo "<div class='modal-content relative'>";
                            echo "<span class='close-button' onclick='closeModal(\"update-ride-{$ride['id']}\")'>×</span>";
                            echo "<h3 class='text-2xl font-semibold text-gray-800 mb-6'>Update Ride</h3>";
                            echo "<form method='POST' action='' enctype='multipart/form-data' class='modal-grid'>";
                            echo "<input type='hidden' name='ride_id' value='{$ride['id']}'>";
                            echo "<input type='hidden' name='current_image' value='" . htmlspecialchars($ride['image']) . "'>";
                            echo "<div class='mb-4'>
                                    <label for='name-{$ride['id']}' class='form-label'>Name</label>
                                    <input type='text' name='name' id='name-{$ride['id']}' value='" . htmlspecialchars($ride['name']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='email-{$ride['id']}' class='form-label'>Email</label>
                                    <input type='email' name='email' id='email-{$ride['id']}' value='" . htmlspecialchars($ride['email']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='phone-{$ride['id']}' class='form-label'>Phone Number</label>
                                    <input type='tel' name='phone' id='phone-{$ride['id']}' value='" . htmlspecialchars($ride['phone']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='password-{$ride['id']}' class='form-label'>New Password (Leave blank to keep current)</label>
                                    <input type='password' name='password' id='password-{$ride['id']}' class='form-input'>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='confirm_password-{$ride['id']}' class='form-label'>Re-enter New Password</label>
                                    <input type='password' name='confirm_password' id='confirm_password-{$ride['id']}' class='form-input'>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='from_warehouse_id-{$ride['id']}' class='form-label'>From Warehouse</label>
                                    <select name='from_warehouse_id' id='from_warehouse_id-{$ride['id']}' class='form-select' required>";
                            $warehouses = $conn->query("SELECT * FROM warehouses");
                            while ($warehouse = $warehouses->fetch_assoc()) {
                                $selected = $warehouse['id'] == $ride['from_warehouse_id'] ? 'selected' : '';
                                echo "<option value='{$warehouse['id']}' $selected>" . htmlspecialchars($warehouse['name']) . " (" . htmlspecialchars($warehouse['district']) . ")</option>";
                            }
                            $warehouses->data_seek(0);
                            echo "</select></div>";
                            echo "<div class='mb-4'>
                                    <label for='to_warehouse_id-{$ride['id']}' class='form-label'>To Warehouse</label>
                                    <select name='to_warehouse_id' id='to_warehouse_id-{$ride['id']}' class='form-select' required>";
                            while ($warehouse = $warehouses->fetch_assoc()) {
                                $selected = $warehouse['id'] == $ride['to_warehouse_id'] ? 'selected' : '';
                                echo "<option value='{$warehouse['id']}' $selected>" . htmlspecialchars($warehouse['name']) . " (" . htmlspecialchars($warehouse['district']) . ")</option>";
                            }
                            echo "</select></div>";
                            echo "<div class='mb-4'>
                                    <label for='vehicle_type-{$ride['id']}' class='form-label'>Vehicle Type</label>
                                    <select name='vehicle_type' id='vehicle_type-{$ride['id']}' class='form-select' required>
                                        <option value='bike'" . ($ride['vehicle_type'] == 'bike' ? ' selected' : '') . ">Bike</option>
                                        <option value='threewheel'" . ($ride['vehicle_type'] == 'threewheel' ? ' selected' : '') . ">Threewheel</option>
                                        <option value='car'" . ($ride['vehicle_type'] == 'car' ? ' selected' : '') . ">Car</option>
                                        <option value='van'" . ($ride['vehicle_type'] == 'van' ? ' selected' : '') . ">Van</option>
                                    </select>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='vehicle_brand-{$ride['id']}' class='form-label'>Vehicle Brand</label>
                                    <input type='text' name='vehicle_brand' id='vehicle_brand-{$ride['id']}' value='" . htmlspecialchars($ride['vehicle_brand']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='vehicle_number-{$ride['id']}' class='form-label'>Vehicle Number</label>
                                    <input type='text' name='vehicle_number' id='vehicle_number-{$ride['id']}' value='" . htmlspecialchars($ride['vehicle_number']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='image-{$ride['id']}' class='form-label'>Profile Image</label>";
                            if (!empty($ride['image'])) {
                                echo "<img src='" . htmlspecialchars($ride['image']) . "' alt='Current Profile' class='ride-image mb-2'>";
                            }
                            echo "<input type='file' name='image' id='image-{$ride['id']}' accept='image/jpeg,image/png,image/gif' class='form-file'>
                                  </div>";
                            echo "<div class='col-span-2'>
                                    <button type='submit' name='update_ride' class='update-button w-full'>Update Ride</button>
                                  </div>";
                            echo "</form>";
                            echo "</div>";
                            echo "</div>";
                        }
                        $rides->free();
                        $stmt->close();
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</body>
</html>
<?php
$conn->close();
?>